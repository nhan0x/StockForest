<?php

namespace App\Support\Kho;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Hàng bom, huỷ, hoàn: quét bàn giao, kiện về, kiểm hàng, hồ sơ trả hàng. Không có trường thông tin khách.
 * Chỉ hàng đạt mới cộng lại tồn (dòng sổ "Hàng hoàn"). Bể, đã dùng, tráo, thiếu chỉ ghi nhận.
 *
 * Các thao tác ở đây xảy ra "hôm nay" nên không bị khoá của ngày cũ chặn; riêng dòng sổ theo quy tắc ngày chốt của sổ.
 */
class HoanHang
{
    public const LOAI_KIEN = [
        'bom' => 'Bom hàng',
        'huy' => 'Đơn huỷ',
        'khach_tra' => 'Khách trả',
        'chua_ro' => 'Chưa phân loại',
    ];

    /** khóa => [nhãn, màu] */
    public const TRANG_THAI_KIEN = [
        'cho_ve' => ['Chờ về', 'gray'],
        'cho_kiem' => ['Chờ kiểm', 'warning'],
        'da_kiem' => ['Đã kiểm', 'success'],
        'bo' => ['Đã huỷ dòng', 'gray'],
    ];

    public const KET_QUA_KIEN = [
        'nhap_du' => ['Đã nhập lại', 'success'],
        'mot_phan' => ['Nhập lại một phần', 'warning'],
        'khong_nhap' => ['Không nhập lại', 'danger'],
    ];

    public const COT_KIEM = ['dat' => 'Đạt', 'be' => 'Bể', 'da_dung' => 'Đã dùng', 'trao' => 'Tráo', 'thieu' => 'Thiếu'];

    public const TINH_TRANG = [
        'nguyen_ven' => 'Nguyên vẹn',
        'be' => 'Bể',
        'da_dung' => 'Đã dùng một phần',
        'trao' => 'Tráo hàng',
        'thieu' => 'Thiếu sản phẩm',
    ];

    /** khóa => [nhãn, màu] */
    public const TRANG_THAI_HO_SO = [
        'cho_video' => ['Chờ quay video', 'warning'],
        'dang_khieu_nai' => ['Đang khiếu nại', 'info'],
        'thanh_cong' => ['Thành công', 'success'],
        'khong_thanh_cong' => ['Không thành công', 'danger'],
        'xong' => ['Xong', 'gray'],
    ];

    public const HO_SO_DANG_MO = ['cho_video', 'dang_khieu_nai'];

    /** Bước chuyển được phép của hồ sơ. */
    private const BUOC_TIEP = [
        'cho_video' => ['dang_khieu_nai', 'xong'],
        'dang_khieu_nai' => ['thanh_cong', 'khong_thanh_cong', 'cho_video'],
        'thanh_cong' => ['dang_khieu_nai'],
        'khong_thanh_cong' => ['dang_khieu_nai'],
        'xong' => ['cho_video'],
    ];

    public const SAN = ['TikTok', 'Shopee', 'Chưa rõ'];

    public const SHOP = ['Shop Yoneya', 'Shop Forest Hair', 'Shop mẫu 3', 'Khác'];

    /** Hạn mặc định của hồ sơ mở tự động (giả định). */
    public const HAN_MAC_DINH_NGAY = 3;

    public const SAP_HET_HAN_GIO = 48;

    // ---------------------------------------------------------------- đọc kiện

    /**
     * Danh sách kiện, mới nhất trước.
     *
     * @param  array{trang_thai?: ?string, loai?: ?string, don_vi?: ?string, ngay?: ?string, tim?: ?string, ca_bo?: bool}  $loc
     *                                                                                                                           'ngay' lọc theo ngày nhận (kiện chờ về: ngày tạo)
     */
    public static function kien(array $loc = []): Collection
    {
        $tim = Str::upper(trim((string) ($loc['tim'] ?? '')));
        $hoSo = collect(KhoTam::lay('ho_so'))->groupBy('kien')->map(fn (Collection $c): array => $c->pluck('id')->all());

        return collect(KhoTam::lay('kien'))
            ->filter(fn (array $k): bool => (blank($loc['trang_thai'] ?? null)
                    ? ($loc['ca_bo'] ?? false) || $k['trang_thai'] !== 'bo'
                    : $k['trang_thai'] === $loc['trang_thai'])
                && (blank($loc['loai'] ?? null) || $k['loai'] === $loc['loai'])
                && (blank($loc['don_vi'] ?? null) || $k['don_vi'] === $loc['don_vi'])
                && (blank($loc['ngay'] ?? null) || str_starts_with($k['nhan_luc'] ?? $k['tao_luc'], $loc['ngay']))
                && ($tim === '' || str_contains($k['ma'], $tim)))
            ->sortByDesc(fn (array $k): string => ($k['nhan_luc'] ?? $k['tao_luc']).$k['id'])
            ->map(fn (array $k): array => self::lamGiauKien($k, $hoSo->get($k['id'], [])));
    }

    public static function timKien(string $id): ?array
    {
        return self::kien(['ca_bo' => true])[$id] ?? null;
    }

    private static function lamGiauKien(array $k, array $hoSo): array
    {
        $ketQua = $k['phieu_kiem'] === null ? null : self::ketQuaKien($k['id'], KhoTam::lay('phieu_kiem')[$k['phieu_kiem']]);

        return $k + [
            'ten_don_vi' => DanhMuc::tenDonVi($k['don_vi']),
            'ten_loai' => self::LOAI_KIEN[$k['loai']],
            'ten_trang_thai' => $ketQua === null ? self::TRANG_THAI_KIEN[$k['trang_thai']][0] : self::KET_QUA_KIEN[$ketQua][0],
            'mau' => $ketQua === null ? self::TRANG_THAI_KIEN[$k['trang_thai']][1] : self::KET_QUA_KIEN[$ketQua][1],
            'ket_qua' => $ketQua,
            'ten_nguoi_nhan' => NguoiDung::ten($k['nguoi_nhan']),
            'so_ngay_di_ve' => $k['ngay_gui'] === null || $k['nhan_luc'] === null
                ? null
                : (int) Carbon::parse($k['ngay_gui'])->diffInDays(Carbon::parse(substr($k['nhan_luc'], 0, 10))),
            'ho_so' => $hoSo,
        ];
    }

