<?php

namespace App\Support\Kho\Mau;

/**
 * Hàng bom, huỷ, hoàn mẫu: kiện, phiếu kiểm, hồ sơ trả hàng. Mọi mã và hồ sơ đều là dữ liệu bịa, không có thông tin khách.
 * Mã vận đơn lấy từ VanDonMau::ma() (không đọc VanDonMau::tatCa() để tránh vòng lặp).
 * Trạng thái của mã tương ứng được VanDonMau dựng lại từ đây.
 */
class HoanHangMau
{
    private static ?array $tatCa = null;

    /**
     * [ngày của mã, đơn vị, số thứ tự, loại, giờ nhận, ngày nhận, người nhận, dòng kiểm, ghi chú]
     * Dòng kiểm: sản phẩm => [đạt, bể, đã dùng, tráo, thiếu]. Kiện cùng 'nhóm' (khóa thứ 10) gộp một phiếu kiểm.
     */
    private const DA_KIEM = [
        ['2026-11-12', 'spx', 3, 'bom', '10:20', '2026-11-17', 'nvkho1', ['u50' => [2, 0, 0, 0, 0]], '', null],
        ['2026-11-13', 'jt', 5, 'khach_tra', '09:40', '2026-11-18', 'nvkho2', ['u30' => [1, 1, 0, 0, 0]], 'Khách báo bể', null],
        ['2026-11-14', 'jt', 8, 'bom', '14:10', '2026-11-18', 'nvkho1', ['g330' => [1, 0, 0, 0, 0], 'oil' => [1, 0, 0, 0, 0]], '', null],
        ['2026-11-16', 'spx', 2, 'khach_tra', '10:05', '2026-11-19', 'nvkho2', ['u10' => [0, 1, 0, 0, 0]], 'Vỡ nắp', null],
        ['2026-11-17', 'jt', 12, 'bom', '11:30', '2026-11-20', 'nvkho1', ['x120' => [2, 0, 0, 0, 0]], '', null],
        ['2026-11-18', 'best', 3, 'khach_tra', '15:20', '2026-11-21', 'nvkho2', ['u50' => [0, 0, 1, 0, 0]], 'Đã mở dùng', null],
        ['2026-11-19', 'jt', 9, 'bom', '09:15', '2026-11-23', 'nvkho1', ['u30' => [3, 0, 0, 0, 0], 'u50' => [2, 0, 0, 0, 0]], '', null],
        ['2026-11-20', 'spx', 4, 'khach_tra', '10:45', '2026-11-24', 'nvkho2', ['g100' => [1, 0, 0, 1, 0], 'x100' => [1, 0, 0, 0, 0]], 'Một chai không phải của shop', null],
        ['2026-11-21', 'jt', 15, 'bom', '16:30', '2026-11-24', 'nvkho1', ['x40' => [2, 0, 0, 0, 0]], '', null],
        ['2026-11-23', 'jt', 6, 'bom', '09:50', '2026-11-25', 'nvkho2', ['u50' => [4, 0, 0, 0, 0], 'u30' => [3, 0, 0, 0, 0]], '', null],
        ['2026-11-23', 'best', 2, 'khach_tra', '11:00', '2026-11-25', 'nvkho1', ['oil' => [0, 0, 0, 0, 1]], 'Thiếu chai dầu', null],
        // Ngày 26/11: hai kiện kiểm gộp một phiếu, một kiện có hàng bể.
        ['2026-11-24', 'jt', 3, 'bom', '18:20', '2026-11-26', 'nvkho2', ['u50' => [5, 0, 0, 0, 0]], '', 'gop-2611'],
        ['2026-11-25', 'jt', 9, 'bom', '18:22', '2026-11-26', 'nvkho2', ['u50' => [3, 0, 0, 0, 0], 'oil' => [1, 0, 0, 0, 0]], '', 'gop-2611'],
        ['2026-11-23', 'spx', 7, 'khach_tra', '18:30', '2026-11-26', 'nvkho2', ['u30' => [1, 1, 0, 0, 0]], 'Một chai bể nắp', null],
    ];

