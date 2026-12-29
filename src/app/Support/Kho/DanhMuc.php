<?php

namespace App\Support\Kho;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Danh mục: sản phẩm, combo, khu kho, đơn vị vận chuyển. Bản ghi khác chỉ giữ khóa sản phẩm. */
class DanhMuc
{
    public const NHAN = [
        'ten' => 'Tên',
        'ngan' => 'Tên ngắn',
        'barcode' => 'Barcode',
        'ma_salework' => 'Mã Salework',
        'vao_thong_ke' => 'Vào thống kê đơn',
        'tru_ton' => 'Trừ tồn',
    ];

    /** Định dạng mã vận đơn (hỗ trợ cả mã thực tế lẫn mã mẫu). 'kenh' null: không gắn cố định với kênh nào. */
    public const DON_VI = [
        'spx' => ['ten' => 'SHOPEE EX', 'kenh' => 'Shopee', 'mau' => 'warning', 'dinh_dang' => '/^SPXVN[A-Z0-9]{7,15}$/'],
        'jt' => ['ten' => 'J&T', 'kenh' => 'TikTok', 'mau' => 'danger', 'dinh_dang' => '/^8[56]\d{10,12}M?$/'],
        'best' => ['ten' => 'BEST', 'kenh' => 'TikTok', 'mau' => 'info', 'dinh_dang' => '/^TTVN\d{8,12}M?$/'],
        // Mã GHN trên sheet ĐƠN HÀNG bắt đầu bằng "GY" (cột MÃ2 = GY), ví dụ GYMNGRBB.
        'ghn' => ['ten' => 'GHN', 'kenh' => null, 'mau' => 'success', 'dinh_dang' => '/^(GHNVN[A-Z0-9]{7,15}|GY[A-Z0-9]{6,10})$/'],
        'hoa-toc' => ['ten' => 'Hoả tốc', 'kenh' => null, 'mau' => 'primary', 'dinh_dang' => null],
        'hoa-toc-tiktok' => ['ten' => 'Hoả tốc TikTok', 'kenh' => 'TikTok', 'mau' => 'danger', 'dinh_dang' => null],
        'ngoai-san' => ['ten' => 'Đơn ngoài sàn', 'kenh' => 'Ngoài sàn', 'mau' => 'gray', 'dinh_dang' => null],
        'khac' => ['ten' => 'Chưa xác định', 'kenh' => null, 'mau' => 'gray', 'dinh_dang' => null],
    ];

    // ---------------------------------------------------------------- sản phẩm

    /** @return Collection<string, array<string, mixed>> theo thứ tự danh mục */
    public static function sanPham(bool $caNgungDung = true): Collection
    {
        return collect(KhoTam::lay('san_pham'))
            ->map(fn (array $s, string $khoa): array => ['khoa' => $khoa] + $s)
            ->when(! $caNgungDung, fn (Collection $c): Collection => $c->where('dang_dung', true));
    }

    public static function tim(string $khoa): ?array
    {
        $s = KhoTam::lay('san_pham')[$khoa] ?? null;

        return $s === null ? null : ['khoa' => $khoa] + $s;
    }

    public static function ten(string $khoa): string
    {
        return KhoTam::lay('san_pham')[$khoa]['ten'] ?? $khoa;
    }

    public static function ngan(string $khoa): string
    {
        return KhoTam::lay('san_pham')[$khoa]['ngan'] ?? $khoa;
    }

    /**
     * @param  list<string>  $giuThem  khóa vẫn hiện dù đã ngừng dùng (bản ghi cũ đang sửa)
     * @return array<string, string> khóa => tên, cho ô chọn
     */
    public static function chon(bool $chiDangDung = true, array $giuThem = []): array
    {
        return self::sanPham()
            ->filter(fn (array $s): bool => ! $chiDangDung || $s['dang_dung'] || in_array($s['khoa'], $giuThem, true))
            ->map(fn (array $s): string => $s['ten'])
            ->all();
    }

    public static function theoMaSalework(?string $ma): ?string
    {
        if (blank($ma)) {
            return null;
        }

        $tim = Str::upper(trim($ma));

        return self::sanPham()->first(fn (array $s): bool => Str::upper((string) $s['ma_salework']) === $tim)['khoa'] ?? null;
    }