    private static function ketQuaKien(string $idKien, array $phieu): string
    {
        $dong = collect($phieu['dong']);
        // Phiếu kiểm gộp: hàng có vấn đề luôn chỉ đích danh kiện.
        $coVanDe = count($phieu['kien']) === 1
            ? $dong->sum(fn (array $d): int => self::soVanDe($d)) > 0
            : $dong->where('kien', $idKien)->sum(fn (array $d): int => self::soVanDe($d)) > 0;

        if (! $coVanDe) {
            return 'nhap_du';
        }

        $dat = count($phieu['kien']) === 1 ? $dong->sum('dat') : $dong->where('kien', $idKien)->sum('dat');

        return $dat > 0 ? 'mot_phan' : 'khong_nhap';
    }

    private static function soVanDe(array $d): int
    {
        return $d['be'] + $d['da_dung'] + $d['trao'] + $d['thieu'];
    }

    /** @return array<string, int> số kiện theo trạng thái, kể cả 0 */
    public static function demKien(): array
    {
        $dem = collect(KhoTam::lay('kien'))->countBy('trang_thai')->all();

        return array_merge(array_map(fn (): int => 0, self::TRANG_THAI_KIEN), $dem);
    }

    /** @return array{kien_ve_hom_nay: int, cho_kiem: int, ho_so_can_xu_ly: int, ho_so_sap_han: int, ho_so_qua_han: int, chai_nhap_lai_thang: int} */
    public static function oSoLieu(): array
    {
        $kien = collect(KhoTam::lay('kien'))->where('trang_thai', '!=', 'bo');
        $mo = self::hoSo(['nhom' => 'can_lam_va_khieu_nai']);

        return [
            'kien_ve_hom_nay' => $kien->filter(fn (array $k): bool => str_starts_with((string) $k['nhan_luc'], DongHo::HOM_NAY))->count(),
            'cho_kiem' => $kien->where('trang_thai', 'cho_kiem')->count(),
            'ho_so_can_xu_ly' => $mo->count(),
            'ho_so_sap_han' => $mo->where('sap_het_han', true)->count(),
            'ho_so_qua_han' => $mo->where('qua_han', true)->count(),
            'chai_nhap_lai_thang' => (int) collect(SoCai::tho())
                ->filter(fn (array $d): bool => $d['loai'] === SoCai::HANG_HOAN && str_starts_with($d['ngay'], DongHo::THANG))
                ->sum('so_luong'),
        ];
    }

    public static function phieuKiem(string $id): ?array
    {
        $p = KhoTam::lay('phieu_kiem')[$id] ?? null;

        return $p === null ? null : $p + [
            'ten_nguoi' => NguoiDung::ten($p['nguoi']),
            'dong_chi_tiet' => array_map(fn (array $d): array => $d + ['ten_sp' => DanhMuc::ten($d['sp'])], $p['dong']),
            'tom_tat' => self::tomTatKiem($p['dong']),
        ];
    }

    // ---------------------------------------------------------------- quét bàn giao

    /** @return array{ngay: string, tong_in: int, da_ban_giao: int, con_lai: int, theo_don_vi: array<string, array>} */
    public static function tienDoBanGiao(string $ngay): array
    {
        $theo = [];

        foreach (VanDonKho::tatCaTho() as $d) {
            if ($d['ngay'] !== $ngay || in_array($d['trang_thai'], VanDonKho::BI_LOAI, true)) {
                continue;
            }

            $theo[$d['don_vi']] ??= ['ten' => DanhMuc::tenDonVi($d['don_vi']), 'tong_in' => 0, 'da_ban_giao' => 0, 'con_lai' => 0];
            $theo[$d['don_vi']]['tong_in']++;
            $theo[$d['don_vi']][in_array($d['trang_thai'], VanDonKho::DA_ROI_KHO, true) ? 'da_ban_giao' : 'con_lai']++;
        }

        $theo = array_replace(array_intersect_key(array_flip(array_keys(DanhMuc::DON_VI)), $theo), $theo);

        return [
            'ngay' => $ngay,
            'tong_in' => array_sum(array_column($theo, 'tong_in')),
            'da_ban_giao' => array_sum(array_column($theo, 'da_ban_giao')),
            'con_lai' => array_sum(array_column($theo, 'con_lai')),
            'theo_don_vi' => $theo,
        ];
    }

    public static function chuaBanGiao(string $ngay): Collection
    {
        return VanDonKho::danhSach(['ngay' => $ngay, 'trang_thai' => VanDonKho::DA_IN]);
    }

    /** Các lần quét bàn giao gần nhất, mới nhất trước. */
    public static function nhatKyBanGiao(int $gioiHan = 30): Collection
    {
        $ra = [];

        foreach (VanDonKho::tatCaTho() as $d) {
            // Chỉ lấy hai ngày gần đây để không duyệt cả lịch sử.
            if ($d['ngay'] < '2026-11-26') {
                continue;
            }

            foreach ($d['su_kien'] as $s) {
                if ($s['den'] === VanDonKho::DA_BAN_GIAO) {
                    $ra[] = [
                        'luc' => $s['luc'], 'ma' => $d['ma'], 'don_vi' => $d['don_vi'],
                        'ten_don_vi' => DanhMuc::tenDonVi($d['don_vi']), 'nguoi' => $s['nguoi'], 'ten_nguoi' => NguoiDung::ten($s['nguoi']),
                    ];
                }
            }
        }

        return collect($ra)->sortByDesc(fn (array $r): string => $r['luc'].$r['ma'])->take($gioiHan)->values()->keyBy('ma');
    }

