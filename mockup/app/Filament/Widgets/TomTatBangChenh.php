<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\BangChenhTon;
use App\Support\DuLieuMau;
use App\Support\VaiTro;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class TomTatBangChenh extends StatsOverviewWidget
{
    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected ?string $pollingInterval = null;

    public static function canView(): bool
    {
        return VaiTro::laAdmin();
    }

    protected function getStats(): array
    {
        $dong = collect(DuLieuMau::kiem2511());
        $du = $dong->where('chenh', '>', 0);
        $thieu = $dong->where('chenh', '<', 0);
        $lon = $dong->filter(fn (array $r): bool => BangChenhTon::chenhLon($r['chenh']));

        return [
            Stat::make('Sản phẩm khớp sổ', $dong->where('chenh', 0)->count().' / '.$dong->count())->color('success'),
            Stat::make('Sản phẩm dư', (string) $du->count())
                ->description('Tổng dư +'.$du->sum('chenh'))->descriptionIcon('heroicon-m-arrow-up-circle')->color('warning'),
            Stat::make('Sản phẩm thiếu', (string) $thieu->count())
                ->description('Tổng thiếu '.$thieu->sum('chenh'))->descriptionIcon('heroicon-m-arrow-down-circle')->color('danger'),
            Stat::make('Chênh lớn', (string) $lon->count())
                ->descriptionIcon('heroicon-m-exclamation-triangle')->color('danger'),
        ];
    }
}
