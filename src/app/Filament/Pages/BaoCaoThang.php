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

    protected static string|UnitEnum|null $navigationGroup = 'Báo cáo và quản trị';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Báo cáo tháng';

    protected static ?string $title = 'Báo cáo tháng';

    protected static ?string $slug = 'bao-cao-thang';

    public static function canAccess(): bool
    {
        return VaiTro::laAdmin();
    }

    /** Chưa dựng báo cáo ở bản phác thảo: ẩn khỏi menu để người dùng mới không vào nhầm màn trống. */
    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmptyState::make('Để giai đoạn 3')
                ->description('Báo cáo đơn hàng và sản phẩm bán theo ngày, tháng')
                ->icon(Heroicon::OutlinedCalendarDays),
        ]);
    }
}