    /** @return array{tong: int, moi: list<string>, trung: list<string>, khong_co: list<string>, khong_giao_duoc: list<string>, lap: list<string>} */
    public static function kiemTraBanGiao(?string $khoi): array
    {
        $ma = VanDonKho::tachKhoi($khoi);
        $kq = ['tong' => count($ma), 'moi' => [], 'trung' => [], 'khong_co' => [], 'khong_giao_duoc' => [], 'lap' => []];
        $daGap = [];

        foreach ($ma as $m) {
            $d = isset($daGap[$m]) ? null : VanDonKho::tho($m);
            $nhom = match (true) {
                isset($daGap[$m]) => 'lap',
                $d === null => 'khong_co',
                in_array($d['trang_thai'], VanDonKho::BI_LOAI, true) => 'khong_giao_duoc',
                $d['trang_thai'] === VanDonKho::DA_IN => 'moi',
                default => 'trung',
            };
            $daGap[$m] = true;
            $kq[$nhom][] = $m;
        }

        return $kq;
    }

    /** Lưu các mã hợp lệ là đã bàn giao cho đơn vị vận chuyển. Trả cùng dạng với kiemTraBanGiao(). */
    public static function quetBanGiao(?string $khoi): array
    {
        Quyen::yeuCau('hang_hoan');

        $kq = self::kiemTraBanGiao($khoi);

        if ($kq['tong'] === 0) {
            throw new LoiNghiepVu('Chưa có mã nào.');
        }

        if ($kq['moi'] !== []) {
            $luc = DongHo::bayGio();
            VanDonKho::doiTrangThai($kq['moi'], VanDonKho::DA_BAN_GIAO, 'Quét bàn giao', $luc);
            NhatKy::ghi('Vận đơn', 'Bàn giao '.DongHo::ngayNgan(DongHo::HOM_NAY), 'Quét bàn giao', null, count($kq['moi']).' mã', '', $luc);
        }

        return $kq;
    }

    // ---------------------------------------------------------------- kiện về

    /**
     * Sàn báo một mã đã bàn giao đang quay về: mã chuyển "Đang hoàn", tạo kiện "Chờ về".
     *
     * @param  array<string, int>  $duKien  sản phẩm dự kiến nhận lại
     */
    public static function baoDangHoan(string $ma, string $loai, array $duKien = [], string $ghiChu = ''): string
    {
        Quyen::yeuCau('hang_hoan');

        $ma = VanDonKho::chuanHoa($ma);
        $d = VanDonKho::tho($ma) ?? throw new LoiNghiepVu('Không có mã vận đơn này.');
        self::kiemLoai($loai);

        if ($d['trang_thai'] !== VanDonKho::DA_BAN_GIAO) {
            throw new LoiNghiepVu('Chỉ mã đã bàn giao mới báo đang hoàn được.');
        }

        if (self::kienCua($ma) !== null) {
            throw new LoiNghiepVu('Mã này đã có kiện hoàn.');
        }

        foreach ($duKien as $sp => $so) {
            if (DanhMuc::tim((string) $sp) === null || (int) $so < 1) {
                throw new LoiNghiepVu('Sản phẩm dự kiến không hợp lệ.');
            }
        }

        $luc = DongHo::bayGio();
        $id = self::themKien($ma, $d, $loai, 'cho_ve', $luc, array_map('intval', $duKien), $ghiChu);
        VanDonKho::doiTrangThai([$ma], VanDonKho::DANG_HOAN, 'Báo đang hoàn · '.self::LOAI_KIEN[$loai], $luc);
        NhatKy::ghi('Hàng hoàn', $ma, 'Kiện hoàn', null, 'Đang hoàn · '.self::LOAI_KIEN[$loai], $ghiChu, $luc);

        return $id;
    }

    private static function kiemLoai(string $loai): void
    {
        if (! isset(self::LOAI_KIEN[$loai])) {
            throw new LoiNghiepVu('Chọn loại kiện.');
        }
    }

    private static function kienCua(string $ma): ?array
    {
        return collect(KhoTam::lay('kien'))->first(fn (array $k): bool => $k['ma'] === $ma && $k['trang_thai'] !== 'bo');
    }

    private static function themKien(string $ma, ?array $vanDon, string $loai, string $trangThai, string $luc, array $duKien, string $ghiChu): string
    {
        $id = sprintf('K%04d', KhoTam::soMoi('kien'));
        $daNhan = $trangThai === 'cho_kiem';
        $tatCa = KhoTam::lay('kien');
        $tatCa[$id] = [
            'id' => $id, 'ma' => $ma, 'don_vi' => $vanDon['don_vi'] ?? DanhMuc::donViTheoMa($ma) ?? 'khac',
            'loai' => $loai, 'trang_thai' => $trangThai, 'khop_don' => $vanDon !== null, 'ngay_gui' => $vanDon['ngay'] ?? null,
            'tao_luc' => $luc, 'nhan_luc' => $daNhan ? $luc : null, 'nguoi_nhan' => $daNhan ? NguoiDung::hienTaiId() : null,
            'du_kien' => $duKien, 'phieu_kiem' => null, 'ghi_chu' => $ghiChu,
            'trang_thai_ma_truoc' => $vanDon['trang_thai'] ?? null,
        ];
        KhoTam::dat('kien', $tatCa);

        return $id;
    }

