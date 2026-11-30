<?php

namespace App\Support\Kho\Mau;

use App\Support\Kho\DeXuat;
use App\Support\Kho\HoanHang;

/**
 * Lịch sử sửa mẫu: dựng từ chính các bản ghi mẫu nên lịch sử và dữ liệu luôn khớp nhau.
 * Xếp theo thời gian tăng dần (mã lịch sử tăng theo thứ tự ghi).
 */
class NhatKyMau
{
    private static ?array $tatCa = null;

    /** @return list<array<string, mixed>> */
    public static function tatCa(): array
    {
        return self::$tatCa ??= self::dung();
    }

    private static function dung(): array
    {
        $ra = [];
        $ghi = function (string $luc, string $nguoi, string $loai, string $doiTuong, string $truong, ?string $cu, ?string $moi, string $lyDo = '') use (&$ra): void {
            $ra[] = ['luc' => $luc, 'nguoi' => $nguoi, 'loai' => $loai, 'doi_tuong' => $doiTuong, 'truong' => $truong, 'cu' => $cu, 'moi' => $moi, 'ly_do' => $lyDo];
        };

        $ghi('2026-11-15 09:10', 'admin', 'Tài khoản', 'Admin 2', 'Thêm tài khoản', null, 'Admin');
        $ghi('2026-11-20 08:30', 'admin', 'Sản phẩm', 'Mineoki', 'Thêm sản phẩm', null, 'Mineoki · trừ tồn · khu A');
        $ghi('2026-11-20 08:45', 'admin', 'Combo', 'Kem ủ + Oil', 'Thành phần', null, '1 × Kem ủ Yoneya + 1 × Dầu dưỡng Yoneya', 'Giả định, chờ xác nhận');

        // Phiên đã xác nhận ngày 26/11 và đối chiếu ngày.
        $tong = [];

        foreach (DonHangMau::phieu() as $p) {
            $tong[$p['phien']] = ($tong[$p['phien']] ?? 0) + array_sum($p['dong']);
        }

        foreach (DonHangMau::phien() as $ma => $ph) {
            if ($ph['xac_nhan'] !== null) {
                $ghi($ph['xac_nhan']['luc'], $ph['xac_nhan']['nguoi'], 'Phiên in đơn', "Phiên {$ma}", 'Phiếu xuất', 'Chờ xác nhận', 'Đã xác nhận · '.$tong[$ma].' sản phẩm');
            }
        }

        $ghi('2026-11-26 19:05', 'nvkho1', 'Đối chiếu', 'Ngày 26/11', 'Nạp file Excel', null, 'xuat_nhap_26-11.xlsx · khớp');
        $ghi('2026-11-26 19:20', 'admin', 'Đối chiếu', 'Ngày 26/11', 'Chốt ngày', 'Chưa chốt', 'Đã chốt');

        // Đề xuất điều chỉnh.
        foreach (KiemKhoMau::deXuatGoc() as $x) {
            $ma = DeXuat::ma($x['id']).' · '.DanhMucMau::sanPham()[$x['sp']]['ten'];
            $ghi($x['tao_luc'], $x['nguoi'], 'Đề xuất điều chỉnh', $ma, 'Gửi đề xuất', null, ($x['so_luong'] > 0 ? '+' : '−').abs($x['so_luong']), $x['ly_do']);

            if ($x['xu_ly'] !== null) {
                $ghi($x['xu_ly']['luc'], $x['xu_ly']['nguoi'], 'Đề xuất điều chỉnh', $ma, 'Trạng thái', 'Chờ duyệt', DeXuat::TRANG_THAI[$x['trang_thai']][0], $x['xu_ly']['ghi_chu']);
            }
        }

        // Đợt kiểm 25/11.
        $dot = KiemKhoMau::dotKiem()[KiemKhoMau::MA_DOT];
        $ghi($dot['mo']['luc'], $dot['mo']['nguoi'], 'Đợt kiểm', $dot['ten'], 'Mở đợt', null, 'Khu '.implode(', ', array_keys($dot['khu'])).' · mốc '.substr($dot['moc'], 11, 5));

        foreach ($dot['nop'] as $khu => $lan) {
            foreach ($lan as $n) {
                $ghi($n['luc_nop'], $n['nguoi'], 'Đợt kiểm', "{$dot['ten']} · khu {$khu}", 'Nộp số đếm', null, "Lần {$n['lan']} · giờ đếm {$n['gio_dem']}");
            }
        }

        // Hàng hoàn và hồ sơ.
        $hoan = HoanHangMau::tatCa();

        foreach ($hoan['phieu_kiem'] as $pk) {
            $cong = array_sum(array_column($pk['dong'], 'dat'));
            $khong = array_sum(array_map(fn (array $d): int => $d['be'] + $d['da_dung'] + $d['trao'] + $d['thieu'], $pk['dong']));
            $ghi($pk['luc'], $pk['nguoi'], 'Hàng hoàn', "Phiếu kiểm {$pk['id']}", 'Kiểm hàng', null, count($pk['kien'])." kiện · cộng kho {$cong} · không cộng {$khong}", $pk['ghi_chu']);
        }

        foreach ($hoan['ho_so'] as $h) {
            foreach ($h['lich_su'] as $l) {
                $ghi(
                    $l['luc'], $l['nguoi'], 'Hồ sơ trả hàng', $h['id'],
                    $l['tu'] === null ? 'Mở hồ sơ' : 'Trạng thái',
                    $l['tu'] === null ? null : HoanHang::TRANG_THAI_HO_SO[$l['tu']][0],
                    HoanHang::TRANG_THAI_HO_SO[$l['den']][0],
                    $l['ghi_chu'],
                );
            }
        }

        usort($ra, fn (array $a, array $b): int => $a['luc'] <=> $b['luc']);

        return $ra;
    }
}