    /** Hồ sơ mẫu: [thứ tự kiện (từ 1) hoặc null nếu tạo tay, sàn, shop, mã đơn, trạng thái, hạn, lý do, bằng chứng, người tạo, ngày khui]. */
    private const HO_SO = [
        [2, 'TikTok', 'Shop Forest Hair', 'TT-1118-0031', 'thanh_cong', '2026-11-21 17:00', 'Khách báo bể khi nhận', 'Video khui hàng đã nộp', 'admin', null],
        [4, 'Shopee', 'Shop Forest Hair', 'SP-1119-0007', 'khong_thanh_cong', '2026-11-22 17:00', 'Nắp vỡ do vận chuyển', 'Ảnh kiện hàng', 'admin', null],
        [6, 'TikTok', 'Shop Yoneya', 'TT-1121-0012', 'dang_khieu_nai', '2026-11-28 17:00', 'Khách đã dùng một phần rồi trả', 'Đã quay video khui hàng', 'admin2', null],
        [8, 'TikTok', 'Shop Forest Hair', 'TT-1124-0044', 'cho_video', '2026-11-26 17:00', 'Nhận về có một chai không phải của shop', '', 'admin', null],
        [11, 'Shopee', 'Shop Yoneya', 'SP-1125-0019', 'cho_video', '2026-11-27 17:00', 'Thiếu một chai dầu so với đơn', '', 'admin2', null],
        [14, 'TikTok', 'Shop Forest Hair', 'TT-1126-0025', 'cho_video', '2026-11-29 18:40', 'Một chai bể nắp', '', 'admin', null],
        [null, 'TikTok', 'Shop mẫu 3', 'TT-1118-0102', 'xong', null, 'Khách trả nguyên vẹn, nhận hoàn tiền', 'Ảnh kiện hàng', 'admin', '2026-11-18'],
        [null, 'Shopee', 'Shop Yoneya', 'SP-1126-0033', 'dang_khieu_nai', '2026-12-01 12:00', 'Khách báo hàng đã dùng', 'Chờ khách gửi video', 'admin2', '2026-11-26'],
    ];

    private const NHAN_TINH_TRANG = ['trao', 'thieu', 'be', 'da_dung'];

    /** @return array{kien: array<string, array>, phieu_kiem: array<string, array>, ho_so: array<string, array>} */
    public static function tatCa(): array
    {
        return self::$tatCa ??= self::dung();
    }

