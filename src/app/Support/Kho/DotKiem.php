<?php

namespace App\Support\Kho;

use Illuminate\Support\Collection;

/**
 * Đợt kiểm kho. Mỗi lúc chỉ một đợt mở.
 *
 * Số thực đếm KHÔNG được lưu: tính từ lần nộp mới nhất của từng khu (lần đếm lại mới hơn thì đè đúng
 * sản phẩm ở khu đó), cộng hàng ra vào giữa giờ đếm và mốc chốt, cộng combo tách lẻ.
 * Đợt mở giữ ảnh chụp tồn sổ lúc mở; chốt đợt thì đóng băng thêm định nghĩa combo.
 *
 * Đếm mù: màn Đếm kho chỉ được dùng manHinhDem(), demLaiCuaToi(), raVao() và các hàm ghi.
 */
class DotKiem
{
    public const DANG_MO = 'mo';

    public const DA_CHOT = 'chot';

    public const TRANG_THAI = [self::DANG_MO => ['Đang mở', 'warning'], self::DA_CHOT => ['Đã chốt', 'success']];

    /** Ngưỡng làm nổi bật (giả định). */
    public const NGUONG_CHENH_LON = 5;

    /** Combo đóng sẵn được đếm ở khu này. */
    public const KHU_COMBO = 'A';

    public const LY_DO_CHENH = [
        'Đếm sai',
        'Đếm trùng hoặc bỏ sót khu',
        'Hàng di chuyển giữa lúc đếm và mốc chốt',
        'Phiếu xuất ghi thiếu hoặc thừa',
        'Chuyển khu thiếu một đầu',
        'Chưa rõ nguyên nhân',
        'Khác',
    ];

    /** khóa trạng thái dòng chênh => [nhãn, màu] */
    public const TRANG_THAI_DONG = [
        'dang_dem_lai' => ['Đang đếm lại', 'info'],
        'chua_dem' => ['Chưa đếm', 'gray'],
        'dang_dem' => ['Đang đếm', 'gray'],
        'mot_phan' => ['Đếm một phần', 'gray'],
        'khop' => ['Khớp', 'success'],
        'da_dieu_chinh' => ['Đã điều chỉnh', 'success'],
        'cho_duyet' => ['Chờ duyệt', 'warning'],
        'co_ly_do' => ['Đã ghi lý do', 'warning'],
        'da_dem_lai' => ['Đã đếm lại', 'info'],
        'cho_xu_ly' => ['Chờ xử lý', 'danger'],
    ];

    // ---------------------------------------------------------------- số nhập

    /**
     * Tính biểu thức thùng như trên phiếu giấy, ví dụ "3x224+1x462". Không dùng eval.
     * Nhận x, X, × hoặc * làm dấu nhân. Ô trống tính là 0, sai cú pháp trả về null.
     */
    public static function tinhThung(mixed $bieuThuc): ?int
    {
        $chuoi = trim((string) $bieuThuc);

        if ($chuoi === '') {
            return 0;
        }

        if (strlen($chuoi) > 120) {
            return null;
        }

        $chuoi = str_replace(['×', 'X', '*'], 'x', $chuoi);
        $chuoi = preg_replace('/\s*([x+])\s*/', '$1', $chuoi);

        if (preg_match('/\A\d{1,4}(?:x\d{1,4})?(?:\+\d{1,4}(?:x\d{1,4})?)*\z/', $chuoi) !== 1) {
            return null;
        }

        $tong = 0;

        foreach (explode('+', $chuoi) as $hang) {
            $tong += array_product(array_map('intval', explode('x', $hang)));
        }

        return $tong;
    }

    /** Số lẻ và số bộ: số nguyên không âm. Ô trống tính là 0, sai trả về null. */
    public static function tinhSoLe(mixed $so): ?int
    {
        $chuoi = trim((string) $so);

        if ($chuoi === '') {
            return 0;
        }

        return preg_match('/\A\d{1,5}\z/', $chuoi) === 1 ? (int) $chuoi : null;
    }

    private static function chuanGio(mixed $gio): string
    {
        $gio = substr(trim((string) $gio), 0, 5);

        if (preg_match('/\A(?:[01]\d|2[0-3]):[0-5]\d\z/', $gio) !== 1) {
            throw new LoiNghiepVu('Nhập giờ dạng HH:MM.');
        }

        return $gio;
    }

    // ---------------------------------------------------------------- đợt

    /** Dữ liệu thô của một đợt, CÓ tồn sổ: không đưa vào màn Đếm kho. */
    public static function tim(string $id): ?array
    {
        return KhoTam::lay('dot_kiem')[$id] ?? null;
    }

    private static function canCo(string $id): array
    {
        return self::tim($id) ?? throw new LoiNghiepVu('Không có đợt kiểm này.');
    }

    private static function canMo(string $id): array
    {
        $dot = self::canCo($id);

        if ($dot['trang_thai'] !== self::DANG_MO) {
            throw new LoiNghiepVu("{$dot['ten']} đã chốt.");
        }

        return $dot;
    }

    private static function ghiDot(array $dot): void
    {
        $tatCa = KhoTam::lay('dot_kiem');
        $tatCa[$dot['id']] = $dot;
        KhoTam::dat('dot_kiem', $tatCa);
    }

    /** Danh sách đợt, mới nhất trước. Không có số liệu tồn nên dùng được cho mọi vai. */
    public static function tatCa(): Collection
    {
        return collect(KhoTam::lay('dot_kiem'))
            ->sortByDesc('moc')
            ->map(function (array $d): array {
                $tienDo = self::tienDo($d['id']);

                return [
                    'id' => $d['id'], 'ten' => $d['ten'], 'ngay' => $d['ngay'], 'moc' => $d['moc'],
                    'trang_thai' => $d['trang_thai'],
                    'ten_trang_thai' => self::TRANG_THAI[$d['trang_thai']][0],
                    'mau' => self::TRANG_THAI[$d['trang_thai']][1],
                    'so_khu_da_nop' => $tienDo['da_nop'],
                    'so_khu' => $tienDo['tong'],
                    'chot' => $d['chot'] === null ? null : $d['chot'] + ['ten_nguoi' => NguoiDung::ten($d['chot']['nguoi'])],
                ];
            });
    }

    /** @return array<string, string> */
    public static function chonDot(): array
    {
        return self::tatCa()->map(fn (array $d): string => "{$d['ten']} · {$d['ten_trang_thai']}")->all();
    }

    public static function dangMo(): ?array
    {
        return collect(KhoTam::lay('dot_kiem'))->firstWhere('trang_thai', self::DANG_MO);
    }

    /** Đợt nên xem mặc định: đợt đang mở, nếu không có thì đợt mới nhất. */
    public static function macDinh(): ?string
    {
        return self::dangMo()['id'] ?? self::tatCa()->keys()->first();
    }

    /** @return array{da_nop: int, tong: int, khu: array<string, bool>} */
    public static function tienDo(string $id): array
    {
        $dot = self::canCo($id);
        $khu = [];

        foreach (array_keys($dot['khu']) as $ma) {
            $khu[$ma] = ($dot['nop'][$ma] ?? []) !== [];
        }

        return ['da_nop' => count(array_filter($khu)), 'tong' => count($khu), 'khu' => $khu];
    }

