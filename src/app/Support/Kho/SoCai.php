<?php

namespace App\Support\Kho;

use App\Support\Kho\Mau\LichSuMau;
use App\Support\Kho\Mau\SoCaiMau;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Sổ kho: chỉ thêm dòng, không sửa, không xoá. Muốn sửa thì ghi dòng mới có 'dong_goc'.
 *
 * Mốc: tồn cuối ngày 25/11 bằng tồn sổ của phiếu kiểm 25/11. Dòng ngày 25/11 trở về trước là lịch sử mẫu
 * (đã nằm trong mốc, tồn đầu tháng được tính ngược). Chuyển khu không đổi tổng tồn nên không tính vào tồn.
 * Không tính tồn sổ theo từng khu.
 */
class SoCai
{
    public const XUAT_DON = 'Xuất đơn';

    public const NHAP_HANG = 'Nhập hàng';

    public const HANG_HOAN = 'Hàng hoàn';

    public const CHUYEN_KHU = 'Chuyển khu';

    public const QUA = 'Quà bổ sung';

    public const BU_HANG = 'Bù hàng';

    public const MAU = 'Mẫu / KOC / live';

    public const GUI_SHOPEE = 'Gửi kho Shopee';

    public const HONG = 'Hỏng / bể';

    public const DIEU_CHINH = 'Điều chỉnh';

    public const LOAI = [
        self::XUAT_DON, self::NHAP_HANG, self::HANG_HOAN, self::CHUYEN_KHU, self::QUA,
        self::BU_HANG, self::MAU, self::GUI_SHOPEE, self::HONG, self::DIEU_CHINH,
    ];

    /** "Xuất đơn" ghi tay không được (chỉ sinh từ phiên in), "Điều chỉnh" phải đi qua đề xuất. */
    public const LOAI_GHI_TAY = [
        self::NHAP_HANG, self::HANG_HOAN, self::CHUYEN_KHU, self::QUA, self::BU_HANG, self::MAU, self::GUI_SHOPEE, self::HONG,
    ];

    public const LOAI_VAO = [self::NHAP_HANG, self::HANG_HOAN];

    public const LOAI_RA = [self::QUA, self::BU_HANG, self::MAU, self::GUI_SHOPEE, self::HONG];

    public const LOAI_BAT_BUOC_LY_DO = [self::QUA, self::BU_HANG, self::MAU, self::HONG];

    /** Màu nhãn theo loại, cho cột "Loại". */
    public const MAU_LOAI = [
        self::XUAT_DON => 'gray', self::NHAP_HANG => 'success', self::HANG_HOAN => 'info',
        self::CHUYEN_KHU => 'primary', self::QUA => 'warning', self::BU_HANG => 'warning', self::MAU => 'warning',
        self::GUI_SHOPEE => 'gray', self::HONG => 'danger', self::DIEU_CHINH => 'warning',
    ];

    /** Ngày đầu tiên được ghi tay: sau mốc tồn. */
    public const NGAY_GHI_SOM_NHAT = '2026-11-26';

    // ---------------------------------------------------------------- đọc

    /** @return array<string, array<string, mixed>> mọi dòng theo thứ tự ghi, chưa làm giàu */
    public static function tho(): array
    {
        return SoCaiMau::tatCa() + KhoTam::lay('so_cai', []);
    }

    /** Mọi dòng, không lọc quyền xem. Dùng cho tính toán; màn hình dùng loc() hoặc dongManHinh(). */
    public static function tatCa(): Collection
    {
        return collect(self::tho())->map(fn (array $d): array => self::lamGiau($d));
    }

    public static function tim(string $id): ?array
    {
        $d = self::tho()[$id] ?? null;

        return $d === null ? null : self::lamGiau($d);
    }

    private static function lamGiau(array $d): array
    {
        return $d + [
            'luc' => self::luc($d),
            'ten_sp' => DanhMuc::ten($d['sp']),
            'ten_nguoi' => NguoiDung::ten($d['nguoi']),
        ];
    }

    /** Thời điểm nghiệp vụ: ngày của dòng, giờ lúc ghi. */
    private static function luc(array $d): string
    {
        return $d['ngay'].' '.substr($d['gio_ghi'], 11, 5);
    }

