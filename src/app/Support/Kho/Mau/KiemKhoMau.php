<?php

namespace App\Support\Kho\Mau;

use App\Support\DuLieuMau;

/**
 * Kiểm kho mẫu: đợt kiểm 25/11 đang mở, khu A đến D đã nộp (số lấy từ phiếu giấy 25/11), khu E và F chưa đếm
 * (nộp nốt hai khu này thì số thực đếm trùng đúng phiếu giấy), và các đề xuất điều chỉnh tồn. Hai việc còn vướng để chốt đợt nằm ở sổ kho và phiếu nháp:
 * phiếu xuất bổ sung nháp 25/11 18:41 và lượt chuyển Xịt 40ml khu D sang A mới ghi một đầu.
 */
class KiemKhoMau
{
    public const MA_DOT = 'DK-2511';

    /** Số lần nộp đã có trong dữ liệu mẫu: khu A đến D. Khu E và F còn trống để xem thử việc đếm. */
    public const SO_NOP_MAU = 4;

    public const SO_RA_VAO_MAU = 0;

    /** Số lượng một thùng nguyên trên phiếu giấy (giả định chung cho mọi sản phẩm). */
    private const THUNG = 48;

    /** khu => [người đếm, giờ đếm, giờ nộp] */
    private const NGUOI_DEM = [
        'A' => ['nvkho1', '17:11', '17:18'],
        'B' => ['nvkho2', '17:05', '17:09'],
        'C' => ['nvkho1', '17:20', '17:24'],
        'D' => ['nvkho2', '16:40', '16:47'],
    ];

    private const COT_KHU = ['A' => 0, 'B' => 1, 'C' => 2, 'D' => 3, 'E' => 4, 'F' => 5];

    /** @return array<string, array<string, mixed>> */
    public static function dotKiem(): array
    {
        $khu = array_map(fn (array $k): array => $k['san_pham'], DanhMucMau::khu());
        $trongDot = array_values(array_unique(array_merge(...array_values($khu))));
        $kiem = DuLieuMau::kiem2511();
        $lanTruoc = [];

        foreach ($kiem as $sp => $r) {
            if ($r['lan_truoc'] !== null) {
                $lanTruoc[$sp] = $r['lan_truoc'];
            }
        }

        return [self::MA_DOT => [
            'id' => self::MA_DOT, 'ten' => 'Kiểm kho 25/11', 'ngay' => '2026-11-25', 'moc' => '2026-11-25 17:30',
            'trang_thai' => 'mo', 'mo' => ['nguoi' => 'admin', 'luc' => '2026-11-25 14:00'], 'chot' => null,
            'khu' => $khu,
            'ton_so' => array_intersect_key(LichSuMau::moc(), array_flip($trongDot)),
            'lan_truoc' => array_intersect_key($lanTruoc, array_flip($trongDot)),
            'mot_phan' => [],
            'nop' => self::nop($khu, $kiem),
            'dem_lai' => [], 'ra_vao' => [], 'ly_do' => [], 'nhap' => [], 'combo_chot' => null,
        ]];
    }

    /** @return array<string, list<array<string, mixed>>> khu => các lần nộp */
    private static function nop(array $khu, array $kiem): array
    {
        $ra = [];
        $stt = 0;

        foreach (self::NGUOI_DEM as $ma => [$nguoi, $gioDem, $gioNop]) {
            $soDem = [];

            foreach ($khu[$ma] as $sp) {
                $so = (int) ($kiem[$sp]['khu'][$ma] ?? 0);
                $thung = intdiv($so, self::THUNG);
                $le = $so % self::THUNG;
                $soDem[$sp] = [
                    'thung' => $thung > 0 ? "{$thung}x".self::THUNG : '',
                    'le' => $le > 0 || $thung === 0 ? (string) $le : '',
                    'tong' => $so,
                ];
            }

            $ra[$ma][] = [
                'stt' => ++$stt, 'lan' => 1, 'nguoi' => $nguoi, 'gio_dem' => $gioDem, 'ngay_dem' => '2026-11-25',
                'luc_nop' => "2026-11-25 {$gioNop}", 'so_dem' => $soDem,
                // Combo đóng sẵn đếm ở khu A: 7 bộ Xả + Oil trên phiếu giấy.
                'combo' => $ma === 'A' ? ['goi_xa' => 0, 'xa_oil' => (int) ($kiem['xy']['khu']['Combo tách lẻ'] ?? 0), 'kem_u_oil' => 0, 'combo_3' => 0] : [],
                'bu_giay' => false, 'mau' => false,
            ];
        }

        return $ra;
    }

    /**
     * Đề xuất điều chỉnh theo khóa số. Chưa có dòng sổ ('dong_so' null): SoCaiMau dựng dòng "Điều chỉnh" cho đề xuất đã duyệt.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function deXuatGoc(): array
    {
        $dx = fn (int $id, string $luc, string $nguoi, string $sp, string $khu, int $so, string $lyDo, ?string $dot, string $trangThai, ?array $xuLy): array => [
            'id' => $id, 'tao_luc' => $luc, 'nguoi' => $nguoi, 'sp' => $sp, 'khu' => $khu, 'so_luong' => $so, 'ly_do' => $lyDo,
            'dot' => $dot, 'dong_goc' => null, 'trang_thai' => $trangThai, 'xu_ly' => $xuLy, 'dong_so' => null,
        ];

        return [
            1 => $dx(1, '2026-11-26 08:15', 'nvkho1', 'u50', 'A', -1, 'Đếm thiếu 1 so với sổ, chưa tìm ra giao dịch', self::MA_DOT, 'cho', null),
            2 => $dx(2, '2026-11-26 08:20', 'nvkho2', 'oil', 'A', 2, 'Đếm dư 2 so với sổ, chưa rõ nguyên nhân', self::MA_DOT, 'cho', null),
            3 => $dx(3, '2026-11-26 09:05', 'admin', 'gy', 'A', 1, 'Đếm dư 1 sau khi cộng khu B và tách combo', self::MA_DOT, 'cho', null),
            4 => $dx(4, '2026-11-19 18:20', 'nvkho2', 'g330', 'A', -2, '2 chai bị chảy', null, 'tu_choi',
                ['nguoi' => 'admin', 'luc' => '2026-11-19 18:40', 'ghi_chu' => 'Đã ghi Hỏng / bể, không trừ hai lần']),
            5 => $dx(5, '2026-11-18 17:40', 'nvkho1', 'u30', 'F', 4, 'Đếm dư 4 so với sổ ở đợt kiểm 18/11', null, 'duyet',
                ['nguoi' => 'admin', 'luc' => '2026-11-18 18:10', 'ghi_chu' => 'Thêm dòng Điều chỉnh +4']),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public static function deXuat(): array
    {
        $dongSo = [];

        foreach (SoCaiMau::tatCa() as $id => $d) {
            if (($d['ref']['loai'] ?? null) === 'de_xuat') {
                $dongSo[$d['ref']['id']] = $id;
            }
        }

        return array_map(fn (array $d): array => ['dong_so' => $dongSo[$d['id']] ?? null] + $d, self::deXuatGoc());
    }
}