    public static function lyDoKhongMo(): ?string
    {
        $mo = self::dangMo();

        return match (true) {
            ! Quyen::co('quan_ly_dot') => 'Chỉ Admin được mở đợt kiểm.',
            $mo !== null => "Chốt {$mo['ten']} trước khi mở đợt mới.",
            default => null,
        };
    }

    /**
     * Mở đợt mới cho hôm nay: chụp tồn sổ lúc mở và danh sách sản phẩm đang dùng của các khu đã chọn.
     *
     * @param  list<string>  $khu
     */
    public static function mo(string $ten, string $gioMoc, array $khu): string
    {
        Quyen::yeuCau('quan_ly_dot');

        if (($loi = self::lyDoKhongMo()) !== null) {
            throw new LoiNghiepVu($loi);
        }

        $ten = trim($ten);

        if ($ten === '' || mb_strlen($ten) > 60) {
            throw new LoiNghiepVu('Tên đợt dài 1 đến 60 ký tự.');
        }

        $gioMoc = self::chuanGio($gioMoc);
        $tatCaKhu = DanhMuc::khu();

        if ($khu === [] || array_diff($khu, array_keys($tatCaKhu)) !== []) {
            throw new LoiNghiepVu('Chọn ít nhất một khu.');
        }

        $dangDung = DanhMuc::sanPham(false)->keys()->all();
        $khuDot = [];

        foreach ($tatCaKhu as $ma => $k) {
            if (in_array($ma, $khu, true)) {
                $khuDot[$ma] = array_values(array_intersect($k['san_pham'], $dangDung));
            }
        }

        $trongDot = array_values(array_unique(array_merge(...array_values($khuDot))));

        if ($trongDot === []) {
            throw new LoiNghiepVu('Các khu đã chọn chưa có sản phẩm.');
        }

        // Sản phẩm còn nằm ở khu không tham gia thì không so được với tổng tồn.
        $motPhan = [];

        foreach (array_diff_key($tatCaKhu, $khuDot) as $k) {
            $motPhan = [...$motPhan, ...array_intersect($k['san_pham'], $trongDot)];
        }

        $truoc = collect(KhoTam::lay('dot_kiem'))->where('trang_thai', self::DA_CHOT)->sortByDesc('moc')->first();
        $chenhTruoc = $truoc === null ? [] : self::tinhBang($truoc['id'])->map(fn (array $r): ?int => $r['chenh'])->all();
        $ton = SoCai::tonTatCa();
        $luc = DongHo::bayGio();
        $so = KhoTam::soMoi('dot');
        $id = 'DK-'.substr(DongHo::HOM_NAY, 8, 2).substr(DongHo::HOM_NAY, 5, 2).($so > 1 ? "-{$so}" : '');

        self::ghiDot([
            'id' => $id, 'ten' => $ten, 'ngay' => DongHo::HOM_NAY, 'moc' => DongHo::HOM_NAY." {$gioMoc}",
            'trang_thai' => self::DANG_MO, 'mo' => ['nguoi' => NguoiDung::hienTaiId(), 'luc' => $luc], 'chot' => null,
            'khu' => $khuDot,
            'ton_so' => array_intersect_key($ton, array_flip($trongDot)),
            'lan_truoc' => array_intersect_key($chenhTruoc, array_flip($trongDot)),
            'mot_phan' => array_values(array_unique($motPhan)),
            'nop' => [], 'dem_lai' => [], 'ra_vao' => [], 'ly_do' => [], 'nhap' => [], 'combo_chot' => null,
        ]);

        NhatKy::ghi('Đợt kiểm', $ten, 'Mở đợt', null, 'Khu '.implode(', ', array_keys($khuDot))." · mốc {$gioMoc}", '', $luc);

        return $id;
    }

    // ---------------------------------------------------------------- màn đếm (đếm mù)

    /**
     * Mọi thứ màn Đếm kho cần cho người đang dùng. Không bao giờ chứa tồn sổ, mức chênh
     * hay số đếm của người khác. null khi không có đợt đang mở.
     */
    public static function manHinhDem(?string $dotId = null): ?array
    {
        $dot = $dotId === null ? self::dangMo() : self::tim($dotId);

        if ($dot === null) {
            return null;
        }

        $toi = NguoiDung::hienTaiId();
        $tatCaKhu = DanhMuc::khu();
        $khu = [];

        foreach ($dot['khu'] as $ma => $sanPham) {
            $lanNop = $dot['nop'][$ma] ?? [];
            $moiNhat = $lanNop === [] ? null : end($lanNop);
            $cuaToi = $moiNhat !== null && $moiNhat['nguoi'] === $toi;
            $nop = null;

            if ($moiNhat !== null) {
                $nop = [
                    'lan' => $moiNhat['lan'], 'nguoi' => $moiNhat['nguoi'], 'ten_nguoi' => NguoiDung::ten($moiNhat['nguoi']),
                    'gio_dem' => $moiNhat['gio_dem'], 'luc_nop' => $moiNhat['luc_nop'], 'bu_giay' => $moiNhat['bu_giay'],
                    'cua_toi' => $cuaToi,
                    // Số mẫu điền tự động suy từ tồn sổ nên không bao giờ hiện lại ở màn đếm.
                    'so_dem' => $cuaToi && ! $moiNhat['mau'] ? $moiNhat['so_dem'] : null,
                    'combo' => $cuaToi && ! $moiNhat['mau'] ? $moiNhat['combo'] : null,
                ];
            }

            $khu[$ma] = [
                'ma' => $ma,
                'ten' => $tatCaKhu[$ma]['ten'] ?? "Khu {$ma}",
                'mo_ta' => $tatCaKhu[$ma]['mo_ta'] ?? '',
                'san_pham' => $sanPham,
                'da_nop' => $nop !== null,
                'nop' => $nop,
                'nhap' => $dot['nhap'][$toi][$ma] ?? null,
                'ly_do_khong_nop' => self::lyDoKhongNop($dot['id'], $ma),
                'duoc_nop' => self::lyDoKhongNop($dot['id'], $ma) === null,
            ];
        }

        return [
            'dot' => [
                'id' => $dot['id'], 'ten' => $dot['ten'], 'ngay' => $dot['ngay'], 'moc' => $dot['moc'],
                'dang_mo' => $dot['trang_thai'] === self::DANG_MO,
            ],
            'khu' => $khu,
            'combo' => isset($dot['khu'][self::KHU_COMBO]) ? DanhMuc::chonCombo() : [],
            'da_nop' => count(array_filter($khu, fn (array $k): bool => $k['da_nop'])),
            'tong_khu' => count($khu),
        ];
    }

    /** Lưu nháp của người đang dùng cho một khu. Nháp tự lưu liên tục nên không ghi lịch sử. */
    public static function luuNhap(string $dotId, string $khu, array $duLieu): void
    {
        Quyen::yeuCau('dem_kho');
        $dot = self::canMo($dotId);
        self::canKhu($dot, $khu);

        $dot['nhap'][NguoiDung::hienTaiId()][$khu] = $duLieu;
        self::ghiDot($dot);
    }

    public static function nhap(string $dotId, string $khu): ?array
    {
        return self::tim($dotId)['nhap'][NguoiDung::hienTaiId()][$khu] ?? null;
    }

    public static function xoaNhap(string $dotId, string $khu): void
    {
        Quyen::yeuCau('dem_kho');
        $dot = self::canMo($dotId);

        unset($dot['nhap'][NguoiDung::hienTaiId()][$khu]);
        self::ghiDot($dot);
    }

