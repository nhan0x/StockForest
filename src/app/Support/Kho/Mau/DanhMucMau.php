<?php

namespace App\Support\Kho\Mau;

use App\Support\DuLieuMau;

/** Dữ liệu mẫu của danh mục: tài khoản, sản phẩm, combo, khu đếm. */
class DanhMucMau
{
    /** @return array<string, array{ten: string, vai_tro: string, trang_thai: string}> */
    public static function nguoiDung(): array
    {
        $tk = fn (string $ten, string $vaiTro): array => ['ten' => $ten, 'vai_tro' => $vaiTro, 'trang_thai' => 'dang_dung'];

        return [
            'admin' => $tk('Admin', 'admin'),
            'admin2' => $tk('Admin 2', 'admin'),
            'nvkho1' => $tk('NV Kho 1', 'nhan-vien'),
            'nvkho2' => $tk('NV Kho 2', 'nhan-vien'),
        ];
    }

    public static function sanPham(): array
    {
        return array_map(fn (array $s): array => [
            'ten' => $s['ten'], 'ngan' => $s['ngan'], 'barcode' => $s['barcode'], 'ma_salework' => $s['ma_salework'],
            'vao_thong_ke' => $s['vao_thong_ke'], 'tru_ton' => $s['tru_ton'], 'dang_dung' => true,
        ], DuLieuMau::sanPham());
    }

    /** 'xac_nhan' false: thành phần đang là giả định hoặc chưa rõ. */
    public static function combo(): array
    {
        return [
            'goi_xa' => ['ten' => 'Cặp gội xả', 'thanh_phan' => ['gy' => 1, 'xy' => 1], 'xac_nhan' => true],
            'xa_oil' => ['ten' => 'Xả + Oil', 'thanh_phan' => ['xy' => 1, 'oil' => 1], 'xac_nhan' => true],
            'kem_u_oil' => ['ten' => 'Kem ủ + Oil', 'thanh_phan' => ['ku' => 1, 'oil' => 1], 'xac_nhan' => false],
            'combo_3' => ['ten' => 'Combo 3 Yoneya', 'thanh_phan' => [], 'xac_nhan' => false],
        ];
    }

    /** Phiếu giấy của từng khu, thêm Mineoki vào khu A. */
    public static function khu(): array
    {
        $khu = DuLieuMau::khu();
        $khu['A']['san_pham'][] = 'mineoki';

        return $khu;
    }
}