    private static function dung(): array
    {
        $kien = [];
        $phieu = [];
        $nhomPhieu = [];
        $thuTuKien = [];
        $demKien = 0;
        $demPhieu = 0;

        foreach (self::DA_KIEM as [$ngayMa, $donVi, $so, $loai, $gio, $ngayNhan, $nguoi, $dong, $ghiChu, $nhom]) {
            $idKien = sprintf('K%04d', ++$demKien);
            $thuTuKien[$demKien] = $idKien;
            $luc = "{$ngayNhan} {$gio}";
            $ma = VanDonMau::ma($ngayMa, $donVi, $so);

            if ($nhom === null || ! isset($nhomPhieu[$nhom])) {
                $idPhieu = sprintf('PK%04d', ++$demPhieu);
                $phieu[$idPhieu] = [
                    'id' => $idPhieu, 'kien' => [], 'dong' => [], 'khu' => 'A', 'ghi_chu' => $ghiChu,
                    'nguoi' => $nguoi, 'luc' => $luc, 'cong_kho' => true, 'dong_so' => [],
                ];

                if ($nhom !== null) {
                    $nhomPhieu[$nhom] = $idPhieu;
                }
            } else {
                $idPhieu = $nhomPhieu[$nhom];
            }

            $phieu[$idPhieu]['kien'][] = $idKien;
            $phieu[$idPhieu]['luc'] = max($phieu[$idPhieu]['luc'], $luc);

            foreach ($dong as $sp => [$dat, $be, $daDung, $trao, $thieu]) {
                $phieu[$idPhieu]['dong'][] = [
                    'sp' => $sp, 'dat' => $dat, 'be' => $be, 'da_dung' => $daDung, 'trao' => $trao, 'thieu' => $thieu, 'kien' => $idKien,
                ];
            }

            $kien[$idKien] = self::banGhiKien($idKien, $ma, $donVi, $loai, 'da_kiem', true, $ngayMa, $luc, $luc, $nguoi, [], $idPhieu, $ghiChu, 'da_ban_giao');
        }

        // Hôm nay (27/11): hai kiện chờ kiểm, một kiện huỷ trước bàn giao, một kiện chưa khớp mã, ba kiện đang hoàn.
        $kien['K0015'] = self::banGhiKien('K0015', VanDonMau::ma('2026-11-25', 'jt', 14), 'jt', 'bom', 'cho_kiem', true, '2026-11-25', '2026-11-27 08:42', '2026-11-27 08:42', 'nvkho2', ['oil' => 1, 'u50' => 2], null, '', 'da_ban_giao');
        $kien['K0016'] = self::banGhiKien('K0016', VanDonMau::ma('2026-11-26', 'spx', 5), 'spx', 'khach_tra', 'cho_kiem', true, '2026-11-26', '2026-11-27 08:50', '2026-11-27 08:50', 'nvkho1', ['u30' => 2], null, '', 'da_ban_giao');
        $kien['K0017'] = self::banGhiKien('K0017', '8620000000007M', 'jt', 'huy', 'cho_kiem', true, '2026-11-27', '2026-11-27 09:05', '2026-11-27 09:05', 'nvkho1', ['u50' => 1], null, 'Khách huỷ trước khi giao', 'da_in');
        $kien['K0018'] = self::banGhiKien('K0018', 'XZ-90412', 'khac', 'chua_ro', 'cho_kiem', false, null, '2026-11-27 09:10', '2026-11-27 09:10', 'nvkho2', [], null, 'Chưa tìm thấy mã trong danh sách vận đơn', null);
        $kien['K0019'] = self::banGhiKien('K0019', VanDonMau::ma('2026-11-26', 'jt', 20), 'jt', 'bom', 'cho_ve', true, '2026-11-26', '2026-11-27 08:10', null, null, ['u50' => 3, 'u30' => 2], null, '', 'da_ban_giao');
        $kien['K0020'] = self::banGhiKien('K0020', VanDonMau::ma('2026-11-25', 'spx', 11), 'spx', 'khach_tra', 'cho_ve', true, '2026-11-25', '2026-11-27 08:12', null, null, ['g330' => 1], null, '', 'da_ban_giao');
        $kien['K0021'] = self::banGhiKien('K0021', VanDonMau::ma('2026-11-26', 'best', 2), 'best', 'bom', 'cho_ve', true, '2026-11-26', '2026-11-27 08:15', null, null, ['u50' => 1], null, '', 'da_ban_giao');

        return [
            'kien' => $kien,
            'phieu_kiem' => $phieu,
            'ho_so' => self::hoSo($kien, $phieu, $thuTuKien),
        ];
    }

    private static function banGhiKien(
        string $id, string $ma, string $donVi, string $loai, string $trangThai, bool $khop, ?string $ngayGui,
        string $taoLuc, ?string $nhanLuc, ?string $nguoiNhan, array $duKien, ?string $phieuKiem, string $ghiChu, ?string $maTruoc,
    ): array {
        return [
            'id' => $id, 'ma' => $ma, 'don_vi' => $donVi, 'loai' => $loai, 'trang_thai' => $trangThai, 'khop_don' => $khop,
            'ngay_gui' => $ngayGui, 'tao_luc' => $taoLuc, 'nhan_luc' => $nhanLuc, 'nguoi_nhan' => $nguoiNhan,
            'du_kien' => $duKien, 'phieu_kiem' => $phieuKiem, 'ghi_chu' => $ghiChu, 'trang_thai_ma_truoc' => $maTruoc,
        ];
    }

