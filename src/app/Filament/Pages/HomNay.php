<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\HomNayHanhTrinh;
use App\Filament\Widgets\HomNaySoLieu;
use App\Filament\Widgets\HomNayViecCanLam;
use BackedEnum;
use Filament\Pages\Dashboard;
use Filament\Support\Icons\Heroicon;

class HomNay extends Dashboard
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHome;

    protected static ?string $navigationLabel = 'Hôm nay';

    protected static ?string $title = 'Hôm nay';

    public function getSubheading(): string
    {
        return 'Ngày 27/11/2026 · xem hôm nay đã làm đến bước nào và việc tiếp theo là gì';
    }

    public function getWidgets(): array
    {
        return [
            HomNayHanhTrinh::class,
            HomNaySoLieu::class,
            HomNayViecCanLam::class,
        ];
    }

    public function getColumns(): int|array
    {
        return 1;
    }
}
