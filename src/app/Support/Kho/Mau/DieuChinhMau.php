<?php

namespace App\Support\Kho\Mau;

/**
 * Đề xuất điều chỉnh tồn mẫu.
 */
class DieuChinhMau
{
    /**
     * Đề xuất điều chỉnh theo khóa số. Chưa có dòng sổ ('dong_so' null): SoCaiMau dựng dòng "Điều chỉnh" cho đề xuất đã duyệt.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function deXuatGoc(): array
    {
        $dx = fn (int $id, string $luc, string $nguoi, string $sp, string $khu, int $so, string $lyDo, string $trangThai, ?array $xuLy): array => [
            'id' => $id, 'tao_luc' => $luc, 'nguoi' => $nguoi, 'sp' => $sp, 'khu' => $khu, 'so_luong' => $so, 'ly_do' => $lyDo,
            'dong_goc' => null, 'trang_thai' => $trangThai, 'xu_ly' => $xuLy, 'dong_so' => null,
        ];

        return [
            1 => $dx(1, '2026-11-26 08:15', 'nvkho1', 'u50', 'A', -1, 'Thiếu 1 so với sổ, chưa tìm ra giao dịch', 'cho', null),
            2 => $dx(2, '2026-11-26 08:20', 'nvkho2', 'oil', 'A', 2, 'Dư 2 so với sổ, chưa rõ nguyên nhân', 'cho', null),
            3 => $dx(3, '2026-11-26 09:05', 'admin', 'gy', 'A', 1, 'Dư 1 sau khi đối chiếu phiếu giấy', 'cho', null),
            4 => $dx(4, '2026-11-19 18:20', 'nvkho2', 'g330', 'A', -2, '2 chai bị chảy', 'tu_choi',
                ['nguoi' => 'admin', 'luc' => '2026-11-19 18:40', 'ghi_chu' => 'Đã ghi Hỏng / bể, không trừ hai lần']),
            5 => $dx(5, '2026-11-18 17:40', 'nvkho1', 'u30', 'F', 4, 'Điều chỉnh dư 4 theo phiếu kiểm giấy 18/11', 'duyet',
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
