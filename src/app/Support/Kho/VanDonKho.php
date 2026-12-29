<?php

namespace App\Support\Kho;

use App\Support\Kho\Mau\VanDonMau;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Mã vận đơn. Chuỗi trạng thái (giả định): Đã in → Đã bàn giao → Đang hoàn → Đã nhận hoàn → Đã kiểm,
 * hai trạng thái bên lề: Huỷ, In lỗi. Mã không bao giờ bị xoá.
 *
 * Ngày của mã là ngày của phiên in. Mã mẫu được dựng lại từ lớp mẫu; session chỉ giữ mã mới hoặc đã đổi.
 */
class VanDonKho
{
    public const DA_IN = 'da_in';

    public const DA_BAN_GIAO = 'da_ban_giao';

    public const DANG_HOAN = 'dang_hoan';

    public const DA_NHAN_HOAN = 'da_nhan_hoan';

    public const DA_KIEM = 'da_kiem';

    public const HUY = 'huy';

    public const IN_LOI = 'in_loi';

    /** khóa => [nhãn, màu] */
    public const TRANG_THAI = [
        self::DA_IN => ['Đã in', 'gray'],
        self::DA_BAN_GIAO => ['Đã bàn giao', 'info'],
        self::DANG_HOAN => ['Đang hoàn', 'warning'],
        self::DA_NHAN_HOAN => ['Đã nhận hoàn', 'primary'],
        self::DA_KIEM => ['Đã kiểm', 'success'],
        self::HUY => ['Huỷ', 'danger'],
        self::IN_LOI => ['In lỗi', 'danger'],
    ];

    /** Các trạng thái chứng tỏ kiện đã rời kho. */
    public const DA_ROI_KHO = [self::DA_BAN_GIAO, self::DANG_HOAN, self::DA_NHAN_HOAN, self::DA_KIEM];

    public const BI_LOAI = [self::HUY, self::IN_LOI];

    public const NGUON = ['skill' => 'Bot in đơn gửi', 'dan' => 'Dán mã', 'khai_tay' => 'Khai tay'];

    /** Nhãn cột Phiên của mã hoả tốc (bot gửi riêng qua nút In đơn hoả tốc, hoặc dán mã chọn loại Hoả tốc). */
    public const PHIEN_HOA_TOC = 'Hỏa tốc';

    /** Nhãn cột Phiên của mã hoả tốc TikTok. */
    public const PHIEN_HOA_TOC_TIKTOK = 'Hỏa tốc TikTok';

    // ---------------------------------------------------------------- đọc

    /** @return array<string, array<string, mixed>> */
    public static function tatCaTho(): array
    {
        return array_replace(VanDonMau::tatCa(), KhoTam::lay('van_don', []));
    }

    public static function tho(string $ma): ?array
    {
        return KhoTam::lay('van_don', [])[$ma] ?? VanDonMau::tatCa()[$ma] ?? null;
    }

    public static function tim(string $ma): ?array
    {
        $d = self::tho(self::chuanHoa($ma));

        return $d === null ? null : self::lamGiau($d);
    }

    private static function lamGiau(array $d): array
    {
        $phien = $d['phien'] === null ? null : (KhoTam::lay('phien')[$d['phien']] ?? null);

        return $d + [
            'ten_don_vi' => DanhMuc::tenDonVi($d['don_vi']),
            'mau_don_vi' => DanhMuc::DON_VI[$d['don_vi']]['mau'] ?? 'gray',
            'ten_trang_thai' => self::TRANG_THAI[$d['trang_thai']][0],
            'mau_trang_thai' => self::TRANG_THAI[$d['trang_thai']][1],
            'ten_nguon' => self::NGUON[$d['nguon']],
            'ten_nguoi' => NguoiDung::ten($d['nguoi']),
            'ten_phien' => $phien === null ? null : 'Phiên '.$phien['so_tt'],
        ];
    }

