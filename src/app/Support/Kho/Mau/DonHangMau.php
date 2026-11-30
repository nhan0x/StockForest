<?php

namespace App\Support\Kho\Mau;

use App\Support\DuLieuMau;

/**
 * Phiên in đơn mẫu: ngày 26/11 (hai phiên đã xác nhận, đối chiếu khớp và đã chốt) và phiên 1 ngày 27/11
 * (chưa xác nhận). Phiên 2 ngày 27/11 chỉ có khi bấm giả lập skill gửi. Mã phiếu là mã bịa.
 */
class DonHangMau
{
    public const MA_P2 = '2711-P2';

    /** Ngày 26/11: mã phiếu => [phiên, kênh, giờ phiếu, số đơn, dòng hàng]. Tổng 339 chai, 144 đơn. */
    private const PHIEU_2611 = [
        'EX126110011' => ['2611-P1', 'Shopee', '08:55', 24, ['oil' => 2, 'u50' => 14, 'u30' => 12, 'x40' => 4, 'g330' => 6, 'g100' => 5, 'x100' => 4]],
        'EX126110012' => ['2611-P1', 'TikTok', '08:58', 38, ['u50' => 22, 'u30' => 21, 'u10' => 6, 'x120' => 5, 'x40' => 9, 'g330' => 12, 'g100' => 10, 'x100' => 5]],
        'EX126110013' => ['2611-P1', 'TikTok', '08:58', 41, ['oil' => 3, 'u50' => 26, 'u30' => 24, 'u10' => 5, 'x120' => 4, 'x40' => 8, 'g330' => 14, 'g100' => 9, 'x100' => 6]],
        'EX126110021' => ['2611-P2', 'Shopee', '14:12', 12, ['u50' => 7, 'u30' => 6, 'x40' => 2, 'g330' => 3, 'g100' => 3, 'x100' => 2]],
        'EX126110022' => ['2611-P2', 'TikTok', '14:15', 29, ['oil' => 1, 'u50' => 21, 'u30' => 19, 'u10' => 4, 'x120' => 3, 'x40' => 6, 'g330' => 14, 'g100' => 8, 'x100' => 4]],
    ];

    public static function phien(): array
    {
        $lanGui = fn (string $kenh, string $luc, int $soPhieu, int $soDon): array => [
            'kenh' => $kenh, 'luc' => $luc, 'so_phieu' => $soPhieu, 'so_don' => $soDon, 'so_van_don' => $soDon,
        ];

        return [
            '2611-P1' => [
                'ma' => '2611-P1', 'ngay' => '2026-11-26', 'so_tt' => 1, 'nguon' => 'skill', 'trang_thai' => 'da_xac_nhan',
                'xac_nhan' => ['nguoi' => 'nvkho1', 'luc' => '2026-11-26 10:05'],
                'lan_gui' => [$lanGui('Shopee', '2026-11-26 09:12', 1, 24), $lanGui('TikTok', '2026-11-26 09:13', 2, 79)],
            ],
            '2611-P2' => [
                'ma' => '2611-P2', 'ngay' => '2026-11-26', 'so_tt' => 2, 'nguon' => 'skill', 'trang_thai' => 'da_xac_nhan',
                'xac_nhan' => ['nguoi' => 'nvkho2', 'luc' => '2026-11-26 15:10'],
                'lan_gui' => [$lanGui('Shopee', '2026-11-26 14:30', 1, 12), $lanGui('TikTok', '2026-11-26 14:31', 1, 29)],
            ],
            '2711-P1' => [
                'ma' => '2711-P1', 'ngay' => '2026-11-27', 'so_tt' => 1, 'nguon' => 'skill', 'trang_thai' => 'cho_xac_nhan',
                'xac_nhan' => null,
                'lan_gui' => array_map(fn (array $g): array => [
                    'kenh' => $g['kenh'], 'luc' => '2026-11-27 '.substr($g['nhan_luc'], -5),
                    'so_phieu' => $g['so_phieu'], 'so_don' => $g['so_don'], 'so_van_don' => $g['so_van_don'],
                ], DuLieuMau::lanGuiTuSkill()),
            ],
        ];
    }

    public static function phieu(): array
    {
        $ra = [];

        foreach (self::PHIEU_2611 as $ma => [$phien, $kenh, $gio, $soDon, $dong]) {
            $ra[$ma] = ['ma' => $ma, 'phien' => $phien, 'kenh' => $kenh, 'gio' => $gio, 'so_don' => $soDon, 'dong' => $dong, 'ban_cu' => []];
        }

        $dongPhieu = DuLieuMau::dongPhieu();

        foreach (DuLieuMau::phieuSalework() as $ma => $p) {
            $ra[$ma] = [
                'ma' => $ma, 'phien' => $p['ma_phien'], 'kenh' => $p['kenh'], 'gio' => substr($p['gio'], -5),
                'so_don' => $p['so_don'], 'dong' => $dongPhieu[$ma], 'ban_cu' => [],
            ];
        }

        return $ra;
    }

    /** Hàng ngoài file của ngày 26/11: một đơn hoả tốc, một đơn ngoài sàn, hai quà không hiện. */
    public static function boSung(): array
    {
        $dong = fn (string $id, string $sp, string $lyDo, ?string $ma, string $nguoi, string $gio): array => [
            'id' => $id, 'phien' => '2611-P2', 'ngay' => '2026-11-26', 'sp' => $sp, 'so_luong' => 1, 'ly_do_key' => $lyDo,
            'ma_van_don' => $ma, 'trang_thai' => 'da_ghi', 'nguoi' => $nguoi, 'luc' => "2026-11-26 {$gio}",
        ];

        return [
            'BS001' => $dong('BS001', 'u30', 'hoa_toc', 'HT2611001', 'nvkho2', '15:20'),
            'BS002' => $dong('BS002', 'oil', 'ngoai_san', 'NS2611001', 'nvkho2', '15:25'),
            'BS003' => $dong('BS003', 'g100', 'qua', null, 'nvkho1', '18:54'),
            'BS004' => $dong('BS004', 'x100', 'qua', null, 'nvkho1', '18:54'),
        ];
    }