    private static function canKhu(array $dot, string $khu): void
    {
        if (! isset($dot['khu'][$khu])) {
            throw new LoiNghiepVu("Khu {$khu} không thuộc đợt này.");
        }
    }

    /** Lý do người đang dùng không nộp được khu này. Ai nộp trước thì giữ khu đó. */
    public static function lyDoKhongNop(string $dotId, string $khu): ?string
    {
        $dot = self::tim($dotId);

        if ($dot === null || ! isset($dot['khu'][$khu])) {
            return "Khu {$khu} không thuộc đợt này.";
        }

        if ($dot['trang_thai'] !== self::DANG_MO) {
            return "{$dot['ten']} đã chốt.";
        }

        if (! Quyen::co('dem_kho')) {
            return 'Bạn không có quyền đếm kho.';
        }

        $lanNop = $dot['nop'][$khu] ?? [];

        if ($lanNop !== [] && end($lanNop)['nguoi'] !== NguoiDung::hienTaiId()) {
            return "Khu {$khu} do ".NguoiDung::ten(end($lanNop)['nguoi']).' nộp. Cần đếm lại thì Admin gửi yêu cầu.';
        }

        return null;
    }

    /**
     * Kiểm dữ liệu nhập của một khu mà chưa lưu.
     *
     * @param  array<string, array{thung?: mixed, le?: mixed}>  $soDem
     * @param  array<string, mixed>  $combo
     * @return array{loi: array<string, string>, de_trong: list<string>, tat_ca_trong: bool}
     *                                                                                       khóa lỗi: "<sp>.thung", "<sp>.le", "combo.<id>"; 'de_trong' là tên dòng chưa nhập
     */
    public static function kiemTraSoDem(string $dotId, string $khu, array $soDem, array $combo = []): array
    {
        $dot = self::canCo($dotId);
        self::canKhu($dot, $khu);

        $loi = [];
        $trong = [];
        $tong = 0;

        foreach ($dot['khu'][$khu] as $sp) {
            $thung = $soDem[$sp]['thung'] ?? null;
            $le = $soDem[$sp]['le'] ?? null;
            $tong++;

            if (self::tinhThung($thung) === null) {
                $loi["{$sp}.thung"] = 'Sai cú pháp. Chỉ dùng số, x (hoặc *) và +, ví dụ 3x224+1x462.';
            }

            if (self::tinhSoLe($le) === null) {
                $loi["{$sp}.le"] = 'Chỉ nhập số nguyên từ 0 trở lên.';
            }

            if (blank($thung) && blank($le)) {
                $trong[] = DanhMuc::ten($sp);
            }
        }

        if ($khu === self::KHU_COMBO) {
            foreach (DanhMuc::chonCombo() as $id => $ten) {
                $tong++;

                if (self::tinhSoLe($combo[$id] ?? null) === null) {
                    $loi["combo.{$id}"] = 'Chỉ nhập số nguyên từ 0 trở lên.';
                }

                if (blank($combo[$id] ?? null)) {
                    $trong[] = "{$ten} (bộ)";
                }
            }
        }

        return ['loi' => $loi, 'de_trong' => $trong, 'tat_ca_trong' => count($trong) === $tong];
    }

    /**
     * Nộp số một khu. Lần nộp sau của cùng người được lưu thêm, không đè lần cũ.
     *
     * @return int lần thứ mấy
     */
    public static function nopKhu(
        string $dotId,
        string $khu,
        mixed $gioDem,
        array $soDem,
        array $combo = [],
        bool $dongTrongLaKhong = false,
        bool $nhapBuTuGiay = false,
    ): int {
        Quyen::yeuCau('dem_kho');
        $dot = self::canMo($dotId);
        self::canKhu($dot, $khu);

        if (($loi = self::lyDoKhongNop($dotId, $khu)) !== null) {
            throw new LoiNghiepVu($loi);
        }

        $gioDem = self::chuanGio($gioDem);
        $kiem = self::kiemTraSoDem($dotId, $khu, $soDem, $combo);

        if ($kiem['loi'] !== []) {
            throw new LoiNghiepVu("Khu {$khu} còn ".count($kiem['loi']).' ô cần sửa.');
        }

        if ($kiem['tat_ca_trong']) {
            throw new LoiNghiepVu("Khu {$khu} chưa nhập dòng nào.");
        }

        if ($kiem['de_trong'] !== [] && ! $dongTrongLaKhong) {
            throw new LoiNghiepVu('Còn để trống: '.implode(', ', $kiem['de_trong']).'.');
        }

        return self::ghiLanNop($dot, $khu, $gioDem, $soDem, $combo, $nhapBuTuGiay, false);
    }

    private static function ghiLanNop(array $dot, string $khu, string $gioDem, array $soDem, array $combo, bool $buGiay, bool $mau): int
    {
        $luc = DongHo::bayGio();
        $nguoi = NguoiDung::hienTaiId();
        $so = [];

        foreach ($dot['khu'][$khu] as $sp) {
            $thung = trim((string) ($soDem[$sp]['thung'] ?? ''));
            $le = trim((string) ($soDem[$sp]['le'] ?? ''));
            $so[$sp] = ['thung' => $thung, 'le' => $le, 'tong' => self::tinhThung($thung) + self::tinhSoLe($le)];
        }

        $soBo = [];

        if ($khu === self::KHU_COMBO) {
            foreach (array_keys(DanhMuc::chonCombo()) as $id) {
                $soBo[$id] = (int) self::tinhSoLe($combo[$id] ?? null);
            }
        }

        $lan = count($dot['nop'][$khu] ?? []) + 1;
        $dot['nop'][$khu][] = [
            'stt' => KhoTam::soMoi('nop'), 'lan' => $lan, 'nguoi' => $nguoi, 'gio_dem' => $gioDem,
            'ngay_dem' => $dot['ngay'] < DongHo::HOM_NAY ? DongHo::HOM_NAY : $dot['ngay'],
            'luc_nop' => $luc, 'so_dem' => $so, 'combo' => $soBo, 'bu_giay' => $buGiay, 'mau' => $mau,
        ];
        unset($dot['nhap'][$nguoi][$khu]);
        self::ghiDot($dot);

        NhatKy::ghi(
            'Đợt kiểm', "{$dot['ten']} · khu {$khu}", 'Nộp số đếm', null,
            "Lần {$lan} · giờ đếm {$gioDem}", $mau ? 'Điền số mẫu' : ($buGiay ? 'Nhập bù từ phiếu giấy' : ''), $luc,
        );

        return $lan;
    }

    // ---------------------------------------------------------------- đếm lại

