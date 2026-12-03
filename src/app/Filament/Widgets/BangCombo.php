<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\LichSuSua;
use App\Modules\Catalog\Infrastructure\Persistence\Combo\ComboRecord;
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
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

class BangCombo extends TableWidget
{
    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    private const TRANG_THAI = [
        'Đã xác nhận' => 'Đã xác nhận',
        'Cần xác nhận' => 'Cần xác nhận',
        'Chưa xác nhận thành phần' => 'Chưa xác nhận thành phần',
    ];

    public static function canView(): bool
    {
        return VaiTro::laAdmin();
    }

    /** @return list<array<string, mixed>> */
    protected static function dong(): array
    {
        try {
            if (Schema::hasTable('catalog_combos')) {
                return ComboRecord::query()
                    ->where('is_active', true)
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->get()
                    ->map(function (ComboRecord $row): array {
                        $components = self::chuanHoaThanhPhan(is_array($row->components) ? $row->components : []);

                        return [
                            'id' => (string) $row->id,
                            'code' => (string) $row->code,
                            'ten' => (string) $row->name,
                            'components' => $components,
                            'thanh_phan' => $components === []
                                ? null
                                : array_map(
                                    fn (array $c): string => $c['quantity'].' × '.DuLieuMau::ten($c['product_key']),
                                    $components,
                                ),
                            'trang_thai' => (string) $row->status,
                            'ghi_chu' => $row->note !== null ? (string) $row->note : null,
                        ];
                    })
                    ->values()
                    ->all();
            }
        } catch (Throwable) {
            // Fallback khi chạy test không có DB.
        }

        return [];
    }

    /** @return list<array{product_key: string, quantity: int}> */
    protected static function chuanHoaThanhPhan(array $items): array
    {
        return collect($items)
            ->filter(fn (array $item): bool => filled($item['product_key'] ?? null))
            ->map(fn (array $item): array => [
                'product_key' => (string) $item['product_key'],
                'quantity' => max(1, (int) ($item['quantity'] ?? 1)),
            ])
            ->values()
            ->all();
    }

    protected static function moTaThanhPhan(array $components): string
    {
        if ($components === []) {
            return 'Chưa xác nhận thành phần';
        }

        return collect($components)
            ->map(fn (array $c): string => $c['quantity'].' × '.DuLieuMau::ten($c['product_key']))
            ->implode(' + ');
    }

