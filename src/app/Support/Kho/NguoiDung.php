<?php

namespace App\Support\Kho;

use App\Support\VaiTro;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Tài khoản mẫu, không có mật khẩu. Người đang dùng nằm ở khóa session 'nguoi_dung';
 * khóa 'vai_tro' được giữ khớp theo để lớp VaiTro cũ vẫn chạy.
 */
class NguoiDung
{
    public const ADMIN = 'admin';

    public const NHAN_VIEN = 'nhan-vien';

    public const VAI_TRO = [self::ADMIN => 'Admin', self::NHAN_VIEN => 'Nhân viên'];

    public const DANG_DUNG = 'dang_dung';

    public const KHOA = 'khoa';

    public const TRANG_THAI = [self::DANG_DUNG => 'Đang dùng', self::KHOA => 'Đã khoá'];

    private const KHOA_PHIEN = 'nguoi_dung';

    /** Vai trò đã ghi vào session lúc đồng bộ, để biết 'vai_tro' có bị nơi khác đổi không. */
    private const KHOA_DONG_BO = 'nguoi_dung_vai';

    public static function hienTaiId(): string
    {
        $id = session(self::KHOA_PHIEN);
        $vai = session('vai_tro');

        // Nếu không gán tay người dùng / vai trò trong session, đồng bộ theo tài khoản đăng nhập thật (Auth).
        if ($id === null && $vai === null && ($authUser = VaiTro::nguoiDung()) !== null) {
            return $authUser->role === self::NHAN_VIEN ? 'nvkho1' : self::ADMIN;
        }

        $taiKhoan = is_string($id) ? self::tim($id) : null;

        if ($taiKhoan !== null && ($vai === null || $vai === session(self::KHOA_DONG_BO))) {
            if ($vai !== $taiKhoan['vai_tro']) {
                self::ghiPhien($id, $taiKhoan['vai_tro']);
            }

            return $id;
        }

        // 'vai_tro' được đặt từ nơi khác (đường dẫn cũ, test): chọn người mặc định của vai đó.
        if ($taiKhoan !== null && $taiKhoan['vai_tro'] === $vai) {
            return $id;
        }

        return $vai === self::NHAN_VIEN ? 'nvkho1' : 'admin';
    }

    /** @return array{id: string, ten: string, dang_nhap: string, vai_tro: string, ten_vai_tro: string, trang_thai: string, ten_trang_thai: string} */
    public static function hienTai(): array
    {
        return self::tim(self::hienTaiId());
    }

    public static function laAdmin(?string $id = null): bool
    {
        return (self::tim($id ?? self::hienTaiId())['vai_tro'] ?? null) === self::ADMIN;
    }

    /** Đổi người đang dùng (bộ chọn trên thanh trên cùng). */
    public static function chuyen(string $id): void
    {
        $taiKhoan = self::tim($id) ?? throw new LoiNghiepVu('Không có tài khoản này.');

        if ($taiKhoan['trang_thai'] !== self::DANG_DUNG) {
            throw new LoiNghiepVu("Tài khoản {$taiKhoan['ten']} đang bị khoá.");
        }

        self::ghiPhien($id, $taiKhoan['vai_tro']);
    }

    private static function ghiPhien(string $id, string $vaiTro): void
    {
        session()->put([self::KHOA_PHIEN => $id, self::KHOA_DONG_BO => $vaiTro, 'vai_tro' => $vaiTro]);
    }

    public static function tim(string $id): ?array
    {
        $d = KhoTam::lay('nguoi_dung')[$id] ?? null;

        return $d === null ? null : [
            'id' => $id,
            'ten' => $d['ten'],
            'dang_nhap' => $id,
            'vai_tro' => $d['vai_tro'],
            'ten_vai_tro' => self::VAI_TRO[$d['vai_tro']],
            'trang_thai' => $d['trang_thai'],
            'ten_trang_thai' => self::TRANG_THAI[$d['trang_thai']],
        ];
    }

    public static function ten(?string $id): string
    {
        return $id === null ? '' : (KhoTam::lay('nguoi_dung')[$id]['ten'] ?? $id);
    }

    /** Danh sách cho màn Tài khoản, kèm hoạt động gần nhất lấy từ lịch sử. */
    public static function tatCa(): Collection
    {
        return collect(KhoTam::lay('nguoi_dung'))->keys()->mapWithKeys(fn (string $id): array => [
            $id => self::tim($id) + ['hoat_dong_gan_nhat' => NhatKy::hoatDongGanNhat($id)],
        ]);
    }

    /** @return array<string, string> tài khoản đang dùng, cho bộ chọn người dùng */
    public static function chonDangDung(): array
    {
        return collect(KhoTam::lay('nguoi_dung'))
            ->where('trang_thai', self::DANG_DUNG)
            ->map(fn (array $d): string => $d['ten'])
            ->all();
    }

    /** @return array<string, string> người có thể được giao đếm lại: nhân viên trước, rồi Admin */
    public static function chonNguoiDem(): array
    {
        return collect(KhoTam::lay('nguoi_dung'))
            ->where('trang_thai', self::DANG_DUNG)
            ->sortBy(fn (array $d): int => $d['vai_tro'] === self::NHAN_VIEN ? 0 : 1)
            ->map(fn (array $d): string => $d['ten'])
            ->all();
    }