    /**
     * Giao đếm lại một sản phẩm ở một hoặc nhiều khu. Người đếm chỉ thấy tên sản phẩm và khu.
     *
     * @param  list<string>  $cacKhu
     * @return list<string> mã yêu cầu
     */
    public static function yeuCauDemLai(string $dotId, string $sp, array $cacKhu, string $nguoi): array
    {
        Quyen::yeuCau('quan_ly_dot');
        $dot = self::canMo($dotId);

        if ($cacKhu === []) {
            throw new LoiNghiepVu('Chọn khu cần đếm lại.');
        }

        foreach ($cacKhu as $khu) {
            if (! in_array($sp, $dot['khu'][$khu] ?? [], true)) {
                throw new LoiNghiepVu(DanhMuc::ten($sp)." không thuộc khu {$khu} của đợt này.");
            }

            $dangCho = collect($dot['dem_lai'])->contains(fn (array $y): bool => $y['sp'] === $sp && $y['khu'] === $khu && $y['trang_thai'] === 'cho');

            if ($dangCho) {
                throw new LoiNghiepVu("Khu {$khu} đang chờ đếm lại sản phẩm này.");
            }
        }

        if (! Quyen::co('dem_kho', $nguoi)) {
            throw new LoiNghiepVu('Chọn người đếm lại đang dùng.');
        }

        $luc = DongHo::bayGio();
        $ids = [];

        foreach ($cacKhu as $khu) {
            $id = sprintf('DL%03d', KhoTam::soMoi('dem_lai'));
            $dot['dem_lai'][$id] = [
                'id' => $id, 'sp' => $sp, 'khu' => $khu, 'nguoi' => $nguoi, 'trang_thai' => 'cho',
                'yeu_cau_boi' => NguoiDung::hienTaiId(), 'yeu_cau_luc' => $luc, 'ket_qua' => null,
            ];
            $ids[] = $id;
        }

        self::ghiDot($dot);
        NhatKy::ghi('Đợt kiểm', "{$dot['ten']} · ".DanhMuc::ten($sp), 'Yêu cầu đếm lại', null, 'Khu '.implode(', ', $cacKhu).' · '.NguoiDung::ten($nguoi), '', $luc);

        return $ids;
    }

    public static function huyDemLai(string $dotId, string $id): void
    {
        Quyen::yeuCau('quan_ly_dot');
        $dot = self::canMo($dotId);

        if (($dot['dem_lai'][$id]['trang_thai'] ?? null) !== 'cho') {
            throw new LoiNghiepVu('Yêu cầu này không còn chờ.');
        }

        $dot['dem_lai'][$id]['trang_thai'] = 'huy';
        self::ghiDot($dot);
        NhatKy::ghi('Đợt kiểm', "{$dot['ten']} · ".DanhMuc::ten($dot['dem_lai'][$id]['sp']), 'Yêu cầu đếm lại', 'Đang chờ', 'Đã huỷ');
    }

    /** Việc đếm lại đang chờ của một người. Không có con số nào. */
    public static function demLaiCuaToi(?string $nguoi = null): Collection
    {
        $nguoi ??= NguoiDung::hienTaiId();
        $dot = self::dangMo();

        return collect($dot['dem_lai'] ?? [])
            ->filter(fn (array $y): bool => $y['trang_thai'] === 'cho' && $y['nguoi'] === $nguoi)
            ->map(fn (array $y): array => [
                'id' => $y['id'], 'dot' => $dot['id'], 'ten_dot' => $dot['ten'], 'sp' => $y['sp'], 'ten_sp' => DanhMuc::ten($y['sp']),
                'khu' => $y['khu'], 'ten_khu' => DanhMuc::khu()[$y['khu']]['ten'] ?? "Khu {$y['khu']}",
                'yeu_cau_luc' => $y['yeu_cau_luc'],
            ]);
    }

    /** Mọi yêu cầu đếm lại của một đợt, kèm kết quả (màn của Admin). */
    public static function demLaiCua(string $dotId): Collection
    {
        Quyen::yeuCau('xem_chenh');

        return collect(self::canCo($dotId)['dem_lai'])->map(fn (array $y): array => $y + [
            'ten_sp' => DanhMuc::ten($y['sp']),
            'ten_nguoi' => NguoiDung::ten($y['nguoi']),
            'ten_trang_thai' => ['cho' => 'Đang chờ', 'da_nop' => 'Đã nộp', 'huy' => 'Đã huỷ'][$y['trang_thai']],
        ]);
    }

    public static function nopDemLai(string $dotId, string $id, mixed $thung, mixed $le, mixed $gioDem): void
    {
        Quyen::yeuCau('dem_kho');
        $dot = self::canMo($dotId);
        $y = $dot['dem_lai'][$id] ?? null;

        if ($y === null || $y['trang_thai'] !== 'cho') {
            throw new LoiNghiepVu('Yêu cầu đếm lại này không còn chờ.');
        }

        if ($y['nguoi'] !== NguoiDung::hienTaiId()) {
            throw new LoiNghiepVu('Yêu cầu này giao cho người khác.');
        }

        if (blank($thung) && blank($le)) {
            throw new LoiNghiepVu('Nhập số đếm. Không có hàng thì nhập 0.');
        }

        $soThung = self::tinhThung($thung);
        $soLe = self::tinhSoLe($le);

        if ($soThung === null || $soLe === null) {
            throw new LoiNghiepVu('Số đếm sai cú pháp.');
        }

        $gioDem = self::chuanGio($gioDem);
        $luc = DongHo::bayGio();
        $dot['dem_lai'][$id]['trang_thai'] = 'da_nop';
        $dot['dem_lai'][$id]['ket_qua'] = [
            'stt' => KhoTam::soMoi('nop'), 'thung' => trim((string) $thung), 'le' => trim((string) $le),
            'tong' => $soThung + $soLe, 'gio_dem' => $gioDem,
            'ngay_dem' => $dot['ngay'] < DongHo::HOM_NAY ? DongHo::HOM_NAY : $dot['ngay'],
            'luc_nop' => $luc,
        ];
        self::ghiDot($dot);

        NhatKy::ghi('Đợt kiểm', "{$dot['ten']} · ".DanhMuc::ten($y['sp'])." · khu {$y['khu']}", 'Nộp đếm lại', null, "Giờ đếm {$gioDem}", '', $luc);
    }

    // ---------------------------------------------------------------- hàng ra, vào

    /** Dòng hàng ra vào của một đợt (không phải tồn sổ nên mọi vai xem được). */
    public static function raVao(string $dotId): Collection
    {
        $dot = self::canCo($dotId);

        return collect($dot['ra_vao'])
            ->map(fn (array $r): array => $r + [
                'ten_sp' => DanhMuc::ten($r['sp']),
                'ten_nguoi' => NguoiDung::ten($r['nguoi']),
                'sau_moc' => "{$r['ngay']} {$r['gio']}" > $dot['moc'],
                'duoc_bo' => self::lyDoKhongBoRaVao($dotId, $r['id']) === null,
            ])
            ->sortBy(fn (array $r): string => "{$r['ngay']} {$r['gio']} {$r['id']}");
    }

    /**
     * Danh sách hiển thị: một dòng cho mỗi lượt (chuyển giữa hai khu chỉ là một dòng có đầu đi và đầu nhận).
     *
     * @return Collection<string, array{id: string, gio: string, ten_sp: string, so: int, tu: ?string, den: ?string, ly_do: string, ten_nguoi: string, duoc_bo: bool, sau_moc: bool}>
     */
    public static function luotRaVao(string $dotId): Collection
    {
        return self::raVao($dotId)
            ->groupBy(fn (array $r): string => $r['nhom'] ?? $r['id'])
            ->map(function (Collection $nhom): array {
                $a = $nhom->sortBy('id')->first();
                $ra = $a['so_luong'] < 0;

                return [
                    'id' => $a['id'], 'gio' => $a['gio'], 'ten_sp' => $a['ten_sp'], 'so' => abs($a['so_luong']),
                    'tu' => $ra ? $a['khu'] : ($a['doi_tac'] ?? null),
                    'den' => $ra ? ($a['doi_tac'] ?? null) : $a['khu'],
                    'ly_do' => $a['ly_do'] ?? '', 'ten_nguoi' => $a['ten_nguoi'], 'duoc_bo' => $a['duoc_bo'], 'sau_moc' => $a['sau_moc'],
                    'hai_dau' => $nhom->count() > 1,
                ];
            })
            ->values();
    }

