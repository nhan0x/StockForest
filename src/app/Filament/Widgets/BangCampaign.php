<?php

namespace App\Filament\Widgets;

use App\Support\DuLieuMau;
use App\Support\VaiTro;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class BangCampaign extends TableWidget
{
    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return VaiTro::laAdmin();
    }

    protected static function quyTac(): array
    {
        return DuLieuMau::chuongTrinhQua();
    }

    protected static function formSchema(): array
    {
        return [
            Grid::make(12)->schema([
                TextInput::make('giai_doan')
                    ->label('Giai đoạn')
                    ->placeholder('27–30/11')
                    ->required()
                    ->maxLength(20)
                    ->columnSpan(['default' => 12, 'sm' => 3]),
                Select::make('chinh')
                    ->label('Mua sản phẩm nào')
                    ->options(DuLieuMau::chonSanPham())
                    ->required()
                    ->native(false)
                    ->columnSpan(['default' => 12, 'sm' => 6]),
                TextInput::make('so_luong_mua')
                    ->label('SL mua')
                    ->integer()
                    ->minValue(1)
                    ->maxValue(100)
                    ->default(1)
                    ->required()
                    ->columnSpan(['default' => 12, 'sm' => 3]),
            ]),
            Repeater::make('qua_tang')
                ->label('Tặng sản phẩm nào')
                ->addActionLabel('+ Thêm sản phẩm tặng')
                ->minItems(1)
                ->defaultItems(1)
                ->reorderable(false)
                ->compact()
                ->table([
                    TableColumn::make('Sản phẩm tặng')->markAsRequired(),
                    TableColumn::make('SL tặng')->markAsRequired()->width('110px'),
                ])
                ->schema([
                    Select::make('san_pham')
                        ->label('Sản phẩm tặng')
                        ->options(DuLieuMau::chonSanPham())
                        ->required()
                        ->native(false),
                    TextInput::make('so_luong')
                        ->label('SL tặng')
                        ->integer()
                        ->minValue(1)
                        ->maxValue(100)
                        ->default(1)
                        ->required(),
                ]),
        ];
    }

    /** @return list<array{san_pham: string, so_luong: int}> */
    protected static function chuanHoaQuaTang(array $items): array
    {
        return collect($items)
            ->filter(fn (array $q): bool => filled($q['san_pham'] ?? null))
            ->map(fn (array $q): array => [
                'san_pham' => (string) $q['san_pham'],
                'so_luong' => max(1, (int) ($q['so_luong'] ?? 1)),
            ])
            ->values()
            ->all();
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Quy tắc quà tặng theo chiến dịch')
            ->description('Admin cài theo từng giai đoạn · nhân viên nhìn vào đây khi đóng hàng')
            ->records(fn (): array => self::quyTac())
            ->columns([
                TextColumn::make('giai_doan')->label('Giai đoạn')->badge()->color('warning'),
                TextColumn::make('chinh')->label('Mua sản phẩm')
                    ->formatStateUsing(fn (string $state): string => DuLieuMau::ten($state))
                    ->weight('medium'),
                TextColumn::make('so_luong_mua')->label('SL mua')
                    ->formatStateUsing(fn (mixed $state): string => '×'.((int) ($state ?: 1)))
                    ->badge()->color('gray')->alignEnd(),
                TextColumn::make('qua_tang_hien_thi')->label('Tặng sản phẩm')
                    ->state(fn (array $record): array => array_map(
                        fn (array $q): string => DuLieuMau::ten($q['san_pham']).' ×'.$q['so_luong'],
                        $record['qua_tang'] ?? [['san_pham' => $record['qua'], 'so_luong' => $record['so_luong']]],
                    ))
                    ->badge()->color('success'),
            ])
            ->headerActions([
                Action::make('themQuyTac')
                    ->label('Thêm quy tắc')
                    ->icon('heroicon-o-plus')
                    ->modalHeading('Thêm quy tắc quà tặng')
                    ->modalWidth('2xl')
                    ->modalSubmitActionLabel('Thêm')
                    ->schema(self::formSchema())
                    ->action(function (array $data): void {
                        $quaTang = self::chuanHoaQuaTang($data['qua_tang'] ?? []);
                        $dau = $quaTang[0] ?? ['san_pham' => '', 'so_luong' => 1];
                        $rules   = self::quyTac();
                        $rules[] = [
                            'id'           => uniqid('rule-'),
                            'chinh'        => $data['chinh'],
                            'so_luong_mua' => (int) $data['so_luong_mua'],
                            'qua'          => $dau['san_pham'],
                            'so_luong'     => $dau['so_luong'],
                            'qua_tang'     => $quaTang,
                            'giai_doan'    => trim($data['giai_doan']),
                        ];
                        session()->put('qt_campaign_qua', $rules);
                        $this->resetTable();
                        Notification::make()->title('Đã thêm quy tắc')->success()->send();
                    }),
                Action::make('lamLai')
                    ->label('Về mặc định')
                    ->icon('heroicon-o-arrow-path')
                    ->color('gray')
                    ->requiresConfirmation()
                    ->modalHeading('Về quy tắc mặc định?')
                    ->modalDescription('Toàn bộ chỉnh sửa sẽ bị xoá, danh sách trở về dữ liệu mẫu ban đầu.')
                    ->modalSubmitActionLabel('Làm lại')
                    ->action(function (): void {
                        session()->forget('qt_campaign_qua');
                        $this->resetTable();
                        Notification::make()->title('Đã về quy tắc mặc định')->info()->send();
                    }),
            ])
            ->recordActions([
                Action::make('sua')
                    ->label('Sửa')
                    ->icon('heroicon-o-pencil-square')
                    ->modalHeading('Sửa quy tắc')
                    ->modalWidth('2xl')
                    ->modalSubmitActionLabel('Lưu')
                    ->fillForm(fn (array $record): array => [
                        'giai_doan'    => $record['giai_doan'],
                        'chinh'        => $record['chinh'],
                        'so_luong_mua' => (string) ($record['so_luong_mua'] ?? 1),
                        'qua_tang'     => array_map(
                            fn (array $q): array => [
                                'san_pham' => (string) $q['san_pham'],
                                'so_luong' => (string) $q['so_luong'],
                            ],
                            $record['qua_tang'] ?? [['san_pham' => $record['qua'], 'so_luong' => $record['so_luong']]],
                        ),
                    ])
                    ->schema(self::formSchema())
                    ->action(function (array $data, array $record): void {
                        $quaTang = self::chuanHoaQuaTang($data['qua_tang'] ?? []);
                        $dau = $quaTang[0] ?? ['san_pham' => '', 'so_luong' => 1];
                        $rules = collect(self::quyTac())->map(fn (array $r): array => $r['id'] === $record['id']
                            ? array_merge($r, [
                                'giai_doan'    => trim($data['giai_doan']),
                                'chinh'        => $data['chinh'],
                                'so_luong_mua' => (int) $data['so_luong_mua'],
                                'qua'          => $dau['san_pham'],
                                'so_luong'     => $dau['so_luong'],
                                'qua_tang'     => $quaTang,
                            ])
                            : $r
                        )->values()->all();
                        session()->put('qt_campaign_qua', $rules);
                        $this->resetTable();
                        Notification::make()->title('Đã lưu')->success()->send();
                    }),
                Action::make('xoa')
                    ->label('Xoá')
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading(fn (array $record): string => 'Xoá: '
                        .($record['so_luong_mua'] ?? 1).' × '.DuLieuMau::ten($record['chinh'])
                        .' → '.DuLieuMau::moTaQuaTang($record).'?')
                    ->modalSubmitActionLabel('Xoá')
                    ->action(function (array $record): void {
                        $rules = collect(self::quyTac())->reject(fn (array $r): bool => $r['id'] === $record['id'])->values()->all();
                        session()->put('qt_campaign_qua', $rules);
                        $this->resetTable();
                        Notification::make()->title('Đã xoá quy tắc')->warning()->send();
                    }),
            ])
            ->paginated(false);
    }
}
