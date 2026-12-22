<?php

namespace App\Support\Kho;

use App\Filament\Pages\LichSuSua;
use App\Filament\Pages\PhienInDon;
use App\Models\OpsPrintDayState;
use App\Models\OpsQuanKhoGuiVn;
use App\Models\OpsQuanKhoImport;
use App\Models\OpsQuanKhoMaster;
use App\Models\OpsQuanKhoRow;
use App\Support\DuLieuMau;
use App\Support\VaiTro;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Sheet QUẢN KHO trên web: tab XUẤT, Nhập, Master, tính đúng như công thức của sheet. Tab Gui VN không hiện trên web, nhưng
 * dòng Gui VN chép từ sheet vẫn vào cột Chưa nhận / Nhập tự động của Master để tồn bằng cột G của sheet.
 *
 * - XUẤT, Nhập: cột tên hàng = VLOOKUP(barcode, Master!A:B) (dòng Master đầu tiên có barcode đó), không có thì trống.
 * - XUẤT còn có dòng tự động: mỗi ngày sau ngày chốt của lần nhập sheet mới nhất, mỗi sản phẩm một dòng bằng TỔNG của
 *   bảng Phiên in đơn ngày đó (thay việc thủ kho dán cột TỔNG). Sửa số ở Phiên in đơn thì dòng này đổi theo.
 * - Master: Chưa nhận = SUMIF(Gui VN tên, chưa check), Nhập tay = SUMIF(Nhập tên), Nhập tự động = SUMIF(Gui VN tên, đã check),
 *   Xuất = SUMIF(XUẤT tên); tồn (cột ngày hôm nay) = Nhập tay + Nhập tự động − Xuất. SUMIF so tên không phân biệt hoa thường.
 */
final class QuanKho
{
    public const XUAT = 'xuat';

    public const NHAP = 'nhap';

    public const NGUON_SHEET = 'sheet';

    public const NGUON_WEB = 'web';

    public const NGUON_TU_DONG = 'tu_dong';

    public const SO_TOI_DA = 1000000;

    // ---------------------------------------------------------------- đọc

    /** Lần nhập sheet mới nhất; ngày chốt của nó là ngày cuối sheet còn ghi XUẤT. */
    public static function lanNhapCuoi(): ?OpsQuanKhoImport
    {
        return OpsQuanKhoImport::query()->latest('id')->first();
    }

    /**
     * Kiểu dòng tiêu đề và kiểu chung của dòng từng tab, lấy từ lần nhập sheet mới nhất (chưa nhập thì trống, trang dùng
     * kiểu mặc định trong CSS).
     *
     * @return array<string, array{tieu_de: array<string, mixed>, dong: array<string, mixed>}>
     */
    public static function kieuTab(): array
    {
        $kieu = self::lanNhapCuoi()?->styles;

        return is_array($kieu) ? $kieu : [];
    }

    public static function chuanMa(?string $ma): string
    {
        return Str::upper(trim((string) $ma));
    }

    /** Như SUMIF của Google Sheets: so tên không phân biệt hoa thường (bỏ khoảng trắng đầu, cuối để sửa tên không lệch). */
    public static function khoaTen(?string $ten): string
    {
        return mb_strtolower(trim((string) $ten));
    }

    /** @return Collection<int, OpsQuanKhoMaster> */
    public static function master(): Collection
    {
        return OpsQuanKhoMaster::query()->orderBy('position')->orderBy('id')->get();
    }

    /**
     * VLOOKUP(barcode, Master!A:B, 2, FALSE): barcode => tên của dòng Master đầu tiên có barcode đó.
     *
     * @param  iterable<array{barcode: string, ten: string}|OpsQuanKhoMaster>|null  $master
     * @return array<string, string>
     */
    public static function tenTheoBarcode(?iterable $master = null): array
    {
        $ds = [];

        foreach ($master ?? self::master() as $m) {
            $ma = self::chuanMa(is_array($m) ? $m['barcode'] : $m->barcode);

            if ($ma !== '' && ! isset($ds[$ma])) {
                $ds[$ma] = (string) (is_array($m) ? $m['ten'] : $m->name);
            }
        }

        return $ds;
    }

