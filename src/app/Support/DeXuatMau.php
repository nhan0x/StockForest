<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Một nguồn đề xuất điều chỉnh tồn dùng chung cho Sổ kho và Duyệt điều chỉnh tồn.
 * Bản phác thảo: đề xuất mới và kết quả duyệt chỉ lưu tạm trong session.
 */
class DeXuatMau
{
    public const CHO_DUYET = 'Chờ duyệt';

    public const DA_DUYET = 'Đã duyệt';

    public const TU_CHOI = 'Từ chối';

    public const DOT_KIEM = 'Đợt kiểm 25/11';

    /** @return Collection<int, array<string, mixed>> khóa là số thứ tự đề xuất */
    public static function tatCa(): Collection
    {
        // [lúc tạo, giờ sắp xếp, người đề xuất, khóa sản phẩm, số lượng, nguồn, lý do, trạng thái, ghi chú xử lý, khu]
        $mau = [
            1 => ['26/11 08:15', '2026-11-26 08:15', 'NV Kho 1', 'u50', -1, self::DOT_KIEM, 'Đếm thiếu 1 so với sổ, chưa tìm ra giao dịch', self::CHO_DUYET, null, null],
            2 => ['26/11 08:20', '2026-11-26 08:20', 'NV Kho 2', 'oil', 2, self::DOT_KIEM, 'Đếm dư 2 so với sổ, chưa rõ nguyên nhân', self::CHO_DUYET, null, null],
            3 => ['26/11 09:05', '2026-11-26 09:05', 'Admin', 'gy', 1, self::DOT_KIEM, 'Đếm dư 1 sau khi cộng khu B và tách combo', self::CHO_DUYET, null, null],
            4 => ['19/11 18:20', '2026-11-19 18:20', 'NV Kho 2', 'g330', -2, 'Báo hàng hỏng 19/11', '2 chai bị chảy', self::TU_CHOI, 'Admin: đã ghi Hỏng / bể, không trừ hai lần', null],
            5 => ['18/11 17:40', '2026-11-18 17:40', 'NV Kho 1', 'u30', 4, 'Đợt kiểm 18/11', 'Đếm dư 4 so với sổ', self::DA_DUYET, 'Admin duyệt · đã thêm dòng Điều chỉnh +4', null],
        ];

        $daXuLy = session('qt_de_xuat', []);

        return collect($mau + session('de_xuat_moi', []))->map(fn (array $r, int $id): array => [
            'id' => $id,
            'ma' => 'DC-'.Str::padLeft((string) $id, 3, '0'),
            'tao_luc' => $r[0], 'sap_xep' => $r[1], 'nguoi' => $r[2], 'khoa' => $r[3],
            'san_pham' => DuLieuMau::ten($r[3]), 'so_luong' => $r[4], 'nguon' => $r[5], 'ly_do' => $r[6],
            'trang_thai' => $daXuLy[$id]['trang_thai'] ?? $r[7],
            'xu_ly' => $daXuLy[$id]['xu_ly'] ?? $r[8],
            'khu' => $r[9],
        ]);
    }

    public static function them(string $nguoi, string $khoaSanPham, int $soLuong, string $lyDo, string $khu, ?string $nguon = null): string
    {
        $moi = session('de_xuat_moi', []);
        $id = 6 + count($moi);
        $moi[$id] = [
            now()->format('d/m H:i'), now()->format('Y-m-d H:i'), $nguoi, $khoaSanPham, $soLuong,
            $nguon ?? 'Gửi từ Sổ kho', $lyDo, self::CHO_DUYET, null, $khu,
        ];
        session()->put('de_xuat_moi', $moi);

        return 'DC-'.Str::padLeft((string) $id, 3, '0');
    }

    public static function soChoDuyet(): int
    {
        return self::tatCa()->where('trang_thai', self::CHO_DUYET)->count();
    }

    public static function lamLai(): void
    {
        session()->forget(['de_xuat_moi', 'qt_de_xuat']);
    }
}