    /** @return array<string, string> trường => lỗi, rỗng nếu hợp lệ. Dùng cho cả ô nhập trên form. */
    public static function loiSanPham(array $data, ?string $khoaDangSua = null): array
    {
        $loi = [];
        $khac = self::sanPham()->except($khoaDangSua === null ? [] : [$khoaDangSua]);
        $trung = fn (string $truong, string $giaTri): bool => $giaTri !== ''
            && $khac->contains(fn (array $s): bool => Str::lower((string) $s[$truong]) === Str::lower($giaTri));

        foreach (['ten' => 80, 'ngan' => 10, 'barcode' => 20] as $truong => $dai) {
            $giaTri = trim((string) ($data[$truong] ?? ''));

            if ($giaTri === '') {
                $loi[$truong] = self::NHAN[$truong].' không được để trống.';
            } elseif (mb_strlen($giaTri) > $dai) {
                $loi[$truong] = self::NHAN[$truong]." dài tối đa {$dai} ký tự.";
            } elseif ($trung($truong, $giaTri)) {
                $loi[$truong] = self::NHAN[$truong].' này đã dùng cho sản phẩm khác.';
            }
        }

        if (! isset($loi['barcode']) && preg_match('/\A\d+\z/', trim((string) ($data['barcode'] ?? ''))) !== 1) {
            $loi['barcode'] = 'Barcode chỉ gồm chữ số.';
        }

        $ma = trim((string) ($data['ma_salework'] ?? ''));

        if (mb_strlen($ma) > 60) {
            $loi['ma_salework'] = 'Mã Salework dài tối đa 60 ký tự.';
        } elseif ($trung('ma_salework', $ma)) {
            $loi['ma_salework'] = 'Mã Salework này đã gán cho sản phẩm khác.';
        }

        return $loi;
    }

    /** @param list<string> $khu khu đếm của sản phẩm mới */
    public static function them(array $data, array $khu = []): string
    {
        Quyen::yeuCau('san_pham');

        if (($loi = self::loiSanPham($data)) !== []) {
            throw new LoiNghiepVu(reset($loi));
        }

        self::kiemKhu($khu);

        $goc = Str::slug(trim($data['ngan']), '_') ?: 'sp';
        $goc = preg_match('/\A[a-z]/', $goc) === 1 ? $goc : "sp_{$goc}";
        $khoa = $goc;

        for ($i = 2; self::tim($khoa) !== null; $i++) {
            $khoa = "{$goc}_{$i}";
        }

        $tatCa = KhoTam::lay('san_pham');
        $tatCa[$khoa] = self::chuanHoa($data + ['vao_thong_ke' => true, 'tru_ton' => true]) + ['dang_dung' => true];
        KhoTam::dat('san_pham', $tatCa);

        NhatKy::ghi('Sản phẩm', $tatCa[$khoa]['ten'], 'Thêm sản phẩm', null, $tatCa[$khoa]['ten']);

        if ($khu !== []) {
            self::ghiKhu($khoa, $khu, 'Thêm sản phẩm');
        }

        return $khoa;
    }

    /** @return int số trường đã đổi (0: không có gì thay đổi) */
    public static function sua(string $khoa, array $data, string $lyDo): int
    {
        Quyen::yeuCau('san_pham');

        $cu = self::tim($khoa) ?? throw new LoiNghiepVu('Không có sản phẩm này.');
        $gop = array_merge($cu, $data);

        if (($loi = self::loiSanPham($gop, $khoa)) !== []) {
            throw new LoiNghiepVu(reset($loi));
        }

        $moi = self::chuanHoa($gop);
        $doi = array_filter(array_keys(self::NHAN), fn (string $t): bool => $moi[$t] !== $cu[$t]);

        if ($doi === []) {
            return 0;
        }

        self::canLyDo($lyDo);

        $tatCa = KhoTam::lay('san_pham');
        $tatCa[$khoa] = array_merge($tatCa[$khoa], $moi);
        KhoTam::dat('san_pham', $tatCa);

        $hienThi = fn (mixed $v): string => match (true) {
            is_bool($v) => $v ? 'Có' : 'Không',
            blank($v) => 'Chưa xác nhận',
            default => (string) $v,
        };

        foreach ($doi as $truong) {
            NhatKy::ghi('Sản phẩm', $cu['ten'], self::NHAN[$truong], $hienThi($cu[$truong]), $hienThi($moi[$truong]), $lyDo);
        }

        return count($doi);
    }

    public static function ngungDung(string $khoa, string $lyDo): void
    {
        self::datDangDung($khoa, false, $lyDo);
    }

    public static function dungLai(string $khoa, string $lyDo): void
    {
        self::datDangDung($khoa, true, $lyDo);
    }

