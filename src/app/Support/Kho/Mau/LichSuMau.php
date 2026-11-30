<?php

namespace App\Support\Kho\Mau;

use App\Support\DuLieuMau;

/**
 * Lịch sử mẫu từ 01/11 đến 25/11 (số bịa, cố định, không có ngẫu nhiên lúc chạy).
 * Các dòng này đã nằm trong tồn mốc cuối ngày 25/11 nên chỉ dùng để xem và làm báo cáo.
 */
class LichSuMau
{
    /** Tổng chai xuất theo đơn của từng ngày. Chủ nhật không xuất. */
    private const TONG_XUAT = [
        2 => 410, 3 => 385, 4 => 362, 5 => 398, 6 => 341, 7 => 276, 9 => 512, 10 => 455, 11 => 690, 12 => 402,
        13 => 358, 14 => 289, 16 => 468, 17 => 351, 18 => 307, 19 => 293, 20 => 382, 21 => 263, 23 => 526,
        24 => 372, 25 => 565,
    ];

    /** Tỉ trọng chia tổng ngày ra từng sản phẩm. */
    private const TY_TRONG = [
        'gy' => 172, 'xy' => 155, 'ku' => 131, 'oil' => 495, 'u50' => 2648, 'u30' => 2570, 'u10' => 576, 'x120' => 576,
        'x40' => 1369, 'g330' => 2130, 'x330' => 1325, 'g100' => 1978, 'x100' => 1071,
    ];

    /** Xả 330ml hết hàng sau ngày này (tồn mốc bằng 0). */
    private const NGAY_CUOI_X330 = 17;

    /** Số chai trung bình của một mã vận đơn trong lịch sử. */
    private const CHAI_MOI_DON = 2.6;

    private static ?array $xuat = null;

    /** @return array<string, int> tồn sổ cuối ngày 25/11 */
    public static function moc(): array
    {
        return array_map(fn (array $r): int => $r['ton_so'], DuLieuMau::kiem2511()) + ['mineoki' => 0, 'coc' => 0];
    }

    public static function ngay(int $ngayTrongThang): string
    {
        return sprintf('2026-11-%02d', $ngayTrongThang);
    }

    /** @return array<string, array<string, int>> ngày => sản phẩm => số chai xuất theo đơn */
    public static function xuatTheoNgay(): array
    {
        if (self::$xuat !== null) {
            return self::$xuat;
        }

        $ra = [];

        foreach (self::TONG_XUAT as $d => $tong) {
            $phan = [];

            foreach (self::TY_TRONG as $sp => $w) {
                if ($sp === 'x330' && $d > self::NGAY_CUOI_X330) {
                    continue;
                }

                // Dao động 80% đến 120% theo ngày và sản phẩm, tính từ mã băm nên lần nào cũng như nhau.
                $phan[$sp] = $w * (80 + crc32("{$d}|{$sp}") % 41);
            }

            $ra[self::ngay($d)] = self::chia($tong, $phan);
        }

        return self::$xuat = $ra;
    }

    /** Chia số nguyên theo tỉ trọng, tổng đúng bằng số ban đầu. */
    private static function chia(int $tong, array $trongSo): array
    {
        $mau = array_sum($trongSo);
        $ra = [];
        $du = [];

        foreach ($trongSo as $k => $w) {
            $ra[$k] = intdiv($tong * $w, $mau);
            $du[$k] = ($tong * $w) % $mau;
        }

        arsort($du);

        foreach (array_slice(array_keys($du), 0, $tong - array_sum($ra)) as $k) {
            $ra[$k]++;
        }

        return array_filter($ra);
    }

    /** @return array<string, int> rỗng nếu ngày đó không có file mẫu */
    public static function xuatTrongNgay(string $ngay): array
    {
        return self::xuatTheoNgay()[$ngay] ?? [];
    }

    /** @return array<string, int> ngày => số mã vận đơn mẫu của ngày đó */
    public static function soMaTheoNgay(): array
    {
        return array_map(
            fn (array $xuat): int => (int) round(array_sum($xuat) / self::CHAI_MOI_DON),
            self::xuatTheoNgay(),
        );
    }

