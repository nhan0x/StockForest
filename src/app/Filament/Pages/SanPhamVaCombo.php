<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\BangCampaign;
use App\Filament\Widgets\BangCombo;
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

    /** Danh mục mẫu, đã trộn với các lần sửa thử lưu trong session. */
    protected static function dong(): Collection
    {
        $sua = session('qt_san_pham', []);

        return collect(DuLieuMau::sanPham())
            ->map(fn (array $s, string $khoa): array => array_merge($s, $sua[$khoa] ?? []));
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
                IconColumn::make('tru_ton')->label('Trừ tồn')->boolean()->alignCenter()
                    ->tooltip(fn (array $record): ?string => $record['khoa'] === 'coc'
                        ? 'Cần xác nhận cốc và phụ kiện có trừ tồn không'
                        : null),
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
                    ->modalDescription(fn (array $record): ?string => $record['khoa'] === 'coc'
                        ? 'Chưa chốt cốc và phụ kiện có trừ tồn không. Giá trị hiện tại chỉ là mẫu.'
                        : null)
                    ->modalSubmitActionLabel('Lưu')
                    ->fillForm(fn (array $record): array => collect($record)->only(array_keys(self::NHAN))->all())
                    ->schema(fn (array $record): array => [
                        Grid::make(2)->schema([
                            TextInput::make('ten')->label(self::NHAN['ten'])->required()->maxLength(80),
                            TextInput::make('ngan')->label(self::NHAN['ngan'])->required()->maxLength(10)
                                ->rule(self::khongTrung('ngan', $record['khoa'], 'Tên ngắn này đã dùng cho sản phẩm khác.')),
                            TextInput::make('barcode')->label(self::NHAN['barcode'])->required()->maxLength(20)
                                ->rule('regex:/^[0-9]+$/')
                                ->validationMessages(['regex' => 'Barcode chỉ gồm chữ số.'])
                                ->rule(self::khongTrung('barcode', $record['khoa'], 'Barcode này đã dùng cho sản phẩm khác.')),
                            TextInput::make('ma_salework')->label(self::NHAN['ma_salework'])->maxLength(60)
                                ->helperText('Để trống nếu chưa xác nhận.')
                                ->rule(self::khongTrung('ma_salework', $record['khoa'], 'Mã Salework này đã gán cho sản phẩm khác.')),
                            Toggle::make('vao_thong_ke')->label(self::NHAN['vao_thong_ke']),
                            Toggle::make('tru_ton')->label(self::NHAN['tru_ton']),
                        ]),
                        TextInput::make('ly_do')->label('Lý do sửa')->required()->maxLength(150),
                    ])
                    ->action(function (array $data, array $record): void {
                        $moi = collect($data)->only(array_keys(self::NHAN))->all();
                        $moi['ma_salework'] = filled($moi['ma_salework'] ?? null) ? trim($moi['ma_salework']) : null;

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

                        session()->put("qt_san_pham.{$record['khoa']}", $moi);
                        $this->flushCachedTableRecords();
                        Notification::make()
                            ->title('Đã lưu (chỉ lưu tạm để xem thử)')
                            ->body('Các màn hình khác của bản phác thảo vẫn dùng danh mục mẫu.')
                            ->success()
                            ->send();
                    }),
            ])
            ->paginated(false);
    }

    protected static function khongTrung(string $truong, string $khoaDangSua, string $thongBao): Closure
    {
        return fn (): Closure => function (string $attribute, mixed $value, Closure $fail) use ($truong, $khoaDangSua, $thongBao): void {
            $trung = self::dong()
                ->except($khoaDangSua)
                ->contains(fn (array $s): bool => filled($value) && Str::lower((string) $s[$truong]) === Str::lower(trim((string) $value)));

            if ($trung) {
                $fail($thongBao);
            }
        };
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('lamLai')
                ->label('Làm lại bản mẫu')
                ->iconButton()
                ->icon(Heroicon::OutlinedArrowPath)
                ->tooltip('Làm lại bản mẫu')
                ->color('gray')
                ->visible(fn (): bool => VaiTro::laAdmin())
                ->action(function (): void {
                    session()->forget('qt_san_pham');
                    $this->resetTable();
                }),
        ];
    }
}