    /**
     * Đếm mù: Nhân viên không thấy dòng "Điều chỉnh", trừ dòng do chính họ đề xuất
     * hoặc dòng thuộc một đợt kiểm đã chốt.
     */
    public static function nhinThay(array $dong, ?string $nguoi = null): bool
    {
        $nguoi ??= NguoiDung::hienTaiId();

        if ($dong['loai'] !== self::DIEU_CHINH || NguoiDung::laAdmin($nguoi)) {
            return true;
        }

        if (($dong['ref']['loai'] ?? null) !== 'de_xuat') {
            return false;
        }

        $deXuat = KhoTam::lay('de_xuat')[$dong['ref']['id']] ?? null;

        if ($deXuat === null) {
            return false;
        }

        return $deXuat['nguoi'] === $nguoi
            || ($deXuat['dot'] !== null && (KhoTam::lay('dot_kiem')[$deXuat['dot']]['trang_thai'] ?? null) === DotKiem::DA_CHOT);
    }

    /**
     * Dòng sổ mà người dùng được thấy, mới nhất trước.
     *
     * @param  array{ngay?: ?string, tu?: ?string, den?: ?string, loai?: string|list<string>|null, sp?: ?string, khu?: ?string,
     *     nguoi?: ?string, ref_loai?: ?string, ref_id?: string|int|null, tim?: ?string, cho_nguoi?: ?string}  $loc
     */
    public static function loc(array $loc = []): Collection
    {
        $choNguoi = $loc['cho_nguoi'] ?? NguoiDung::hienTaiId();
        $dong = array_filter(
            self::tho(),
            fn (array $d): bool => self::khop($d, $loc) && self::nhinThay($d, $choNguoi),
        );

        return self::sapMoiNhat(collect($dong)->map(fn (array $d): array => self::lamGiau($d)));
    }

    private static function sapMoiNhat(Collection $dong): Collection
    {
        // Đảo trước để các dòng cùng giờ vẫn theo thứ tự ghi, dòng ghi sau nằm trên.
        return $dong->reverse()->sortByDesc('luc');
    }

    private static function khop(array $d, array $loc): bool
    {
        $loai = array_filter((array) ($loc['loai'] ?? []));
        $tim = Str::lower(trim((string) ($loc['tim'] ?? '')));

        return (blank($loc['ngay'] ?? null) || $d['ngay'] === $loc['ngay'])
            && (blank($loc['tu'] ?? null) || $d['ngay'] >= $loc['tu'])
            && (blank($loc['den'] ?? null) || $d['ngay'] <= $loc['den'])
            && ($loai === [] || in_array($d['loai'], $loai, true))
            && (blank($loc['sp'] ?? null) || $d['sp'] === $loc['sp'])
            && (blank($loc['khu'] ?? null) || $d['tu_khu'] === $loc['khu'] || $d['den_khu'] === $loc['khu'])
            && (blank($loc['nguoi'] ?? null) || $d['nguoi'] === $loc['nguoi'])
            && (blank($loc['ref_loai'] ?? null) || ($d['ref']['loai'] ?? null) === $loc['ref_loai'])
            && (blank($loc['ref_id'] ?? null) || (string) ($d['ref']['id'] ?? '') === (string) $loc['ref_id'])
            && ($tim === '' || str_contains(Str::lower(DanhMuc::ten($d['sp']).' '.$d['loai'].' '.$d['ly_do']), $tim));
    }

    public static function trang(array $loc = [], int $trang = 1, int $moiTrang = 25): LengthAwarePaginator
    {
        $dong = self::loc($loc);

        return new LengthAwarePaginator($dong->forPage($trang, $moiTrang), $dong->count(), $moiTrang, $trang);
    }