    /**
     * Phân loại khối mã kiện về, chưa lưu. Mã không có trong danh sách vận đơn vẫn nhận ('chua_khop' cũng nằm trong 'moi').
     *
     * @return array{tong: int, moi: list<string>, nhan_cho_ve: list<string>, trung: list<array{ma: string, kien: string}>,
     *     sai: list<string>, lap: list<string>, chua_khop: list<string>}
     */
    public static function kiemTraKienVe(?string $khoi): array
    {
        $ma = VanDonKho::tachKhoi($khoi);
        $kq = ['tong' => count($ma), 'moi' => [], 'nhan_cho_ve' => [], 'trung' => [], 'sai' => [], 'lap' => [], 'chua_khop' => []];
        $daGap = [];

        foreach ($ma as $m) {
            if (isset($daGap[$m])) {
                $kq['lap'][] = $m;

                continue;
            }

            $daGap[$m] = true;

            if (preg_match('/\A(?=.*\d)[A-Z0-9-]{6,30}\z/', $m) !== 1) {
                $kq['sai'][] = $m;

                continue;
            }

            $kien = self::kienCua($m);

            if ($kien !== null) {
                if ($kien['trang_thai'] === 'cho_ve') {
                    $kq['nhan_cho_ve'][] = $m;
                } else {
                    $kq['trung'][] = ['ma' => $m, 'kien' => $kien['id']];
                }

                continue;
            }

            $kq['moi'][] = $m;

            if (VanDonKho::tho($m) === null) {
                $kq['chua_khop'][] = $m;
            }
        }

        return $kq;
    }

    /** Quét kiện về đến kho. Trả như kiemTraKienVe() kèm 'kien' là mã các kiện vừa nhận. */
    public static function quetKienVe(?string $khoi, string $loai = 'chua_ro'): array
    {
        Quyen::yeuCau('hang_hoan');
        self::kiemLoai($loai);

        $kq = self::kiemTraKienVe($khoi);

        if ($kq['moi'] === [] && $kq['nhan_cho_ve'] === []) {
            throw new LoiNghiepVu($kq['trung'] !== [] ? 'Các mã này đã quét nhận rồi.' : 'Không có mã hợp lệ.');
        }

        $luc = DongHo::bayGio();
        $nhan = [];
        $doiMa = [VanDonKho::DA_NHAN_HOAN => [], VanDonKho::HUY => []];

        foreach ($kq['nhan_cho_ve'] as $m) {
            $id = self::kienCua($m)['id'];
            $tatCa = KhoTam::lay('kien');
            $tatCa[$id]['trang_thai'] = 'cho_kiem';
            $tatCa[$id]['nhan_luc'] = $luc;
            $tatCa[$id]['nguoi_nhan'] = NguoiDung::hienTaiId();

            if ($loai !== 'chua_ro') {
                $tatCa[$id]['loai'] = $loai;
            }

            KhoTam::dat('kien', $tatCa);
            $nhan[] = $id;
            $doiMa[VanDonKho::DA_NHAN_HOAN][] = $m;
        }

        foreach ($kq['moi'] as $m) {
            $vanDon = VanDonKho::tho($m);
            $nhan[] = self::themKien($m, $vanDon, $loai, 'cho_kiem', $luc, [], '');

            if ($vanDon !== null) {
                // Đơn huỷ trước khi bàn giao thì mã thành "Huỷ", không phải hàng hoàn.
                if ($vanDon['trang_thai'] === VanDonKho::DA_IN) {
                    if ($loai === 'huy') {
                        $doiMa[VanDonKho::HUY][] = $m;
                    } else {
                        $doiMa[VanDonKho::DA_NHAN_HOAN][] = $m;
                    }
                } elseif (in_array($vanDon['trang_thai'], [VanDonKho::DA_BAN_GIAO, VanDonKho::DANG_HOAN], true)) {
                    $doiMa[VanDonKho::DA_NHAN_HOAN][] = $m;
                }
            }
        }

        foreach ($doiMa as $den => $cacMa) {
            VanDonKho::doiTrangThai($cacMa, $den, 'Quét kiện về', $luc);
        }

        NhatKy::ghi('Hàng hoàn', 'Kiện về '.DongHo::ngayNgan(DongHo::HOM_NAY), 'Quét kiện về', null, count($nhan).' kiện · '.self::LOAI_KIEN[$loai], '', $luc);

        return $kq + ['kien' => $nhan];
    }

    private static function kienChuaKiem(string $id): array
    {
        $k = KhoTam::lay('kien')[$id] ?? throw new LoiNghiepVu('Không có kiện này.');

        if (! in_array($k['trang_thai'], ['cho_ve', 'cho_kiem'], true)) {
            throw new LoiNghiepVu('Kiện này đã kiểm hoặc đã huỷ dòng.');
        }

        return $k;
    }

    public static function doiLoai(string $id, string $loai): void
    {
        Quyen::yeuCau('hang_hoan');
        $k = self::kienChuaKiem($id);
        self::kiemLoai($loai);

        if ($loai === $k['loai']) {
            return;
        }

        $tatCa = KhoTam::lay('kien');
        $tatCa[$id]['loai'] = $loai;
        KhoTam::dat('kien', $tatCa);
        NhatKy::ghi('Hàng hoàn', $k['ma'], 'Loại kiện', self::LOAI_KIEN[$k['loai']], self::LOAI_KIEN[$loai]);
    }

    /** Huỷ dòng quét nhầm (không xoá), trả mã vận đơn về trạng thái trước đó. */
    public static function boKien(string $id, string $lyDo): void
    {
        Quyen::yeuCau('hang_hoan');
        $k = self::kienChuaKiem($id);

        if (trim($lyDo) === '') {
            throw new LoiNghiepVu('Nhập lý do huỷ dòng.');
        }

        $luc = DongHo::bayGio();
        $tatCa = KhoTam::lay('kien');
        $tatCa[$id]['trang_thai'] = 'bo';
        $tatCa[$id]['ghi_chu'] = trim($lyDo);
        KhoTam::dat('kien', $tatCa);

        if ($k['trang_thai_ma_truoc'] !== null) {
            VanDonKho::doiTrangThai([$k['ma']], $k['trang_thai_ma_truoc'], 'Huỷ dòng kiện hoàn', $luc);
        }

        NhatKy::ghi('Hàng hoàn', $k['ma'], 'Kiện hoàn', self::TRANG_THAI_KIEN[$k['trang_thai']][0], 'Đã huỷ dòng', trim($lyDo), $luc);
    }

