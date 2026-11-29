<?php

namespace App\Support\Kho;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Đề xuất điều chỉnh tồn. Tồn chỉ đổi khi một Admin khác người đề xuất bấm duyệt. */
class DeXuat
{
    public const CHO_DUYET = 'cho';

    public const DA_DUYET = 'duyet';

    public const TU_CHOI = 'tu_choi';

    public const DA_RUT = 'rut';

    /** khóa => [nhãn, màu] */
    public const TRANG_THAI = [
        self::CHO_DUYET => ['Chờ duyệt', 'warning'],
        self::DA_DUYET => ['Đã duyệt', 'success'],
        self::TU_CHOI => ['Từ chối', 'danger'],
        self::DA_RUT => ['Đã rút', 'gray'],
    ];

    public static function ma(int $id): string
    {
        return 'DC-'.Str::padLeft((string) $id, 3, '0');
    }

    /** Mọi đề xuất, không lọc quyền xem (dùng cho tính toán và màn của Admin). */
    public static function tatCa(): Collection
    {
        return collect(KhoTam::lay('de_xuat'))->map(fn (array $d): array => self::lamGiau($d));
    }

    public static function tim(int $id): ?array
    {
        $d = KhoTam::lay('de_xuat')[$id] ?? null;

        return $d === null ? null : self::lamGiau($d);
    }

    private static function lamGiau(array $d): array
    {
        $dot = $d['dot'] === null ? null : (KhoTam::lay('dot_kiem')[$d['dot']] ?? null);
        $goc = $d['dong_goc'] === null ? null : (SoCai::tho()[$d['dong_goc']] ?? null);

        return array_merge($d, [
            'ma' => self::ma($d['id']),
            'ten_sp' => DanhMuc::ten($d['sp']),
            'ten_nguoi' => NguoiDung::ten($d['nguoi']),
            'ten_dot' => $dot['ten'] ?? null,
            'nguon' => match (true) {
                $dot !== null => $dot['ten'],
                $goc !== null => 'Sửa dòng '.DongHo::ngayNgan($goc['ngay'])." · {$goc['loai']}",
                default => 'Sổ kho',
            },
            'ten_trang_thai' => self::TRANG_THAI[$d['trang_thai']][0],
            'mau' => self::TRANG_THAI[$d['trang_thai']][1],
            'xu_ly' => $d['xu_ly'] === null ? null : $d['xu_ly'] + ['ten_nguoi' => NguoiDung::ten($d['xu_ly']['nguoi'])],
        ]);
    }

    /** Đếm mù: Admin thấy tất cả, người khác chỉ thấy đề xuất của chính mình. */
    public static function nhinThayDuoc(?string $nguoi = null): Collection
    {
        $nguoi ??= NguoiDung::hienTaiId();
        $tatCa = self::tatCa();

        return NguoiDung::laAdmin($nguoi) ? $tatCa : $tatCa->where('nguoi', $nguoi);
    }

    /**
     * Đề xuất người đang dùng được thấy: chờ duyệt lên đầu, mới nhất trước.
     *
     * @param  array{trang_thai?: ?string, sp?: ?string, dot?: ?string, tim?: ?string}  $loc
     */
    public static function loc(array $loc = []): Collection
    {
        $tim = Str::lower(trim((string) ($loc['tim'] ?? '')));

        return self::nhinThayDuoc()
            ->filter(fn (array $d): bool => (blank($loc['trang_thai'] ?? null) || $d['trang_thai'] === $loc['trang_thai'])
                && (blank($loc['sp'] ?? null) || $d['sp'] === $loc['sp'])
                && (blank($loc['dot'] ?? null) || $d['dot'] === $loc['dot'])
                && ($tim === '' || str_contains(Str::lower("{$d['ma']} {$d['ten_sp']} {$d['ten_nguoi']} {$d['ly_do']} {$d['nguon']}"), $tim)))
            ->sort(fn (array $a, array $b): int => [$b['trang_thai'] === self::CHO_DUYET, $b['tao_luc'], $b['id']]
                <=> [$a['trang_thai'] === self::CHO_DUYET, $a['tao_luc'], $a['id']]);
    }