    private static function loTho(array $loc): array
    {
        $trangThai = array_filter((array) ($loc['trang_thai'] ?? []));
        $tim = Str::upper(trim((string) ($loc['tim'] ?? '')));

        return array_filter(self::tatCaTho(), fn (array $d): bool => (blank($loc['ngay'] ?? null) || $d['ngay'] === $loc['ngay'])
            && (blank($loc['tu'] ?? null) || $d['ngay'] >= $loc['tu'])
            && (blank($loc['den'] ?? null) || $d['ngay'] <= $loc['den'])
            && (blank($loc['don_vi'] ?? null) || $d['don_vi'] === $loc['don_vi'])
            && (blank($loc['kenh'] ?? null) || $d['kenh'] === $loc['kenh'])
            && (blank($loc['phien'] ?? null) || $d['phien'] === $loc['phien'])
            && (blank($loc['nguon'] ?? null) || $d['nguon'] === $loc['nguon'])
            && ($trangThai === [] || in_array($d['trang_thai'], $trangThai, true))
            && ($tim === '' || str_contains($d['ma'], $tim)));
    }

    /**
     * Khóa là mã vận đơn; mới nhất trước.
     *
     * @param  array{ngay?: ?string, tu?: ?string, den?: ?string, don_vi?: ?string, kenh?: ?string, phien?: ?string,
     *     nguon?: ?string, trang_thai?: string|list<string>|null, tim?: ?string}  $loc
     */
    public static function danhSach(array $loc = []): Collection
    {
        return collect(self::loTho($loc))
            ->sort(fn (array $a, array $b): int => [$b['ngay'], $b['them_luc'], $a['ma']] <=> [$a['ngay'], $a['them_luc'], $b['ma']])
            ->map(fn (array $d): array => self::lamGiau($d));
    }

    public static function trang(
        array $loc = [],
        int $trang = 1,
        int $moiTrang = 25,
        ?string $cotSap = null,
        ?string $chieu = null,
    ): LengthAwarePaginator {
        $dong = self::danhSach($loc);

        if (filled($cotSap)) {
            $dong = $dong->sortBy($cotSap, SORT_STRING, $chieu === 'desc');
        }

        return new LengthAwarePaginator($dong->forPage($trang, $moiTrang), $dong->count(), $moiTrang, $trang);
    }

    /** @return array<string, int> 'tat_ca' và số mã của từng đơn vị (kể cả 0); bỏ qua bộ lọc 'don_vi' */
    public static function demTheoDonVi(array $loc = []): array
    {
        unset($loc['don_vi']);
        $dem = array_count_values(array_column(self::loTho($loc), 'don_vi'));
        $ra = ['tat_ca' => array_sum($dem)];

        foreach (array_keys(DanhMuc::DON_VI) as $id) {
            $ra[$id] = $dem[$id] ?? 0;
        }

        return $ra;
    }

    /** @return array<string, int> số mã theo trạng thái (kể cả 0); bỏ qua bộ lọc 'trang_thai' */
    public static function demTheoTrangThai(array $loc = []): array
    {
        unset($loc['trang_thai']);
        $dem = array_count_values(array_column(self::loTho($loc), 'trang_thai'));

        return array_merge(array_map(fn (): int => 0, self::TRANG_THAI), $dem);
    }

    /** @return array{Shopee: int, TikTok: int} mã để so với số đơn: bỏ mã khai tay, mã Huỷ, mã In lỗi */
    public static function demTheoKenh(string $ngay): array
    {
        $ra = ['Shopee' => 0, 'TikTok' => 0];

        foreach (self::tatCaTho() as $d) {
            if ($d['ngay'] === $ngay && isset($ra[$d['kenh']]) && $d['nguon'] !== 'khai_tay'
                && ! in_array($d['trang_thai'], self::BI_LOAI, true)) {
                $ra[$d['kenh']]++;
            }
        }

        return $ra;
    }

    /** Dòng thời gian của một mã. @return list<array<string, mixed>> */
    public static function lichSu(string $ma): array
    {
        return array_map(fn (array $s): array => $s + [
            'ten_nguoi' => NguoiDung::ten($s['nguoi']),
            'ten_tu' => $s['tu'] === null ? null : self::TRANG_THAI[$s['tu']][0],
            'ten_den' => self::TRANG_THAI[$s['den']][0],
        ], self::tho(self::chuanHoa($ma))['su_kien'] ?? []);
    }

    // ---------------------------------------------------------------- dán mã

    public static function chuanHoa(?string $ma): string
    {
        return Str::upper(trim((string) $ma));
    }

    /** @return list<string> các mã trong một khối chữ dán vào (đã viết hoa) */
    public static function tachKhoi(?string $khoi): array
    {
        return array_map(
            fn (string $m): string => Str::upper($m),
            preg_split('/[\s,;]+/u', trim((string) $khoi), -1, PREG_SPLIT_NO_EMPTY) ?: [],
        );
    }

