<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\BangCampaign;
use App\Filament\Widgets\BangCombo;
use App\Modules\Catalog\Contracts\ProductCatalog;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Modules\Catalog\Infrastructure\Persistence\Combo\ComboRecord;
use App\Modules\Catalog\Infrastructure\Persistence\GiftRule\GiftRuleRecord;
use App\Modules\Catalog\Infrastructure\Persistence\Product\ProductRecord;
use App\Support\DuLieuMau;
use App\Support\VaiTro;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use UnitEnum;

class SanPhamVaCombo extends Page implements HasTable
{
    use InteractsWithTable;

    private const NHAN = [
        'ten' => 'Tên',
        'ngan' => 'Tên ngắn',
        'barcode' => 'Barcode',
        'ma_salework' => 'Mã Salework',
        'vao_thong_ke' => 'Vào thống kê đơn',
        'tru_ton' => 'Trừ tồn',
    ];

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static string|UnitEnum|null $navigationGroup = 'Báo cáo và quản trị';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Sản phẩm và combo';

    protected static ?string $title = 'Sản phẩm và combo';

    protected static ?string $slug = 'san-pham';

    public function getSubheading(): string
    {
        return 'Danh mục sản phẩm và combo · barcode · cài mã Salework cho đối chiếu';
    }

    public static function canAccess(): bool
    {
        return VaiTro::laAdmin();
    }

    protected function getFooterWidgets(): array
    {
        return [BangCombo::class, BangCampaign::class];
    }

    public function getFooterWidgetsColumns(): int|array
    {
        return 1;
    }