    /** Lý do hàng ra khỏi kho, hoặc vào kho từ ngoài (khi không chuyển giữa hai khu). */
    public const LY_DO_RA_NGOAI = ['Xuất đơn', 'Quà, mẫu, KOC', 'Gửi kho sàn', 'Hỏng, bể', 'Khác'];

    public const LY_DO_VAO_NGOAI = ['Nhập hàng', 'Hàng hoàn', 'Khác'];

    /**
     * Ghi hàng lấy ra (số âm) hoặc cho vào (số dương) một khu sau giờ đếm khu đó.
     *
     * - Chuyển giữa hai khu ($khuKia là khu kia): ghi một lượt, kho tự thêm đầu đối diện cho khu kia
     *   nếu khu kia cũng nằm trong đợt. Khu kia đã đếm hay chưa thì bảng chênh đều tự bù đúng.
     * - Ra khỏi kho hoặc vào từ ngoài ($khuKia null): phải có lý do. Chỉ một đầu, vì khu kia là bên ngoài.
     *
     * @param  ?string  $ngay  mặc định là ngày của đợt (giờ nhập là giờ trong ngày đếm)
     * @return string mã lượt (hai đầu của một lượt chuyển cùng mã nhóm)
     */
    public static function ghiRaVao(string $dotId, string $khu, string $sp, mixed $soLuong, mixed $gio, ?string $ngay = null, ?string $khuKia = null, string $lyDo = ''): string
    {
        Quyen::yeuCau('dem_kho');
        $dot = self::canMo($dotId);
        self::canKhu($dot, $khu);

        if (! in_array($sp, $dot['khu'][$khu], true)) {
            throw new LoiNghiepVu(DanhMuc::ten($sp)." không thuộc khu {$khu} của đợt này.");
        }

        $so = filter_var($soLuong, FILTER_VALIDATE_INT);

        if ($so === false || $so === 0 || abs($so) > 100000) {
            throw new LoiNghiepVu('Số lượng là số nguyên khác 0.');
        }

        $gio = self::chuanGio($gio);
        $ngay ??= $dot['ngay'];

        if ($ngay < $dot['ngay'] || $ngay > DongHo::HOM_NAY) {
            throw new LoiNghiepVu('Ngày ra vào phải từ ngày đếm đến hôm nay.');
        }

        $lyDo = trim($lyDo);
        $khuKia = blank($khuKia) ? null : $khuKia;

        if ($khuKia === null) {
            if (! in_array($lyDo, $so < 0 ? self::LY_DO_RA_NGOAI : self::LY_DO_VAO_NGOAI, true)) {
                throw new LoiNghiepVu($so < 0 ? 'Chọn lý do hàng ra khỏi kho.' : 'Chọn nguồn hàng vào kho.');
            }
        } else {
            if (! isset(DanhMuc::khu()[$khuKia]) || $khuKia === $khu) {
                throw new LoiNghiepVu('Chọn khu khác với khu này.');
            }

            if (isset($dot['khu'][$khuKia]) && ! in_array($sp, $dot['khu'][$khuKia], true)) {
                throw new LoiNghiepVu(DanhMuc::ten($sp)." không thuộc khu {$khuKia} của đợt này.");
            }

            $lyDo = 'Chuyển khu';
        }

        $luc = DongHo::bayGio();
        $nguoi = NguoiDung::hienTaiId();
        $nhom = sprintf('RV%03d', KhoTam::soMoi('ra_vao'));
        $dau = fn (string $k, int $soDau, ?string $doiTac): array => [
            'id' => $nhom.($k === $khu ? '' : '-2'), 'nhom' => $nhom, 'ngay' => $ngay, 'gio' => $gio, 'khu' => $k, 'sp' => $sp,
            'so_luong' => $soDau, 'doi_tac' => $doiTac, 'ly_do' => $lyDo, 'nguoi' => $nguoi, 'luc' => $luc,
        ];

        $dot['ra_vao'][$nhom] = $dau($khu, $so, $khuKia);

        // Khu kia cũng đang đếm: thêm đầu đối diện để bảng chênh bù đúng cho cả hai khu.
        if ($khuKia !== null && isset($dot['khu'][$khuKia])) {
            $dot['ra_vao']["{$nhom}-2"] = $dau($khuKia, -$so, $khu);
        }

        self::ghiDot($dot);

        $mo = $khuKia === null
            ? SoCai::dauSo($so)." · {$lyDo}"
            : ($so < 0 ? "khu {$khu} → khu {$khuKia}" : "khu {$khuKia} → khu {$khu}").' · '.number_format(abs($so), 0, ',', '.');
        NhatKy::ghi('Đợt kiểm', "{$dot['ten']} · ".DanhMuc::ten($sp), $khuKia === null ? 'Hàng ra, vào' : 'Chuyển khu khi đếm', null, "{$mo} lúc {$gio}", '', $luc);

        return $nhom;
    }

    public static function lyDoKhongBoRaVao(string $dotId, string $id): ?string
    {
        $dot = self::tim($dotId);
        $r = $dot['ra_vao'][$id] ?? null;

        return match (true) {
            $r === null => 'Không có dòng này.',
            $dot['trang_thai'] !== self::DANG_MO => "{$dot['ten']} đã chốt.",
            $r['nguoi'] !== NguoiDung::hienTaiId() => 'Chỉ người ghi được bỏ dòng.',
            default => null,
        };
    }

    public static function boRaVao(string $dotId, string $id): void
    {
        Quyen::yeuCau('dem_kho');
        $dot = self::canMo($dotId);

        if (($loi = self::lyDoKhongBoRaVao($dotId, $id)) !== null) {
            throw new LoiNghiepVu($loi);
        }

        $r = $dot['ra_vao'][$id];
        $nhom = $r['nhom'] ?? $id;

        // Bỏ cả hai đầu của một lượt chuyển.
        foreach ($dot['ra_vao'] as $k => $d) {
            if (($d['nhom'] ?? $k) === $nhom) {
                unset($dot['ra_vao'][$k]);
            }
        }

        self::ghiDot($dot);

        NhatKy::ghi('Đợt kiểm', "{$dot['ten']} · khu {$r['khu']} · ".DanhMuc::ten($r['sp']), 'Hàng ra, vào', SoCai::dauSo($r['so_luong'])." lúc {$r['gio']}", 'Bỏ dòng ghi nhầm');
    }

    // ---------------------------------------------------------------- bảng chênh

    /** Lượng cần cộng vào một số đếm để ra số tại mốc chốt. */
    private static function buRaVao(array $dot, string $khu, string $sp, array $lan): int
    {
        $lucDem = "{$lan['ngay_dem']} {$lan['gio_dem']}";
        $bu = 0;

        foreach ($dot['ra_vao'] as $r) {
            if ($r['khu'] !== $khu || $r['sp'] !== $sp) {
                continue;
            }

            $lucRaVao = "{$r['ngay']} {$r['gio']}";

            if ($lucRaVao > $lucDem && $lucRaVao <= $dot['moc']) {
                $bu += $r['so_luong'];
            } elseif ($lucRaVao > $dot['moc'] && $lucRaVao <= $lucDem) {
                $bu -= $r['so_luong'];
            }
        }

        return $bu;
    }

