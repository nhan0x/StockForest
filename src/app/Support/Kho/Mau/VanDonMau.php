<?php

namespace App\Support\Kho\Mau;

use App\Support\DuLieuMau;
use App\Support\Kho\DanhMuc;
use App\Support\Kho\PhienIn;
use App\Support\Kho\VanDonKho;

/**
 * Mã vận đơn mẫu (mã giả): lịch sử 02-25/11, ngày 26/11 và 94 mã của phiên 1 ngày 27/11.
 * Trạng thái của mã có kiện hoàn lấy theo HoanHangMau. Dựng một lần cho mỗi tiến trình, không lưu session.
 */
class VanDonMau
{
    private static ?array $tatCa = null;

    private static ?array $theoNgay = null;

    /** Mã giả của một đơn vị trong một ngày. Mã 'khac' cố ý không khớp định dạng nào. */
    public static function ma(string $ngay, string $donVi, int $so): string
    {
        $dd = substr($ngay, 8, 2);

        return match ($donVi) {
            'spx' => sprintf('SPXVN%s%05dM', $dd, $so),
            'jt' => sprintf('85%s%09dM', $dd, $so),
            'best' => sprintf('TTVN%s%06dM', $dd, $so),
            'ghn' => sprintf('GHNVN%s%05dM', $dd, $so),
            default => sprintf('VTPVN%s%05d', $dd, $so),
        };
    }

    /** @return array<string, int> số mã của từng đơn vị trong một ngày lịch sử */
    private static function phanBo(int $d, int $tong): array
    {
        $so = [
            'spx' => (int) round($tong * 0.21),
            'best' => (int) round($tong * 0.11),
            'ghn' => $d % 3 === 0 ? 1 : 0,
            'khac' => $d % 4 === 0 ? 2 : 0,
        ];

        return ['jt' => $tong - array_sum($so)] + $so;
    }

    private static function banGhi(string $ma, string $ngay, ?string $phien, ?string $phieu, string $donVi, string $kenh, string $nguon, string $luc, string $nguoi): array
    {
        return [
            'ma' => $ma, 'ngay' => $ngay, 'phien' => $phien, 'phieu' => $phieu, 'don_vi' => $donVi, 'kenh' => $kenh,
            'nguon' => $nguon, 'them_luc' => $luc, 'nguoi' => $nguoi, 'trang_thai' => VanDonKho::DA_IN,
            'su_kien' => [['luc' => $luc, 'nguoi' => $nguoi, 'tu' => null, 'den' => VanDonKho::DA_IN, 'ghi_chu' => '']],
        ];
    }

    private static function chuyen(array $d, string $den, string $luc, string $nguoi, string $ghiChu = ''): array
    {
        $d['su_kien'][] = ['luc' => $luc, 'nguoi' => $nguoi, 'tu' => $d['trang_thai'], 'den' => $den, 'ghi_chu' => $ghiChu];
        $d['trang_thai'] = $den;

        return $d;
    }

    /** @return array<string, array<string, mixed>> */
    public static function tatCa(): array
    {
        return self::$tatCa ??= self::apKienHoan(self::lichSu() + self::ngay2611() + self::ngay2711());
    }

    /** @return array<string, array<string, mixed>> mã mẫu của một ngày */
    public static function theoNgay(string $ngay): array
    {
        if (self::$theoNgay === null) {
            self::$theoNgay = [];

            foreach (self::tatCa() as $ma => $d) {
                self::$theoNgay[$d['ngay']][$ma] = $d;
            }
        }

        return self::$theoNgay[$ngay] ?? [];
    }

    private static function lichSu(): array
    {
        $ra = [];

        foreach (LichSuMau::soMaTheoNgay() as $ngay => $tong) {
            $d = (int) substr($ngay, 8, 2);
            $nguoi = $d % 2 === 0 ? 'nvkho2' : 'nvkho1';

            foreach (self::phanBo($d, $tong) as $donVi => $so) {
                for ($i = 1; $i <= $so; $i++) {
                    $ma = self::ma($ngay, $donVi, $i);
                    $kenh = DanhMuc::DON_VI[$donVi]['kenh'] ?? '—';
                    $banGhi = self::banGhi($ma, $ngay, null, null, $donVi, $kenh, 'dan', sprintf('%s %02d:%02d', $ngay, 9 + intdiv($i * 7 % 90, 60), $i * 7 % 90 % 60), $nguoi);
                    $banGiao = sprintf('%s 17:%02d', $ngay, $i % 30);

                    $ra[$ma] = match (true) {
                        $donVi === 'jt' && $i === $so && $d % 3 === 0 => self::chuyen($banGhi, VanDonKho::HUY, $banGiao, $nguoi, 'Khách huỷ trước khi giao'),
                        $donVi === 'spx' && $i === $so && in_array($d, [12, 20], true) => self::chuyen($banGhi, VanDonKho::IN_LOI, $banGiao, $nguoi, 'Tem in mờ, đã in lại'),
                        // Hai mã cuối của 25/11 chưa quét bàn giao.
                        $donVi === 'jt' && $i > $so - 2 && $d === 25 => $banGhi,
                        default => self::chuyen($banGhi, VanDonKho::DA_BAN_GIAO, $banGiao, $nguoi, 'Quét bàn giao'),
                    };
                }
            }
        }

        return $ra;
    }

