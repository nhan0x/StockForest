<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\DoiChieuSalework;
use App\Filament\Pages\PhienInDon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Carbon;

class HomNaySoLieu extends StatsOverviewWidget
{
    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected ?string $pollingInterval = null;

    protected int|array|null $columns = ['md' => 3];

    protected function getStats(): array
    {
        $ngayNgan = Carbon::now('Asia/Ho_Chi_Minh')->format('d/m');
        $phieu = collect(PhienInDon::thongTinPhieuSkill());
        $donTheoKenh = $phieu->groupBy('kenh')->map(fn ($nhom): int => (int) $nhom->sum('so_don'));
        $sanPham = (int) collect(PhienInDon::duLieuSkill())->sum(fn (array $dong): int => array_sum($dong));
        $daNap = DoiChieuSalework::daNap() !== null;
        $chuaXuLy = $daNap ? DoiChieuSalework::soPhieuChuaXuLy() : 0;
        $soPhienDaNop = count(PhienInDon::lichSuPhien());

        return [
            Stat::make("Đơn {$ngayNgan}", (string) $phieu->sum('so_don'))
                ->description('Shopee '.($donTheoKenh['Shopee'] ?? 0).' · TikTok '.($donTheoKenh['TikTok'] ?? 0))
                ->color('gray')
                ->url(url('/admin/phien-in-don')),
            Stat::make('Tổng SP trong ngày', (string) $sanPham)
                ->description("{$soPhienDaNop} phiên đã nộp · ".$phieu->count().' phiếu')
                ->color('gray')
                ->url(url('/admin/phien-in-don')),
            Stat::make('Đối chiếu Salework', match (true) {
                ! $daNap => 'Chờ file',
                DoiChieuSalework::daChot() => 'Đã chốt',
                default => (string) $chuaXuLy,
            })
                ->description(match (true) {
                    ! $daNap => 'Chưa nạp Excel',
                    $chuaXuLy > 0 => 'Sản phẩm cần lý do',
                    default => 'Đủ lý do',
                })
                ->descriptionIcon(! $daNap ? 'heroicon-m-clock' : ($chuaXuLy > 0 ? 'heroicon-m-exclamation-triangle' : 'heroicon-m-check-circle'))
                ->color(! $daNap ? 'warning' : ($chuaXuLy > 0 ? 'danger' : 'success'))
                ->url(url('/admin/doi-chieu-salework')),
        ];
    }
}