    /**
     * Phân loại khối mã dán vào, chưa lưu. Mỗi mã chỉ rơi vào một nhóm.
     *
     * @return array{tong: int, moi: list<string>, trung: list<string>, lap: list<string>, sai: list<string>,
     *     chi_tiet: array<string, array{don_vi: string, ten_don_vi: string, kenh: string}>}
     */
    public static function kiemTra(?string $khoi): array
    {
        $ma = self::tachKhoi($khoi);
        $daCo = self::tatCaTho();
        $daGap = [];
        $kq = ['tong' => count($ma), 'moi' => [], 'trung' => [], 'lap' => [], 'sai' => [], 'chi_tiet' => []];

        foreach ($ma as $m) {
            if (isset($daGap[$m])) {
                $kq['lap'][] = $m;

                continue;
            }

            $daGap[$m] = true;
            $donVi = DanhMuc::donViTheoMa($m);

            if (isset($daCo[$m])) {
                $kq['trung'][] = $m;
            } elseif ($donVi === null) {
                $kq['sai'][] = $m;
            } else {
                $kq['moi'][] = $m;
                $kq['chi_tiet'][$m] = [
                    'don_vi' => $donVi,
                    'ten_don_vi' => DanhMuc::tenDonVi($donVi),
                    'kenh' => DanhMuc::DON_VI[$donVi]['kenh'] ?? '—',
                ];
            }
        }

        return $kq;
    }

    public static function lyDoKhongDan(string $ngay): ?string
    {
        return match (true) {
            ! Quyen::co('dan_ma') => 'Bạn không có quyền dán mã.',
            DoiChieuNgay::daKhoa($ngay) => DoiChieuNgay::thongBaoKhoa($ngay),
            default => null,
        };
    }

    /**
     * Lưu các mã hợp lệ vào một phiên. Đơn vị và kênh suy từ định dạng mã;
     * 'kenh' chỉ dùng cho đơn vị không gắn cố định với kênh nào (GHN).
     *
     * @return array{da_luu: list<string>, trung: list<string>, lap: list<string>, sai: list<string>}
     */
    public static function luuMaDan(?string $khoi, string $maPhien, ?string $kenh = null): array
    {
        Quyen::yeuCau('dan_ma');

        $phien = KhoTam::lay('phien')[$maPhien] ?? throw new LoiNghiepVu('Chọn phiên in.');
        DoiChieuNgay::chanNeuKhoa($phien['ngay']);

        if ($phien['trang_thai'] === PhienIn::THONG_KE) {
            throw new LoiNghiepVu('Phiên lập từ file chỉ để xem thống kê.');
        }

        if ($kenh !== null && ! in_array($kenh, PhienIn::KENH, true)) {
            throw new LoiNghiepVu('Kênh không hợp lệ.');
        }

        $kq = self::kiemTra($khoi);

        if ($kq['moi'] === []) {
            throw new LoiNghiepVu('Không có mã hợp lệ để lưu.');
        }

        $luc = DongHo::bayGio();
        $moi = [];

        foreach ($kq['moi'] as $m) {
            $chiTiet = $kq['chi_tiet'][$m];
            $moi[] = self::banGhiMoi(
                $m, $phien['ngay'], $maPhien, $chiTiet['don_vi'],
                DanhMuc::DON_VI[$chiTiet['don_vi']]['kenh'] ?? $kenh ?? '—', 'dan', $luc,
            );
        }

        self::themMa($moi);
        NhatKy::ghi('Vận đơn', "Phiên {$maPhien}", 'Dán mã', null, count($moi).' mã mới', '', $luc);

        return ['da_luu' => $kq['moi'], 'trung' => $kq['trung'], 'lap' => $kq['lap'], 'sai' => $kq['sai']];
    }