    private static function hoSo(array $kien, array $phieu, array $thuTuKien): array
    {
        $ra = [];
        $i = 0;

        foreach (self::HO_SO as [$thuTu, $san, $shop, $maDon, $trangThai, $han, $lyDo, $bangChung, $nguoiTao, $ngayKhui]) {
            $id = sprintf('HS-%03d', ++$i);
            $idKien = $thuTu === null ? null : $thuTuKien[$thuTu];
            $k = $idKien === null ? null : $kien[$idKien];
            $p = $k === null ? null : $phieu[$k['phieu_kiem']];
            $sanPham = [];
            $theoCot = array_fill_keys(self::NHAN_TINH_TRANG, 0);

            foreach ($p['dong'] ?? [] as $d) {
                if ($d['kien'] !== $idKien) {
                    continue;
                }

                $van = $d['be'] + $d['da_dung'] + $d['trao'] + $d['thieu'];

                if ($van > 0) {
                    $sanPham[$d['sp']] = ($sanPham[$d['sp']] ?? 0) + $van;
                }

                foreach (self::NHAN_TINH_TRANG as $cot) {
                    $theoCot[$cot] += $d[$cot];
                }
            }

            $tinhTrang = $k === null
                ? ($maDon === 'SP-1126-0033' ? 'da_dung' : 'nguyen_ven')
                : collect(self::NHAN_TINH_TRANG)->first(fn (string $c): bool => $theoCot[$c] > 0);

            if ($k === null) {
                $sanPham = $maDon === 'SP-1126-0033' ? ['u50' => 1] : ['u30' => 1];
            }

            $taoLuc = $k === null ? "{$ngayKhui} 10:00" : $k['nhan_luc'];
            $lichSu = [['luc' => $taoLuc, 'nguoi' => $nguoiTao, 'tu' => null, 'den' => 'cho_video', 'ghi_chu' => $k === null ? 'Tạo tay' : 'Mở từ phiếu kiểm']];

            if ($trangThai !== 'cho_video') {
                $buoc = match ($trangThai) {
                    'xong' => [['xong', 'Khách trả nguyên vẹn']],
                    'dang_khieu_nai' => [['dang_khieu_nai', 'Đã gửi khiếu nại lên sàn']],
                    default => [['dang_khieu_nai', 'Đã gửi khiếu nại lên sàn'], [$trangThai, $trangThai === 'thanh_cong' ? 'Sàn chấp nhận' : 'Sàn từ chối']],
                };
                $truoc = 'cho_video';

                foreach ($buoc as $j => [$den, $ghiChu]) {
                    $lichSu[] = ['luc' => date('Y-m-d H:i', strtotime($taoLuc.' +'.(($j + 1) * 20).' hours')), 'nguoi' => $nguoiTao, 'tu' => $truoc, 'den' => $den, 'ghi_chu' => $ghiChu];
                    $truoc = $den;
                }
            }

            $ra[$id] = [
                'id' => $id, 'ngay_khui' => $ngayKhui ?? substr($k['nhan_luc'], 0, 10), 'san' => $san, 'shop' => $shop, 'ma_don' => $maDon,
                'ma_van_don' => $k['ma'] ?? '', 'kien' => $idKien, 'phieu_kiem' => $k['phieu_kiem'] ?? null, 'san_pham' => $sanPham,
                'tinh_trang' => $tinhTrang, 'trang_thai' => $trangThai, 'han' => $han, 'ly_do' => $lyDo, 'bang_chung' => $bangChung,
                'tao_luc' => $taoLuc, 'nguoi_tao' => $nguoiTao, 'lich_su' => $lichSu,
            ];
        }

        return $ra;
    }
}