    /**
     * Dòng cho màn Sổ kho: dòng sổ người dùng được thấy, cộng các đề xuất chưa vào sổ mà họ được thấy.
     * Lọc giống loc(). Khi lọc theo 'loai', đề xuất chỉ hiện nếu có loại "Điều chỉnh".
     */
    public static function dongManHinh(array $loc = []): Collection
    {
        $choNguoi = $loc['cho_nguoi'] ?? NguoiDung::hienTaiId();
        $thieu = collect(self::chuyenThieuDau())->pluck('dong_id')->all();

        $dong = self::loc($loc)->map(fn (array $d): array => $d + [
            'loai_dong' => 'so',
            'gio' => substr($d['luc'], 11, 5),
            'trang_thai' => null,
            'ten_trang_thai' => null,
            'ma_de_xuat' => ($d['ref']['loai'] ?? null) === 'de_xuat' ? DeXuat::ma((int) $d['ref']['id']) : null,
            'thieu_dau' => in_array($d['id'], $thieu, true),
        ])->values();

        $deXuat = DeXuat::nhinThayDuoc($choNguoi)
            ->where('trang_thai', '!=', DeXuat::DA_DUYET)
            ->map(fn (array $x): array => [
                'id' => 'dx-'.$x['id'],
                'ngay' => substr($x['tao_luc'], 0, 10),
                'gio_ghi' => $x['tao_luc'],
                'luc' => $x['tao_luc'],
                'gio' => substr($x['tao_luc'], 11, 5),
                'loai' => self::DIEU_CHINH,
                'sp' => $x['sp'],
                'ten_sp' => $x['ten_sp'],
                'so_luong' => $x['so_luong'],
                'tu_khu' => $x['so_luong'] < 0 ? $x['khu'] : null,
                'den_khu' => $x['so_luong'] > 0 ? $x['khu'] : null,
                'ly_do' => $x['ly_do'],
                'nguoi' => $x['nguoi'],
                'ten_nguoi' => $x['ten_nguoi'],
                'ref' => ['loai' => 'de_xuat', 'id' => $x['id']],
                'nhom_chuyen' => null,
                'dong_goc' => $x['dong_goc'],
                'dao' => false,
                'ghi_sau_chot' => false,
                'ly_do_sau_chot' => null,
                'loai_dong' => 'de_xuat',
                'trang_thai' => $x['trang_thai'],
                'ten_trang_thai' => $x['ten_trang_thai'],
                'ma_de_xuat' => $x['ma'],
                'thieu_dau' => false,
            ])
            ->filter(fn (array $d): bool => self::khop($d, $loc))
            ->values();

        return $dong->concat($deXuat)->sortByDesc('luc')->values()->keyBy('id');
    }

    public static function trangManHinh(array $loc = [], int $trang = 1, int $moiTrang = 25): LengthAwarePaginator
    {
        $dong = self::dongManHinh($loc);

        return new LengthAwarePaginator($dong->forPage($trang, $moiTrang), $dong->count(), $moiTrang, $trang);
    }

    /** @return array<string, string> dòng có thể chọn làm "dòng ghi sai" */
    public static function chonDongGoc(int $gioiHan = 60): array
    {
        return self::loc()
            ->where('loai', '!=', self::DIEU_CHINH)
            ->take($gioiHan)
            ->map(fn (array $d): string => DongHo::gon($d['luc'])." · {$d['loai']} · {$d['ten_sp']} ".self::dauSo($d['so_luong']))
            ->all();
    }

    public static function dauSo(int $so): string
    {
        return ($so > 0 ? '+' : ($so < 0 ? '−' : '')).number_format(abs($so), 0, ',', '.');
    }

    // ---------------------------------------------------------------- tồn

    /** @return array<string, int> tồn của mọi sản phẩm tại một thời điểm ('Y-m-d H:i'), null là hiện tại */
    public static function tonTatCa(?string $toiLuc = null): array
    {
        $moc = LichSuMau::moc();
        $ton = [];

        foreach (array_keys(KhoTam::lay('san_pham')) as $sp) {
            $ton[$sp] = $moc[$sp] ?? 0;
        }

        $truocMoc = $toiLuc !== null && $toiLuc < DongHo::MOC;

        foreach (self::tho() as $d) {
            if ($d['loai'] === self::CHUYEN_KHU) {
                continue;
            }

            $trongMoc = $d['ngay'] <= DongHo::NGAY_MOC;

            if ($truocMoc) {
                // Đi lùi từ mốc: bỏ các dòng lịch sử xảy ra sau thời điểm cần xem.
                if ($trongMoc && self::luc($d) > $toiLuc) {
                    $ton[$d['sp']] -= $d['so_luong'];
                }
            } elseif (! $trongMoc && ($toiLuc === null || self::luc($d) <= $toiLuc)) {
                $ton[$d['sp']] += $d['so_luong'];
            }
        }

        return $ton;
    }