    private static function thucDemTu(array $dot, string $sp, array $dinhNghiaCombo): array
    {
        $theoKhu = [];

        foreach ($dot['khu'] as $khu => $sanPham) {
            if (! in_array($sp, $sanPham, true)) {
                continue;
            }

            $ungVien = null;
            $lanNop = $dot['nop'][$khu] ?? [];
            $moiNhat = $lanNop === [] ? null : end($lanNop);

            if ($moiNhat !== null && isset($moiNhat['so_dem'][$sp])) {
                $ungVien = ['tong' => $moiNhat['so_dem'][$sp]['tong'], 'tu_dem_lai' => false]
                    + array_intersect_key($moiNhat, array_flip(['stt', 'nguoi', 'gio_dem', 'ngay_dem', 'luc_nop']));
            }

            foreach ($dot['dem_lai'] as $y) {
                if ($y['sp'] === $sp && $y['khu'] === $khu && $y['trang_thai'] === 'da_nop'
                    && ($ungVien === null || $y['ket_qua']['stt'] > $ungVien['stt'])) {
                    $ungVien = ['tong' => $y['ket_qua']['tong'], 'tu_dem_lai' => true, 'nguoi' => $y['nguoi']]
                        + array_intersect_key($y['ket_qua'], array_flip(['stt', 'gio_dem', 'ngay_dem', 'luc_nop']));
                }
            }

            if ($ungVien === null) {
                $theoKhu[$khu] = null;

                continue;
            }

            $bu = self::buRaVao($dot, $khu, $sp, $ungVien);
            $theoKhu[$khu] = [
                'so_dem' => $ungVien['tong'], 'ra_vao' => $bu, 'tinh' => $ungVien['tong'] + $bu,
                'nguoi' => $ungVien['nguoi'], 'gio_dem' => $ungVien['gio_dem'], 'tu_dem_lai' => $ungVien['tu_dem_lai'],
            ];
        }

        $combo = 0;
        $chiTietCombo = [];
        $coCombo = isset($dot['khu'][self::KHU_COMBO])
            && collect($dinhNghiaCombo)->contains(fn (array $c): bool => isset($c['thanh_phan'][$sp]));
        $thieuCombo = false;

        if ($coCombo) {
            $lanA = $dot['nop'][self::KHU_COMBO] ?? [];

            if ($lanA === []) {
                $thieuCombo = true;
            } else {
                $tach = DanhMuc::tachCombo(end($lanA)['combo'], $dinhNghiaCombo);
                $combo = $tach['theo_sp'][$sp] ?? 0;
                $chiTietCombo = $tach['chi_tiet'][$sp] ?? [];
            }
        }

        $daDem = array_filter($theoKhu);
        $duKhu = $theoKhu !== [] && count($daDem) === count($theoKhu) && ! $thieuCombo;

        return [
            'theo_khu' => $theoKhu,
            'combo' => $combo,
            'chi_tiet_combo' => $chiTietCombo,
            'so_khu' => count($theoKhu),
            'so_khu_da_dem' => count($daDem),
            'du_khu' => $duKhu,
            'tong' => $daDem === [] && $combo === 0 ? null : array_sum(array_column($daDem, 'tinh')) + $combo,
        ];
    }

    private static function dinhNghiaCombo(array $dot): array
    {
        return $dot['combo_chot'] ?? KhoTam::lay('combo');
    }

    /** Số thực đếm của một sản phẩm và cách cộng ra nó. */
    public static function thucDem(string $dotId, string $sp): array
    {
        $dot = self::canCo($dotId);

        return self::thucDemTu($dot, $sp, self::dinhNghiaCombo($dot));
    }

    /** Combo đã đếm nhưng chưa rõ thành phần nên chưa tách. @return array<string, int> id combo => số bộ */
    public static function comboChuaTach(string $dotId): array
    {
        $dot = self::canCo($dotId);
        $lanA = $dot['nop'][self::KHU_COMBO] ?? [];

        return $lanA === [] ? [] : DanhMuc::tachCombo(end($lanA)['combo'], self::dinhNghiaCombo($dot))['chua_tach'];
    }

    /** Bảng chênh của một đợt (chỉ người được xem bảng chênh). Khóa là sản phẩm, theo thứ tự danh mục. */
    public static function bangChenh(string $dotId): Collection
    {
        Quyen::yeuCau('xem_chenh');

        return self::tinhBang($dotId);
    }

    private static function tinhBang(string $dotId): Collection
    {
        $dot = self::canCo($dotId);
        $combo = self::dinhNghiaCombo($dot);
        $deXuat = DeXuat::tatCa()->where('dot', $dotId)->groupBy('sp');
        $mo = $dot['trang_thai'] === self::DANG_MO;

        return DanhMuc::sanPham()->keys()
            ->filter(fn (string $sp): bool => isset($dot['ton_so'][$sp]))
            ->mapWithKeys(function (string $sp) use ($dot, $combo, $deXuat, $mo): array {
                $dem = self::thucDemTu($dot, $sp, $combo);
                $motPhan = in_array($sp, $dot['mot_phan'] ?? [], true);
                $chenh = $dem['du_khu'] && ! $motPhan ? $dem['tong'] - $dot['ton_so'][$sp] : null;
                $dx = $deXuat->get($sp, collect());
                $daDieuChinh = (int) $dx->where('trang_thai', DeXuat::DA_DUYET)->sum('so_luong');
                $choDuyet = $dx->where('trang_thai', DeXuat::CHO_DUYET);
                $conLech = $chenh === null ? null : $chenh - $daDieuChinh;
                $yeuCau = collect($dot['dem_lai'])->where('sp', $sp);
                $dangCho = $yeuCau->where('trang_thai', 'cho');
                $lyDo = $dot['ly_do'][$sp] ?? null;
                $lanTruoc = $dot['lan_truoc'][$sp] ?? null;

                $trangThai = match (true) {
                    $dangCho->isNotEmpty() => 'dang_dem_lai',
                    $dem['tong'] === null => 'chua_dem',
                    ! $dem['du_khu'] => 'dang_dem',
                    $motPhan => 'mot_phan',
                    $chenh === 0 && $daDieuChinh === 0 => 'khop',
                    $conLech === 0 => 'da_dieu_chinh',
                    $choDuyet->isNotEmpty() => 'cho_duyet',
                    $lyDo !== null => 'co_ly_do',
                    $yeuCau->where('trang_thai', 'da_nop')->isNotEmpty() => 'da_dem_lai',
                    default => 'cho_xu_ly',
                };

                return [$sp => $dem + [
                    'sp' => $sp,
                    'ten_sp' => DanhMuc::ten($sp),
                    'ton_so' => $dot['ton_so'][$sp],
                    'thuc_dem' => $dem['tong'],
                    'chenh' => $chenh,
                    'chenh_lon' => $chenh !== null && abs($chenh) >= self::NGUONG_CHENH_LON,
                    'lan_truoc' => $lanTruoc,
                    'thay_doi' => $chenh === null || $lanTruoc === null ? null : $chenh - $lanTruoc,
                    'da_dieu_chinh' => $daDieuChinh,
                    'con_lech' => $conLech,
                    'cho_duyet' => (int) $choDuyet->sum('so_luong'),
                    'de_xuat' => $dx->values()->all(),
                    'dem_lai_cho' => $dangCho->map(fn (array $y): array => [
                        'id' => $y['id'], 'khu' => $y['khu'], 'nguoi' => $y['nguoi'], 'ten_nguoi' => NguoiDung::ten($y['nguoi']),
                    ])->values()->all(),
                    'ly_do' => $lyDo,
                    'trang_thai' => $trangThai,
                    'ten_trang_thai' => self::TRANG_THAI_DONG[$trangThai][0],
                    'mau' => self::TRANG_THAI_DONG[$trangThai][1],
                    'ghi_chu_trang_thai' => match ($trangThai) {
                        'dang_dem_lai' => $dangCho->map(fn (array $y): string => "Khu {$y['khu']} · ".NguoiDung::ten($y['nguoi']))->implode(', '),
                        'dang_dem' => "{$dem['so_khu_da_dem']}/{$dem['so_khu']} khu",
                        'cho_duyet' => $choDuyet->pluck('ma')->implode(', '),
                        'da_dieu_chinh' => $dx->where('trang_thai', DeXuat::DA_DUYET)->pluck('ma')->implode(', '),
                        'co_ly_do' => $lyDo['loai'],
                        default => null,
                    },
                    'duoc_yeu_cau_dem_lai' => $mo,
                    'duoc_ghi_ly_do' => $mo && $chenh !== null && $chenh !== 0,
                    'duoc_de_xuat' => $chenh !== null && $conLech - (int) $choDuyet->sum('so_luong') !== 0,
                ]];
            });
    }