    /**
     * Mọi dòng của tab XUẤT hoặc Nhập theo thứ tự sheet: dòng nhập từ sheet trước (theo số dòng trên sheet), sau đó dòng gõ
     * trên web và dòng tự động theo ngày giờ. Số dòng bắt đầu từ 2 như sheet (dòng 1 là tiêu đề).
     *
     * @param  array<string, string>|null  $ten  kết quả tenTheoBarcode(), truyền vào khi đã có
     *                                           sua_tay: dòng XUẤT của Phiên in đơn đã sửa số tay trên web (thay cho TỔNG của ngày đó).
     * @return list<array{id: int|string, so_dong: int, barcode: string, ten: string, so_luong: ?int, luc: ?string, ghi_chu: string, nguon: string, nguoi: ?string, kieu: array<string, mixed>, sua_tay: bool}>
     */
    public static function dong(string $tab, ?array $ten = null): array
    {
        $ten ??= self::tenTheoBarcode();
        $tuSheet = [];
        $sau = [];

        $cacDong = OpsQuanKhoRow::query()->where('tab', $tab)->orderBy('sheet_row')->orderBy('id')
            ->get(['id', 'barcode', 'quantity', 'occurred_at', 'note', 'source', 'created_by', 'style', 'auto_key']);

        foreach ($cacDong as $r) {
            $d = [
                'id' => (int) $r->id,
                'barcode' => (string) $r->barcode,
                'ten' => $ten[self::chuanMa($r->barcode)] ?? '',
                'so_luong' => $r->quantity,
                'luc' => $r->occurred_at,
                'ghi_chu' => (string) $r->note,
                'nguon' => (string) $r->source,
                'nguoi' => $r->created_by,
                'kieu' => is_array($r->style) ? $r->style : [],
                'sua_tay' => $r->auto_key !== null,
            ];

            if ($r->source === self::NGUON_SHEET) {
                $tuSheet[] = $d;
            } else {
                $sau[] = $d;
            }
        }

        if ($tab === self::XUAT) {
            array_push($sau, ...self::dongTuDong($ten));
        }

        // usort giữ thứ tự cũ khi cùng giờ: dòng web theo lúc ghi, dòng tự động theo thứ tự sản phẩm.
        usort($sau, fn (array $a, array $b): int => strcmp((string) $a['luc'], (string) $b['luc']));

        $ds = array_merge($tuSheet, $sau);

        foreach ($ds as $i => $d) {
            $ds[$i] = ['so_dong' => $i + 2] + $d;
        }

        return $ds;
    }

    /**
     * Dòng XUẤT tự động: mỗi ngày sau ngày chốt tới hôm nay, mỗi sản phẩm có TỔNG > 0 trên bảng Phiên in đơn ngày đó.
     * Giờ của dòng là giờ bot gửi phiên cuối trong ngày. Dòng đã sửa số tay trên web (auto_key) thay cho dòng tự động đó.
     *
     * @param  array<string, string>  $ten
     * @return list<array<string, mixed>>
     */
    public static function dongTuDong(array $ten): array
    {
        $chot = self::lanNhapCuoi()?->cutoff_date;
        $homNay = DongHo::homNay();
        $truyVan = OpsPrintDayState::query()->where('business_date', '<=', $homNay)->orderBy('business_date');

        if ($chot !== null) {
            $truyVan->where('business_date', '>', $chot);
        }

        $ds = [];
        $daSuaTay = OpsQuanKhoRow::query()->whereNotNull('auto_key')->pluck('auto_key')->flip();
        $danhMucSp = DuLieuMau::sanPham();

        foreach ($truyVan->get(['business_date', 'updated_at', 'submitted_sessions']) as $state) {
            $ngay = (string) $state->business_date;
            $tong = $ngay === $homNay
                ? self::tongPhienInDon($ngay)
                : Cache::remember(
                    'sf:quan-kho:xuat:'.$ngay.':'.($state->updated_at?->getTimestamp() ?? 0),
                    now()->addDays(7),
                    fn (): array => self::tongPhienInDon($ngay),
                );
            $cacPhien = is_array($state->submitted_sessions) ? $state->submitted_sessions : [];
            $gio = preg_match('/(\d{1,2}):(\d{2})\s*$/', (string) (end($cacPhien)['luc_nop'] ?? ''), $khop) === 1
                ? sprintf('%02d:%s:00', $khop[1], $khop[2])
                : '23:59:00';

            foreach ($tong as $khoa => $so) {
                if ($daSuaTay->has("{$ngay}:{$khoa}")) {
                    continue;
                }

                $ma = (string) ($danhMucSp[$khoa]['barcode'] ?? DanhMuc::tim($khoa)['barcode'] ?? '');
                $ds[] = [
                    'id' => "tu-dong:{$ngay}:{$khoa}",
                    'barcode' => $ma,
                    'ten' => $ten[self::chuanMa($ma)] ?? '',
                    'so_luong' => $so,
                    'luc' => $ngay.' '.$gio,
                    'ghi_chu' => 'Phiên in đơn '.DongHo::ngayNgan($ngay),
                    'nguon' => self::NGUON_TU_DONG,
                    'nguoi' => null,
                    'kieu' => [],
                    'sua_tay' => false,
                ];
            }
        }

        return $ds;
    }