    public static function choDuyet(): Collection
    {
        return self::tatCa()->where('trang_thai', self::CHO_DUYET);
    }

    /** Số đề xuất người đang dùng duyệt được (không tính đề xuất của chính họ). */
    public static function soChoDuyetChoToi(): int
    {
        return Quyen::co('duyet_de_xuat')
            ? self::choDuyet()->where('nguoi', '!=', NguoiDung::hienTaiId())->count()
            : 0;
    }

    /** Số trên menu: Admin thấy mọi đề xuất chờ, người khác chỉ đếm của mình. */
    public static function soBadge(): int
    {
        return self::nhinThayDuoc()->where('trang_thai', self::CHO_DUYET)->count();
    }

    public static function lyDoKhongDuyet(int $id): ?string
    {
        $d = self::tim($id);

        return match (true) {
            $d === null => 'Không có đề xuất này.',
            $d['trang_thai'] !== self::CHO_DUYET => 'Đề xuất này đã xử lý.',
            ! Quyen::co('duyet_de_xuat') => 'Chỉ Admin được duyệt.',
            $d['nguoi'] === NguoiDung::hienTaiId() => 'Không được tự duyệt đề xuất của chính mình.',
            default => null,
        };
    }

    public static function lyDoKhongRut(int $id): ?string
    {
        $d = self::tim($id);

        return match (true) {
            $d === null => 'Không có đề xuất này.',
            $d['trang_thai'] !== self::CHO_DUYET => 'Đề xuất này đã xử lý.',
            $d['nguoi'] !== NguoiDung::hienTaiId() => 'Chỉ người đề xuất được rút.',
            default => null,
        };
    }

    /** @return array{ton_hien_tai: int, ton_sau: int} theo tồn sổ lúc này */
    public static function xemTruoc(int $id): array
    {
        Quyen::yeuCau('xem_ton');

        $d = self::tim($id) ?? throw new LoiNghiepVu('Không có đề xuất này.');
        $ton = SoCai::ton($d['sp']);

        return ['ton_hien_tai' => $ton, 'ton_sau' => $ton + $d['so_luong']];
    }

    /**
     * @param  array{sp?: ?string, khu?: ?string, so_luong?: mixed, ly_do?: ?string, dot?: ?string, dong_goc?: ?string}  $data  'so_luong' có dấu
     */
    public static function tao(array $data): int
    {
        Quyen::yeuCau('de_xuat');

        $sp = (string) ($data['sp'] ?? '');
        $khu = (string) ($data['khu'] ?? '');
        $so = filter_var($data['so_luong'] ?? null, FILTER_VALIDATE_INT);
        $lyDo = trim((string) ($data['ly_do'] ?? ''));
        $dot = blank($data['dot'] ?? null) ? null : (string) $data['dot'];
        $goc = blank($data['dong_goc'] ?? null) ? null : (string) $data['dong_goc'];

        if (DanhMuc::tim($sp) === null) {
            throw new LoiNghiepVu('Chọn sản phẩm.');
        }

        if (! isset(DanhMuc::khu()[$khu])) {
            throw new LoiNghiepVu('Chọn khu.');
        }

        if ($so === false || $so === 0 || abs($so) > 100000) {
            throw new LoiNghiepVu('Số lượng điều chỉnh là số nguyên khác 0, tối đa 100.000.');
        }

        if ($lyDo === '') {
            throw new LoiNghiepVu('Nhập lý do.');
        }

        if ($dot !== null) {
            if (! Quyen::co('quan_ly_dot')) {
                throw new LoiNghiepVu('Chỉ Admin gửi đề xuất từ bảng chênh.');
            }

            if (DotKiem::tim($dot) === null) {
                throw new LoiNghiepVu('Không có đợt kiểm này.');
            }
        }

        if ($goc !== null) {
            $dongGoc = SoCai::tim($goc);

            if ($dongGoc === null || ! SoCai::nhinThay($dongGoc)) {
                throw new LoiNghiepVu('Không có dòng sổ cần sửa.');
            }
        }

        $luc = DongHo::bayGio();
        $id = KhoTam::soMoi('de_xuat');
        $tatCa = KhoTam::lay('de_xuat');
        $tatCa[$id] = [
            'id' => $id, 'tao_luc' => $luc, 'nguoi' => NguoiDung::hienTaiId(), 'sp' => $sp, 'khu' => $khu,
            'so_luong' => $so, 'ly_do' => $lyDo, 'dot' => $dot, 'dong_goc' => $goc,
            'trang_thai' => self::CHO_DUYET, 'xu_ly' => null, 'dong_so' => null,
        ];
        KhoTam::dat('de_xuat', $tatCa);

        NhatKy::ghi('Đề xuất điều chỉnh', self::ma($id).' · '.DanhMuc::ten($sp), 'Gửi đề xuất', null, SoCai::dauSo($so), $lyDo, $luc);

        return $id;
    }

