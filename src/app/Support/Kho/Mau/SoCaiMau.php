<?php

namespace App\Support\Kho\Mau;

use App\Support\DuLieuMau;
use App\Support\Kho\DongHo;
use App\Support\Kho\SoCai;

/**
 * Sổ kho mẫu (chỉ thêm, không sửa): lịch sử 02-25/11 nằm trong tồn mốc, ngày 26/11 sau mốc.
 * Ngày 27/11 không có dòng nào: các phiên in của ngày này chưa xác nhận phiếu xuất.
 *
 * Dựng một lần cho mỗi tiến trình từ các lớp mẫu khác, nên số liệu luôn khớp nhau.
 */
class SoCaiMau
{
    private static ?array $tatCa = null;

    /** Giờ ghi phiếu xuất của mỗi ngày lịch sử (trước mốc đếm 17:30 của đợt kiểm 25/11). */
    private const GIO_XUAT_LICH_SU = '17:00';

    /** @return array<string, array<string, mixed>> khóa là mã dòng, theo thứ tự ghi */
    public static function tatCa(): array
    {
        return self::$tatCa ??= self::dung();
    }

    private static function dung(): array
    {
        $dong = [];
        $them = function (string $luc, array $d) use (&$dong): void {
            $dong[] = ['luc' => $luc, 'stt' => count($dong)] + $d;
        };
        $truTon = array_map(fn (array $s): bool => $s['tru_ton'], DuLieuMau::sanPham());

        // 1. Xuất theo đơn từng ngày lịch sử.
        foreach (LichSuMau::xuatTheoNgay() as $ngay => $xuat) {
            $luc = $ngay.' '.self::GIO_XUAT_LICH_SU;
            $nhan = DongHo::ngayNgan($ngay);

            foreach ($xuat as $sp => $so) {
                $them($luc, self::dong($ngay, $luc, SoCai::XUAT_DON, $sp, -$so, 'A', null, "Xuất theo phiếu ngày {$nhan}", 'nvkho1', ['loai' => 'lich_su', 'id' => $ngay]));
            }
        }

        // 2. Nhập, chuyển khu, quà, hỏng... của lịch sử.
        foreach (LichSuMau::dongKhac() as [$khoa, $ngayTrongThang, $gio, $loai, $sp, $so, $tu, $den, $lyDo, $nguoi, $nhom]) {
            $ngay = LichSuMau::ngay($ngayTrongThang);
            $luc = "{$ngay} {$gio}";
            $them($luc, self::dong($ngay, $luc, $loai, $sp, $so, $tu, $den, $lyDo, $nguoi, null, $nhom));
        }

        // 3. Ngày 26/11: phiếu xuất của hai phiên đã xác nhận và hàng ngoài file.
        $phien = DonHangMau::phien();
        $theoPhien = [];

        foreach (DonHangMau::phieu() as $p) {
            if ($phien[$p['phien']]['ngay'] !== '2026-11-26') {
                continue;
            }

            foreach ($p['dong'] as $sp => $so) {
                $theoPhien[$p['phien']][$sp] = ($theoPhien[$p['phien']][$sp] ?? 0) + $so;
            }
        }

        foreach ($theoPhien as $ma => $theoSp) {
            $luc = $phien[$ma]['xac_nhan']['luc'];

            foreach ($theoSp as $sp => $so) {
                if ($truTon[$sp] ?? false) {
                    $them($luc, self::dong('2026-11-26', $luc, SoCai::XUAT_DON, $sp, -$so, 'A', null, "Phiên {$ma}", $phien[$ma]['xac_nhan']['nguoi'], ['loai' => 'phien', 'id' => $ma]));
                }
            }
        }

        foreach (DonHangMau::boSung() as $b) {
            [$loai, $lyDo] = match ($b['ly_do_key']) {
                'qua' => [SoCai::QUA, 'Quà không hiện'],
                'bu' => [SoCai::BU_HANG, 'Bù hàng'],
                'hoa_toc' => [SoCai::XUAT_DON, 'Đơn hỏa tốc'],
                default => [SoCai::XUAT_DON, 'Đơn ngoài sàn'],
            };
            $them($b['luc'], self::dong($b['ngay'], $b['luc'], $loai, $b['sp'], -$b['so_luong'], 'A', null, $lyDo, $b['nguoi'], ['loai' => 'phien', 'id' => $b['phien'], 'bo_sung' => $b['id']]));
        }

        // 4. Hàng hoàn đạt từ các phiếu kiểm mẫu (chỉ số đạt mới cộng kho).
        foreach (HoanHangMau::tatCa()['phieu_kiem'] as $pk) {
            $dat = [];

            foreach ($pk['dong'] as $d) {
                $dat[$d['sp']] = ($dat[$d['sp']] ?? 0) + $d['dat'];
            }

            foreach (array_filter($dat) as $sp => $so) {
                $them($pk['luc'], self::dong(substr($pk['luc'], 0, 10), $pk['luc'], SoCai::HANG_HOAN, $sp, $so, null, $pk['khu'], 'Hàng trả đạt', $pk['nguoi'], ['loai' => 'hoan', 'id' => $pk['id']]));
            }
        }

        // 5. Điều chỉnh đã duyệt trong lịch sử.
        foreach (KiemKhoMau::deXuatGoc() as $x) {
            if ($x['trang_thai'] === 'duyet' && $x['dong_so'] !== null) {
                $luc = $x['xu_ly']['luc'];
                $them($luc, self::dong(substr($luc, 0, 10), $luc, SoCai::DIEU_CHINH, $x['sp'], $x['so_luong'], $x['so_luong'] < 0 ? $x['khu'] : null, $x['so_luong'] > 0 ? $x['khu'] : null, $x['ly_do'], $x['xu_ly']['nguoi'], ['loai' => 'de_xuat', 'id' => $x['id']]));
            }
        }

        usort($dong, fn (array $a, array $b): int => [$a['luc'], $a['stt']] <=> [$b['luc'], $b['stt']]);

        $ra = [];

        foreach ($dong as $i => $d) {
            $id = sprintf('SK%04d', $i + 1);
            unset($d['luc'], $d['stt']);
            $ra[$id] = ['id' => $id] + $d;
        }

        return $ra;
    }

    private static function dong(
        string $ngay,
        string $luc,
        string $loai,
        string $sp,
        int $soLuong,
        ?string $tuKhu,
        ?string $denKhu,
        string $lyDo,
        string $nguoi,
        ?array $ref = null,
        ?string $nhom = null,
    ): array {
        return [
            'ngay' => $ngay, 'gio_ghi' => $luc, 'loai' => $loai, 'sp' => $sp, 'so_luong' => $soLuong,
            'tu_khu' => $tuKhu, 'den_khu' => $denKhu, 'ly_do' => $lyDo, 'nguoi' => $nguoi,
            'ref' => $ref, 'nhom_chuyen' => $nhom, 'dong_goc' => null, 'dao' => false,
            'ghi_sau_chot' => false, 'ly_do_sau_chot' => null,
        ];
    }
}
