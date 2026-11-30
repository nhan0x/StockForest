<?php

namespace App\Support;

/**
 * Đọc dữ liệu thật đã trích xuất từ file Google Sheet ĐƠN HÀNG mới nhất
 * (src/database/data/sheet_don_hang.json, ~240 KB).
 */
class SheetDonHangData
{
    private static ?array $cache = null;

    /** @return array{ngay_moi_nhat: string, thong_ke_ngay: array<string, mixed>, van_don: array<string, array<string, mixed>>, bom_huy: list<array<string, mixed>>, ho_so: list<array<string, mixed>>} */
    public static function tatCa(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        $path = database_path('data/sheet_don_hang.json');
        if (! is_file($path)) {
            return self::$cache = [
                'ngay_moi_nhat' => '2026-11-26',
                'thong_ke_ngay' => [],
                'van_don' => [],
                'bom_huy' => [],
                'ho_so' => [],
            ];
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        return self::$cache = is_array($decoded) ? $decoded : [
            'ngay_moi_nhat' => '2026-11-26',
            'thong_ke_ngay' => [],
            'van_don' => [],
            'bom_huy' => [],
            'ho_so' => [],
        ];
    }

    public static function ngayMoiNhat(): string
    {
        return (string) (self::tatCa()['ngay_moi_nhat'] ?? '2026-11-26');
    }

    /** @return array<string, array{san_pham: array<string, array{Shopee: int, TikTok: int, NS: int, HT: int, tong: int}>, ghi_chu: list<string>}> */
    public static function thongKeNgay(): array
    {
        return self::tatCa()['thong_ke_ngay'] ?? [];
    }

    /** @return array<string, array<string, mixed>> */
    public static function vanDon(): array
    {
        return self::tatCa()['van_don'] ?? [];
    }

    /** @return list<array<string, mixed>> */
    public static function bomHuy(): array
    {
        return self::tatCa()['bom_huy'] ?? [];
    }

    /** @return list<array<string, mixed>> */
    public static function hoSo(): array
    {
        return self::tatCa()['ho_so'] ?? [];
    }
}
