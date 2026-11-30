<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\PhienInDon;
use App\Support\DuLieuMau;
use Filament\Notifications\Notification;
use Filament\Widgets\Widget;
use Livewire\Attributes\On;

class PhienInDonThongKeNgay extends Widget
{
    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.phien-in-don-thong-ke-ngay';

    public bool $hienCaKhong = true;

    #[On('phien-in-don-updated')]
    public function lamMoi(): void
    {
        // Trigger Livewire re-render when session data changes from PhienInDon.
    }

    public function capNhatSoLuong(string $sanPham, string $kenh, string|int|null $giaTri): void
    {
        if (PhienInDon::daChotNgay()) {
            Notification::make()
                ->title('Ngày đã chốt kiểm, không thể chỉnh sửa số lượng')
                ->warning()
                ->send();

            return;
        }

        $chuoi = preg_replace('/[^0-9]/', '', (string) $giaTri) ?? '';
        $soLuong = $chuoi === '' ? 0 : (int) $chuoi;

        PhienInDon::capNhatSoLuongThuCong($sanPham, $kenh, $soLuong);
        $this->dispatch('phien-in-don-updated');
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $soPhienHienTai = PhienInDon::soPhienHienTai();
        $maPhienHienTai = PhienInDon::maPhienHienTai();
        $daChotNgay = PhienInDon::daChotNgay();
        $hienTaiTheoSp = PhienInDon::theoSanPhamPhienHienTai();

        $tongShopee = 0;
        $tongTiktok = 0;
        foreach ($hienTaiTheoSp as $so) {
            $tongShopee += (int) ($so['Shopee'] ?? 0);
            $tongTiktok += (int) ($so['TikTok'] ?? 0);
        }

        $tongPhienHienTai = $tongShopee + $tongTiktok;
        $hienTatCa = $this->hienCaKhong || $tongPhienHienTai === 0;

        $rows = [];
        foreach (DuLieuMau::sanPham() as $khoa => $sp) {
            $shopee = (int) ($hienTaiTheoSp[$khoa]['Shopee'] ?? 0);
            $tiktok = (int) ($hienTaiTheoSp[$khoa]['TikTok'] ?? 0);
            $tongDong = $shopee + $tiktok;

            if ($hienTatCa || $tongDong > 0) {
                $rows[] = [
                    'khoa' => $khoa,
                    'san_pham' => $sp['ten'],
                    'shopee' => $shopee,
                    'tiktok' => $tiktok,
                    'tong' => $tongDong,
                ];
            }
        }

        return [
            'rows' => $rows,
            'soPhienHienTai' => $soPhienHienTai,
            'maPhienHienTai' => $maPhienHienTai,
            'daChotNgay' => $daChotNgay,
            'tongShopee' => $tongShopee,
            'tongTiktok' => $tongTiktok,
            'tongPhien' => $tongPhienHienTai,
            'tuDongHienTatCa' => $tongPhienHienTai === 0,
        ];
    }
}