    // ---------------------------------------------------------------- kiểm hàng

    public static function lyDoKhongKiem(string $id): ?string
    {
        $k = KhoTam::lay('kien')[$id] ?? null;

        return match (true) {
            $k === null => 'Không có kiện này.',
            ! Quyen::co('hang_hoan') => 'Bạn không có quyền kiểm hàng.',
            $k['trang_thai'] === 'cho_ve' => 'Kiện chưa về kho.',
            $k['trang_thai'] !== 'cho_kiem' => 'Kiện này đã kiểm hoặc đã huỷ dòng.',
            default => null,
        };
    }

    /** Sản phẩm dự kiến của các kiện, để điền sẵn hộp kiểm. @return array<string, int> */
    public static function duKienKiem(array $cacKien): array
    {
        $tong = [];

        foreach ($cacKien as $id) {
            foreach (KhoTam::lay('kien')[$id]['du_kien'] ?? [] as $sp => $so) {
                $tong[$sp] = ($tong[$sp] ?? 0) + $so;
            }
        }

        return $tong;
    }

    /** Đơn chưa được tính xuất (phiên chưa xác nhận) thì cất lại kệ không được cộng kho. */
    private static function chuaTinhXuat(array $kien): bool
    {
        $maPhien = VanDonKho::tho($kien['ma'])['phien'] ?? null;

        return $maPhien !== null && (KhoTam::lay('phien')[$maPhien]['trang_thai'] ?? null) === PhienIn::CHO_XAC_NHAN;
    }

    /** @return array{cong_kho: int, khong_cong: int, theo_cot: array<string, int>} */
    public static function tomTatKiem(array $dong): array
    {
        $theoCot = [];

        foreach (array_keys(self::COT_KIEM) as $cot) {
            $theoCot[$cot] = array_sum(array_map(fn (array $d): int => (int) ($d[$cot] ?? 0), $dong));
        }

        return [
            'cong_kho' => $theoCot['dat'],
            'khong_cong' => array_sum($theoCot) - $theoCot['dat'],
            'theo_cot' => $theoCot,
        ];
    }

    private static function chuanDongKiem(array $dong, array $cacKien): array
    {
        $ra = [];

        foreach ($dong as $d) {
            $sp = (string) ($d['sp'] ?? '');

            if (DanhMuc::tim($sp) === null) {
                throw new LoiNghiepVu('Chọn sản phẩm cho từng dòng kiểm.');
            }

            $moi = ['sp' => $sp];

            foreach (array_keys(self::COT_KIEM) as $cot) {
                $so = blank($d[$cot] ?? null) ? 0 : filter_var($d[$cot], FILTER_VALIDATE_INT);

                if ($so === false || $so < 0 || $so > 10000) {
                    throw new LoiNghiepVu('Số lượng kiểm là số nguyên từ 0 đến 10.000.');
                }

                $moi[$cot] = $so;
            }

            if (self::tomTatKiem([$moi])['cong_kho'] + self::soVanDe($moi) === 0) {
                continue;
            }

            $moi['kien'] = blank($d['kien'] ?? null) ? null : (string) $d['kien'];

            if ($moi['kien'] !== null && ! in_array($moi['kien'], $cacKien, true)) {
                throw new LoiNghiepVu('Dòng kiểm chỉ tới kiện không nằm trong phiếu.');
            }

            if (count($cacKien) > 1 && self::soVanDe($moi) > 0 && $moi['kien'] === null) {
                throw new LoiNghiepVu('Kiểm gộp: hàng có vấn đề phải chỉ đúng kiện.');
            }

            if (count($cacKien) === 1) {
                $moi['kien'] = $cacKien[0];
            }

            $ra[] = $moi;
        }

        if ($ra === []) {
            throw new LoiNghiepVu('Nhập số lượng kiểm.');
        }

        return $ra;
    }

