<?php

namespace App\Support\Kho;

use App\Filament\Pages\LichSuSua;
use App\Filament\Pages\PhienInDon;
use App\Models\OpsPrintDayState;
use App\Models\OpsStockMovement;
use App\Models\OpsStockOpening;
use App\Modules\Catalog\Infrastructure\Persistence\Product\ProductRecord;
use App\Support\DuLieuMau;
use App\Support\VaiTro;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Nhập · Xuất · Tồn (thay các tab "Nhập", "XUẤT", "Master" của sheet QUẢN KHO).
 *
 * - Nhập: ghi tay, gồm hàng mới về và hàng bom · huỷ · hoàn quay lại kho.
 * - Xuất: tự lấy từ Phiên in đơn (tab Thống kê, tổng cả ngày Shopee + TikTok) cộng quà · hàng ngoài file của các phiên,
 *   cộng thêm phiếu "xuất khác" ghi tay (gửi kho Shopee, mẫu, hỏng...).
 * - Tồn (Master) = Số ban đầu − Xuất + Nhập, tính từ đầu ngày của số ban đầu.
 */
class NhapXuatTon
{
    public const NHAP = 'nhap';

    public const XUAT = 'xuat';

    public const LOAI_NHAP = [
        'hang_moi_ve' => 'Hàng mới về',
        'bom_huy_hoan' => 'Bom · Huỷ · Hoàn',
    ];

    public const LOAI_XUAT = [
        'gui_shopee' => 'Gửi kho Shopee',
        'mau' => 'Mẫu · KOC · live',
        'hong' => 'Hỏng · đổ vỡ',
        'khac' => 'Khác',
    ];

    public const SO_TOI_DA = 100000;

    public const SO_BAN_DAU_TOI_DA = 10000000;

    public static function homNay(): string
    {
        return now()->toDateString();
    }

    /** Ngày người dùng chọn (Y-m-d, không ở tương lai); sai hoặc trống thì là hôm nay. */
    public static function chuanNgay(?string $ngay): string
    {
        return self::ngayHopLe($ngay) ? (string) $ngay : self::homNay();
    }

    public static function ngayHopLe(?string $ngay): bool
    {
        if (! is_string($ngay) || preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $ngay) !== 1) {
            return false;
        }

        [$n, $t, $d] = array_map('intval', explode('-', $ngay));

