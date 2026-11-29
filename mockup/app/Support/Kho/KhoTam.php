<?php

namespace App\Support\Kho;

use App\Support\Kho\Mau\DanhMucMau;
use App\Support\Kho\Mau\DonHangMau;
use App\Support\Kho\Mau\HoanHangMau;
use App\Support\Kho\Mau\KiemKhoMau;

/**
 * Kho tạm của bản phác thảo: không có database, mọi thứ thay đổi được nằm trong một khóa session 'sf'.
 * Chỉ lưu mảng và giá trị đơn (session được ghi dạng JSON).
 *
 * Phần dữ liệu mẫu không bao giờ bị sửa tại chỗ (sổ kho mẫu, mã vận đơn mẫu, lịch sử mẫu) được dựng lại
 * từ các lớp trong thư mục Mau; session chỉ giữ phần thêm mới hoặc đã đổi.
 */
class KhoTam
{
    public const KHOA = 'sf';

    public const PHIEN_BAN = 2;

    /** Khóa session của các trang bản phác thảo cũ, xoá cùng lúc khi làm lại dữ liệu mẫu. */
    private const KHOA_CU = [
        'phieu_xuat_2711', 'doi_chieu', 'so_kho', 'de_xuat_moi', 'qt_de_xuat', 'qt_kiem',
        'qt_san_pham', 'qt_tai_khoan', 'qt_lich_su', 'dem_kho',
    ];

    /** @return array<string, mixed> toàn bộ kho, tự nạp dữ liệu mẫu ở lần đọc đầu */
    public static function tatCa(): array
    {
        $kho = session(self::KHOA);

        if (! is_array($kho) || ($kho['v'] ?? null) !== self::PHIEN_BAN) {
            $kho = self::taoMau();
            session()->put(self::KHOA, $kho);
        }

        return $kho;
    }

    public static function lay(string $duongDan, mixed $macDinh = null): mixed
    {
        return data_get(self::tatCa(), $duongDan, $macDinh);
    }

    /** Đường dẫn chỉ được ghép từ khóa nội bộ (không chứa dấu chấm do người dùng nhập). */
    public static function dat(string $duongDan, mixed $giaTri): void
    {
        $kho = self::tatCa();
        data_set($kho, $duongDan, $giaTri);
        session()->put(self::KHOA, $kho);
    }

    /** Số thứ tự tiếp theo của một loại bản ghi. */
    public static function soMoi(string $loai): int
    {
        $so = (int) self::lay("stt.{$loai}", 0) + 1;
        self::dat("stt.{$loai}", $so);

        return $so;
    }

    /** "Làm lại dữ liệu mẫu": quên cả kho. Người đang dùng được giữ nguyên. */
    public static function lamLai(): void
    {
        session()->forget([self::KHOA, ...self::KHOA_CU]);
    }

    /** @return array<string, mixed> */
    private static function taoMau(): array
    {
        $hoan = HoanHangMau::tatCa();

        return [
            'v' => self::PHIEN_BAN,
            'gio_cuoi' => DongHo::GIO_MAU_CUOI,
            'nguoi_dung' => DanhMucMau::nguoiDung(),
            'san_pham' => DanhMucMau::sanPham(),
            'combo' => DanhMucMau::combo(),
            'khu' => DanhMucMau::khu(),
            'phien' => DonHangMau::phien(),
            'phieu' => DonHangMau::phieu(),
            'bo_sung' => DonHangMau::boSung(),
            'phieu_nhap' => DonHangMau::phieuNhap(),
            'doi_chieu' => DonHangMau::doiChieu(),
            'van_don' => [],
            'so_cai' => [],
            'de_xuat' => KiemKhoMau::deXuat(),
            'dot_kiem' => KiemKhoMau::dotKiem(),
            'kien' => $hoan['kien'],
            'phieu_kiem' => $hoan['phieu_kiem'],
            'ho_so' => $hoan['ho_so'],
            'nhat_ky' => [],
            'stt' => [
                'so_cai' => 0,
                'de_xuat' => count(KiemKhoMau::deXuat()),
                'bo_sung' => count(DonHangMau::boSung()),
                'phieu_nhap' => count(DonHangMau::phieuNhap()),
                'kien' => count($hoan['kien']),
                'phieu_kiem' => count($hoan['phieu_kiem']),
                'ho_so' => count($hoan['ho_so']),
                'nop' => KiemKhoMau::SO_NOP_MAU,
                'dem_lai' => 0,
                'ra_vao' => KiemKhoMau::SO_RA_VAO_MAU,
                'dot' => 0,
            ],
        ];
    }
}