    /** Phiếu xuất bổ sung còn nháp từ tối 25/11: một trong các điều kiện chưa đạt của đợt kiểm. */
    public static function phieuNhap(): array
    {
        return [
            'PN001' => [
                'id' => 'PN001', 'ngay' => '2026-11-25', 'luc' => '2026-11-25 18:41', 'nguoi' => 'nvkho1',
                'ly_do_key' => 'qua', 'dong' => ['g100' => 1, 'x100' => 1], 'trang_thai' => 'nhap', 'xu_ly' => null,
            ],
        ];
    }

    public static function doiChieu(): array
    {
        $phien = ['2611-P1', '2611-P2'];

        return [
            '2026-11-26' => [
                'file' => ['ten' => 'xuat_nhap_26-11.xlsx', 'kich_ban' => 'khop', 'luc' => '2026-11-26 19:05', 'nguoi' => 'nvkho1'],
                'excel' => array_map(
                    fn (array $p): array => ['kenh' => $p['kenh'], 'so_don' => $p['so_don'], 'dong' => $p['dong']],
                    array_filter(self::phieu(), fn (array $p): bool => in_array($p['phien'], $phien, true)),
                ),
                'ly_do' => [],
                'chot' => ['nguoi' => 'admin', 'luc' => '2026-11-26 19:20'],
                'nhat_ky_khoa' => [['loai' => 'chot', 'nguoi' => 'admin', 'luc' => '2026-11-26 19:20', 'ly_do' => '']],
            ],
        ];
    }

    /** Hai gói skill sẽ gửi cho phiên 2 (minh hoạ): Shopee rồi TikTok. */
    public static function payloadP2(string $gio): array
    {
        $goi = fn (string $kenh, array $phieu, array $vanDon): array => [
            'ma_phien' => self::MA_P2, 'ngay' => '2026-11-27', 'kenh' => $kenh, 'phieu' => $phieu, 'van_don' => $vanDon,
        ];
        $phieu = fn (string $ma, int $soDon, array $dong): array => ['ma' => $ma, 'gio' => $gio, 'so_don' => $soDon, 'dong' => $dong];
        $ma = fn (string $donVi, string $khuon, int $tu, int $den): array => array_map(
            fn (int $i): array => ['ma' => sprintf($khuon, $i), 'don_vi' => $donVi],
            range($tu, $den),
        );

        return [
            $goi('Shopee', [
                $phieu('EX127110021', 6, ['FOREST_HAIR_50ML' => 3, 'FOREST_HAIR_30ML' => 3, 'DAU_GOI_FOREST_HAIR_100ML' => 1, 'DAU_XA_FOREST_HAIR_100ML' => 1]),
            ], $ma('SHOPEE EX', 'SPXVN0000%03dM', 101, 106)),
            $goi('TikTok', [
                $phieu('EX127110022', 5, ['FOREST_HAIR_50ML' => 4, 'XIT_FORESTHAIR_40ML' => 2, 'YONEYA_OIL' => 1]),
                $phieu('EX127110023', 4, ['FOREST_HAIR_30ML' => 3, 'DAU_GOI_FOREST_HAIR_330ML' => 2]),
            ], [...$ma('J&T', '8620000000%03dM', 101, 107), ...$ma('BEST', 'TTVN00000%03dM', 101, 102)]),
        ];
    }

    /**
     * Bản phác thảo không đọc file: "file Excel" là bản chụp các phiếu đang có của ngày.
     * Mẫu 'lech' dựng ba loại lỗi: một phiếu lệch số lượng, một phiếu Excel không có, một phiếu skill bỏ sót.
     * Số lệch tính từ số mẫu ban đầu nên nạp lại sau khi sửa phiếu vẫn ra đúng số cũ.
     *
     * @param  array<string, array{kenh: string, so_don: int, dong: array<string, int>}>  $phieuSkill
     */
    public static function excelDungSan(string $ngay, string $kichBan, array $phieuSkill): array
    {
        $excel = array_map(
            fn (array $p): array => ['kenh' => $p['kenh'], 'so_don' => $p['so_don'], 'dong' => $p['dong']],
            $phieuSkill,
        );

        if ($kichBan !== 'lech' || $excel === []) {
            return $excel;
        }

        $goc = self::phieu();

        if ($ngay === '2026-11-27') {
            [$maLech, $spLech, $maThieu, $maThem] = ['EX180465447', 'u30', 'EX116042921', 'EXMINHHOA01'];
        } else {
            $cacMa = array_keys($excel);
            $maLech = $cacMa[0];
            $spLech = array_key_first($excel[$maLech]['dong']);
            $maThieu = $cacMa[1] ?? null;
            $maThem = 'EXMINHHOA'.substr($ngay, 8, 2);
        }

        if (isset($excel[$maLech])) {
            $excel[$maLech]['dong'][$spLech] = ($goc[$maLech]['dong'][$spLech] ?? $excel[$maLech]['dong'][$spLech]) + 1;
        }

        unset($excel[$maThieu]);
        $excel[$maThem] = ['kenh' => 'TikTok', 'so_don' => 2, 'dong' => ['u50' => 2, 'u30' => 1]];

        return $excel;
    }
}
