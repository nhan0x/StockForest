<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\DoiChieuSalework;
use App\Support\DuLieuMau;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class HomNaySoLieu extends StatsOverviewWidget
{
    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected ?string $pollingInterval = null;

    protected int|array|null $columns = ['md' => 3];

    protected function getStats(): array
    {
        $phieu = collect(DuLieuMau::phieuSalework());
        $donTheoKenh = $phieu->groupBy('kenh')->map(fn ($nhom): int => $nhom->sum('so_don'));
        $sanPham = collect(DuLieuMau::ngay2711())->sum('sw_tong');
        $daNap = DoiChieuSalework::daNap() !== null;
        $chuaXuLy = $daNap ? DoiChieuSalework::soPhieuChuaXuLy() : 0;

        return [
            Stat::make('Đơn 27/11', (string) $phieu->sum('so_don'))
                ->description("Shopee {$donTheoKenh['Shopee']} · TikTok {$donTheoKenh['TikTok']}")
                ->color('gray')
                ->url(url('/admin/phien-in-don')),
            Stat::make('Hàng skill gửi', (string) $sanPham)
                ->description($phieu->count().' phiếu')
                ->color('gray')
                ->url(url('/admin/phien-in-don')),
            Stat::make('Đối chiếu Salework', match (true) {
                ! $daNap => 'Chờ file',
                DoiChieuSalework::daChot() => 'Đã chốt',
                default => (string) $chuaXuLy,
            })
                ->description(match (true) {
                    ! $daNap => 'Chưa nạp Excel',
                    $chuaXuLy > 0 => 'Phiếu cần lý do',
                    default => 'Đủ lý do',
                })
                ->descriptionIcon(! $daNap ? 'heroicon-m-clock' : ($chuaXuLy > 0 ? 'heroicon-m-exclamation-triangle' : 'heroicon-m-check-circle'))
                ->color(! $daNap ? 'warning' : ($chuaXuLy > 0 ? 'danger' : 'success'))
                ->url(url('/admin/doi-chieu-salework')),
        ];
    }
}
