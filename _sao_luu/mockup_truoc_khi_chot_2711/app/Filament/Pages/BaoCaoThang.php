<?php

namespace App\Filament\Pages;

use App\Support\VaiTro;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmptyState;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

class BaoCaoThang extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|UnitEnum|null $navigationGroup = 'Quản trị';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Báo cáo tháng';

    protected static ?string $title = 'Báo cáo tháng';

    protected static ?string $slug = 'bao-cao-thang';

    public static function canAccess(): bool
    {
        return VaiTro::laAdmin();
    }

    public static function getNavigationBadge(): ?string
    {
        return 'GĐ3';
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'gray';
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmptyState::make('Để giai đoạn 3')
                ->description('Báo cáo ngày và tháng, app tự tính từ sổ kho')
                ->icon(Heroicon::OutlinedCalendarDays),
        ]);
    }
}
