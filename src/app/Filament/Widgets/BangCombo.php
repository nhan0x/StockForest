<?php

namespace App\Filament\Widgets;

use App\Support\DuLieuMau;
use App\Support\VaiTro;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class BangCombo extends TableWidget
{
    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return VaiTro::laAdmin();
    }

    protected static function dong(): array
    {
        // [tên combo, khóa các sản phẩm thành phần (rỗng = chưa biết), trạng thái, ghi chú]
        $rows = [
            'goi-xa' => ['Cặp gội xả', ['gy', 'xy'], 'Cần xác nhận', 'Cách tách đang dùng khi cộng phiếu kiểm 25/11'],
            'xa-oil' => ['Xả + Oil', ['xy', 'oil'], 'Cần xác nhận', 'Hiểu theo chữ viết tay trên phiếu'],
            'ku-oil' => ['Kem ủ + Oil', ['ku', 'oil'], 'Cần xác nhận', null],
            'combo-3' => ['Combo 3 Yoneya', [], 'Chưa xác nhận thành phần', 'Chưa tách được ra sản phẩm lẻ'],
        ];

        return collect($rows)->map(fn (array $r): array => [
            'ten' => $r[0],
            'thanh_phan' => $r[1] === []
                ? null
                : array_map(fn (string $k): string => '1 × '.DuLieuMau::ten($k), $r[1]),
            'trang_thai' => $r[2],
            'ghi_chu' => $r[3],
        ])->all();
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Thành phần combo')
            ->description('Thành phần đang là giả định')
            ->records(fn (): array => self::dong())
            ->columns([
                TextColumn::make('ten')->label('Combo')->weight('medium'),
                TextColumn::make('thanh_phan')->label('Thành phần')->badge()->color('gray')
                    ->placeholder('Chưa xác nhận thành phần'),
                TextColumn::make('trang_thai')->label('Trạng thái')->badge()
                    ->color(fn (string $state): string => $state === 'Cần xác nhận' ? 'warning' : 'danger'),
            ])
            ->paginated(false);
    }
}
