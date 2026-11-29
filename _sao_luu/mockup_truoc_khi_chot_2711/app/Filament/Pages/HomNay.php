<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\HomNaySoLieu;
use App\Filament\Widgets\HomNayViecCanLam;
use BackedEnum;
use Filament\Pages\Dashboard;
use Filament\Support\Icons\Heroicon;

class HomNay extends Dashboard
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHome;

    protected static ?string $navigationLabel = 'Hôm nay';

    protected static ?string $title = 'Hôm nay · 27/11';

    public function getWidgets(): array
    {
        return [
            HomNaySoLieu::class,
            HomNayViecCanLam::class,
        ];
    }

    public function getColumns(): int|array
    {
        return 1;
    }
}