    /**
     * Kiểm một kiện hoặc gộp nhiều kiện. Chỉ số đạt sinh dòng sổ "Hàng hoàn"; kiện có vấn đề được mở hồ sơ.
     *
     * @param  list<string>  $cacKien
     * @param  list<array{sp?: string, dat?: mixed, be?: mixed, da_dung?: mixed, trao?: mixed, thieu?: mixed, kien?: ?string}>  $dong
     * @return array{phieu_kiem: string, dong_so: list<string>, cong_kho: int, khong_cong: int, ho_so: list<string>, khong_cong_vi: ?string}
     */
    public static function kiem(array $cacKien, array $dong, string $khu = 'A', string $ghiChu = '', ?string $lyDoSauChot = null): array
    {
        Quyen::yeuCau('hang_hoan');

        $cacKien = array_values(array_unique($cacKien));

        if ($cacKien === []) {
            throw new LoiNghiepVu('Chọn kiện cần kiểm.');
        }

        $kien = [];

        foreach ($cacKien as $id) {
            if (($loi = self::lyDoKhongKiem($id)) !== null) {
                throw new LoiNghiepVu($loi);
            }

            $kien[$id] = KhoTam::lay('kien')[$id];
        }

        if (! isset(DanhMuc::khu()[$khu])) {
            throw new LoiNghiepVu('Chọn khu cất hàng đạt.');
        }

        $dong = self::chuanDongKiem($dong, $cacKien);
        $chuaXuat = array_filter($kien, fn (array $k): bool => self::chuaTinhXuat($k));

        if ($chuaXuat !== [] && count($cacKien) > 1) {
            throw new LoiNghiepVu('Kiện '.reset($chuaXuat)['ma'].' thuộc phiên chưa xác nhận xuất. Hãy kiểm riêng kiện này.');
        }

        $congKho = $chuaXuat === [];
        $dat = [];

        foreach ($dong as $d) {
            if ($d['dat'] > 0 && $congKho && DanhMuc::tim($d['sp'])['tru_ton']) {
                $dat[$d['sp']] = ($dat[$d['sp']] ?? 0) + $d['dat'];
            }
        }

        if ($dat !== []) {
            SoCai::kiemTraKhoa(DongHo::HOM_NAY, $lyDoSauChot);
        }

        $luc = DongHo::bayGio();
        $idPhieu = sprintf('PK%04d', KhoTam::soMoi('phieu_kiem'));
        $dongSo = [];

        foreach ($dat as $sp => $so) {
            $dongSo[] = SoCai::themDong([
                'loai' => SoCai::HANG_HOAN, 'sp' => $sp, 'so_luong' => $so, 'den_khu' => $khu,
                'ly_do' => 'Hàng trả đạt', 'ref' => ['loai' => 'hoan', 'id' => $idPhieu],
            ], $lyDoSauChot, $luc);
        }

        $phieu = KhoTam::lay('phieu_kiem');
        $phieu[$idPhieu] = [
            'id' => $idPhieu, 'kien' => $cacKien, 'dong' => $dong, 'khu' => $khu, 'ghi_chu' => trim($ghiChu),
            'nguoi' => NguoiDung::hienTaiId(), 'luc' => $luc, 'cong_kho' => $congKho, 'dong_so' => $dongSo,
        ];
        KhoTam::dat('phieu_kiem', $phieu);

        $tatCaKien = KhoTam::lay('kien');
        $maDaKiem = [];

        foreach ($cacKien as $id) {
            $tatCaKien[$id]['trang_thai'] = 'da_kiem';
            $tatCaKien[$id]['phieu_kiem'] = $idPhieu;

            if ((VanDonKho::tho($kien[$id]['ma'])['trang_thai'] ?? null) === VanDonKho::DA_NHAN_HOAN) {
                $maDaKiem[] = $kien[$id]['ma'];
            }
        }

        KhoTam::dat('kien', $tatCaKien);
        VanDonKho::doiTrangThai($maDaKiem, VanDonKho::DA_KIEM, "Phiếu kiểm {$idPhieu}", $luc);

        $tomTat = self::tomTatKiem($dong);
        $cong = array_sum($dat);
        NhatKy::ghi('Hàng hoàn', "Phiếu kiểm {$idPhieu}", 'Kiểm hàng', null, count($cacKien)." kiện · cộng kho {$cong} · không cộng ".(array_sum($tomTat['theo_cot']) - $cong), trim($ghiChu), $luc);

        $hoSo = [];

        foreach ($kien as $id => $k) {
            $cuaKien = array_values(array_filter($dong, fn (array $d): bool => $d['kien'] === $id && self::soVanDe($d) > 0));

            if ($cuaKien !== []) {
                $hoSo[] = self::moHoSoTuKiem($k, $idPhieu, $cuaKien, $luc);
            }
        }

        return [
            'phieu_kiem' => $idPhieu,
            'dong_so' => $dongSo,
            'cong_kho' => $cong,
            'khong_cong' => array_sum($tomTat['theo_cot']) - $cong,
            'ho_so' => $hoSo,
            'khong_cong_vi' => $congKho ? null : 'Phiên chưa xác nhận xuất nên không cộng kho.',
        ];
    }

    private static function moHoSoTuKiem(array $kien, string $idPhieu, array $dong, string $luc): string
    {
        $sanPham = [];
        $theoCot = self::tomTatKiem($dong)['theo_cot'];

        foreach ($dong as $d) {
            $sanPham[$d['sp']] = ($sanPham[$d['sp']] ?? 0) + self::soVanDe($d);
        }

        // Lấy tình trạng nặng nhất: tráo, thiếu, bể rồi đã dùng.
        $tinhTrang = collect(['trao', 'thieu', 'be', 'da_dung'])->first(fn (string $c): bool => $theoCot[$c] > 0);

        return self::ghiHoSoMoi([
            'ngay_khui' => DongHo::HOM_NAY,
            'san' => $kien['don_vi'] === 'spx' ? 'Shopee' : (in_array($kien['don_vi'], ['jt', 'best'], true) ? 'TikTok' : 'Chưa rõ'),
            'shop' => 'Khác',
            'ma_don' => '',
            'ma_van_don' => $kien['ma'],
            'kien' => $kien['id'],
            'phieu_kiem' => $idPhieu,
            'san_pham' => $sanPham,
            'tinh_trang' => $tinhTrang,
            'trang_thai' => 'cho_video',
            'han' => Carbon::parse($luc)->addDays(self::HAN_MAC_DINH_NGAY)->format('Y-m-d H:i'),
            'ly_do' => '',
            'bang_chung' => '',
        ], $luc, 'Mở từ phiếu kiểm');
    }

    // ---------------------------------------------------------------- hồ sơ

    /** @return array{chu: string, qua_han: bool, sap_het: bool} */
    public static function hanConLai(?string $han, ?string $bayGio = null): array
    {
        if (blank($han)) {
            return ['chu' => '', 'qua_han' => false, 'sap_het' => false];
        }

        $phut = (int) Carbon::parse($bayGio ?? DongHo::bayGio())->diffInMinutes(Carbon::parse($han), false);

        return [
            'chu' => match (true) {
                $phut < 0 => 'Quá hạn',
                $phut >= 1440 => 'Còn '.intdiv($phut, 1440).' ngày',
                default => 'Còn '.max(1, intdiv($phut, 60)).' giờ',
            },
            'qua_han' => $phut < 0,
            'sap_het' => $phut >= 0 && $phut <= self::SAP_HET_HAN_GIO * 60,
        ];
    }

