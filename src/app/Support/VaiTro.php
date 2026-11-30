<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * Nguồn phân quyền chuẩn đọc trực tiếp từ tài khoản đã đăng nhập (fail-closed: khách không bao giờ là Admin).
 */
class VaiTro
{
    public const ADMIN = 'admin';

    public const NHAN_VIEN = 'nhan-vien';

    public static function nguoiDung(): ?User
    {
        $user = Auth::user();

        return $user instanceof User ? $user : null;
    }

    public static function hienTai(): string
    {
        $user = self::nguoiDung();

        if ($user === null || ! $user->is_active || $user->locked_at !== null) {
            return '';
        }

        return $user->role;
    }

    public static function laAdmin(): bool
    {
        $user = self::nguoiDung();

        return $user !== null && $user->isAdmin();
    }

    public static function ten(): string
    {
        $user = self::nguoiDung();

        return $user !== null ? $user->name : 'Khách';
    }
}