    /**
     * TỔNG của bảng Phiên in đơn một ngày (Shopee + TikTok mọi phiên, cột Thiếu, Tiktok, NS, HT, và quà · hàng ngoài file
     * của dữ liệu cũ), theo thứ tự danh mục sản phẩm.
     *
     * @return array<string, int> khoá sản phẩm => số
     */
    public static function tongPhienInDon(string $ngay): array
    {
        $state = OpsPrintDayState::query()->where('business_date', $ngay)->first();

        if ($state === null) {
            return [];
        }

        $tong = [];

        foreach (PhienInDon::theoSanPhamCaNgay($ngay) as $khoa => $so) {
            $tong[$khoa] = (int) ($so['Shopee'] ?? 0) + (int) ($so['TikTok'] ?? 0);
        }

        foreach (PhienInDon::cotPhuNgay($ngay) as $khoa => $cot) {
            $tong[$khoa] = ($tong[$khoa] ?? 0) + (int) array_sum($cot);
        }

        $ngoaiFile = is_array($state->pending_extra_items) ? $state->pending_extra_items : [];

        foreach (is_array($state->submitted_sessions) ? $state->submitted_sessions : [] as $phien) {
            array_push($ngoaiFile, ...($phien['kiem_tra_qua']['bo_sung'] ?? []));
        }

        foreach ($ngoaiFile as $dong) {
            $khoa = (string) ($dong['san_pham'] ?? '');

            if ($khoa !== '' && (int) ($dong['so_luong'] ?? 0) > 0) {
                $tong[$khoa] = ($tong[$khoa] ?? 0) + (int) $dong['so_luong'];
            }
        }

        $thuTu = array_flip(array_keys(DuLieuMau::sanPham()));
        $tong = array_filter($tong, fn (int $so): bool => $so > 0);
        uksort($tong, fn (string $a, string $b): int => ($thuTu[$a] ?? PHP_INT_MAX) <=> ($thuTu[$b] ?? PHP_INT_MAX));

        return $tong;
    }

    /** Nhận diện dòng điều chỉnh / chốt kiểm kê / reset tồn để hiển thị nhãn phân biệt với hàng nhập thực tế. */
    public static function laDieuChinh(?string $ghiChu): bool
    {
        $chu = trim((string) $ghiChu);

        if ($chu === '') {
            return false;
        }

        return preg_match('/\A(Sửa (Tồn|Nhập tay|Xuất) ở Master|Chốt kiểm kê ở Master|reset\b|điều chỉnh tồn\b)/iu', $chu) === 1;
    }

    /** @return Collection<int, OpsQuanKhoGuiVn> */
    public static function guiVn(): Collection
    {
        return OpsQuanKhoGuiVn::query()->orderBy('position')->orderBy('id')->get();
    }

    /**
     * Các cột tính của Master từ dữ liệu đã có (dùng chung cho trang và cho xem trước lúc nhập sheet).
     *
     * @param  iterable<array{barcode: string, ten: string}>  $master
     * @param  iterable<array{barcode: string, so_luong: ?int}>  $nhap
     * @param  iterable<array{barcode: string, so_luong: ?int}>  $xuat
     * @param  iterable<array{ten: string, so_luong: ?int, da_check: bool}>  $guiVn
     * @return list<array{chua_nhan: int, nhap_tay: int, nhap_tu_dong: int, xuat: int, ton: int}> theo thứ tự $master
     */
    public static function tinhMaster(iterable $master, iterable $nhap, iterable $xuat, iterable $guiVn): array
    {
        $master = is_array($master) ? $master : iterator_to_array($master, false);
        $ten = self::tenTheoBarcode($master);
        $cong = function (iterable $dong) use ($ten): array {
            $tong = [];

            foreach ($dong as $d) {
                $khoa = self::khoaTen($ten[self::chuanMa($d['barcode'])] ?? '');
                $tong[$khoa] = ($tong[$khoa] ?? 0) + (int) ($d['so_luong'] ?? 0);
            }

            return $tong;
        };
        $nhapTay = $cong($nhap);
        $xuatTong = $cong($xuat);
        $daNhan = [];
        $chuaNhan = [];

        foreach ($guiVn as $g) {
            $khoa = self::khoaTen($g['ten']);
            $so = (int) ($g['so_luong'] ?? 0);

            if ($g['da_check']) {
                $daNhan[$khoa] = ($daNhan[$khoa] ?? 0) + $so;
            } else {
                $chuaNhan[$khoa] = ($chuaNhan[$khoa] ?? 0) + $so;
            }
        }

        return array_map(function (array $m) use ($nhapTay, $xuatTong, $daNhan, $chuaNhan): array {
            $khoa = self::khoaTen($m['ten']);
            $r = [
                'chua_nhan' => $chuaNhan[$khoa] ?? 0,
                'nhap_tay' => $nhapTay[$khoa] ?? 0,
                'nhap_tu_dong' => $daNhan[$khoa] ?? 0,
                'xuat' => $xuatTong[$khoa] ?? 0,
            ];

            return $r + ['ton' => $r['nhap_tay'] + $r['nhap_tu_dong'] - $r['xuat']];
        }, $master);
    }