    /**
     * Hồ sơ: đang mở lên trước, hạn gần nhất trước; đã đóng thì mới nhất trước.
     *
     * @param  array{nhom?: ?string, san?: ?string, shop?: ?string, tinh_trang?: ?string, trang_thai?: ?string, tim?: ?string}  $loc
     *                                                                                                                                nhom: can_lam | dang_khieu_nai | can_lam_va_khieu_nai | da_dong | tat_ca
     */
    public static function hoSo(array $loc = []): Collection
    {
        $nhom = match ($loc['nhom'] ?? 'tat_ca') {
            'can_lam' => ['cho_video'],
            'dang_khieu_nai' => ['dang_khieu_nai'],
            'can_lam_va_khieu_nai' => self::HO_SO_DANG_MO,
            'da_dong' => ['thanh_cong', 'khong_thanh_cong', 'xong'],
            default => array_keys(self::TRANG_THAI_HO_SO),
        };
        $tim = Str::lower(trim((string) ($loc['tim'] ?? '')));
        $bayGio = DongHo::bayGio();

        return collect(KhoTam::lay('ho_so'))
            ->filter(fn (array $h): bool => in_array($h['trang_thai'], $nhom, true)
                && (blank($loc['san'] ?? null) || $h['san'] === $loc['san'])
                && (blank($loc['shop'] ?? null) || $h['shop'] === $loc['shop'])
                && (blank($loc['tinh_trang'] ?? null) || $h['tinh_trang'] === $loc['tinh_trang'])
                && (blank($loc['trang_thai'] ?? null) || $h['trang_thai'] === $loc['trang_thai'])
                && ($tim === '' || str_contains(Str::lower("{$h['id']} {$h['ma_don']} {$h['ma_van_don']} {$h['ly_do']}"), $tim)))
            ->map(fn (array $h): array => self::lamGiauHoSo($h, $bayGio))
            ->sort(function (array $a, array $b): int {
                if ($a['dang_mo'] !== $b['dang_mo']) {
                    return $b['dang_mo'] <=> $a['dang_mo'];
                }

                return $a['dang_mo']
                    ? [$a['han'] ?? '9999', $a['id']] <=> [$b['han'] ?? '9999', $b['id']]
                    : [$b['ngay_khui'], $b['id']] <=> [$a['ngay_khui'], $a['id']];
            });
    }

    private static function lamGiauHoSo(array $h, string $bayGio): array
    {
        $moDang = in_array($h['trang_thai'], self::HO_SO_DANG_MO, true);
        $han = $moDang ? self::hanConLai($h['han'], $bayGio) : self::hanConLai(null);

        return $h + [
            'dang_mo' => $moDang,
            'ten_tinh_trang' => self::TINH_TRANG[$h['tinh_trang']],
            'ten_trang_thai' => self::TRANG_THAI_HO_SO[$h['trang_thai']][0],
            'mau' => self::TRANG_THAI_HO_SO[$h['trang_thai']][1],
            'mo_ta_san_pham' => collect($h['san_pham'])->map(fn (int $so, string $sp): string => DanhMuc::ten($sp)." × {$so}")->implode(', '),
            'con_lai' => $han['chu'],
            'qua_han' => $han['qua_han'],
            'sap_het_han' => $han['sap_het'],
            'ten_nguoi_tao' => NguoiDung::ten($h['nguoi_tao']),
        ];
    }

    public static function timHoSo(string $id): ?array
    {
        $h = KhoTam::lay('ho_so')[$id] ?? null;

        if ($h === null) {
            return null;
        }

        $h = self::lamGiauHoSo($h, DongHo::bayGio());
        $h['lich_su'] = array_map(fn (array $l): array => $l + [
            'ten_nguoi' => NguoiDung::ten($l['nguoi']),
            'ten_tu' => $l['tu'] === null ? null : self::TRANG_THAI_HO_SO[$l['tu']][0],
            'ten_den' => self::TRANG_THAI_HO_SO[$l['den']][0],
        ], $h['lich_su']);

        return $h;
    }

    /** @return array{can_lam: int, dang_khieu_nai: int, da_dong: int, tat_ca: int} */
    public static function demHoSo(): array
    {
        $dem = collect(KhoTam::lay('ho_so'))->countBy('trang_thai');

        return [
            'can_lam' => $dem->get('cho_video', 0),
            'dang_khieu_nai' => $dem->get('dang_khieu_nai', 0),
            'da_dong' => $dem->get('thanh_cong', 0) + $dem->get('khong_thanh_cong', 0) + $dem->get('xong', 0),
            'tat_ca' => $dem->sum(),
        ];
    }

    /** @return array<string, string> trạng thái chuyển được từ trạng thái hiện tại */
    public static function chonTrangThaiTiep(string $id): array
    {
        $h = KhoTam::lay('ho_so')[$id] ?? null;

        return $h === null ? [] : collect(self::BUOC_TIEP[$h['trang_thai']])
            ->mapWithKeys(fn (string $t): array => [$t => self::TRANG_THAI_HO_SO[$t][0]])
            ->all();
    }

    private static function chuanHoSo(array $d): array
    {
        $sanPham = [];

        foreach ($d['san_pham'] ?? [] as $sp => $so) {
            if (DanhMuc::tim((string) $sp) === null || (int) $so < 1) {
                throw new LoiNghiepVu('Sản phẩm trong hồ sơ không hợp lệ.');
            }

            $sanPham[$sp] = (int) $so;
        }

        if ($sanPham === []) {
            throw new LoiNghiepVu('Chọn ít nhất một sản phẩm.');
        }

        if (! isset(self::TINH_TRANG[$d['tinh_trang'] ?? ''])) {
            throw new LoiNghiepVu('Chọn tình trạng.');
        }

        if (! in_array($d['san'] ?? null, self::SAN, true) || ! in_array($d['shop'] ?? null, self::SHOP, true)) {
            throw new LoiNghiepVu('Chọn sàn và shop.');
        }

        $han = blank($d['han'] ?? null) ? null : str_replace('T', ' ', substr((string) $d['han'], 0, 16));

        if ($han !== null && preg_match('/\A\d{4}-\d{2}-\d{2} \d{2}:\d{2}\z/', $han) !== 1) {
            throw new LoiNghiepVu('Hạn xử lý không hợp lệ.');
        }

        return [
            'ngay_khui' => substr((string) ($d['ngay_khui'] ?? DongHo::HOM_NAY), 0, 10),
            'san' => $d['san'],
            'shop' => $d['shop'],
            'ma_don' => trim((string) ($d['ma_don'] ?? '')),
            'ma_van_don' => VanDonKho::chuanHoa($d['ma_van_don'] ?? null),
            'san_pham' => $sanPham,
            'tinh_trang' => $d['tinh_trang'],
            'han' => $han,
            'ly_do' => trim((string) ($d['ly_do'] ?? '')),
            'bang_chung' => trim((string) ($d['bang_chung'] ?? '')),
        ];
    }