    public static function ton(string $sp, ?string $toiLuc = null): int
    {
        return self::tonTatCa($toiLuc)[$sp] ?? 0;
    }

    /** Màn "Tồn kho" (chỉ người có quyền xem tồn). */
    public static function bangTon(): Collection
    {
        Quyen::yeuCau('xem_ton');

        $moc = LichSuMau::moc();
        $hienTai = self::tonTatCa();
        $sauMoc = collect(self::tho())
            ->filter(fn (array $d): bool => $d['ngay'] > DongHo::NGAY_MOC && $d['loai'] !== self::CHUYEN_KHU)
            ->groupBy('sp');
        $choDuyet = DeXuat::choDuyet()->groupBy('sp');

        return DanhMuc::sanPham()
            ->map(function (array $s, string $sp) use ($moc, $hienTai, $sauMoc, $choDuyet): array {
                $dong = $sauMoc->get($sp, collect());
                $khac = $dong->where('loai', '!=', self::DIEU_CHINH)->groupBy('loai')
                    ->map(fn (Collection $d): int => $d->sum('so_luong'));

                return [
                    'sp' => $sp,
                    'ten_sp' => $s['ten'],
                    'dang_dung' => $s['dang_dung'],
                    'tru_ton' => $s['tru_ton'],
                    'moc' => $moc[$sp] ?? 0,
                    // Cộng ròng theo loại nên dòng đảo (huỷ xác nhận) tự triệt tiêu.
                    'nhap' => $khac->only(self::LOAI_VAO)->sum(),
                    'xuat' => -$khac->except(self::LOAI_VAO)->sum(),
                    'dieu_chinh' => $dong->where('loai', self::DIEU_CHINH)->sum('so_luong'),
                    'hien_tai' => $hienTai[$sp],
                    'am' => $hienTai[$sp] < 0,
                    'cho_duyet' => $choDuyet->get($sp, collect())->sum('so_luong'),
                    'so_cho_duyet' => $choDuyet->get($sp, collect())->count(),
                ];
            })
            ->filter(fn (array $r): bool => $r['dang_dung'] || $r['hien_tai'] !== 0);
    }

    /**
     * Nhập, xuất, tồn của một kỳ (không tính chuyển khu).
     *
     * @return array<string, array{dau: int, theo_loai: array<string, int>, cuoi: int}>
     */
    public static function baoCaoKy(string $tu, string $den): array
    {
        $ngayTruoc = date('Y-m-d', strtotime("{$tu} -1 day"));
        $dau = self::tonTatCa("{$ngayTruoc} 23:59");
        $ky = [];

        foreach (array_keys($dau) as $sp) {
            $ky[$sp] = ['dau' => $dau[$sp], 'theo_loai' => [], 'cuoi' => $dau[$sp]];
        }

        foreach (self::tho() as $d) {
            if ($d['loai'] === self::CHUYEN_KHU || $d['ngay'] < $tu || $d['ngay'] > $den) {
                continue;
            }

            $ky[$d['sp']]['theo_loai'][$d['loai']] = ($ky[$d['sp']]['theo_loai'][$d['loai']] ?? 0) + $d['so_luong'];
            $ky[$d['sp']]['cuoi'] += $d['so_luong'];
        }

        return $ky;
    }

    /** Cảnh báo (không chặn) khi tồn sẽ âm. Chỉ trả cho người được xem tồn, để không lộ số khi đếm mù. */
    public static function canhBaoAm(string $sp, int $thayDoi): ?string
    {
        if ($thayDoi >= 0 || ! Quyen::co('xem_ton')) {
            return null;
        }

        $sau = self::ton($sp) + $thayDoi;

        return $sau < 0 ? 'Tồn '.DanhMuc::ten($sp).' sẽ âm: '.self::dauSo($sau) : null;
    }

    // ---------------------------------------------------------------- ngày đã chốt

