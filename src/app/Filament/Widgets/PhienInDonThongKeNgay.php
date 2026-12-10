<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\PhienInDon;
use Filament\Notifications\Notification;
use Filament\Widgets\Widget;
use Illuminate\Support\Carbon;
use Livewire\Attributes\On;

/**
 * Bảng "THỐNG KÊ NGÀY dd/mm" giống tab THỐNG KÊ MỚI của sheet ĐƠN HÀNG:
 * cột A là sản phẩm, mỗi phiên một cặp cột Shopee | Tiktok, rồi Thiếu, Tiktok, NS, HT và cột TỔNG.
 */
class PhienInDonThongKeNgay extends Widget
{
    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.phien-in-don-thong-ke-ngay';

    /** Ngày cũ đang xem (Y-m-d). Null là hôm nay, được nhập số; ngày cũ chỉ xem. */
    public ?string $ngay = null;

    #[On('phien-in-don-updated')]
    public function lamMoi(): void
    {
        // Trigger Livewire re-render when session data changes from PhienInDon.
    }

    /**
     * Ghi số vào 1 ô Shopee / TikTok của một phiên. Phiên đang mở thì ghi vào phần nhập tay;
     * phiên bot in đơn đã gửi thì sửa thẳng số của phiên đó (tồn kho và đối chiếu tính lại theo số mới).
     */
    public function capNhatSoLuong(string $sanPham, string $kenh, string|int|null $giaTri, string|int|null $phien = null): void
    {
        if ($this->khongSuaDuoc()) {
            return;
        }

        $soPhien = (int) $phien;

        if ($soPhien > 0 && $soPhien !== PhienInDon::soPhienHienTai()) {
            if (! PhienInDon::suaSoPhienDaNop($soPhien, $sanPham, $kenh, $this->soTuChuoi($giaTri))) {
                Notification::make()
                    ->title("Không sửa được Phiên {$soPhien}")
                    ->body('Phiên này chưa có số liệu do bot in đơn gửi.')
                    ->warning()
                    ->send();
            }
        } else {
            PhienInDon::capNhatSoLuongThuCong($sanPham, $kenh, $this->soTuChuoi($giaTri));
        }

        $this->dispatch('phien-in-don-updated');
    }

    /** Ghi số vào 1 ô của cột nhập tay cả ngày (Thiếu, Tiktok, NS, HT). */
    public function capNhatCotPhu(string $sanPham, string $cot, string|int|null $giaTri): void
    {
        if ($this->khongSuaDuoc()) {
            return;
        }

        PhienInDon::capNhatCotPhuThuCong($sanPham, $cot, $this->soTuChuoi($giaTri));
        $this->dispatch('phien-in-don-updated');
    }

    private function khongSuaDuoc(): bool
    {
        if ($this->ngay !== null) {
            return true;
        }

        if (PhienInDon::daChotNgay()) {
            Notification::make()
                ->title('Ngày đã chốt, không thể chỉnh sửa số lượng')
                ->warning()
                ->send();

            return true;
        }

        return false;
    }

    private function soTuChuoi(string|int|null $giaTri): int
    {
        $chuoi = preg_replace('/[^0-9]/', '', (string) $giaTri) ?? '';

        return $chuoi === '' ? 0 : (int) $chuoi;
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $ngay = $this->ngay;
        $bang = PhienInDon::bangThongKe($ngay);

        return [
            'bang' => $bang,
            'tieuDe' => 'THỐNG KÊ NGÀY '.($ngay !== null ? Carbon::parse($ngay) : now('Asia/Ho_Chi_Minh'))->format('d/m'),
            'maPhienHienTai' => PhienInDon::maPhienHienTai($ngay),
            'chiXemNgayCu' => $ngay !== null,
            'daChotNgay' => $ngay === null && PhienInDon::daChotNgay(),
            'cotPhu' => PhienInDon::COT_PHU,
        ];
    }
}