    /**
     * Tab Master với các cột tính. Truyền `$denHet` ('Y-m-d H:i:s') để tính tồn tới cuối một thời điểm (vd 23:59:59 hôm qua);
     * dòng cũ từ sheet không có ngày giờ luôn được tính.
     *
     * @return list<array{id: int, barcode: string, ten: string, chua_nhan: int, nhap_tay: int, nhap_tu_dong: int, xuat: int, ton: int, reset: string, kiem_ke: string, salework: string, kieu: array<string, mixed>, nguon: string}>
     */
    public static function bangMaster(?string $denHet = null): array
    {
        $master = self::master()->map(fn (OpsQuanKhoMaster $m): array => [
            'id' => (int) $m->id,
            'barcode' => (string) $m->barcode,
            'ten' => (string) $m->name,
            'reset' => (string) $m->reset_note,
            'kiem_ke' => (string) $m->check_note,
            'salework' => (string) $m->salework,
            'kieu' => is_array($m->style) ? $m->style : [],
            'nguon' => (string) $m->source,
        ])->all();
        $ten = self::tenTheoBarcode($master);
        $guiVn = self::guiVn()->map(fn (OpsQuanKhoGuiVn $g): array => [
            'ten' => (string) $g->name, 'so_luong' => $g->quantity, 'da_check' => (bool) $g->checked,
        ]);
        $loc = fn (array $dong): array => $denHet === null
            ? $dong
            : array_filter($dong, fn (array $d): bool => $d['luc'] === null || $d['luc'] <= $denHet);
        $tinh = self::tinhMaster($master, $loc(self::dong(self::NHAP, $ten)), $loc(self::dong(self::XUAT, $ten)), $guiVn);

        return array_map(fn (array $m, array $t): array => $m + $t, $master, $tinh);
    }

    /**
     * Truy vết chi tiết công thức tồn của 1 dòng Master: Tồn cuối hôm qua + Nhập hôm nay − Xuất hôm nay = Tồn hiện tại.
     *
     * @return array<string, mixed>
     */
    public static function chiTietTon(int $id): array
    {
        $dong = OpsQuanKhoMaster::query()->findOrFail($id);
        $homNay = DongHo::homNay();
        $homQua = Carbon::parse($homNay, 'Asia/Ho_Chi_Minh')->subDay()->toDateString();
        $mocHomQua = "{$homQua} 23:59:59";

        $tenMap = self::tenTheoBarcode();
        $ma = self::chuanMa($dong->barcode);
        $khoa = self::khoaTen($dong->name);

        $lyDoKhongChot = match (true) {
            $ma === '' => 'Dòng Master này chưa có barcode: thêm barcode trước rồi mới chốt tồn.',
            self::khoaTen($tenMap[$ma] ?? '') !== $khoa => 'Barcode này thuộc dòng Master "'.trim($tenMap[$ma] ?? '').'": chốt tồn ở dòng đó.',
            default => null,
        };

        $hangHomQua = collect(self::bangMaster($mocHomQua))->firstWhere('id', (int) $dong->id);
        $hangHienTai = collect(self::bangMaster())->firstWhere('id', (int) $dong->id);

        $locHomNay = function (string $tab) use ($tenMap, $khoa, $mocHomQua): array {
            $ra = [];
            foreach (self::dong($tab, $tenMap) as $d) {
                if ($d['luc'] === null || $d['luc'] <= $mocHomQua) {
                    continue;
                }
                if (self::khoaTen($d['ten']) !== $khoa) {
                    continue;
                }
                $ra[] = [
                    'so_dong' => $d['so_dong'],
                    'barcode' => $d['barcode'],
                    'so_luong' => (int) ($d['so_luong'] ?? 0),
                    'luc' => $d['luc'],
                    'gio' => substr($d['luc'], 11, 5),
                    'ghi_chu' => $d['ghi_chu'],
                    'nguon' => $d['nguon'],
                    'nguoi' => $d['nguoi'],
                    'sua_tay' => $d['sua_tay'],
                    'dieu_chinh' => self::laDieuChinh($d['ghi_chu']),
                ];
            }

            return $ra;
        };

        $nhapHomNay = $locHomNay(self::NHAP);
        $xuatHomNay = $locHomNay(self::XUAT);

        return [
            'id' => (int) $dong->id,
            'barcode' => (string) $dong->barcode,
            'ten' => trim((string) $dong->name),
            'reset' => (string) $dong->reset_note,
            'ngay_hom_qua' => DongHo::ngayNgan($homQua),
            'ngay_hom_nay' => DongHo::ngayNgan($homNay),
            'ton_cuoi_hom_qua' => (int) ($hangHomQua['ton'] ?? 0),
            'nhap_hom_nay' => $nhapHomNay,
            'tong_nhap_hom_nay' => array_sum(array_column($nhapHomNay, 'so_luong')),
            'xuat_hom_nay' => $xuatHomNay,
            'tong_xuat_hom_nay' => array_sum(array_column($xuatHomNay, 'so_luong')),
            'ton_hien_tai' => (int) ($hangHienTai['ton'] ?? 0),
            'chua_nhan' => (int) ($hangHienTai['chua_nhan'] ?? 0),
            'nhap_tay' => (int) ($hangHienTai['nhap_tay'] ?? 0),
            'nhap_tu_dong' => (int) ($hangHienTai['nhap_tu_dong'] ?? 0),
            'xuat' => (int) ($hangHienTai['xuat'] ?? 0),
            'barcode_hop_le' => $lyDoKhongChot === null,
            'ly_do_khong_chot' => $lyDoKhongChot,
        ];
    }