    /** Bản ghi mã mới (dùng nội bộ giữa các lớp kho). */
    public static function banGhiMoi(
        string $ma,
        string $ngay,
        ?string $maPhien,
        string $donVi,
        string $kenh,
        string $nguon,
        string $luc,
        ?string $maPhieu = null,
        ?string $nguoi = null,
    ): array {
        $nguoi ??= NguoiDung::hienTaiId();

        return [
            'ma' => $ma, 'ngay' => $ngay, 'phien' => $maPhien, 'phieu' => $maPhieu, 'don_vi' => $donVi, 'kenh' => $kenh,
            'nguon' => $nguon, 'them_luc' => $luc, 'nguoi' => $nguoi, 'trang_thai' => self::DA_IN,
            'su_kien' => [['luc' => $luc, 'nguoi' => $nguoi, 'tu' => null, 'den' => self::DA_IN, 'ghi_chu' => '']],
        ];
    }

    public static function laPhienHoaToc(?string $phien): bool
    {
        return Str::lower(Str::ascii(trim((string) $phien))) === 'hoa toc';
    }

    public static function laPhienHoaTocTiktok(?string $phien): bool
    {
        return Str::lower(Str::ascii(trim((string) $phien))) === 'hoa toc tiktok';
    }

    /**
     * Tab đơn vị của một mã bot gửi. Mã gửi riêng với nhãn "Hỏa tốc TikTok" vào tab Hoả tốc TikTok;
     * nhãn "Hỏa tốc" vào tab Hoả tốc (bot ghi hãng SHOPEE EX cho mọi đơn Shopee); mã Shopee mà định dạng
     * là của hãng khác (GHN, J&T, BEST) vào đúng tab hãng đó.
     */
    public static function donViMaBot(string $ma, string $donVi, ?string $phien): string
    {
        if ($donVi === 'hoa-toc-tiktok' || self::laPhienHoaTocTiktok($phien)) {
            return 'hoa-toc-tiktok';
        }

        if (self::laPhienHoaToc($phien)) {
            return 'hoa-toc';
        }

        return $donVi === 'spx' ? (DanhMuc::donViTheoMa(self::chuanHoa($ma)) ?? 'spx') : $donVi;
    }

    /** @param list<array<string, mixed>> $banGhi dùng nội bộ giữa các lớp kho */
    public static function themMa(array $banGhi): void
    {
        $them = KhoTam::lay('van_don', []);

        foreach ($banGhi as $d) {
            $them[$d['ma']] = $d;
        }

        KhoTam::dat('van_don', $them);
    }

    /**
     * Đổi trạng thái và ghi vào dòng thời gian (dùng nội bộ giữa các lớp kho, không kiểm quyền).
     *
     * @param  list<string>  $cacMa
     */
    public static function doiTrangThai(array $cacMa, string $den, string $ghiChu, string $luc): void
    {
        $them = KhoTam::lay('van_don', []);

        foreach ($cacMa as $ma) {
            $d = $them[$ma] ?? VanDonMau::tatCa()[$ma] ?? null;

            if ($d === null || $d['trang_thai'] === $den) {
                continue;
            }

            $d['su_kien'][] = ['luc' => $luc, 'nguoi' => NguoiDung::hienTaiId(), 'tu' => $d['trang_thai'], 'den' => $den, 'ghi_chu' => $ghiChu];
            $d['trang_thai'] = $den;
            $them[$ma] = $d;
        }

        KhoTam::dat('van_don', $them);
    }

    /**
     * Như doiTrangThai() nhưng sửa thẳng trên kho đang mở trong KhoTam::capNhat(), không đọc ghi thêm lần nào.
     *
     * @param  array<string, mixed>  $kho
     */
    public static function doiTrangThaiTrongKho(array &$kho, string $ma, string $den, string $ghiChu, string $luc, string $nguoi): void
    {
        $d = $kho['van_don'][$ma] ?? VanDonMau::tatCa()[$ma] ?? null;

        if ($d === null || $d['trang_thai'] === $den) {
            return;
        }

        $d['su_kien'][] = ['luc' => $luc, 'nguoi' => $nguoi, 'tu' => $d['trang_thai'], 'den' => $den, 'ghi_chu' => $ghiChu];
        $d['trang_thai'] = $den;
        $kho['van_don'][$ma] = $d;
    }

    // ---------------------------------------------------------------- đánh dấu mã

    /** Lý do không đánh dấu Huỷ / In lỗi được, null nếu được. */
    public static function lyDoKhongDanhDau(string $ma): ?string
    {
        $d = self::tho(self::chuanHoa($ma));

        return match (true) {
            $d === null => 'Không có mã này.',
            ! Quyen::co('dan_ma') => 'Bạn không có quyền đánh dấu mã.',
            DoiChieuNgay::daKhoa($d['ngay']) => DoiChieuNgay::thongBaoKhoa($d['ngay']),
            $d['trang_thai'] !== self::DA_IN => 'Chỉ đánh dấu được mã đang ở trạng thái "Đã in".',
            default => null,
        };
    }