    private static function ngay2611(): array
    {
        $ra = [];
        $stt = ['spx' => 0, 'jt' => 0, 'best' => 0];
        $phien = DonHangMau::phien();

        foreach (DonHangMau::phieu() as $maPhieu => $p) {
            if ($phien[$p['phien']]['ngay'] !== '2026-11-26') {
                continue;
            }

            $lanGui = $phien[$p['phien']]['lan_gui'][$p['kenh'] === 'Shopee' ? 0 : 1];

            for ($i = 1; $i <= $p['so_don']; $i++) {
                // 8 mã cuối của phiếu TikTok chiều đi BEST, còn lại J&T.
                $donVi = match (true) {
                    $p['kenh'] === 'Shopee' => 'spx',
                    $maPhieu === 'EX126110022' && $i > $p['so_don'] - 8 => 'best',
                    default => 'jt',
                };
                $ma = self::ma('2026-11-26', $donVi, ++$stt[$donVi]);
                $banGhi = self::banGhi($ma, '2026-11-26', $p['phien'], $maPhieu, $donVi, $p['kenh'], 'skill', $lanGui['luc'], 'nvkho1');
                $ra[$ma] = self::chuyen($banGhi, VanDonKho::DA_BAN_GIAO, '2026-11-26 17:30', 'nvkho2', 'Quét bàn giao');
            }
        }

        foreach (DonHangMau::boSung() as $b) {
            if ($b['ma_van_don'] === null) {
                continue;
            }

            $donVi = PhienIn::DON_VI_THEO_LY_DO[$b['ly_do_key']];
            $banGhi = self::banGhi($b['ma_van_don'], $b['ngay'], $b['phien'], null, $donVi, DanhMuc::DON_VI[$donVi]['kenh'] ?? '—', 'khai_tay', $b['luc'], $b['nguoi']);
            $ra[$b['ma_van_don']] = self::chuyen($banGhi, VanDonKho::DA_BAN_GIAO, '2026-11-26 17:30', 'nvkho2', 'Quét bàn giao');
        }

        return $ra;
    }

    private static function ngay2711(): array
    {
        $ra = [];
        $lanGui = array_column(DuLieuMau::lanGuiTuSkill(), 'nhan_luc', 'kenh');
        $soTikTok = 0;

        foreach (DuLieuMau::vanDon() as $ma => $v) {
            $maPhieu = match (true) {
                $v['kenh'] === 'Shopee' => 'EX180465447',
                ++$soTikTok <= 20 => 'EX116042921',
                default => 'EX162421284',
            };
            $ra[$ma] = self::banGhi(
                $ma, '2026-11-27', '2711-P1', $maPhieu, DanhMuc::donViTheoTen($v['don_vi']), $v['kenh'], 'skill',
                '2026-11-27 '.substr($lanGui[$v['kenh']], -5), 'nvkho1',
            );
        }

        return $ra;
    }

    private static function apKienHoan(array $ra): array
    {
        $hoan = HoanHangMau::tatCa();

        foreach ($hoan['kien'] as $k) {
            if (! $k['khop_don']) {
                continue;
            }

            $d = $ra[$k['ma']];

            if ($k['trang_thai'] === 'cho_ve') {
                $ra[$k['ma']] = self::chuyen($d, VanDonKho::DANG_HOAN, $k['tao_luc'], 'nvkho1', 'Báo đang hoàn');

                continue;
            }

            // Đơn huỷ trước khi bàn giao: mã thành "Huỷ", không phải hàng hoàn.
            if ($k['loai'] === 'huy' && $d['trang_thai'] === VanDonKho::DA_IN) {
                $ra[$k['ma']] = self::chuyen($d, VanDonKho::HUY, $k['nhan_luc'], $k['nguoi_nhan'], 'Quét kiện về');

                continue;
            }

            $d = self::chuyen($d, VanDonKho::DA_NHAN_HOAN, $k['nhan_luc'], $k['nguoi_nhan'], 'Quét kiện về');

            if ($k['trang_thai'] === 'da_kiem') {
                $phieu = $hoan['phieu_kiem'][$k['phieu_kiem']];
                $d = self::chuyen($d, VanDonKho::DA_KIEM, $phieu['luc'], $phieu['nguoi'], "Phiếu kiểm {$phieu['id']}");
            }

            $ra[$k['ma']] = $d;
        }

        return $ra;
    }
}