    // ---------------------------------------------------------------- ghi

    /**
     * Thêm một dòng XUẤT hoặc Nhập, giờ là lúc ghi (như ô ngày giờ tự động của sheet).
     * Nhập để trống số lượng thì là 1, như sheet (bắn barcode là một cái).
     */
    public static function themDong(string $tab, ?string $barcode, mixed $soLuong, ?string $ghiChu = null): int
    {
        Quyen::yeuCau('ghi_so');
        if (! in_array($tab, [self::XUAT, self::NHAP], true)) {
            throw new LoiNghiepVu('Tab không hợp lệ.');
        }

        $ma = self::kiemMa($barcode);
        $so = self::kiemSo(blank($soLuong) && $tab === self::NHAP ? 1 : $soLuong, batBuoc: true);

        return (int) OpsQuanKhoRow::query()->create([
            'tab' => $tab,
            'barcode' => $ma,
            'quantity' => $so,
            'occurred_at' => DongHo::thuc(),
            'note' => self::kiemChu($ghiChu),
            'source' => self::NGUON_WEB,
            'created_by' => VaiTro::ten(),
        ])->id;
    }

    /** Sửa một ô của dòng XUẤT / Nhập: barcode, so_luong hoặc ghi_chu. Dòng nhập từ sheet chỉ admin sửa được. */
    public static function suaDong(int $id, string $cot, mixed $giaTri): void
    {
        Quyen::yeuCau('ghi_so');
        $dong = OpsQuanKhoRow::query()->findOrFail($id);
        self::kiemQuyenDong($dong, 'sửa');

        if ($cot === 'barcode' && $dong->auto_key !== null) {
            throw new LoiNghiepVu('Dòng lấy từ Phiên in đơn: không đổi barcode, chỉ sửa số lượng, ghi chú.');
        }

        [$truong, $moi, $nhan] = match ($cot) {
            'barcode' => ['barcode', self::kiemMa($giaTri), 'Barcode'],
            'so_luong' => ['quantity', self::kiemSo($giaTri, batBuoc: $dong->source !== self::NGUON_SHEET), 'Số lượng'],
            'ghi_chu' => ['note', self::kiemChu($giaTri), 'Ghi chú'],
            default => throw new LoiNghiepVu('Ô này không sửa được.'),
        };

        $cu = $dong->{$truong};

        if ((string) $cu === (string) $moi) {
            return;
        }

        $dong->forceFill([$truong => $moi])->save();
        self::ghiLichSu($dong->tab === self::XUAT ? 'XUẤT' : 'Nhập', $dong, $nhan, (string) $cu, (string) $moi);
    }

    public static function xoaDong(int $id): void
    {
        Quyen::yeuCau('ghi_so');
        $dong = OpsQuanKhoRow::query()->findOrFail($id);
        self::kiemQuyenDong($dong, 'xoá');
        $dong->delete();
        self::ghiLichSu($dong->tab === self::XUAT ? 'XUẤT' : 'Nhập', $dong, 'Xoá dòng', $dong->barcode.' · '.$dong->quantity, '');
    }

