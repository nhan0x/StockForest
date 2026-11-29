<?php

namespace App\Filament\Widgets;

use App\Support\DuLieuMau;
use Filament\Tables\Columns\ColumnGroup;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class PhienInDonThongKeNgay extends TableWidget
{
    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    /** Sản phẩm × kênh của từng phiên, tính từ file Salework, kèm dòng tổng cộng ở cuối. */
    protected static function dong(): array
    {
        $dong = collect(DuLieuMau::ngay2711())
            ->map(fn (array $r): array => [
                'san_pham' => $r['san_pham'],
                'p1_shopee' => $r['sw_shopee'],
                'p1_tiktok' => $r['sw_tiktok'],
                'tong' => $r['sw_shopee'] + $r['sw_tiktok'],
            ]);

        return $dong->all() + [
            'tong_cong' => [
                'san_pham' => 'Tổng cộng',
                'p1_shopee' => $dong->sum('p1_shopee'),
                'p1_tiktok' => $dong->sum('p1_tiktok'),
                'tong' => $dong->sum('tong'),
            ],
        ];
    }

    public function table(Table $table): Table
    {
        $laDongTong = fn (array $record): bool => $record['san_pham'] === 'Tổng cộng';

        $cotSo = fn (string $ten, string $nhan): TextColumn => TextColumn::make($ten)
            ->label($nhan)
            ->numeric()
            ->formatStateUsing(fn (int $state): string => $state === 0 ? '–' : (string) $state)
            ->alignEnd()
            ->color(fn (int $state): ?string => $state === 0 ? 'gray' : null)
            ->weight(fn (array $record): ?string => $laDongTong($record) ? 'bold' : null);

        return $table
            ->heading('Thống kê ngày 27/11')
            ->records(fn (array $filters): array => ($filters['hien_ca_0']['isActive'] ?? false)
                ? self::dong()
                : array_filter(self::dong(), fn (array $r): bool => $r['tong'] > 0))
            ->filters([
                Filter::make('hien_ca_0')->label('Hiện cả sản phẩm bằng 0')->toggle(),
            ])
            ->columns([
                TextColumn::make('san_pham')->label('Sản phẩm')
                    ->weight(fn (array $record): string => $laDongTong($record) ? 'bold' : 'medium'),
                ColumnGroup::make('Phiên 1', [
                    $cotSo('p1_shopee', 'Shopee'),
                    $cotSo('p1_tiktok', 'TikTok'),
                ])->alignCenter(),
                $cotSo('tong', 'Tổng')->weight('bold'),
            ])
            ->paginated(false);
    }
}