    private static function datDangDung(string $khoa, bool $dang, string $lyDo): void
    {
        Quyen::yeuCau('san_pham');

        $s = self::tim($khoa) ?? throw new LoiNghiepVu('Không có sản phẩm này.');

        if ($s['dang_dung'] === $dang) {
            throw new LoiNghiepVu($dang ? 'Sản phẩm đang dùng.' : 'Sản phẩm đã ngừng dùng.');
        }

        self::canLyDo($lyDo);

        $tatCa = KhoTam::lay('san_pham');
        $tatCa[$khoa]['dang_dung'] = $dang;
        KhoTam::dat('san_pham', $tatCa);

        $nhan = fn (bool $v): string => $v ? 'Đang dùng' : 'Ngừng dùng';
        NhatKy::ghi('Sản phẩm', $s['ten'], 'Trạng thái', $nhan(! $dang), $nhan($dang), $lyDo);
    }

    private static function chuanHoa(array $d): array
    {
        $ma = trim((string) ($d['ma_salework'] ?? ''));

        return [
            'ten' => trim((string) $d['ten']),
            'ngan' => trim((string) $d['ngan']),
            'barcode' => trim((string) $d['barcode']),
            'ma_salework' => $ma === '' ? null : $ma,
            'vao_thong_ke' => (bool) $d['vao_thong_ke'],
            'tru_ton' => (bool) $d['tru_ton'],
        ];
    }

    // ---------------------------------------------------------------- khu

    /** @return array<string, array{ten: string, mo_ta: string, san_pham: list<string>}> */
    public static function khu(): array
    {
        return KhoTam::lay('khu');
    }

    /** @return array<string, string> */
    public static function chonKhu(): array
    {
        return array_map(fn (array $k): string => $k['ten'], self::khu());
    }

    /** @return list<string> */
    public static function khuCuaSanPham(string $khoa): array
    {
        return array_keys(array_filter(self::khu(), fn (array $k): bool => in_array($khoa, $k['san_pham'], true)));
    }

    /** Gán sản phẩm vào các khu kho. */
    public static function datKhu(string $khoa, array $khu, string $lyDo): void
    {
        Quyen::yeuCau('san_pham');

        if (self::tim($khoa) === null) {
            throw new LoiNghiepVu('Không có sản phẩm này.');
        }

        self::kiemKhu($khu);
        self::canLyDo($lyDo);
        self::ghiKhu($khoa, $khu, $lyDo);
    }

    private static function kiemKhu(array $khu): void
    {
        if (array_diff($khu, array_keys(self::khu())) !== []) {
            throw new LoiNghiepVu('Có khu không tồn tại.');
        }
    }

    private static function ghiKhu(string $khoa, array $chon, string $lyDo): void
    {
        $cu = self::khuCuaSanPham($khoa);
        $tatCa = self::khu();

        foreach ($tatCa as $ma => $k) {
            $co = in_array($khoa, $k['san_pham'], true);
            $muon = in_array($ma, $chon, true);

            if ($muon && ! $co) {
                $tatCa[$ma]['san_pham'][] = $khoa;
            } elseif (! $muon && $co) {
                $tatCa[$ma]['san_pham'] = array_values(array_diff($k['san_pham'], [$khoa]));
            }
        }

        KhoTam::dat('khu', $tatCa);

        $nhan = fn (array $ds): string => $ds === [] ? 'Không đếm' : 'Khu '.implode(', ', $ds);
        NhatKy::ghi('Sản phẩm', self::ten($khoa), 'Khu đếm', $nhan($cu), $nhan(self::khuCuaSanPham($khoa)), $lyDo);
    }

    // ---------------------------------------------------------------- combo

    /** @return Collection<string, array{id: string, ten: string, thanh_phan: array<string, int>, xac_nhan: bool, mo_ta: ?string, tach_duoc: bool}> */
    public static function combo(): Collection
    {
        return collect(KhoTam::lay('combo'))->map(fn (array $c, string $id): array => [
            'id' => $id,
            'ten' => $c['ten'],
            'thanh_phan' => $c['thanh_phan'],
            'xac_nhan' => $c['xac_nhan'],
            'mo_ta' => $c['thanh_phan'] === [] ? null : self::moTaThanhPhan($c['thanh_phan']),
            'tach_duoc' => $c['thanh_phan'] !== [],
        ]);
    }

    /** @return array<string, string> */
    public static function chonCombo(): array
    {
        return self::combo()->map(fn (array $c): string => $c['ten'])->all();
    }

    private static function moTaThanhPhan(array $thanhPhan): string
    {
        return collect($thanhPhan)->map(fn (int $so, string $sp): string => "{$so} × ".self::ten($sp))->implode(' + ');
    }