    /**
     * Sửa số lượng của dòng XUẤT tự lấy từ Phiên in đơn ($id = "tu-dong:ngày:sản phẩm"): lưu thành dòng sửa tay thay cho
     * TỔNG của ngày đó (Phiên in đơn đổi sau cũng không đè). Xoá dòng sửa tay thì lấy lại TỔNG.
     */
    public static function suaDongTuDong(string $id, string $cot, mixed $giaTri): void
    {
        Quyen::yeuCau('ghi_so');

        if ($cot !== 'so_luong') {
            throw new LoiNghiepVu('Dòng lấy từ Phiên in đơn chỉ sửa được số lượng.');
        }

        $goc = collect(self::dongTuDong(self::tenTheoBarcode()))->firstWhere('id', $id);

        if ($goc === null) {
            throw new LoiNghiepVu('Dòng này vừa đổi: tải lại trang rồi sửa lại.');
        }

        $moi = self::kiemSo($giaTri, batBuoc: true);

        if ($moi === $goc['so_luong']) {
            return;
        }

        $dong = OpsQuanKhoRow::query()->create([
            'tab' => self::XUAT,
            'barcode' => $goc['barcode'],
            'quantity' => $moi,
            'occurred_at' => $goc['luc'],
            'note' => $goc['ghi_chu'],
            'source' => self::NGUON_WEB,
            'auto_key' => substr($id, strlen('tu-dong:')),
            'created_by' => VaiTro::ten(),
        ]);
        self::ghiLichSu('XUẤT', $dong, 'Số lượng (sửa TỔNG Phiên in đơn)', (string) $goc['so_luong'], (string) $moi);
    }

    /**
     * Sửa một ô Master: Phong reset, Kiểm kê, mã Salework (mọi người); barcode, tên hàng (admin, vì đổi số tồn).
     * Số Nhập tay, Xuất, Tồn: thêm một dòng chênh lệch vào tab Nhập (Nhập tay, Tồn) hoặc XUẤT (Xuất), như ghi kiểm kê.
     */
    public static function suaMaster(int $id, string $cot, mixed $giaTri): void
    {
        Quyen::yeuCau('ghi_so');
        $dong = OpsQuanKhoMaster::query()->findOrFail($id);

        if (in_array($cot, ['nhap_tay', 'xuat', 'ton'], true)) {
            self::suaSoMaster($dong, $cot, $giaTri);

            return;
        }

        [$truong, $nhan, $chiAdmin] = match ($cot) {
            'barcode' => ['barcode', 'Barcode', true],
            'ten' => ['name', 'Tên hàng', true],
            'reset' => ['reset_note', 'Phong reset', false],
            'kiem_ke' => ['check_note', 'Kiểm kê', false],
            'salework' => ['salework', 'Mã hàng Salework', false],
            default => throw new LoiNghiepVu('Ô này không sửa được.'),
        };

        if ($chiAdmin && ! VaiTro::laAdmin()) {
            throw new LoiNghiepVu('Chỉ admin sửa được barcode và tên hàng ở Master.');
        }

        $moi = match ($cot) {
            'barcode' => self::kiemMa($giaTri),
            'ten' => self::kiemChu($giaTri, 255) ?? '',
            default => self::kiemChu($giaTri, 2000),
        };
        $cu = (string) $dong->{$truong};

        if ($cu === (string) $moi) {
            return;
        }

        $dong->forceFill([$truong => $moi])->save();
        LichSuSua::ghi('Kho', 'Master · '.($dong->name ?: $dong->barcode), $nhan, $cu, (string) $moi, 'Sửa ô Master');
    }

    /**
     * Gõ số mới vào ô Nhập tay / Xuất / Tồn của Master: ghi dòng chênh lệch (số mới − số đang có) với barcode của dòng,
     * để ô đó thành đúng số vừa gõ mà các cột khác vẫn là công thức như sheet.
     */
    private static function suaSoMaster(OpsQuanKhoMaster $dong, string $cot, mixed $giaTri): void
    {
        $ma = self::chuanMa($dong->barcode);

        if ($ma === '') {
            throw new LoiNghiepVu('Dòng Master này chưa có barcode: thêm barcode trước rồi mới sửa số.');
        }

        $ten = self::tenTheoBarcode();

        if (self::khoaTen($ten[$ma] ?? '') !== self::khoaTen($dong->name)) {
            throw new LoiNghiepVu('Barcode này thuộc dòng Master "'.trim($ten[$ma] ?? '').'": sửa số ở dòng đó.');
        }

        $hang = collect(self::bangMaster())->firstWhere('id', (int) $dong->id);
        $cu = (int) ($hang[$cot] ?? 0);
        $moi = (int) self::kiemSo($giaTri, batBuoc: true);

        if ($moi === $cu) {
            return;
        }

        [$tab, $nhan] = match ($cot) {
            'nhap_tay' => [self::NHAP, 'Nhập tay'],
            'xuat' => [self::XUAT, 'Xuất'],
            default => [self::NHAP, 'Tồn'],
        };
        $chenh = $moi - $cu;

        if (abs($chenh) > self::SO_TOI_DA) {
            throw new LoiNghiepVu('Số chênh quá lớn.');
        }

        OpsQuanKhoRow::query()->create([
            'tab' => $tab,
            'barcode' => $ma,
            'quantity' => $chenh,
            'occurred_at' => DongHo::thuc(),
            'note' => "Sửa {$nhan} ở Master: {$cu} → {$moi}",
            'source' => self::NGUON_WEB,
            'created_by' => VaiTro::ten(),
        ]);
        LichSuSua::ghi('Kho', 'Master · '.trim((string) $dong->name), $nhan, (string) $cu, (string) $moi,
            'Sửa số ở Master: thêm dòng '.($tab === self::XUAT ? 'XUẤT' : 'Nhập').' '.sprintf('%+d', $chenh));
    }