    /** Danh mục sản phẩm đọc trực tiếp từ bảng `catalog_products`. */
    protected static function dong(): Collection
    {
        return collect(DuLieuMau::sanPham());
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(function (array $filters, ?string $search, ?string $sortColumn, ?string $sortDirection): array {
                $dong = self::dong();

                if ($filters['thieu_ma']['isActive'] ?? false) {
                    $dong = $dong->whereNull('ma_salework');
                }

                if (filled($search)) {
                    $tim = Str::lower($search);
                    $dong = $dong->filter(fn (array $r): bool => str_contains(
                        Str::lower("{$r['ten']} {$r['ngan']} {$r['barcode']} {$r['ma_salework']}"),
                        $tim,
                    ));
                }

                if (filled($sortColumn)) {
                    $dong = $dong->sortBy($sortColumn, SORT_NATURAL | SORT_FLAG_CASE, $sortDirection === 'desc');
                }

                return $dong->all();
            })
            ->searchable()
            ->columns([
                TextColumn::make('ten')->label('Tên')->weight('medium')->sortable(),
                TextColumn::make('ngan')->label('Tên ngắn')->badge()->color('gray')->sortable(),
                TextColumn::make('barcode')->label('Barcode')->fontFamily('mono')->copyable(),
                TextColumn::make('ma_hien_thi')->label('Mã Salework')->badge()
                    ->state(fn (array $record): string => $record['ma_salework'] ?? 'Chưa xác nhận')
                    ->color(fn (array $record): string => $record['ma_salework'] === null ? 'warning' : 'gray'),
                IconColumn::make('vao_thong_ke')->label('Vào thống kê đơn')->boolean()->alignCenter(),
                IconColumn::make('tru_ton')->label('Trừ tồn')->boolean()->alignCenter(),
            ])
            ->filters([
                Filter::make('thieu_ma')->label('Chỉ hiện sản phẩm chưa có mã Salework')->toggle(),
            ])
            ->recordActions([
                Action::make('sua')
                    ->label('Sửa')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->visible(fn (): bool => VaiTro::laAdmin())
                    ->modalHeading(fn (array $record): string => 'Sửa sản phẩm · '.$record['ten'])
                    ->modalSubmitActionLabel('Lưu')
                    ->fillForm(fn (array $record): array => collect($record)->only(array_keys(self::NHAN))->all())
                    ->schema(fn (array $record): array => [
                        Grid::make(2)->schema([
                            TextInput::make('ten')->label(self::NHAN['ten'])->required()->maxLength(120),
                            TextInput::make('ngan')->label(self::NHAN['ngan'])->required()->maxLength(24)
                                ->rule(self::khongTrung('ngan', $record['khoa'], 'Tên ngắn này đã dùng cho sản phẩm khác.')),
                            TextInput::make('barcode')->label(self::NHAN['barcode'])->required()->maxLength(40)
                                ->rule('regex:/^[0-9]+$/')
                                ->validationMessages(['regex' => 'Barcode chỉ gồm chữ số.'])
                                ->rule(self::khongTrung('barcode', $record['khoa'], 'Barcode này đã dùng cho sản phẩm khác.')),
                            TextInput::make('ma_salework')->label(self::NHAN['ma_salework'])->maxLength(80)
                                ->helperText('Để trống nếu chưa xác nhận.')
                                ->rule(self::khongTrung('ma_salework', $record['khoa'], 'Mã Salework này đã gán cho sản phẩm khác.')),
                            Toggle::make('vao_thong_ke')->label(self::NHAN['vao_thong_ke']),
                            Toggle::make('tru_ton')->label(self::NHAN['tru_ton']),
                        ]),
                        TextInput::make('ly_do')->label('Lý do sửa')->required()->maxLength(150),
                    ])
                    ->action(function (array $data, array $record): void {
                        $moi = collect($data)->only(array_keys(self::NHAN))->all();
                        $moi['ten'] = trim((string) $moi['ten']);
                        $moi['ngan'] = trim((string) $moi['ngan']);
                        $moi['barcode'] = trim((string) $moi['barcode']);
                        $moi['ma_salework'] = filled($moi['ma_salework'] ?? null) ? trim((string) $moi['ma_salework']) : null;
                        $moi['vao_thong_ke'] = (bool) $moi['vao_thong_ke'];
                        $moi['tru_ton'] = (bool) $moi['tru_ton'];

                        $hienThi = fn (mixed $v): string => match (true) {
                            is_bool($v) => $v ? 'Có' : 'Không',
                            blank($v) => 'Chưa xác nhận',
                            default => (string) $v,
                        };

                        $soThayDoi = 0;
                        foreach ($moi as $truong => $giaTri) {
                            if ($giaTri === $record[$truong]) {
                                continue;
                            }
                            $soThayDoi++;
                            LichSuSua::ghi('Sản phẩm', $record['ten'], self::NHAN[$truong], $hienThi($record[$truong]), $hienThi($giaTri), $data['ly_do']);
                        }

                        if ($soThayDoi === 0) {
                            Notification::make()->title('Không có gì thay đổi')->info()->send();

                            return;
                        }

                        if (! ProductRecord::query()->exists()) {
                            CatalogDemoSeeder::seedProductsIfMissing();
                        }

                        ProductRecord::query()->updateOrCreate(
                            ['key' => $record['khoa']],
                            [
                                'name' => $moi['ten'],
                                'short_name' => $moi['ngan'],
                                'barcode' => $moi['barcode'],
                                'salework_code' => $moi['ma_salework'],
                                'in_statistics' => $moi['vao_thong_ke'],
                                'deduct_stock' => $moi['tru_ton'],
                                'is_active' => true,
                            ]
                        );

                        app(ProductCatalog::class)->invalidateCache();

                        $this->flushCachedTableRecords();
                        Notification::make()
                            ->title('Đã lưu sản phẩm')
                            ->success()
                            ->send();
                    }),
                Action::make('xoa')
                    ->label('Xoá')
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->visible(fn (): bool => VaiTro::laAdmin())
                    ->requiresConfirmation()
                    ->modalHeading(fn (array $record): string => 'Xoá sản phẩm: '.$record['ten'].'?')
                    ->modalDescription('Sản phẩm ẩn khỏi danh mục, số liệu cũ vẫn giữ.')
                    ->modalSubmitActionLabel('Xoá')
                    ->schema([
                        TextInput::make('ly_do')->label('Lý do xoá')->required()->maxLength(150),
                    ])
                    ->action(function (array $data, array $record): void {
                        $dangDung = self::dangDungTrong($record['khoa']);

                        if ($dangDung !== []) {
                            Notification::make()
                                ->title('Chưa xoá được: sản phẩm đang có trong '.implode(', ', $dangDung))
                                ->body('Sửa hoặc xoá combo / quy tắc quà đó trước.')
                                ->danger()
                                ->send();

                            return;
                        }

                        if (! ProductRecord::query()->exists()) {
                            CatalogDemoSeeder::seedProductsIfMissing();
                        }

                        // Nhả mã Salework để gán lại được cho sản phẩm khác (cột này là duy nhất).
                        ProductRecord::query()->whereKey($record['khoa'])->update([
                            'is_active' => false,
                            'salework_code' => null,
                        ]);

                        app(ProductCatalog::class)->invalidateCache();

                        LichSuSua::ghi('Sản phẩm', $record['ten'], 'Xoá sản phẩm', $record['ngan'], 'Đã xoá', $data['ly_do']);

                        $this->flushCachedTableRecords();
                        Notification::make()->title('Đã xoá sản phẩm')->warning()->send();
                    }),
            ])
            ->paginated(false);
    }