    /** @param array{ten?: string, dang_nhap?: string, vai_tro?: string} $data */
    public static function them(array $data): string
    {
        Quyen::yeuCau('tai_khoan');

        $ten = trim((string) ($data['ten'] ?? ''));
        $id = trim((string) ($data['dang_nhap'] ?? ''));
        $vai = (string) ($data['vai_tro'] ?? '');

        self::kiemTen($ten, null);

        if (preg_match('/\A(?=.*[a-z])[a-z0-9_-]{3,30}\z/', $id) !== 1) {
            throw new LoiNghiepVu('Tên đăng nhập dài 3 đến 30 ký tự: chữ thường không dấu, số, gạch ngang hoặc gạch dưới, có ít nhất một chữ.');
        }

        if (self::tim($id) !== null) {
            throw new LoiNghiepVu('Tên đăng nhập này đã có.');
        }

        self::kiemVaiTro($vai);

        $tatCa = KhoTam::lay('nguoi_dung');
        $tatCa[$id] = ['ten' => $ten, 'vai_tro' => $vai, 'trang_thai' => self::DANG_DUNG];
        KhoTam::dat('nguoi_dung', $tatCa);

        NhatKy::ghi('Tài khoản', $ten, 'Thêm tài khoản', null, 'Vai trò '.self::VAI_TRO[$vai]);

        return $id;
    }

    /**
     * @param  array{ten?: string, vai_tro?: string}  $data
     * @return int số trường đã đổi
     */
    public static function sua(string $id, array $data, string $lyDo = ''): int
    {
        Quyen::yeuCau('tai_khoan');

        $cu = self::tim($id) ?? throw new LoiNghiepVu('Không có tài khoản này.');
        $moi = ['ten' => trim((string) ($data['ten'] ?? $cu['ten'])), 'vai_tro' => (string) ($data['vai_tro'] ?? $cu['vai_tro'])];

        self::kiemTen($moi['ten'], $id);
        self::kiemVaiTro($moi['vai_tro']);

        if ($moi['vai_tro'] !== $cu['vai_tro']) {
            if ($id === self::hienTaiId()) {
                throw new LoiNghiepVu('Không tự đổi vai trò của mình.');
            }

            if (self::laAdminCuoi($id)) {
                throw new LoiNghiepVu('Phải còn ít nhất một Admin đang dùng.');
            }
        }

        $doi = 0;
        $tatCa = KhoTam::lay('nguoi_dung');
        $tatCa[$id] = array_merge($tatCa[$id], $moi);
        KhoTam::dat('nguoi_dung', $tatCa);

        if ($moi['ten'] !== $cu['ten']) {
            $doi++;
            NhatKy::ghi('Tài khoản', $moi['ten'], 'Tên hiển thị', $cu['ten'], $moi['ten'], $lyDo);
        }

        if ($moi['vai_tro'] !== $cu['vai_tro']) {
            $doi++;
            NhatKy::ghi('Tài khoản', $moi['ten'], 'Vai trò', $cu['ten_vai_tro'], self::VAI_TRO[$moi['vai_tro']], $lyDo);
        }

        return $doi;
    }

    /** Lý do không khoá được, null nếu khoá được. */
    public static function lyDoKhongKhoa(string $id): ?string
    {
        $taiKhoan = self::tim($id);

        return match (true) {
            $taiKhoan === null => 'Không có tài khoản này.',
            $taiKhoan['trang_thai'] === self::KHOA => 'Tài khoản đã khoá rồi.',
            $id === self::hienTaiId() => 'Không tự khoá tài khoản của mình.',
            self::laAdminCuoi($id) => 'Phải còn ít nhất một Admin đang dùng.',
            default => null,
        };
    }

    public static function khoa(string $id, string $lyDo = ''): void
    {
        Quyen::yeuCau('tai_khoan');

        if (($loi = self::lyDoKhongKhoa($id)) !== null) {
            throw new LoiNghiepVu($loi);
        }

        self::datTrangThai($id, self::KHOA, $lyDo);
    }

    public static function moKhoa(string $id, string $lyDo = ''): void
    {
        Quyen::yeuCau('tai_khoan');

        $taiKhoan = self::tim($id) ?? throw new LoiNghiepVu('Không có tài khoản này.');

        if ($taiKhoan['trang_thai'] === self::DANG_DUNG) {
            throw new LoiNghiepVu('Tài khoản đang dùng, không cần mở khoá.');
        }

        self::datTrangThai($id, self::DANG_DUNG, $lyDo);
    }

    private static function datTrangThai(string $id, string $trangThai, string $lyDo): void
    {
        $tatCa = KhoTam::lay('nguoi_dung');
        $cu = $tatCa[$id]['trang_thai'];
        $tatCa[$id]['trang_thai'] = $trangThai;
        KhoTam::dat('nguoi_dung', $tatCa);

        NhatKy::ghi('Tài khoản', $tatCa[$id]['ten'], 'Trạng thái', self::TRANG_THAI[$cu], self::TRANG_THAI[$trangThai], $lyDo);
    }

    private static function laAdminCuoi(string $id): bool
    {
        $admin = collect(KhoTam::lay('nguoi_dung'))
            ->where('vai_tro', self::ADMIN)
            ->where('trang_thai', self::DANG_DUNG);

        return $admin->has($id) && $admin->count() === 1;
    }

    private static function kiemTen(string $ten, ?string $boQua): void
    {
        if ($ten === '' || mb_strlen($ten) > 40) {
            throw new LoiNghiepVu('Tên hiển thị dài 1 đến 40 ký tự.');
        }

        $trung = collect(KhoTam::lay('nguoi_dung'))
            ->contains(fn (array $d, string $id): bool => $id !== $boQua && Str::lower($d['ten']) === Str::lower($ten));

        if ($trung) {
            throw new LoiNghiepVu('Tên hiển thị này đã có.');
        }
    }

    private static function kiemVaiTro(string $vai): void
    {
        if (! isset(self::VAI_TRO[$vai])) {
            throw new LoiNghiepVu('Chọn vai trò.');
        }
    }
}