        return checkdate($t, $d, $n) && $ngay <= self::homNay();
    }

    public static function ngayNgan(string $ngay): string
    {
        return Carbon::parse($ngay)->format('d/m');
    }

    /** @return array<string, string> */
    public static function dsLoai(string $chieu): array
    {
        return $chieu === self::NHAP ? self::LOAI_NHAP : self::LOAI_XUAT;
    }

    public static function tenLoai(string $chieu, string $loai): string
    {
        return self::dsLoai($chieu)[$loai] ?? $loai;
    }

    /** @return array<string, string> khoá => "Tên · barcode", để ô chọn tìm được cả theo barcode (máy quét). */
    public static function chonSanPham(): array
    {
        return collect(DuLieuMau::sanPham())
            ->map(fn (array $s): string => filled($s['barcode'] ?? null) ? "{$s['ten']} · {$s['barcode']}" : $s['ten'])
            ->all();
    }

    // ---------------------------------------------------------------- phiếu ghi tay

    /**
     * Ghi một phiếu nhập (hoặc xuất khác) gồm nhiều dòng sản phẩm. Trả về số dòng đã ghi.
     *
     * @param  list<array{san_pham?: mixed, so_luong?: mixed}>  $dong
     */
    public static function ghi(string $chieu, ?string $ngay, ?string $loai, array $dong, ?string $ghiChu = null): int
    {
        if (! in_array($chieu, [self::NHAP, self::XUAT], true)) {
            throw new LoiNghiepVu('Phiếu không hợp lệ.');
        }

        if (! array_key_exists((string) $loai, self::dsLoai($chieu))) {
            throw new LoiNghiepVu($chieu === self::NHAP ? 'Chọn loại nhập.' : 'Chọn loại xuất.');
        }

        if (! self::ngayHopLe($ngay)) {
            throw new LoiNghiepVu('Ngày không hợp lệ hoặc ở tương lai.');
        }

        $sanPham = DuLieuMau::sanPham();
        $banDau = self::soBanDau();
        $hopLe = [];

        foreach ($dong as $d) {
            $khoa = (string) ($d['san_pham'] ?? '');
            $so = $d['so_luong'] ?? null;

            if ($khoa === '' && blank($so)) {
                continue;
            }

            if (! isset($sanPham[$khoa])) {
                throw new LoiNghiepVu('Chọn sản phẩm cho mọi dòng.');
            }

            if (filter_var($so, FILTER_VALIDATE_INT) === false || (int) $so < 1 || (int) $so > self::SO_TOI_DA) {
                throw new LoiNghiepVu("Số lượng {$sanPham[$khoa]['ten']} phải là số nguyên từ 1 đến 100.000.");
            }

            if (isset($banDau[$khoa]) && $ngay < $banDau[$khoa]['tu_ngay']) {
                throw new LoiNghiepVu("{$sanPham[$khoa]['ten']}: số ban đầu tính từ ".self::ngayNgan($banDau[$khoa]['tu_ngay'])
                    .', hàng ngày '.self::ngayNgan($ngay).' đã nằm trong số ban đầu.');
            }

            $hopLe[] = ['khoa' => $khoa, 'so' => (int) $so];
        }

        if ($hopLe === []) {
            throw new LoiNghiepVu('Thêm ít nhất một dòng sản phẩm.');
        }

        $ghiChu = trim((string) $ghiChu);
        $nguoi = VaiTro::nguoiDung();
        $tenLoai = self::tenLoai($chieu, (string) $loai);

        DB::transaction(function () use ($hopLe, $chieu, $ngay, $loai, $ghiChu, $nguoi): void {
            foreach ($hopLe as $d) {
                OpsStockMovement::query()->create([
                    'business_date' => $ngay,
                    'direction' => $chieu,
                    'kind' => $loai,
                    'product_key' => $d['khoa'],
                    'quantity' => $d['so'],
                    'note' => $ghiChu !== '' ? mb_substr($ghiChu, 0, 255) : null,
                    'created_by_id' => $nguoi?->getKey(),
                    'created_by' => VaiTro::ten(),
                ]);
            }
        });

        foreach ($hopLe as $d) {
            LichSuSua::ghi(
                $chieu === self::NHAP ? 'Nhập kho' : 'Xuất kho',
                $sanPham[$d['khoa']]['ten'],
                $tenLoai.' · ngày '.self::ngayNgan($ngay),
                '—',
                ($chieu === self::NHAP ? '+' : '−').$d['so'],
                $ghiChu !== '' ? $ghiChu : $tenLoai,
            );
        }

        return count($hopLe);
    }

    /** Người đang dùng xoá được dòng này không: Admin xoá được mọi dòng, nhân viên chỉ xoá dòng mình ghi. */
    public static function coTheXoa(array $dong): bool
    {
        if (VaiTro::laAdmin()) {
            return true;
        }

        $nguoi = VaiTro::nguoiDung();

        return $nguoi !== null && (int) ($dong['nguoi_id'] ?? 0) === (int) $nguoi->getKey();
    }

    /** Xoá mềm một dòng phiếu, giữ người xoá và lý do. */
    public static function xoa(int $id, ?string $lyDo): void
    {
        $lyDo = trim((string) $lyDo);

        if ($lyDo === '') {
            throw new LoiNghiepVu('Nhập lý do xoá.');
        }

        $dong = OpsStockMovement::query()->find($id) ?? throw new LoiNghiepVu('Dòng này không còn.');

        if (! self::coTheXoa(['nguoi_id' => $dong->created_by_id])) {
            throw new LoiNghiepVu('Chỉ người ghi hoặc Admin mới xoá được dòng này.');
        }

        $dong->forceFill(['deleted_by' => VaiTro::ten(), 'delete_reason' => mb_substr($lyDo, 0, 255)])->save();
        $dong->delete();

        LichSuSua::ghi(
            $dong->direction === self::NHAP ? 'Nhập kho' : 'Xuất kho',
            DuLieuMau::ten($dong->product_key),
            'Xoá dòng '.self::tenLoai($dong->direction, $dong->kind).' · ngày '.self::ngayNgan($dong->business_date),
            ($dong->direction === self::NHAP ? '+' : '−').$dong->quantity,
            'Đã xoá',
            $lyDo,
        );
    }

    /** Dòng phiếu ghi tay của một ngày, mới nhất trước. */
    public static function phieu(string $chieu, string $ngay): Collection
    {
        $sanPham = DuLieuMau::sanPham();

        return OpsStockMovement::query()
            ->where('direction', $chieu)
            ->where('business_date', $ngay)
            ->orderByDesc('id')
            ->get()
            ->map(fn (OpsStockMovement $m): array => [
                'id' => $m->id,
                'gio' => $m->created_at?->timezone(config('app.timezone'))->format('H:i') ?? '',
                'loai' => $m->kind,
                'ten_loai' => self::tenLoai($chieu, $m->kind),
                'san_pham' => $m->product_key,
                'ten_sp' => $sanPham[$m->product_key]['ten'] ?? DuLieuMau::ten($m->product_key),
                'barcode' => $sanPham[$m->product_key]['barcode'] ?? null,
                'so_luong' => $m->quantity,
                'ghi_chu' => $m->note,
                'nguoi' => $m->created_by,
                'nguoi_id' => $m->created_by_id,
            ]);
    }

    // ---------------------------------------------------------------- xuất theo đơn (Phiên in đơn)

    /**
     * Xuất theo đơn của một ngày: tab Thống kê của Phiên in đơn (tổng cả ngày) và quà · hàng ngoài file của các phiên.
     *
     * @return array<string, array{shopee: int, tiktok: int, thong_ke: int, ngoai_file: int}>
     */
    public static function xuatTheoDon(string $ngay): array
    {
        $co = OpsPrintDayState::query()->where('business_date', $ngay)->exists();

        return $co ? self::tinhXuatTheoDon($ngay) : [];
    }

    /** @return array<string, array{shopee: int, tiktok: int, thong_ke: int, ngoai_file: int}> */
    private static function tinhXuatTheoDon(string $ngay): array
    {
        $ketQua = [];

        foreach (PhienInDon::theoSanPhamCaNgay($ngay) as $khoa => $so) {
            $shopee = (int) ($so['Shopee'] ?? 0);
            $tiktok = (int) ($so['TikTok'] ?? 0);

            if ($shopee + $tiktok > 0) {
                $ketQua[$khoa] = ['shopee' => $shopee, 'tiktok' => $tiktok, 'thong_ke' => $shopee + $tiktok, 'ngoai_file' => 0];
            }
        }

        $state = OpsPrintDayState::query()->where('business_date', $ngay)->first();
        $ngoaiFile = is_array($state?->pending_extra_items) ? $state->pending_extra_items : [];

        foreach (is_array($state?->submitted_sessions) ? $state->submitted_sessions : [] as $phien) {
            foreach ($phien['kiem_tra_qua']['bo_sung'] ?? [] as $dong) {
                $ngoaiFile[] = $dong;
            }
        }

        foreach ($ngoaiFile as $dong) {
            $khoa = (string) ($dong['san_pham'] ?? '');
            $so = (int) ($dong['so_luong'] ?? 0);

            if ($khoa === '' || $so <= 0) {
                continue;
            }

            $ketQua[$khoa] ??= ['shopee' => 0, 'tiktok' => 0, 'thong_ke' => 0, 'ngoai_file' => 0];
            $ketQua[$khoa]['ngoai_file'] += $so;
        }

        // Các cột nhập tay cả ngày của bảng Thống kê (Thiếu, Tiktok, NS, HT) cũng nằm trong TỔNG của sheet nên tính vào xuất.
        foreach (PhienInDon::cotPhuNgay($ngay) as $khoa => $cot) {
            $so = array_sum($cot);

            if ($so <= 0) {
                continue;
            }

            $ketQua[$khoa] ??= ['shopee' => 0, 'tiktok' => 0, 'thong_ke' => 0, 'ngoai_file' => 0];
            $ketQua[$khoa]['ngoai_file'] += $so;
        }

        return $ketQua;
    }

    /**
     * Xuất theo đơn của mọi ngày có phiên trong khoảng [tu, den]. Ngày đã qua lưu cache theo lần sửa cuối của ngày đó.
     *
     * @return array<string, array<string, array{shopee: int, tiktok: int, thong_ke: int, ngoai_file: int}>>
     */
    private static function xuatTheoDonKhoang(string $tu, string $den): array
    {
        $homNay = self::homNay();
        $ketQua = [];

        $cacNgay = OpsPrintDayState::query()
            ->where('business_date', '>=', $tu)
            ->where('business_date', '<=', $den)
            ->get(['business_date', 'updated_at']);

        foreach ($cacNgay as $state) {
            $ngay = (string) $state->business_date;

            $ketQua[$ngay] = $ngay === $homNay
                ? self::tinhXuatTheoDon($ngay)
                : Cache::remember(
                    'sf:nxt:xuat:'.$ngay.':'.($state->updated_at?->getTimestamp() ?? 0),
                    now()->addDays(7),
                    fn (): array => self::tinhXuatTheoDon($ngay),
                );
        }

        return $ketQua;
    }

    /** @return array<string, int> khoá => tổng số đã ghi theo chiều trong một ngày */
    private static function tongPhieuNgay(string $chieu, string $ngay): array
    {
        return OpsStockMovement::query()
            ->where('direction', $chieu)
            ->where('business_date', $ngay)
            ->selectRaw('product_key, SUM(quantity) as tong')
            ->groupBy('product_key')
            ->pluck('tong', 'product_key')
            ->map(fn (mixed $v): int => (int) $v)
            ->all();
    }

    /** Bảng tab Xuất: mỗi sản phẩm có xuất trong ngày. */
    public static function bangXuat(string $ngay): Collection
    {
        $theoDon = self::xuatTheoDon($ngay);
        $khac = self::tongPhieuNgay(self::XUAT, $ngay);
        $sanPham = self::sanPhamCanHien(array_keys($theoDon + $khac));

        return collect($sanPham)
            ->map(function (array $s, string $khoa) use ($theoDon, $khac): array {
                $don = $theoDon[$khoa] ?? ['shopee' => 0, 'tiktok' => 0, 'thong_ke' => 0, 'ngoai_file' => 0];
                $xuatKhac = $khac[$khoa] ?? 0;

                return [
                    'khoa' => $khoa,
                    'ten_sp' => $s['ten'],
                    'barcode' => $s['barcode'],
                    'shopee' => $don['shopee'],
                    'tiktok' => $don['tiktok'],
                    'thong_ke' => $don['thong_ke'],
                    'ngoai_file' => $don['ngoai_file'],
                    'xuat_khac' => $xuatKhac,
                    'tong' => $don['thong_ke'] + $don['ngoai_file'] + $xuatKhac,
                ];
            })
            ->filter(fn (array $r): bool => $r['tong'] > 0);
    }

    // ---------------------------------------------------------------- số ban đầu

    /** @return array<string, array{so: int, tu_ngay: string, nguoi: string, luc: ?string}> */
    public static function soBanDau(): array
    {
        return OpsStockOpening::query()
            ->get()
            ->mapWithKeys(fn (OpsStockOpening $o): array => [
                (string) $o->product_key => [
                    'so' => $o->quantity,
                    'tu_ngay' => (string) $o->as_of_date,
                    'nguoi' => (string) $o->set_by,
                    'luc' => $o->updated_at?->timezone(config('app.timezone'))->format('d/m H:i'),
                ],
            ])
            ->all();
    }

    /**
     * Admin đặt số ban đầu (tồn đầu ngày `tuNgay`, trước mọi nhập / xuất của ngày đó). Ô để trống thì giữ nguyên.
     * Trả về số sản phẩm đã đổi.
     *
     * @param  array<string, mixed>  $so  khoá sản phẩm => số
     */
    public static function datSoBanDau(?string $tuNgay, array $so, ?string $lyDo): int
    {
        if (! VaiTro::laAdmin()) {
            throw new LoiNghiepVu('Chỉ Admin được đặt số ban đầu.');
        }

        if (! self::ngayHopLe($tuNgay)) {
            throw new LoiNghiepVu('Ngày tính số ban đầu không hợp lệ hoặc ở tương lai.');
        }

        $lyDo = trim((string) $lyDo);
        $sanPham = DuLieuMau::sanPham();
        $cu = self::soBanDau();
        $doi = [];

        foreach ($so as $khoa => $giaTri) {
            if (blank($giaTri) || ! isset($sanPham[$khoa])) {
                continue;
            }

            if (filter_var($giaTri, FILTER_VALIDATE_INT) === false || (int) $giaTri < 0 || (int) $giaTri > self::SO_BAN_DAU_TOI_DA) {
                throw new LoiNghiepVu("Số ban đầu {$sanPham[$khoa]['ten']} phải là số nguyên không âm.");
            }

            $moi = (int) $giaTri;

            if (isset($cu[$khoa]) && $cu[$khoa]['so'] === $moi && $cu[$khoa]['tu_ngay'] === $tuNgay) {
                continue;
            }

            $doi[$khoa] = $moi;
        }

        if ($doi === []) {
            return 0;
        }

        if ($lyDo === '' && array_intersect_key($doi, $cu) !== []) {
            throw new LoiNghiepVu('Đang sửa số ban đầu đã có: nhập lý do.');
        }

        DB::transaction(function () use ($doi, $tuNgay): void {
            foreach ($doi as $khoa => $moi) {
                OpsStockOpening::query()->updateOrCreate(
                    ['product_key' => $khoa],
                    ['quantity' => $moi, 'as_of_date' => $tuNgay, 'set_by' => VaiTro::ten()],
                );
            }
        });

        foreach ($doi as $khoa => $moi) {
            LichSuSua::ghi(
                'Số ban đầu',
                $sanPham[$khoa]['ten'],
                'Số ban đầu',
                isset($cu[$khoa]) ? $cu[$khoa]['so'].' (từ '.self::ngayNgan($cu[$khoa]['tu_ngay']).')' : '—',
                $moi.' (từ '.self::ngayNgan((string) $tuNgay).')',
                $lyDo !== '' ? $lyDo : 'Đặt số ban đầu',
            );
        }

        return count($doi);
    }

    // ---------------------------------------------------------------- tồn (Master)

    /**
     * Bảng Master: tồn cuối ngày `denNgay` của mọi sản phẩm = Số ban đầu + Nhập − Xuất (từ ngày của số ban đầu).
     * Sản phẩm chưa có số ban đầu (hoặc số ban đầu tính từ sau `denNgay`) thì tồn là null.
     */
    public static function bangTon(string $denNgay): Collection
    {
        $banDau = self::soBanDau();
        $tu = collect($banDau)->pluck('tu_ngay')->push($denNgay)->min();

        $xuatDon = self::xuatTheoDonKhoang($tu, $denNgay);
        $phieu = OpsStockMovement::query()
            ->where('business_date', '>=', $tu)
            ->where('business_date', '<=', $denNgay)
            ->get(['business_date', 'direction', 'product_key', 'quantity']);

        return collect(self::sanPhamCanHien(array_keys($banDau)))
            ->map(function (array $s, string $khoa) use ($banDau, $denNgay, $xuatDon, $phieu): array {
                $mo = $banDau[$khoa] ?? null;
                $coSo = $mo !== null && $mo['tu_ngay'] <= $denNgay;
                $tuNgay = $coSo ? $mo['tu_ngay'] : $denNgay;

                $cuaSp = $phieu->where('product_key', $khoa);
                $nhap = fn (string $tu): int => (int) $cuaSp->where('direction', self::NHAP)->where('business_date', '>=', $tu)->sum('quantity');
                $xuatTay = fn (string $tu): int => (int) $cuaSp->where('direction', self::XUAT)->where('business_date', '>=', $tu)->sum('quantity');
                $xuatTheoDon = fn (string $tu): int => (int) collect($xuatDon)
                    ->filter(fn (array $ngay, string $d): bool => $d >= $tu)
                    ->sum(fn (array $ngay): int => ($ngay[$khoa]['thong_ke'] ?? 0) + ($ngay[$khoa]['ngoai_file'] ?? 0));

                $nhapLuyKe = $nhap($tuNgay);
                $xuatLuyKe = $xuatTay($tuNgay) + $xuatTheoDon($tuNgay);

                return [
                    'khoa' => $khoa,
                    'ten_sp' => $s['ten'],
                    'barcode' => $s['barcode'],
                    'ma_salework' => $s['ma_salework'],
                    'co_ban_dau' => $coSo,
                    'ban_dau' => $coSo ? $mo['so'] : null,
                    'tu_ngay' => $mo['tu_ngay'] ?? null,
                    'nhap' => $coSo ? $nhapLuyKe : null,
                    'xuat' => $coSo ? $xuatLuyKe : null,
                    'ton' => $coSo ? $mo['so'] + $nhapLuyKe - $xuatLuyKe : null,
                    'nhap_ngay' => $nhap($denNgay),
                    'xuat_ngay' => $xuatTay($denNgay) + $xuatTheoDon($denNgay),
                ];
            });
    }

    /**
     * Sản phẩm đang bán, cộng các sản phẩm đã ngưng nhưng còn số liệu, theo thứ tự danh mục.
     *
     * @param  list<string>  $themKhoa
     * @return array<string, array{ten: string, barcode: ?string, ma_salework: ?string}>
     */
    private static function sanPhamCanHien(array $themKhoa): array
    {
        $ds = collect(DuLieuMau::sanPham())
            ->map(fn (array $s): array => ['ten' => $s['ten'], 'barcode' => $s['barcode'], 'ma_salework' => $s['ma_salework']])
            ->all();

        $thieu = array_values(array_diff($themKhoa, array_keys($ds)));

        if ($thieu !== []) {
            $daNgung = ProductRecord::query()->whereIn('key', $thieu)->get()->keyBy('key');

            foreach ($thieu as $khoa) {
                $r = $daNgung->get($khoa);
                $ds[$khoa] = [
                    'ten' => $r !== null ? $r->name.' (đã ngưng)' : $khoa,
                    'barcode' => $r?->barcode,
                    'ma_salework' => $r?->salework_code,
                ];
            }
        }

        return $ds;
    }
}