    /**
     * Các dòng sổ lịch sử ngoài xuất theo đơn, hàng hoàn và điều chỉnh.
     * [khóa mẫu, ngày, giờ, loại, sản phẩm, số lượng có dấu, từ khu, đến khu, lý do, người, nhóm chuyển]
     * Chuyển khu ghi hai dòng cùng nhóm; riêng lượt Xịt 40ml ngày 25/11 cố ý chỉ có đầu ra.
     */
    public static function dongKhac(): array
    {
        return [
            ['nhap-oil', 3, '14:00', 'Nhập hàng', 'oil', 300, null, 'D', 'Nhập kho', 'nvkho1', null],
            ['shopee-u30', 4, '16:20', 'Gửi kho Shopee', 'u30', -240, 'D', null, 'Gửi kho sàn', 'nvkho1', null],
            ['shopee-u50', 4, '16:21', 'Gửi kho Shopee', 'u50', -180, 'D', null, 'Gửi kho sàn', 'nvkho1', null],
            ['mau-u30', 5, '17:30', 'Mẫu / KOC / live', 'u30', -2, 'A', null, 'Phòng live', 'nvkho1', null],
            ['qua-x100', 7, '11:15', 'Quà bổ sung', 'x100', -2, 'A', null, 'Quà không hiện', 'nvkho2', null],
            ['hong-u10', 9, '17:45', 'Hỏng / bể', 'u10', -1, 'A', null, 'Rách vỏ', 'nvkho2', null],
            ['nhap-u50', 10, '09:00', 'Nhập hàng', 'u50', 2000, null, 'D', 'Nhập kho', 'nvkho1', null],
            ['ck-u30-ra', 10, '17:10', 'Chuyển khu', 'u30', -240, 'F', 'C', 'Quấn xốp', 'nvkho2', 'CKM-1'],
            ['ck-u30-vao', 10, '17:10', 'Chuyển khu', 'u30', 240, 'F', 'C', 'Quấn xốp', 'nvkho2', 'CKM-1'],
            ['bu-u30', 11, '18:05', 'Bù hàng', 'u30', -3, 'A', null, 'Gửi bù đơn thiếu', 'nvkho2', null],
            ['nhap-u30', 12, '08:50', 'Nhập hàng', 'u30', 1500, null, 'F', 'Nhập kho', 'nvkho2', null],
            ['mau-u50', 12, '17:35', 'Mẫu / KOC / live', 'u50', -3, 'A', null, 'Phòng live', 'nvkho1', null],
            ['nhap-x100', 13, '14:30', 'Nhập hàng', 'x100', 600, null, 'E', 'Nhập kho', 'nvkho1', null],
            ['shopee-x40', 14, '10:50', 'Gửi kho Shopee', 'x40', -150, 'D', null, 'Gửi kho sàn', 'nvkho1', null],
            ['shopee-g100', 17, '18:40', 'Gửi kho Shopee', 'g100', -392, 'D', null, 'Gửi kho sàn', 'nvkho1', null],
            ['hong-g330', 19, '18:10', 'Hỏng / bể', 'g330', -2, 'A', null, 'Chảy', 'nvkho2', null],
            ['nhap-g330', 20, '09:00', 'Nhập hàng', 'g330', 2000, null, 'D', 'Nhập kho', 'nvkho1', null],
            ['qua-g100', 21, '16:40', 'Quà bổ sung', 'g100', -1, 'A', null, 'Quà không hiện', 'nvkho1', null],
            ['mau-oil', 23, '17:20', 'Mẫu / KOC / live', 'oil', -2, 'A', null, 'Gửi KOC', 'nvkho2', null],
            ['shopee-u10', 24, '15:10', 'Gửi kho Shopee', 'u10', -100, 'D', null, 'Gửi kho sàn', 'nvkho1', null],
            ['ck-u50-ra', 25, '15:00', 'Chuyển khu', 'u50', -10, 'D', 'A', 'Châm hàng lên kệ', 'nvkho2', 'CKM-2'],
            ['ck-u50-vao', 25, '15:00', 'Chuyển khu', 'u50', 10, 'D', 'A', 'Châm hàng lên kệ', 'nvkho2', 'CKM-2'],
            ['ck-x40-ra', 25, '16:05', 'Chuyển khu', 'x40', -40, 'D', 'A', 'Châm hàng lên kệ', 'nvkho2', 'CKM-3'],
        ];
    }
}