    /**
     * Chốt kiểm kê / Reset tồn chuẩn từ popup Master: cho phép chọn rõ mốc "cuối ngày hôm qua" hoặc "ngay lúc này",
     * tự ghi dòng chênh lệch vào tab Nhập và đồng bộ cột Phong reset để chữ ghi chú luôn khớp số tồn sổ.
     *
     * @return array{chenh: int, ton_hien_tai: int, thong_bao: string}
     */
    public static function chotTonMaster(
        int $id,
        mixed $soThucTe,
        string $moc = 'hom_qua',
        bool $capNhatReset = true,
        ?string $ghiChu = null,
    ): array {
        Quyen::yeuCau('ghi_so');

        if (! in_array($moc, ['hom_qua', 'hien_tai'], true)) {
            throw new LoiNghiepVu('Mốc thời điểm chốt tồn không hợp lệ.');
        }

        $dong = OpsQuanKhoMaster::query()->findOrFail($id);
        $ma = self::chuanMa($dong->barcode);

        if ($ma === '') {
            throw new LoiNghiepVu('Dòng Master này chưa có barcode: thêm barcode trước rồi mới chốt tồn.');
        }

        $ten = self::tenTheoBarcode();

        if (self::khoaTen($ten[$ma] ?? '') !== self::khoaTen($dong->name)) {
            throw new LoiNghiepVu('Barcode này thuộc dòng Master "'.trim($ten[$ma] ?? '').'": chốt tồn ở dòng đó.');
        }

        $moi = (int) self::kiemSo($soThucTe, batBuoc: true);
        $homNay = DongHo::homNay();
        $homQua = Carbon::parse($homNay, 'Asia/Ho_Chi_Minh')->subDay()->toDateString();
        $mocGio = $moc === 'hom_qua' ? "{$homQua} 23:59:59" : DongHo::thuc();
        $ngayMoc = $moc === 'hom_qua' ? $homQua : $homNay;
        $ngayNgan = DongHo::ngayNgan($ngayMoc);
        $nhanMoc = $moc === 'hom_qua' ? "tồn cuối {$ngayNgan}" : "tồn lúc chốt {$ngayNgan}";

        $hangTaiMoc = collect(self::bangMaster($moc === 'hom_qua' ? $mocGio : null))->firstWhere('id', (int) $dong->id);
        $cu = (int) ($hangTaiMoc['ton'] ?? 0);
        $chenh = $moi - $cu;

        if (abs($chenh) > self::SO_TOI_DA) {
            throw new LoiNghiepVu('Số chênh quá lớn.');
        }

        $ghiChuThem = self::kiemChu($ghiChu, 300);
        $noiDungDong = "Chốt kiểm kê ở Master ({$nhanMoc}): {$cu} → {$moi}".($ghiChuThem !== null ? " · {$ghiChuThem}" : '');
        $resetMoi = "{$ngayNgan} {$moi}";

        DB::transaction(function () use ($dong, $ma, $chenh, $mocGio, $noiDungDong, $capNhatReset, $resetMoi, $cu, $moi, $nhanMoc): void {
            if ($chenh !== 0) {
                OpsQuanKhoRow::query()->create([
                    'tab' => self::NHAP,
                    'barcode' => $ma,
                    'quantity' => $chenh,
                    'occurred_at' => $mocGio,
                    'note' => $noiDungDong,
                    'source' => self::NGUON_WEB,
                    'created_by' => VaiTro::ten(),
                ]);
            }

            if ($capNhatReset && (string) $dong->reset_note !== $resetMoi) {
                $cuReset = (string) $dong->reset_note;
                $dong->forceFill(['reset_note' => $resetMoi])->save();
                LichSuSua::ghi('Kho', 'Master · '.trim((string) $dong->name), 'Phong reset', $cuReset, $resetMoi, 'Đồng bộ khi chốt kiểm kê');
            }

            if ($chenh !== 0) {
                LichSuSua::ghi(
                    'Kho',
                    'Master · '.trim((string) $dong->name),
                    "Chốt kiểm kê ({$nhanMoc})",
                    (string) $cu,
                    (string) $moi,
                    'Thêm dòng Nhập '.sprintf('%+d', $chenh),
                );
            }
        });

        $tonHienTai = (int) (collect(self::bangMaster())->firstWhere('id', (int) $dong->id)['ton'] ?? $moi);
        $thongBao = $chenh === 0
            ? "Tồn đã khớp {$moi}".($capNhatReset ? " · đã đồng bộ Phong reset ({$resetMoi})" : '')
            : "Đã chốt {$nhanMoc}: {$cu} → {$moi} (điều chỉnh ".sprintf('%+d', $chenh)." · tồn hiện tại {$tonHienTai})";

        return [
            'chenh' => $chenh,
            'ton_hien_tai' => $tonHienTai,
            'thong_bao' => $thongBao,
        ];
    }