    /** @return array{tong: int, chua_xong: int, khop: int, du: int, tong_du: int, thieu: int, tong_thieu: int, chenh_lon: int, cho_xu_ly: int} */
    public static function tomTat(string $dotId): array
    {
        $bang = self::bangChenh($dotId);
        $du = $bang->filter(fn (array $r): bool => $r['chenh'] > 0);
        $thieu = $bang->filter(fn (array $r): bool => $r['chenh'] !== null && $r['chenh'] < 0);

        return [
            'tong' => $bang->count(),
            'chua_xong' => $bang->whereNull('chenh')->count(),
            'khop' => $bang->filter(fn (array $r): bool => $r['chenh'] === 0)->count(),
            'du' => $du->count(),
            'tong_du' => $du->sum('chenh'),
            'thieu' => $thieu->count(),
            'tong_thieu' => $thieu->sum('chenh'),
            'chenh_lon' => $bang->where('chenh_lon', true)->count(),
            'cho_xu_ly' => $bang->where('trang_thai', 'cho_xu_ly')->count(),
        ];
    }

    /** Dữ liệu cho hộp "Chi tiết" của một dòng chênh: số từng khu, mọi lần nộp, đếm lại, ra vào, sổ kho. */
    public static function chiTietSanPham(string $dotId, string $sp): array
    {
        $dong = self::bangChenh($dotId)[$sp] ?? throw new LoiNghiepVu('Sản phẩm không thuộc đợt này.');
        $dot = self::canCo($dotId);
        $lanNop = [];

        foreach (array_keys($dong['theo_khu']) as $khu) {
            foreach ($dot['nop'][$khu] ?? [] as $n) {
                $lanNop[] = [
                    'khu' => $khu, 'lan' => $n['lan'], 'loai' => 'Nộp khu', 'nguoi' => $n['nguoi'],
                    'ten_nguoi' => NguoiDung::ten($n['nguoi']), 'gio_dem' => $n['gio_dem'], 'luc_nop' => $n['luc_nop'],
                    'thung' => $n['so_dem'][$sp]['thung'] ?? '', 'le' => $n['so_dem'][$sp]['le'] ?? '',
                    'tong' => $n['so_dem'][$sp]['tong'] ?? null,
                ];
            }
        }

        foreach ($dot['dem_lai'] as $y) {
            if ($y['sp'] === $sp && $y['ket_qua'] !== null) {
                $lanNop[] = [
                    'khu' => $y['khu'], 'lan' => null, 'loai' => 'Đếm lại', 'nguoi' => $y['nguoi'],
                    'ten_nguoi' => NguoiDung::ten($y['nguoi']), 'gio_dem' => $y['ket_qua']['gio_dem'], 'luc_nop' => $y['ket_qua']['luc_nop'],
                    'thung' => $y['ket_qua']['thung'], 'le' => $y['ket_qua']['le'], 'tong' => $y['ket_qua']['tong'],
                ];
            }
        }

        usort($lanNop, fn (array $a, array $b): int => [$a['khu'], $a['luc_nop']] <=> [$b['khu'], $b['luc_nop']]);

        $truocDot = collect(KhoTam::lay('dot_kiem'))->where('moc', '<', $dot['moc'])->max('moc');
        $so = SoCai::loc(['sp' => $sp]);

        return [
            'dong' => $dong,
            'lan_nop' => $lanNop,
            'ra_vao' => self::raVao($dotId)->where('sp', $sp)->values()->all(),
            'so_truoc_moc' => $so->filter(fn (array $d): bool => $d['luc'] <= $dot['moc'] && ($truocDot === null || $d['luc'] > $truocDot))->values()->all(),
            'so_sau_moc' => $so->filter(fn (array $d): bool => $d['luc'] > $dot['moc'])->values()->all(),
            'tu_moc_truoc' => $truocDot,
        ];
    }

    public static function ghiLyDo(string $dotId, string $sp, string $loai, ?string $ghiChu = null): void
    {
        Quyen::yeuCau('quan_ly_dot');
        $dot = self::canMo($dotId);
        $dong = self::tinhBang($dotId)[$sp] ?? throw new LoiNghiepVu('Sản phẩm không thuộc đợt này.');

        if (! $dong['duoc_ghi_ly_do']) {
            throw new LoiNghiepVu('Chỉ ghi lý do cho dòng đã đếm đủ và có chênh.');
        }

        if (! in_array($loai, self::LY_DO_CHENH, true)) {
            throw new LoiNghiepVu('Chọn lý do.');
        }

        $ghiChu = trim((string) $ghiChu);

        if ($loai === 'Khác' && $ghiChu === '') {
            throw new LoiNghiepVu('Chọn "Khác" thì phải ghi chú.');
        }

        $luc = DongHo::bayGio();
        $cu = $dot['ly_do'][$sp]['loai'] ?? null;
        $dot['ly_do'][$sp] = ['loai' => $loai, 'ghi_chu' => $ghiChu, 'nguoi' => NguoiDung::hienTaiId(), 'luc' => $luc];
        self::ghiDot($dot);

        NhatKy::ghi('Đợt kiểm', "{$dot['ten']} · ".DanhMuc::ten($sp), 'Lý do chênh', $cu ?? 'Chưa có', $loai, $ghiChu, $luc);
    }