    /** Người đang dùng có phải nhập "lý do ghi sau chốt" cho ngày này không. */
    public static function canLyDoSauChot(string $ngay): bool
    {
        return DoiChieuNgay::daKhoa($ngay) && Quyen::co('ghi_sau_chot');
    }

    /** Lý do người đang dùng không ghi được vào ngày này, null nếu ghi được (Admin vẫn cần lý do nếu đã chốt). */
    public static function lyDoKhongGhi(string $ngay): ?string
    {
        return DoiChieuNgay::daKhoa($ngay) && ! Quyen::co('ghi_sau_chot') ? DoiChieuNgay::thongBaoKhoa($ngay) : null;
    }

    /** Ngày đã chốt: Nhân viên bị từ chối, Admin phải có lý do và dòng bị gắn cờ "ghi sau chốt". */
    public static function kiemTraKhoa(string $ngay, ?string $lyDoSauChot): void
    {
        if (! DoiChieuNgay::daKhoa($ngay)) {
            return;
        }

        if (($loi = self::lyDoKhongGhi($ngay)) !== null) {
            throw new LoiNghiepVu($loi);
        }

        if (blank($lyDoSauChot)) {
            throw new LoiNghiepVu('Ngày '.DongHo::ngayNgan($ngay).' đã chốt. Nhập lý do ghi sau chốt.');
        }
    }

    // ---------------------------------------------------------------- ghi

    /**
     * Thêm một dòng vào sổ (dùng nội bộ giữa các lớp kho; màn hình gọi ghi()). Áp quy tắc ngày đã chốt.
     * Không kiểm quyền và không ghi lịch sử: phần đó thuộc thao tác gọi nó.
     */
    public static function themDong(array $dong, ?string $lyDoSauChot = null, ?string $luc = null): string
    {
        $luc ??= DongHo::bayGio();
        $ngay = $dong['ngay'] ?? DongHo::HOM_NAY;

        self::kiemTraKhoa($ngay, $lyDoSauChot);

        $sauChot = DoiChieuNgay::daKhoa($ngay);
        $id = sprintf('SK%04d', count(SoCaiMau::tatCa()) + KhoTam::soMoi('so_cai'));
        $them = KhoTam::lay('so_cai', []);
        $them[$id] = [
            'id' => $id,
            'ngay' => $ngay,
            'gio_ghi' => $luc,
            'loai' => $dong['loai'],
            'sp' => $dong['sp'],
            'so_luong' => (int) $dong['so_luong'],
            'tu_khu' => $dong['tu_khu'] ?? null,
            'den_khu' => $dong['den_khu'] ?? null,
            'ly_do' => (string) ($dong['ly_do'] ?? ''),
            'nguoi' => $dong['nguoi'] ?? NguoiDung::hienTaiId(),
            'ref' => $dong['ref'] ?? null,
            'nhom_chuyen' => $dong['nhom_chuyen'] ?? null,
            'dong_goc' => $dong['dong_goc'] ?? null,
            'dao' => (bool) ($dong['dao'] ?? false),
            'ghi_sau_chot' => $sauChot,
            'ly_do_sau_chot' => $sauChot ? trim((string) $lyDoSauChot) : null,
        ];
        KhoTam::dat('so_cai', $them);
        DongHo::ghiNhan($luc);

        return $id;
    }