    /** Duyệt: thêm một dòng "Điều chỉnh" vào sổ, ghi người duyệt và giờ duyệt. @return string mã dòng sổ */
    public static function duyet(int $id, ?string $lyDoSauChot = null): string
    {
        Quyen::yeuCau('duyet_de_xuat');

        if (($loi = self::lyDoKhongDuyet($id)) !== null) {
            throw new LoiNghiepVu($loi);
        }

        $d = self::tim($id);
        $luc = DongHo::bayGio();
        $dong = SoCai::themDong([
            'loai' => SoCai::DIEU_CHINH,
            'sp' => $d['sp'],
            'so_luong' => $d['so_luong'],
            'tu_khu' => $d['so_luong'] < 0 ? $d['khu'] : null,
            'den_khu' => $d['so_luong'] > 0 ? $d['khu'] : null,
            'ly_do' => $d['ly_do'],
            'ref' => ['loai' => 'de_xuat', 'id' => $id],
            'dong_goc' => $d['dong_goc'],
        ], $lyDoSauChot, $luc);

        self::dong($id, self::DA_DUYET, 'Thêm dòng Điều chỉnh '.SoCai::dauSo($d['so_luong']), $luc, $dong);

        return $dong;
    }

    public static function tuChoi(int $id, string $lyDo): void
    {
        Quyen::yeuCau('duyet_de_xuat');

        $d = self::tim($id) ?? throw new LoiNghiepVu('Không có đề xuất này.');

        if ($d['trang_thai'] !== self::CHO_DUYET) {
            throw new LoiNghiepVu('Đề xuất này đã xử lý.');
        }

        if ($d['nguoi'] === NguoiDung::hienTaiId()) {
            throw new LoiNghiepVu('Đề xuất của bạn: dùng "Rút đề xuất".');
        }

        if (trim($lyDo) === '') {
            throw new LoiNghiepVu('Nhập lý do từ chối.');
        }

        self::dong($id, self::TU_CHOI, trim($lyDo), DongHo::bayGio());
    }

    public static function rut(int $id): void
    {
        Quyen::yeuCau('de_xuat');

        if (($loi = self::lyDoKhongRut($id)) !== null) {
            throw new LoiNghiepVu($loi);
        }

        self::dong($id, self::DA_RUT, 'Người đề xuất rút', DongHo::bayGio());
    }

    /** Khép một đề xuất đang chờ. */
    private static function dong(int $id, string $trangThai, string $ghiChu, string $luc, ?string $dongSo = null): void
    {
        $tatCa = KhoTam::lay('de_xuat');
        $tatCa[$id]['trang_thai'] = $trangThai;
        $tatCa[$id]['xu_ly'] = ['nguoi' => NguoiDung::hienTaiId(), 'luc' => $luc, 'ghi_chu' => $ghiChu];
        $tatCa[$id]['dong_so'] = $dongSo;
        KhoTam::dat('de_xuat', $tatCa);

        NhatKy::ghi(
            'Đề xuất điều chỉnh',
            self::ma($id).' · '.DanhMuc::ten($tatCa[$id]['sp']),
            'Trạng thái',
            self::TRANG_THAI[self::CHO_DUYET][0],
            self::TRANG_THAI[$trangThai][0],
            $ghiChu,
            $luc,
        );
    }
}
