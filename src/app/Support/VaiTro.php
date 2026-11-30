<?php

namespace App\Support;

/** Chỉ để xem thử bản phác thảo: vai trò được chọn bằng nút trên thanh trên cùng, lưu trong session. */
class VaiTro
{
    public const ADMIN = 'admin';

    public const NHAN_VIEN = 'nhan-vien';

    public static function hienTai(): string
    {
        return session('vai_tro', self::ADMIN);
    }

    public static function laAdmin(): bool
    {
        return self::hienTai() === self::ADMIN;
    }

    public static function ten(): string
    {
        return self::laAdmin() ? 'Admin' : 'Nhân viên';
    }
}
