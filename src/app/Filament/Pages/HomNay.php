<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\HomNayHanhTrinh;
use App\Filament\Widgets\HomNaySoLieu;
use BackedEnum;
use Filament\Pages\Dashboard;
use Filament\Support\Icons\Heroicon;

class HomNay extends Dashboard
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHome;

    protected static ?string $navigationLabel = 'Hôm nay';

    protected static ?string $title = 'Hôm nay · 27/11';

    public function getSubheading(): string
    {
        return '27/11';
    }

    public function getWidgets(): array
    {
        return [
            HomNayHanhTrinh::class,
            HomNaySoLieu::class,
        ];
    }

    public function getColumns(): int|array
    {
        return 1;
    }
}
