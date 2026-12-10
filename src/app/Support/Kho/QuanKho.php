<?php

namespace App\Support\Kho;

use App\Filament\Pages\LichSuSua;
use App\Filament\Pages\PhienInDon;
use App\Models\OpsPrintDayState;
use App\Models\OpsQuanKhoGuiVn;
use App\Models\OpsQuanKhoImport;
use App\Models\OpsQuanKhoMaster;
use App\Models\OpsQuanKhoRow;
use App\Support\VaiTro;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Sheet QUẢN KHO trên web: tab XUẤT, Nhập, Master, Gui VN, tính đúng như công thức của sheet.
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
     * @return list<array{id: int|string, so_dong: int, barcode: string, ten: string, so_luong: ?int, luc: ?string, ghi_chu: string, nguon: string, nguoi: ?string, kieu: array<string, mixed>}>
     */
    public static function dong(string $tab, ?array $ten = null): array
    {
        $ten ??= self::tenTheoBarcode();
        $tuSheet = [];
        $sau = [];

        $cacDong = OpsQuanKhoRow::query()->where('tab', $tab)->orderBy('sheet_row')->orderBy('id')
            ->get(['id', 'barcode', 'quantity', 'occurred_at', 'note', 'source', 'created_by', 'style']);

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
     * Giờ của dòng là giờ bot gửi phiên cuối trong ngày.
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
                $ma = (string) (DanhMuc::tim($khoa)['barcode'] ?? '');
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

        $thuTu = array_flip(DanhMuc::sanPham()->keys()->all());
        $tong = array_filter($tong, fn (int $so): bool => $so > 0);
        uksort($tong, fn (string $a, string $b): int => ($thuTu[$a] ?? PHP_INT_MAX) <=> ($thuTu[$b] ?? PHP_INT_MAX));

        return $tong;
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
     * Tab Master với các cột tính.
     *
     * @return list<array{id: int, barcode: string, ten: string, chua_nhan: int, nhap_tay: int, nhap_tu_dong: int, xuat: int, ton: int, reset: string, kiem_ke: string, salework: string, kieu: array<string, mixed>, nguon: string}>
     */
    public static function bangMaster(): array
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
        $tinh = self::tinhMaster($master, self::dong(self::NHAP, $ten), self::dong(self::XUAT, $ten), $guiVn);

        return array_map(fn (array $m, array $t): array => $m + $t, $master, $tinh);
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

    /** Sửa một ô Master: Phong reset, Kiểm kê, mã Salework (mọi người); barcode, tên hàng (admin, vì đổi số tồn). */
    public static function suaMaster(int $id, string $cot, mixed $giaTri): void
    {
        Quyen::yeuCau('ghi_so');
        $dong = OpsQuanKhoMaster::query()->findOrFail($id);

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

    /** Thêm một dòng Gui VN. Tên trống thì lấy theo barcode ở Master như công thức của sheet. */
    public static function themGuiVn(?string $barcode, ?string $ten, mixed $soLuong, ?string $kyHieu = null): int
    {
        Quyen::yeuCau('ghi_so');
        $ma = blank($barcode) ? '' : self::kiemMa($barcode);
        $ten = self::kiemChu($ten, 255) ?? (self::tenTheoBarcode()[$ma] ?? null);

        if ($ten === null) {
            throw new LoiNghiepVu('Nhập tên hàng, hoặc barcode có trong Master.');
        }

        $id = (int) OpsQuanKhoGuiVn::query()->create([
            'position' => (int) OpsQuanKhoGuiVn::query()->max('position') + 1,
            'barcode' => $ma,
            'name' => $ten,
            'quantity' => self::kiemSo($soLuong, batBuoc: true),
            'box_note' => self::kiemChu($kyHieu),
            'checked' => false,
            'source' => self::NGUON_WEB,
        ])->id;
        LichSuSua::ghi('Kho', 'Gui VN · '.$ten, 'Thêm dòng', '', (string) $soLuong, 'Thêm hàng gửi từ VN');

        return $id;
    }

    /** Sửa một ô Gui VN; check = đã nhận đủ (số lượng chuyển từ "chưa nhận" sang "nhập tự động" ở Master). */
    public static function suaGuiVn(int $id, string $cot, mixed $giaTri): void
    {
        Quyen::yeuCau('ghi_so');
        $dong = OpsQuanKhoGuiVn::query()->findOrFail($id);

        [$truong, $moi, $nhan] = match ($cot) {
            'barcode' => ['barcode', blank($giaTri) ? '' : self::kiemMa($giaTri), 'Barcode'],
            'ten' => ['name', self::kiemChu($giaTri, 255) ?? '', 'Tên hàng'],
            'so_luong' => ['quantity', self::kiemSo($giaTri, batBuoc: false), 'SL'],
            'ky_hieu' => ['box_note', self::kiemChu($giaTri), 'Kí hiệu thùng'],
            'check' => ['checked', filter_var($giaTri, FILTER_VALIDATE_BOOL), 'Check'],
            'ghi_chu' => ['actual_note', self::kiemChu($giaTri), 'Ghi chú số lượng thực tế'],
            default => throw new LoiNghiepVu('Ô này không sửa được.'),
        };
        $cu = $dong->{$truong};

        if ((string) $cu === (string) $moi) {
            return;
        }

        $dong->forceFill([$truong => $moi])->save();
        $chu = fn (mixed $v): string => is_bool($v) ? ($v ? 'Đã check' : 'Chưa check') : (string) $v;
        LichSuSua::ghi('Kho', 'Gui VN · '.$dong->name, $nhan, $chu($cu), $chu($moi), 'Sửa ô Gui VN');
    }

    public static function xoaGuiVn(int $id): void
    {
        if (! VaiTro::laAdmin()) {
            throw new LoiNghiepVu('Chỉ admin xoá được dòng Gui VN.');
        }

        $dong = OpsQuanKhoGuiVn::query()->findOrFail($id);
        $dong->delete();
        LichSuSua::ghi('Kho', 'Gui VN · '.$dong->name, 'Xoá dòng', $dong->name.' · '.$dong->quantity, '', 'Xoá dòng Gui VN');
    }

    /** Dòng nhập từ sheet: chỉ admin sửa, xoá. Dòng gõ trên web: admin, hoặc chính người ghi. */
    public static function coTheSuaDong(string $nguon, ?string $nguoi): bool
    {
        return match ($nguon) {
            self::NGUON_SHEET => VaiTro::laAdmin(),
            self::NGUON_WEB => VaiTro::laAdmin() || $nguoi === VaiTro::ten(),
            default => false,
        };
    }

    private static function kiemQuyenDong(OpsQuanKhoRow $dong, string $viec): void
    {
        if (! self::coTheSuaDong((string) $dong->source, $dong->created_by)) {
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