    public static function themMaster(?string $barcode, ?string $ten): int
    {
        if (! VaiTro::laAdmin()) {
            throw new LoiNghiepVu('Chỉ admin thêm được dòng Master.');
        }

        $ten = self::kiemChu($ten, 255);

        if ($ten === null) {
            throw new LoiNghiepVu('Nhập tên hàng.');
        }

        $id = (int) OpsQuanKhoMaster::query()->create([
            'position' => (int) OpsQuanKhoMaster::query()->max('position') + 1,
            'barcode' => blank($barcode) ? '' : self::kiemMa($barcode),
            'name' => $ten,
            'source' => self::NGUON_WEB,
        ])->id;
        LichSuSua::ghi('Kho', 'Master · '.$ten, 'Thêm dòng', '', $ten, 'Thêm sản phẩm vào Master');

        return $id;
    }

    public static function xoaMaster(int $id): void
    {
        if (! VaiTro::laAdmin()) {
            throw new LoiNghiepVu('Chỉ admin xoá được dòng Master.');
        }

        $dong = OpsQuanKhoMaster::query()->findOrFail($id);
        $dong->delete();
        LichSuSua::ghi('Kho', 'Master · '.$dong->name, 'Xoá dòng', $dong->barcode.' · '.$dong->name, '', 'Xoá dòng Master');
    }

    /**
     * Dòng nhập từ sheet: chỉ admin sửa, xoá. Dòng gõ trên web: admin, hoặc chính người ghi.
     * Dòng XUẤT của Phiên in đơn (tự động hay đã sửa tay): ai có quyền ghi sổ cũng sửa được, như sửa Phiên in đơn.
     */
    public static function coTheSuaDong(string $nguon, ?string $nguoi, bool $suaTay = false): bool
    {
        return match ($nguon) {
            self::NGUON_SHEET => VaiTro::laAdmin(),
            self::NGUON_WEB => $suaTay || VaiTro::laAdmin() || $nguoi === VaiTro::ten(),
            self::NGUON_TU_DONG => true,
            default => false,
        };
    }

    private static function kiemQuyenDong(OpsQuanKhoRow $dong, string $viec): void
    {
        if (! self::coTheSuaDong((string) $dong->source, $dong->created_by, $dong->auto_key !== null)) {
            throw new LoiNghiepVu($dong->source === self::NGUON_SHEET
                ? "Dòng chép từ sheet chỉ admin {$viec} được."
                : "Chỉ người ghi dòng này hoặc admin {$viec} được.");
        }
    }

    private static function ghiLichSu(string $tab, OpsQuanKhoRow $dong, string $truong, string $cu, string $moi): void
    {
        LichSuSua::ghi('Kho', "{$tab} · dòng ".($dong->sheet_row ?? '#'.$dong->id), $truong, $cu, $moi, "Sửa tab {$tab}");
    }

    private static function kiemMa(mixed $ma): string
    {
        $ma = self::chuanMa(is_scalar($ma) ? (string) $ma : '');

        if ($ma === '' || mb_strlen($ma) > 64) {
            throw new LoiNghiepVu('Barcode trống hoặc quá dài.');
        }

        return $ma;
    }

    private static function kiemSo(mixed $so, bool $batBuoc): ?int
    {
        $chu = trim(is_scalar($so) ? (string) $so : '');

        if ($chu === '') {
            if ($batBuoc) {
                throw new LoiNghiepVu('Nhập số lượng.');
            }

            return null;
        }

        if (preg_match('/\A-?\d+\z/', $chu) !== 1 || abs((int) $chu) > self::SO_TOI_DA) {
            throw new LoiNghiepVu('Số lượng phải là số nguyên (được âm để trừ bớt).');
        }

        return (int) $chu;
    }

    private static function kiemChu(mixed $chu, int $toiDa = 1000): ?string
    {
        $chu = trim(is_scalar($chu) ? (string) $chu : '');

        return $chu === '' ? null : mb_substr($chu, 0, $toiDa);
    }
}