    /**
     * Ghi tay một bút toán. 'so_luong' luôn là số dương, dấu do loại quyết định.
     *
     * @param  array{loai?: ?string, sp?: ?string, so_luong?: mixed, tu_khu?: ?string, den_khu?: ?string, ly_do?: ?string, ngay?: ?string}  $data
     * @return array{dong: list<string>, canh_bao: ?string}
     */
    public static function ghi(array $data, ?string $lyDoSauChot = null): array
    {
        Quyen::yeuCau('ghi_so');

        $loai = (string) ($data['loai'] ?? '');

        if (! in_array($loai, self::LOAI_GHI_TAY, true)) {
            throw new LoiNghiepVu('Loại này không ghi tay được.');
        }

        if ($loai === self::CHUYEN_KHU) {
            return ['dong' => self::chuyenKhu(
                (string) ($data['sp'] ?? ''), $data['so_luong'] ?? 0, $data['tu_khu'] ?? null, $data['den_khu'] ?? null,
                $data['ly_do'] ?? null, $data['ngay'] ?? null, $lyDoSauChot,
            ), 'canh_bao' => null];
        }

        [$sp, $so, $ngay] = self::kiemDongTay($data['sp'] ?? null, $data['so_luong'] ?? null, $data['ngay'] ?? null);
        $lyDo = trim((string) ($data['ly_do'] ?? ''));
        $vao = in_array($loai, self::LOAI_VAO, true);
        $khu = $vao ? ($data['den_khu'] ?? null) : ($data['tu_khu'] ?? null);

        self::kiemKhu($khu, $vao ? 'Chọn khu đến.' : 'Chọn khu đi.');

        if ($lyDo === '' && in_array($loai, self::LOAI_BAT_BUOC_LY_DO, true)) {
            throw new LoiNghiepVu("Loại \"{$loai}\" phải có lý do.");
        }

        $thayDoi = $vao ? $so : -$so;
        $canhBao = self::canhBaoAm($sp, $thayDoi);
        $id = self::themDong([
            'ngay' => $ngay, 'loai' => $loai, 'sp' => $sp, 'so_luong' => $thayDoi,
            'tu_khu' => $vao ? null : $khu, 'den_khu' => $vao ? $khu : null, 'ly_do' => $lyDo,
        ], $lyDoSauChot);

        NhatKy::ghi('Sổ kho', DanhMuc::ten($sp), 'Thêm dòng', null, "{$loai} ".self::dauSo($thayDoi), self::lyDoNhatKy($lyDo, $ngay, $lyDoSauChot));

        return ['dong' => [$id], 'canh_bao' => $canhBao];
    }

    /** Chuyển khu: hai dòng cùng nhóm, tổng bằng 0. @return list<string> */
    public static function chuyenKhu(
        string $sp,
        mixed $soLuong,
        ?string $tuKhu,
        ?string $denKhu,
        ?string $lyDo = null,
        ?string $ngay = null,
        ?string $lyDoSauChot = null,
    ): array {
        Quyen::yeuCau('ghi_so');

        [$sp, $so, $ngay] = self::kiemDongTay($sp, $soLuong, $ngay);
        self::kiemKhu($tuKhu, 'Chọn khu đi.');
        self::kiemKhu($denKhu, 'Chọn khu đến.');

        if ($tuKhu === $denKhu) {
            throw new LoiNghiepVu('Khu đến phải khác khu đi.');
        }

        self::kiemTraKhoa($ngay, $lyDoSauChot);

        $luc = DongHo::bayGio();
        $nhom = 'CK-'.(count(self::tho()) + 1);
        $chung = [
            'ngay' => $ngay, 'loai' => self::CHUYEN_KHU, 'sp' => $sp, 'tu_khu' => $tuKhu, 'den_khu' => $denKhu,
            'ly_do' => trim((string) $lyDo), 'nhom_chuyen' => $nhom,
        ];
        $ids = [
            self::themDong($chung + ['so_luong' => -$so], $lyDoSauChot, $luc),
            self::themDong($chung + ['so_luong' => $so], $lyDoSauChot, $luc),
        ];

        NhatKy::ghi('Sổ kho', DanhMuc::ten($sp), 'Chuyển khu', "Khu {$tuKhu}", "Khu {$denKhu} · {$so}", self::lyDoNhatKy(trim((string) $lyDo), $ngay, $lyDoSauChot), $luc);

        return $ids;
    }