    /** Tạo tay một hồ sơ (Admin). Hàng nguyên vẹn tự đặt "Xong". */
    public static function taoHoSo(array $data): string
    {
        Quyen::yeuCau('sua_ho_so');

        $h = self::chuanHoSo($data);

        if ($h['ma_don'] === '' && $h['ma_van_don'] === '') {
            throw new LoiNghiepVu('Nhập mã đơn hoặc mã vận đơn.');
        }

        $nguyenVen = $h['tinh_trang'] === 'nguyen_ven';

        return self::ghiHoSoMoi($h + [
            'kien' => null, 'phieu_kiem' => null, 'trang_thai' => $nguyenVen ? 'xong' : 'cho_video',
        ], DongHo::bayGio(), 'Tạo tay');
    }

    private static function ghiHoSoMoi(array $h, string $luc, string $ghiChu): string
    {
        $id = sprintf('HS-%03d', KhoTam::soMoi('ho_so'));
        $nguoi = NguoiDung::hienTaiId();
        $tatCa = KhoTam::lay('ho_so');
        $tatCa[$id] = ['id' => $id] + $h + [
            'tao_luc' => $luc, 'nguoi_tao' => $nguoi,
            'lich_su' => [['luc' => $luc, 'nguoi' => $nguoi, 'tu' => null, 'den' => $h['trang_thai'], 'ghi_chu' => $ghiChu]],
        ];
        KhoTam::dat('ho_so', $tatCa);

        NhatKy::ghi('Hồ sơ trả hàng', $id, 'Mở hồ sơ', null, self::TINH_TRANG[$h['tinh_trang']].' · '.self::TRANG_THAI_HO_SO[$h['trang_thai']][0], $ghiChu, $luc);

        return $id;
    }

    /** @return int số trường đã đổi */
    public static function suaHoSo(string $id, array $data, string $ghiChu = ''): int
    {
        Quyen::yeuCau('sua_ho_so');

        $cu = KhoTam::lay('ho_so')[$id] ?? throw new LoiNghiepVu('Không có hồ sơ này.');
        $moi = self::chuanHoSo(array_merge($cu, $data));
        $nhan = [
            'ngay_khui' => 'Ngày khui', 'san' => 'Sàn', 'shop' => 'Shop', 'ma_don' => 'Mã đơn', 'ma_van_don' => 'Mã vận đơn',
            'san_pham' => 'Sản phẩm', 'tinh_trang' => 'Tình trạng', 'han' => 'Hạn xử lý', 'ly_do' => 'Lý do', 'bang_chung' => 'Bằng chứng',
        ];
        $doi = array_filter(array_keys($nhan), fn (string $t): bool => $moi[$t] != $cu[$t]);

        if ($doi === []) {
            return 0;
        }

        $tatCa = KhoTam::lay('ho_so');
        $tatCa[$id] = array_merge($cu, $moi);
        KhoTam::dat('ho_so', $tatCa);

        $chu = fn (string $t, mixed $v): ?string => match (true) {
            $t === 'san_pham' => collect($v)->map(fn (int $so, string $sp): string => DanhMuc::ten($sp)." × {$so}")->implode(', '),
            $t === 'tinh_trang' => self::TINH_TRANG[$v],
            $t === 'han' => DongHo::gon($v),
            default => $v,
        };

        foreach ($doi as $t) {
            NhatKy::ghi('Hồ sơ trả hàng', $id, $nhan[$t], $chu($t, $cu[$t]), $chu($t, $moi[$t]), $ghiChu);
        }

        return count($doi);
    }

    public static function chuyenTrangThaiHoSo(string $id, string $trangThai, string $ghiChu = ''): void
    {
        Quyen::yeuCau('sua_ho_so');

        $h = KhoTam::lay('ho_so')[$id] ?? throw new LoiNghiepVu('Không có hồ sơ này.');

        if (! in_array($trangThai, self::BUOC_TIEP[$h['trang_thai']], true)) {
            throw new LoiNghiepVu('Không chuyển được sang trạng thái này.');
        }

        // Mở lại hồ sơ đã đóng phải nói vì sao.
        if (! in_array($h['trang_thai'], self::HO_SO_DANG_MO, true) && trim($ghiChu) === '') {
            throw new LoiNghiepVu('Mở lại hồ sơ đã đóng cần ghi chú.');
        }

        $luc = DongHo::bayGio();
        $tatCa = KhoTam::lay('ho_so');
        $tatCa[$id]['trang_thai'] = $trangThai;
        $tatCa[$id]['lich_su'][] = ['luc' => $luc, 'nguoi' => NguoiDung::hienTaiId(), 'tu' => $h['trang_thai'], 'den' => $trangThai, 'ghi_chu' => trim($ghiChu)];
        KhoTam::dat('ho_so', $tatCa);

        NhatKy::ghi('Hồ sơ trả hàng', $id, 'Trạng thái', self::TRANG_THAI_HO_SO[$h['trang_thai']][0], self::TRANG_THAI_HO_SO[$trangThai][0], trim($ghiChu), $luc);
    }
}