    /** @return list<string> Combo / quy tắc quà đang dùng sản phẩm này. */
    protected static function dangDungTrong(string $khoa): array
    {
        $ds = [];

        foreach (ComboRecord::query()->where('is_active', true)->get() as $combo) {
            if (collect($combo->components ?? [])->contains('product_key', $khoa)) {
                $ds[] = 'combo '.$combo->name;
            }
        }

        foreach (GiftRuleRecord::query()->where('is_active', true)->get() as $rule) {
            if ($rule->main_product_key === $khoa || collect($rule->gift_items ?? [])->contains('san_pham', $khoa)) {
                $ds[] = 'quy tắc quà '.$rule->campaign_period;
            }
        }

        return $ds;
    }

    protected static function khongTrung(string $truong, ?string $khoaDangSua, string $thongBao): Closure
    {
        return fn (): Closure => function (string $attribute, mixed $value, Closure $fail) use ($truong, $khoaDangSua, $thongBao): void {
            $ds = $khoaDangSua !== null ? self::dong()->except($khoaDangSua) : self::dong();
            $trung = $ds->contains(fn (array $s): bool => filled($value) && Str::lower((string) $s[$truong]) === Str::lower(trim((string) $value)));

            if ($trung) {
                $fail($thongBao);
            }
        };
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('themSanPham')
                ->label('Thêm sản phẩm')
                ->icon(Heroicon::OutlinedPlus)
                ->visible(fn (): bool => VaiTro::laAdmin())
                ->modalHeading('Thêm sản phẩm mới')
                ->modalSubmitActionLabel('Thêm')
                ->schema([
                    Grid::make(2)->schema([
                        TextInput::make('ten')->label(self::NHAN['ten'])->required()->maxLength(120),
                        TextInput::make('ngan')->label(self::NHAN['ngan'])->required()->maxLength(24)
                            ->rule(self::khongTrung('ngan', null, 'Tên ngắn này đã dùng cho sản phẩm khác.')),
                        TextInput::make('barcode')->label(self::NHAN['barcode'])->required()->maxLength(40)
                            ->rule('regex:/^[0-9]+$/')
                            ->validationMessages(['regex' => 'Barcode chỉ gồm chữ số.'])
                            ->rule(self::khongTrung('barcode', null, 'Barcode này đã dùng cho sản phẩm khác.')),
                        TextInput::make('ma_salework')->label(self::NHAN['ma_salework'])->maxLength(80)
                            ->helperText('Để trống nếu chưa xác nhận.')
                            ->rule(self::khongTrung('ma_salework', null, 'Mã Salework này đã gán cho sản phẩm khác.')),
                        Toggle::make('vao_thong_ke')->label(self::NHAN['vao_thong_ke'])->default(true),
                        Toggle::make('tru_ton')->label(self::NHAN['tru_ton'])->default(true),
                    ]),
                ])
                ->action(function (array $data): void {
                    if (! ProductRecord::query()->exists()) {
                        CatalogDemoSeeder::seedProductsIfMissing();
                    }

                    $ten = trim((string) $data['ten']);
                    $ngan = trim((string) $data['ngan']);
                    $baseKey = Str::lower(Str::slug($ngan !== '' ? $ngan : $ten, ''));
                    $baseKey = Str::limit($baseKey !== '' ? $baseKey : 'sp', 20, '');
                    $key = $baseKey;
                    $suffix = 1;
                    while (ProductRecord::query()->whereKey($key)->exists()) {
                        $key = Str::limit($baseKey, 18, '').$suffix;
                        $suffix++;
                    }

                    ProductRecord::query()->create([
                        'key' => $key,
                        'name' => $ten,
                        'short_name' => $ngan,
                        'barcode' => trim((string) $data['barcode']),
                        'salework_code' => filled($data['ma_salework'] ?? null) ? trim((string) $data['ma_salework']) : null,
                        'in_statistics' => (bool) ($data['vao_thong_ke'] ?? true),
                        'deduct_stock' => (bool) ($data['tru_ton'] ?? true),
                        'is_active' => true,
                    ]);

                    app(ProductCatalog::class)->invalidateCache();

                    LichSuSua::ghi('Sản phẩm', $ten, 'Thêm sản phẩm', '—', $ngan, 'Admin thêm sản phẩm mới');

                    $this->flushCachedTableRecords();
                    Notification::make()->title('Đã thêm sản phẩm')->success()->send();
                }),
        ];
    }
}