    public static function lyDoKhongBoDanhDau(string $ma): ?string
    {
        $d = self::tho(self::chuanHoa($ma));

        return match (true) {
            $d === null => 'Không có mã này.',
            ! Quyen::co('dan_ma') => 'Bạn không có quyền đánh dấu mã.',
            DoiChieuNgay::daKhoa($d['ngay']) => DoiChieuNgay::thongBaoKhoa($d['ngay']),
            ! in_array($d['trang_thai'], self::BI_LOAI, true) => 'Mã này không bị đánh dấu.',
            default => null,
        };
    }

    /** @param string $trangThai self::HUY hoặc self::IN_LOI */
    public static function danhDau(string $ma, string $trangThai, string $lyDo): void
    {
        Quyen::yeuCau('dan_ma');

        if (! in_array($trangThai, self::BI_LOAI, true)) {
            throw new LoiNghiepVu('Chỉ đánh dấu Huỷ hoặc In lỗi.');
        }

        self::danhDauChung(self::chuanHoa($ma), $trangThai, $lyDo, self::lyDoKhongDanhDau($ma));
    }

    /** Đưa mã Huỷ / In lỗi về lại "Đã in". */
    public static function boDanhDau(string $ma, string $lyDo): void
    {
        Quyen::yeuCau('dan_ma');

        self::danhDauChung(self::chuanHoa($ma), self::DA_IN, $lyDo, self::lyDoKhongBoDanhDau($ma));
    }

    private static function danhDauChung(string $ma, string $den, string $lyDo, ?string $loi): void
    {
        if ($loi !== null) {
            throw new LoiNghiepVu($loi);
        }

        if (trim($lyDo) === '') {
            throw new LoiNghiepVu('Nhập lý do.');
        }

        $cu = self::tho($ma)['trang_thai'];
        $luc = DongHo::bayGio();
        self::doiTrangThai([$ma], $den, trim($lyDo), $luc);
        NhatKy::ghi('Vận đơn', $ma, 'Trạng thái', self::TRANG_THAI[$cu][0], self::TRANG_THAI[$den][0], trim($lyDo), $luc);
    }

    // ---------------------------------------------------------------- mã khai tay

    /**
     * Kiểm mã nhập ở một dòng hàng bổ sung. Quà, bù hàng đi kèm đơn có sẵn thì được dùng lại mã của đơn đó.
     *
     * @param  array<array{ly_do?: ?string, ma_van_don?: ?string}>  $cacDong  mọi dòng đang nhập cùng lúc
     */
    public static function loiMaKhaiTay(?string $ma, ?string $lyDo, array $cacDong = []): ?string
    {
        $khoa = PhienIn::khoaLyDo($lyDo);
        $ma = self::chuanHoa($ma);

        if ($ma === '') {
            return null;
        }

        if (preg_match('/\A[A-Z0-9-]{4,30}\z/', $ma) !== 1) {
            return 'Mỗi dòng chỉ nhập một mã: chữ, số hoặc gạch ngang, 4 đến 30 ký tự.';
        }

        if (! isset(PhienIn::DON_VI_THEO_LY_DO[$khoa])) {
            return null;
        }

        $daCo = self::tho($ma);

        // Mã khai tay đã bị huỷ cùng lần xác nhận thì được khai lại.
        if ($daCo !== null && ! ($daCo['nguon'] === 'khai_tay' && $daCo['trang_thai'] === self::HUY)) {
            return 'Mã này đã có trong danh sách vận đơn.';
        }

        foreach ($cacDong as $dong) {
            $khoaKhac = PhienIn::khoaLyDo($dong['ly_do'] ?? $dong['ly_do_key'] ?? null);

            if (isset(PhienIn::DON_VI_THEO_LY_DO[$khoaKhac]) && $khoaKhac !== $khoa
                && self::chuanHoa($dong['ma_van_don'] ?? null) === $ma) {
                return 'Một mã không thể vừa là đơn hoả tốc vừa là đơn ngoài sàn.';
            }
        }

        return null;
    }
}