    protected static function formSchema(): array
    {
        return [
            Grid::make(12)->schema([
                TextInput::make('ten')
                    ->label('Tên combo')
                    ->placeholder('Vd: CẶP GỘI XẢ FOREST HAIR')
                    ->required()
                    ->maxLength(160)
                    ->columnSpan(['default' => 12, 'sm' => 7]),
                Select::make('trang_thai')
                    ->label('Trạng thái')
                    ->options(self::TRANG_THAI)
                    ->default('Đã xác nhận')
                    ->required()
                    ->native(false)
                    ->columnSpan(['default' => 12, 'sm' => 5]),
            ]),
            Repeater::make('components')
                ->label('Thành phần sản phẩm')
                ->addActionLabel('+ Thêm sản phẩm')
                ->defaultItems(1)
                ->reorderable(false)
                ->compact()
                ->table([
                    TableColumn::make('Sản phẩm')->markAsRequired(),
                    TableColumn::make('Số lượng')->markAsRequired()->width('110px'),
                ])
                ->schema([
                    Select::make('product_key')
                        ->label('Sản phẩm')
                        ->options(DuLieuMau::chonSanPham())
                        ->required()
                        ->native(false),
                    TextInput::make('quantity')
                        ->label('Số lượng')
                        ->integer()
                        ->minValue(1)
                        ->maxValue(100)
                        ->default(1)
                        ->required(),
                ]),
            TextInput::make('ghi_chu')
                ->label('Ghi chú')
                ->maxLength(250),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Thành phần combo')
            ->description('Cấu hình thủ công thành phần từng combo · bấm Sửa hoặc Thêm combo để cập nhật')
            ->records(fn (): array => self::dong())
            ->emptyStateHeading('Chưa có combo nào')
            ->emptyStateDescription('Bấm "+ Thêm combo" để cấu hình thành phần combo.')
            ->columns([
                TextColumn::make('ten')->label('Combo')->weight('medium'),
                TextColumn::make('thanh_phan')->label('Thành phần')->badge()->color('gray')
                    ->placeholder('Chưa xác nhận thành phần'),
                TextColumn::make('trang_thai')->label('Trạng thái')->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'Đã xác nhận' => 'success',
                        'Cần xác nhận' => 'warning',
                        default => 'danger',
                    }),
            ])
            ->headerActions([
                Action::make('themCombo')
                    ->label('Thêm combo')
                    ->icon('heroicon-o-plus')
                    ->modalHeading('Thêm combo')
                    ->modalWidth('2xl')
                    ->modalSubmitActionLabel('Thêm')
                    ->schema(self::formSchema())
                    ->action(function (array $data): void {
                        $components = self::chuanHoaThanhPhan($data['components'] ?? []);
                        $ten = trim((string) $data['ten']);
                        $baseCode = Str::slug($ten) ?: 'combo';
                        $code = $baseCode;
                        $suffix = 1;
                        while (ComboRecord::query()->where('code', $code)->exists()) {
                            $code = "{$baseCode}-{$suffix}";
                            $suffix++;
                        }

                        $nextOrder = ((int) ComboRecord::query()->max('sort_order')) + 1;
                        ComboRecord::query()->create([
                            'code' => Str::limit($code, 64, ''),
                            'name' => $ten,
                            'components' => $components,
                            'status' => (string) $data['trang_thai'],
                            'note' => filled($data['ghi_chu'] ?? null) ? trim((string) $data['ghi_chu']) : null,
                            'sort_order' => $nextOrder,
                            'is_active' => true,
                        ]);

                        LichSuSua::ghi(
                            'Combo',
                            $ten,
                            'Thêm combo',
                            '—',
                            self::moTaThanhPhan($components),
                            'Admin thêm combo mới',
                        );

                        $this->resetTable();
                        Notification::make()->title('Đã thêm combo')->success()->send();
                    }),
            ])
            ->recordActions([
                Action::make('sua')
                    ->label('Sửa')
                    ->icon('heroicon-o-pencil-square')
                    ->modalHeading('Sửa combo')
                    ->modalWidth('2xl')
                    ->modalSubmitActionLabel('Lưu')
                    ->fillForm(fn (array $record): array => [
                        'ten' => $record['ten'],
                        'trang_thai' => $record['trang_thai'],
                        'components' => array_map(
                            fn (array $c): array => [
                                'product_key' => (string) $c['product_key'],
                                'quantity' => (string) $c['quantity'],
                            ],
                            $record['components'] ?? [],
                        ),
                        'ghi_chu' => $record['ghi_chu'],
                    ])
                    ->schema(self::formSchema())
                    ->action(function (array $data, array $record): void {
                        $model = ComboRecord::query()->find($record['id']);
                        if ($model === null) {
                            Notification::make()->title('Không tìm thấy combo này')->danger()->send();

                            return;
                        }

                        $components = self::chuanHoaThanhPhan($data['components'] ?? []);
                        $tenMoi = trim((string) $data['ten']);
                        $cu = self::moTaThanhPhan($record['components'] ?? []).' ('.$record['trang_thai'].')';
                        $moi = self::moTaThanhPhan($components).' ('.$data['trang_thai'].')';

                        $model->update([
                            'name' => $tenMoi,
                            'components' => $components,
                            'status' => (string) $data['trang_thai'],
                            'note' => filled($data['ghi_chu'] ?? null) ? trim((string) $data['ghi_chu']) : null,
                        ]);

                        LichSuSua::ghi(
                            'Combo',
                            $tenMoi,
                            'Cập nhật thành phần',
                            $cu,
                            $moi,
                            'Admin cập nhật combo',
                        );

                        $this->resetTable();
                        Notification::make()->title('Đã lưu combo')->success()->send();
                    }),
                Action::make('xoa')
                    ->label('Xoá')
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading(fn (array $record): string => 'Xoá combo: '.$record['ten'].'?')
                    ->modalSubmitActionLabel('Xoá')
                    ->action(function (array $record): void {
                        $deleted = ComboRecord::query()->whereKey($record['id'])->delete();
                        if ($deleted > 0) {
                            LichSuSua::ghi(
                                'Combo',
                                (string) $record['ten'],
                                'Xoá combo',
                                self::moTaThanhPhan($record['components'] ?? []),
                                'Đã xoá',
                                'Admin xoá combo',
                            );
                        }

                        $this->resetTable();
                        Notification::make()->title('Đã xoá combo')->warning()->send();
                    }),
            ])
            ->paginated(false);
    }
}
