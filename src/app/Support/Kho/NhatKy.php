<?php

namespace App\Support\Kho;

use App\Support\Kho\Mau\NhatKyMau;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Lịch sử sửa: mọi lần kho ghi dữ liệu đều để lại một dòng. Chỉ thêm, không sửa. */
class NhatKy
{
    public const LOAI = [
        'Phiên in đơn', 'Vận đơn', 'Đối chiếu', 'Sổ kho', 'Đề xuất điều chỉnh', 'Đợt kiểm',
        'Hàng hoàn', 'Hồ sơ trả hàng', 'Sản phẩm', 'Combo', 'Tài khoản',
    ];

    public static function ghi(
        string $loai,
        string $doiTuong,
        string $truong,
        ?string $cu,
        ?string $moi,
        ?string $lyDo = '',
        ?string $luc = null,
        ?string $nguoi = null,
    ): void {
        $luc ??= DongHo::bayGio();
        $dong = [
            'luc' => $luc,
            'nguoi' => $nguoi ?? NguoiDung::hienTaiId(),
            'loai' => $loai,
            'doi_tuong' => $doiTuong,
            'truong' => $truong,
            'cu' => $cu,
            'moi' => $moi,
            'ly_do' => (string) $lyDo,
        ];

        $them = KhoTam::lay('nhat_ky', []);
        $them[] = $dong;
        KhoTam::dat('nhat_ky', $them);

        DongHo::ghiNhan($luc);
    }

    /** @return array<int, array<string, mixed>> khóa tăng dần theo thứ tự ghi */
    private static function tho(): array
    {
        $ra = [];

        foreach ([...NhatKyMau::tatCa(), ...KhoTam::lay('nhat_ky', [])] as $i => $d) {
            $ra[$i + 1] = ['id' => $i + 1] + $d;
        }

        return $ra;
    }

    /** Mới nhất trước. */
    public static function tatCa(): Collection
    {
        return self::loc();
    }

    /** @param array{nguoi?: ?string, loai?: ?string, tim?: ?string, tu?: ?string, den?: ?string, doi_tuong?: ?string} $loc */
    public static function loc(array $loc = []): Collection
    {
        $tim = Str::lower(trim((string) ($loc['tim'] ?? '')));

        return collect(self::tho())
            ->filter(function (array $d) use ($loc, $tim): bool {
                $ngay = substr($d['luc'], 0, 10);

                return (blank($loc['nguoi'] ?? null) || $d['nguoi'] === $loc['nguoi'])
                    && (blank($loc['loai'] ?? null) || $d['loai'] === $loc['loai'])
                    && (blank($loc['doi_tuong'] ?? null) || $d['doi_tuong'] === $loc['doi_tuong'])
                    && (blank($loc['tu'] ?? null) || $ngay >= $loc['tu'])
                    && (blank($loc['den'] ?? null) || $ngay <= $loc['den'])
                    && ($tim === '' || str_contains(
                        Str::lower("{$d['doi_tuong']} {$d['truong']} {$d['cu']} {$d['moi']} {$d['ly_do']}"),
                        $tim,
                    ));
            })
            ->sort(fn (array $a, array $b): int => [$b['luc'], $b['id']] <=> [$a['luc'], $a['id']])
            ->map(fn (array $d): array => $d + ['ten_nguoi' => NguoiDung::ten($d['nguoi'])])
            ->keyBy('id');
    }

    public static function trang(array $loc = [], int $trang = 1, int $moiTrang = 25): LengthAwarePaginator
    {
        $dong = self::loc($loc);

        return new LengthAwarePaginator($dong->forPage($trang, $moiTrang), $dong->count(), $moiTrang, $trang);
    }

    /** @return array<string, string> các loại đối tượng đang có trong lịch sử */
    public static function chonLoai(): array
    {
        $co = collect(self::tho())->pluck('loai')->unique();
        $loai = collect(self::LOAI)->filter(fn (string $l): bool => $co->contains($l))->values()->all();

        return array_combine($loai, $loai);
    }

    /** @return array<string, string> người đã có trong lịch sử */
    public static function chonNguoi(): array
    {
        return collect(self::tho())->pluck('nguoi')->unique()
            ->mapWithKeys(fn (string $id): array => [$id => NguoiDung::ten($id)])
            ->sort()
            ->all();
    }

    public static function hoatDongGanNhat(string $nguoi): ?string
    {
        return collect(self::tho())->where('nguoi', $nguoi)->max('luc');
    }
}