    /** @return list<array<string, mixed>> các lượt chuyển khu mới ghi một đầu */
    public static function chuyenThieuDau(): array
    {
        return collect(self::tho())
            ->where('loai', self::CHUYEN_KHU)
            ->groupBy('nhom_chuyen')
            ->filter(fn (Collection $nhom): bool => $nhom->sum('so_luong') !== 0)
            ->map(function (Collection $nhom, string $maNhom): array {
                $d = $nhom->first();
                $thieuVao = $nhom->sum('so_luong') < 0;

                return [
                    'nhom' => $maNhom,
                    'dong_id' => $d['id'],
                    'sp' => $d['sp'],
                    'ten_sp' => DanhMuc::ten($d['sp']),
                    'so_luong' => abs($nhom->sum('so_luong')),
                    'tu_khu' => $d['tu_khu'],
                    'den_khu' => $d['den_khu'],
                    'thieu' => $thieuVao ? 'vao' : 'ra',
                    'mo_ta' => DanhMuc::ten($d['sp']).': '.($thieuVao
                        ? "đã ra khỏi khu {$d['tu_khu']}, chưa vào khu {$d['den_khu']}"
                        : "đã vào khu {$d['den_khu']}, chưa ra khỏi khu {$d['tu_khu']}"),
                    'ngay' => $d['ngay'],
                    'luc' => self::luc($d),
                    'nguoi' => $d['nguoi'],
                    'ten_nguoi' => NguoiDung::ten($d['nguoi']),
                    'ly_do' => $d['ly_do'],
                ];
            })
            ->values()
            ->all();
    }

    /** Ghi nốt đầu còn thiếu của một lượt chuyển khu. Dòng mới ghi ngày hôm nay và dẫn về dòng gốc. */
    public static function ghiDauConLai(string $nhom, ?string $lyDoSauChot = null): string
    {
        Quyen::yeuCau('ghi_so');

        $thieu = collect(self::chuyenThieuDau())->firstWhere('nhom', $nhom)
            ?? throw new LoiNghiepVu('Lượt chuyển này đã đủ hai đầu.');
        $luc = DongHo::bayGio();
        $id = self::themDong([
            'loai' => self::CHUYEN_KHU,
            'sp' => $thieu['sp'],
            'so_luong' => $thieu['thieu'] === 'vao' ? $thieu['so_luong'] : -$thieu['so_luong'],
            'tu_khu' => $thieu['tu_khu'],
            'den_khu' => $thieu['den_khu'],
            'ly_do' => 'Ghi đầu còn lại của lượt chuyển '.DongHo::gon($thieu['luc']),
            'nhom_chuyen' => $nhom,
            'dong_goc' => $thieu['dong_id'],
        ], $lyDoSauChot, $luc);

        NhatKy::ghi('Sổ kho', $thieu['ten_sp'], 'Chuyển khu', 'Thiếu một đầu', 'Đủ hai đầu', self::lyDoNhatKy('Ghi đầu còn lại', DongHo::HOM_NAY, $lyDoSauChot), $luc);

        return $id;
    }

    /** @return array{0: string, 1: int, 2: string} */
    private static function kiemDongTay(mixed $sp, mixed $soLuong, ?string $ngay): array
    {
        $sanPham = DanhMuc::tim((string) $sp);

        if ($sanPham === null || ! $sanPham['dang_dung']) {
            throw new LoiNghiepVu('Chọn sản phẩm đang dùng.');
        }

        if (filter_var($soLuong, FILTER_VALIDATE_INT) === false || (int) $soLuong < 1 || (int) $soLuong > 100000) {
            throw new LoiNghiepVu('Số lượng là số nguyên từ 1 đến 100.000.');
        }

        $ngay = blank($ngay) ? DongHo::HOM_NAY : substr($ngay, 0, 10);

        if (preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $ngay) !== 1 || $ngay > DongHo::HOM_NAY) {
            throw new LoiNghiepVu('Ngày không hợp lệ hoặc ở tương lai.');
        }

        if ($ngay < self::NGAY_GHI_SOM_NHAT) {
            throw new LoiNghiepVu('Ngày 25/11 trở về trước đã nằm trong tồn mốc. Hãy dùng đề xuất điều chỉnh.');
        }

        return [$sanPham['khoa'], (int) $soLuong, $ngay];
    }

    private static function kiemKhu(?string $khu, string $loi): void
    {
        if (! isset(DanhMuc::khu()[$khu ?? ''])) {
            throw new LoiNghiepVu($loi);
        }
    }

    private static function lyDoNhatKy(string $lyDo, string $ngay, ?string $lyDoSauChot): string
    {
        return DoiChieuNgay::daKhoa($ngay) ? trim("Ghi sau chốt: {$lyDoSauChot}. {$lyDo}") : $lyDo;
    }
}
