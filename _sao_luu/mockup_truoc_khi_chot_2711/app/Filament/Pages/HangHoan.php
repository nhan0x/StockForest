<?php

namespace App\Filament\Pages;

use BackedEnum;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmptyState;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

class HangHoan extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUturnLeft;

    protected static string|UnitEnum|null $navigationGroup = 'Đơn hàng';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Hàng bom, huỷ, hoàn';

    protected static ?string $title = 'Hàng bom, huỷ, hoàn';

    protected static ?string $slug = 'hang-hoan';

    public static function getNavigationBadge(): ?string
    {
        return 'GĐ2';
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'gray';
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmptyState::make('Giai đoạn 2')
                ->description('Quét bàn giao · Đơn bom, huỷ · Kiểm hàng hoàn')
                ->icon(Heroicon::OutlinedClock),
        ]);
    }
}