    /** @param array{ten?: string, thanh_phan?: array<string, mixed>, xac_nhan?: bool} $data */
    public static function suaCombo(string $id, array $data, string $lyDo): int
    {
        Quyen::yeuCau('san_pham');

        $cu = KhoTam::lay('combo')[$id] ?? throw new LoiNghiepVu('Không có combo này.');
        $ten = trim((string) ($data['ten'] ?? $cu['ten']));

        if ($ten === '' || mb_strlen($ten) > 60) {
            throw new LoiNghiepVu('Tên combo dài 1 đến 60 ký tự.');
        }

        $thanhPhan = [];

        foreach ($data['thanh_phan'] ?? $cu['thanh_phan'] as $sp => $so) {
            if (self::tim((string) $sp) === null) {
                throw new LoiNghiepVu('Thành phần combo có sản phẩm không tồn tại.');
            }

            if (filter_var($so, FILTER_VALIDATE_INT) === false || (int) $so < 1 || (int) $so > 100) {
                throw new LoiNghiepVu('Số lượng thành phần là số nguyên từ 1 đến 100.');
            }

            $thanhPhan[$sp] = (int) $so;
        }

        $xacNhan = (bool) ($data['xac_nhan'] ?? $cu['xac_nhan']);

        if ($xacNhan && $thanhPhan === []) {
            throw new LoiNghiepVu('Chưa có thành phần thì không xác nhận được.');
        }

        $moi = ['ten' => $ten, 'thanh_phan' => $thanhPhan, 'xac_nhan' => $xacNhan];
        $nhan = fn (mixed $v): string => match (true) {
            is_bool($v) => $v ? 'Đã xác nhận' : 'Giả định',
            is_array($v) => $v === [] ? 'Chưa rõ' : self::moTaThanhPhan($v),
            default => (string) $v,
        };
        $doi = [];

        foreach (['ten' => 'Tên', 'thanh_phan' => 'Thành phần', 'xac_nhan' => 'Xác nhận'] as $truong => $tenTruong) {
            if ($moi[$truong] != $cu[$truong]) {
                $doi[] = [$tenTruong, $nhan($cu[$truong]), $nhan($moi[$truong])];
            }
        }

        if ($doi === []) {
            return 0;
        }

        self::canLyDo($lyDo);

        $tatCa = KhoTam::lay('combo');
        $tatCa[$id] = $moi;
        KhoTam::dat('combo', $tatCa);

        foreach ($doi as [$truong, $a, $b]) {
            NhatKy::ghi('Combo', $cu['ten'], $truong, $a, $b, $lyDo);
        }

        return count($doi);
    }

    /**
     * Tách số bộ combo thành sản phẩm lẻ. Combo chưa rõ thành phần được trả về trong 'chua_tach'.
     *
     * @param  array<string, mixed>  $soBo  id combo => số bộ
     * @return array{theo_sp: array<string, int>, chua_tach: array<string, int>, chi_tiet: array<string, array<string, int>>}
     */
    public static function tachCombo(array $soBo, ?array $dinhNghia = null): array
    {
        $dinhNghia ??= KhoTam::lay('combo');
        $ra = ['theo_sp' => [], 'chua_tach' => [], 'chi_tiet' => []];

        foreach ($soBo as $id => $so) {
            $so = (int) $so;

            if ($so <= 0) {
                continue;
            }

            if (($dinhNghia[$id]['thanh_phan'] ?? []) === []) {
                $ra['chua_tach'][$id] = $so;

                continue;
            }

            foreach ($dinhNghia[$id]['thanh_phan'] as $sp => $moiBo) {
                $ra['theo_sp'][$sp] = ($ra['theo_sp'][$sp] ?? 0) + $so * $moiBo;
                $ra['chi_tiet'][$sp][$id] = $so * $moiBo;
            }
        }

        return $ra;
    }

    // ---------------------------------------------------------------- đơn vị vận chuyển

    public static function tenDonVi(?string $id): string
    {
        return self::DON_VI[$id]['ten'] ?? self::DON_VI['khac']['ten'];
    }

    /** @return array<string, string> */
    public static function chonDonVi(): array
    {
        return array_map(fn (array $d): string => $d['ten'], self::DON_VI);
    }

    /** Đoán đơn vị theo định dạng mã (đã viết hoa), null nếu không khớp định dạng nào. */
    public static function donViTheoMa(string $ma): ?string
    {
        foreach (self::DON_VI as $id => $d) {
            if ($d['dinh_dang'] !== null && preg_match($d['dinh_dang'], $ma) === 1) {
                return $id;
            }
        }

        return null;
    }

    /** Nhận cả id lẫn tên hiển thị. */
    public static function donViTheoTen(?string $ten): ?string
    {
        $tim = Str::lower(trim((string) $ten));

        foreach (self::DON_VI as $id => $d) {
            if ($id === $tim || Str::lower($d['ten']) === $tim) {
                return $id;
            }
        }

        return null;
    }

    private static function canLyDo(string $lyDo): void
    {
        if (trim($lyDo) === '') {
            throw new LoiNghiepVu('Nhập lý do.');
        }
    }
}