    /** Giá trị điền sẵn cho "Đề xuất điều chỉnh" từ một dòng chênh. 'so_luong' là phần còn lệch chưa có đề xuất. */
    public static function deXuatTu(string $dotId, string $sp): array
    {
        $dong = self::bangChenh($dotId)[$sp] ?? throw new LoiNghiepVu('Sản phẩm không thuộc đợt này.');
        $dot = self::canCo($dotId);
        $con = $dong['con_lech'] === null ? 0 : $dong['con_lech'] - $dong['cho_duyet'];

        return [
            'sp' => $sp,
            'khu' => array_key_first($dong['theo_khu']),
            'so_luong' => $con,
            'ly_do' => $dong['ly_do'] === null
                ? ($con > 0 ? 'Đếm dư ' : 'Đếm thiếu ').abs($con)." so với sổ · {$dot['ten']}"
                : $dong['ly_do']['loai'].($dong['ly_do']['ghi_chu'] === '' ? '' : ": {$dong['ly_do']['ghi_chu']}"),
            'dot' => $dotId,
        ];
    }

    // ---------------------------------------------------------------- chốt đợt

    /**
     * Ba điều kiện chốt, tính từ dữ liệu thật. Mỗi mục trong 'muc' chỉ tới chỗ sửa.
     *
     * @return array<string, array{ten: string, dat: bool, chi_tiet: string, muc: list<array>}>
     */
    public static function dieuKienChot(string $dotId): array
    {
        $dot = self::canCo($dotId);
        $khu = [];

        foreach (self::tienDo($dotId)['khu'] as $ma => $daNop) {
            if (! $daNop) {
                $khu[] = ['loai' => 'chua_nop', 'khu' => $ma, 'mo_ta' => "Khu {$ma} chưa nộp"];
            }
        }

        foreach ($dot['dem_lai'] as $y) {
            if ($y['trang_thai'] === 'cho') {
                $khu[] = [
                    'loai' => 'dem_lai', 'khu' => $y['khu'], 'id' => $y['id'], 'sp' => $y['sp'], 'nguoi' => $y['nguoi'],
                    'mo_ta' => 'Chờ đếm lại '.DanhMuc::ten($y['sp'])." khu {$y['khu']} · ".NguoiDung::ten($y['nguoi']),
                ];
            }
        }

        // Phiếu nháp và chuyển khu thiếu đầu chỉ còn ý nghĩa với đợt đang mở.
        $daChot = $dot['trang_thai'] === self::DA_CHOT;
        $phieu = $daChot ? [] : PhienIn::phieuNhap(true)->map(fn (array $n): array => [
            'loai' => 'phieu_nhap', 'id' => $n['id'], 'mo_ta' => "{$n['ten']} · {$n['tom_tat']}",
        ])->values()->all();
        $chuyen = $daChot ? [] : array_map(fn (array $c): array => [
            'loai' => 'chuyen_khu', 'id' => $c['nhom'], 'mo_ta' => $c['mo_ta'],
        ], SoCai::chuyenThieuDau());

        $dieuKien = fn (string $ten, array $muc, string $khiDat): array => [
            'ten' => $ten,
            'dat' => $muc === [],
            'chi_tiet' => $muc === [] ? $khiDat : implode('; ', array_column($muc, 'mo_ta')),
            'muc' => $muc,
        ];

        return [
            'khu' => $dieuKien('Mọi khu đã nộp số đếm', $khu, 'Đủ '.count($dot['khu']).' khu'),
            'phieu' => $dieuKien('Phiếu xuất đã xác nhận', $phieu, 'Không còn phiếu nháp'),
            'chuyen' => $dieuKien('Chuyển khu đủ hai đầu', $chuyen, 'Đủ hai đầu'),
        ];
    }

    public static function lyDoKhongChot(string $dotId): ?string
    {
        $dot = self::tim($dotId);

        if ($dot === null) {
            return 'Không có đợt kiểm này.';
        }

        if ($dot['trang_thai'] !== self::DANG_MO) {
            return "{$dot['ten']} đã chốt.";
        }

        if (! Quyen::co('quan_ly_dot')) {
            return 'Chỉ Admin được chốt đợt.';
        }

        $chuaDat = collect(self::dieuKienChot($dotId))->where('dat', false)->count();

        return $chuaDat > 0 ? "Chưa chốt được: còn {$chuaDat} điều kiện chưa đạt." : null;
    }

    /** Chốt: đóng băng số đếm, ra vào, đếm lại, lý do và cách tách combo. */
    public static function chot(string $dotId): void
    {
        Quyen::yeuCau('quan_ly_dot');

        if (($loi = self::lyDoKhongChot($dotId)) !== null) {
            throw new LoiNghiepVu($loi);
        }

        $dot = self::canMo($dotId);
        $luc = DongHo::bayGio();
        $dot['trang_thai'] = self::DA_CHOT;
        $dot['chot'] = ['nguoi' => NguoiDung::hienTaiId(), 'luc' => $luc];
        $dot['combo_chot'] = KhoTam::lay('combo');
        $dot['nhap'] = [];
        self::ghiDot($dot);

        NhatKy::ghi('Đợt kiểm', $dot['ten'], 'Trạng thái', 'Đang mở', 'Đã chốt', '', $luc);
    }

    // ---------------------------------------------------------------- điền số mẫu (chỉ để xem thử)

    public static function lyDoKhongDienSoMau(string $dotId): ?string
    {
        $dot = self::tim($dotId);

        return match (true) {
            $dot === null => 'Không có đợt kiểm này.',
            $dot['trang_thai'] !== self::DANG_MO => "{$dot['ten']} đã chốt.",
            ! Quyen::co('quan_ly_dot') => 'Chỉ Admin được điền số mẫu.',
            $dot['ngay'] !== DongHo::HOM_NAY => 'Chỉ điền số mẫu cho đợt mới mở.',
            ! in_array(false, self::tienDo($dotId)['khu'], true) => 'Mọi khu đã nộp.',
            default => null,
        };
    }

    /**
     * Công cụ demo: điền số bịa (sát tồn sổ, cố ý lệch vài dòng) cho các khu chưa nộp.
     *
     * @return int số khu đã điền
     */
    public static function dienSoMau(string $dotId): int
    {
        Quyen::yeuCau('quan_ly_dot');

        if (($loi = self::lyDoKhongDienSoMau($dotId)) !== null) {
            throw new LoiNghiepVu($loi);
        }

        $dot = self::canMo($dotId);
        $chuaNop = array_keys(array_filter(self::tienDo($dotId)['khu'], fn (bool $v): bool => ! $v));
        $lech = [2 => 1, 4 => -2, 7 => -6, 9 => 3];
        $so = [];
        $i = 0;

        foreach ($dot['ton_so'] as $sp => $ton) {
            $daCo = self::thucDemTu($dot, $sp, self::dinhNghiaCombo($dot));
            $conLai = max(0, $ton + ($lech[$i++] ?? 0) - (int) $daCo['tong']);
            $khuCon = array_values(array_filter($chuaNop, fn (string $k): bool => in_array($sp, $dot['khu'][$k], true)));

            foreach ($khuCon as $j => $khu) {
                $phan = $j === count($khuCon) - 1 ? $conLai : intdiv($conLai, count($khuCon) * 2);
                $so[$khu][$sp] = ['thung' => '', 'le' => (string) min($phan, 99999)];
                $conLai -= $phan;
            }
        }

        $gio = DongHo::gioBayGio();

        foreach ($chuaNop as $khu) {
            $dot = self::canMo($dotId);
            self::ghiLanNop($dot, $khu, $gio, $so[$khu] ?? [], [], false, true);
        }

        return count($chuaNop);
    }
}
