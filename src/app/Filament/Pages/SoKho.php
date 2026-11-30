<?php

namespace App\Filament\Pages;

use App\Support\DeXuatMau;
use App\Support\DuLieuMau;
use App\Support\VaiTro;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use UnitEnum;

class SoKho extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static string|UnitEnum|null $navigationGroup = 'Kho và kiểm kho';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Sổ kho';

    protected static ?string $title = 'Sổ kho';

    protected static ?string $slug = 'so-kho';

    public function getSubheading(): string
    {
        return 'Nhật ký nhập, xuất, tồn: mỗi lần hàng ra vào hoặc đổi khu là một dòng, sai thì thêm dòng điều chỉnh';
    }

    private const CHO_DUYET = 'Chờ Admin duyệt';

    /** Loại được ghi tay. "Xuất đơn" chỉ sinh từ phiên in, "Điều chỉnh" phải đi qua đề xuất. */
    private const LOAI_GHI_TAY = [
        'Nhập hàng', 'Hàng hoàn', 'Chuyển khu', 'Quà bổ sung', 'Mẫu / KOC / live', 'Gửi kho Shopee', 'Hỏng / bể',
    ];

    private const LOAI_VAO = ['Nhập hàng', 'Hàng hoàn'];

    private const LOAI_RA = ['Quà bổ sung', 'Mẫu / KOC / live', 'Gửi kho Shopee', 'Hỏng / bể'];

    private const LOAI_BAT_BUOC_LY_DO = ['Quà bổ sung', 'Mẫu / KOC / live', 'Hỏng / bể'];

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Callout::make(fn (): string => self::dong()->where('trang_thai', self::CHO_DUYET)->count().' đề xuất chờ duyệt')
                ->warning()
                ->actions([
                    Action::make('moManDuyet')
                        ->label('Mở màn duyệt')
                        ->url(url('/admin/duyet-dieu-chinh'))
                        ->visible(fn (): bool => VaiTro::laAdmin()),
                ])
                ->visible(fn (): bool => self::dong()->contains('trang_thai', self::CHO_DUYET)),
            EmbeddedTable::make(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(function (array $filters): array {
                $dong = self::dong();

                if (filled($loai = $filters['loai']['value'] ?? null)) {
                    $dong = $dong->where('loai', $loai);
                }

                if (filled($sanPham = $filters['san_pham']['value'] ?? null)) {
                    $dong = $dong->where('san_pham', DuLieuMau::ten($sanPham));
                }

                return $dong->all();
            })
            ->columns([
                TextColumn::make('san_pham')->label('Sản phẩm')->weight('medium')
                    ->description(fn (array $record): ?string => filled($record['ly_do']) ? $record['ly_do'] : null),
                TextColumn::make('loai')->label('Loại')->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'Nhập hàng' => 'success',
                        'Hàng hoàn' => 'info',
                        'Chuyển khu' => 'primary',
                        'Quà bổ sung', 'Mẫu / KOC / live', 'Điều chỉnh' => 'warning',
                        'Hỏng / bể' => 'danger',
                        default => 'gray',
                    })
                    ->description(fn (array $record): ?string => filled($record['tu_khu'] ?? '') || filled($record['den_khu'] ?? '')
                        ? ($record['tu_khu'] ?? '—').' → '.($record['den_khu'] ?? '—')
                        : null),
                TextColumn::make('so_luong')->label('±')->badge()->alignEnd()
                    ->formatStateUsing(fn (int $state): string => self::dauSo($state))
                    ->color(fn (int $state, array $record): string => match (true) {
                        in_array($record['trang_thai'], [self::CHO_DUYET, DeXuatMau::TU_CHOI], true) => 'gray',
                        $state > 0 => 'success',
                        default => 'danger',
                    }),
                TextColumn::make('ngay')->label('Lúc')
                    ->formatStateUsing(fn (string $state, array $record): string => "{$state} {$record['gio']}")
                    ->description(fn (array $record): string => $record['nguoi']),
                TextColumn::make('trang_thai')->label('')->badge()
                    ->state(fn (array $record): ?string => $record['trang_thai'] === 'Đã ghi' ? null : $record['trang_thai'])
                    ->color(fn (string $state): string => match ($state) {
                        self::CHO_DUYET => 'warning',
                        DeXuatMau::TU_CHOI => 'danger',
                        default => 'gray',
                    })
                    ->tooltip('Chưa tính vào tồn'),
            ])
            ->filters([
                SelectFilter::make('loai')->label('Loại')->native(false)
                    ->options(array_combine(
                        $tatCaLoai = ['Xuất đơn', ...self::LOAI_GHI_TAY, 'Điều chỉnh'],
                        $tatCaLoai,
                    )),
                SelectFilter::make('san_pham')->label('Sản phẩm')->native(false)->searchable()
                    ->options(DuLieuMau::chonSanPham()),
            ])
            ->stackedOnMobile()
            ->paginated(false);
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
                ->action(function (): void {
                    session()->forget('so_kho');
                    DeXuatMau::lamLai();
                    $this->resetTableFiltersForm();
                    $this->resetTable();
                }),
            $this->deXuatDieuChinhAction(),
            $this->ghiButToanAction(),
        ];
    }

    protected function ghiButToanAction(): Action
    {
        $canTuKhu = fn (Get $get): bool => $get('loai') === 'Chuyển khu' || in_array($get('loai'), self::LOAI_RA, true);
        $canDenKhu = fn (Get $get): bool => $get('loai') === 'Chuyển khu' || in_array($get('loai'), self::LOAI_VAO, true);

        return Action::make('ghiButToan')
            ->label('Ghi dòng sổ')
            ->icon(Heroicon::OutlinedPlus)
            ->modalSubmitActionLabel('Ghi sổ')
            ->schema([
                Select::make('loai')->label('Loại')->required()->native(false)->live()
                    ->options(array_combine(self::LOAI_GHI_TAY, self::LOAI_GHI_TAY)),
                Callout::make('App tự ghi 2 dòng: ra và vào')
                    ->info()
                    ->visible(fn (Get $get): bool => $get('loai') === 'Chuyển khu'),
                Select::make('san_pham')->label('Sản phẩm')->required()->native(false)->searchable()
                    ->options(DuLieuMau::chonSanPham()),
                TextInput::make('so_luong')->label('Số lượng')->required()->integer()->minValue(1)->maxValue(100000),
                Select::make('tu_khu')->label('Từ khu')->native(false)
                    ->options(self::chonKhu())
                    ->visible($canTuKhu)
                    ->required($canTuKhu),
                Select::make('den_khu')->label('Đến khu')->native(false)
                    ->options(self::chonKhu())
                    ->visible($canDenKhu)
                    ->required($canDenKhu)
                    ->rules([
                        fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                            if ($get('loai') === 'Chuyển khu' && $value === $get('tu_khu')) {
                                $fail('Khu đến phải khác khu đi.');
                            }
                        },
                    ]),
                DatePicker::make('ngay')->label('Ngày nghiệp vụ')->required()->default('2026-11-27'),
                Textarea::make('ly_do')->label('Lý do')->rows(2)->maxLength(200)
                    ->required(fn (Get $get): bool => in_array($get('loai'), self::LOAI_BAT_BUOC_LY_DO, true)),
            ])
            ->action(function (array $data): void {
                $loai = $data['loai'];
                $soLuong = (int) $data['so_luong'];
                $chung = [
                    'ngay' => Carbon::parse($data['ngay'])->format('d/m'),
                    'gio' => now()->format('H:i'),
                    'loai' => $loai,
                    'san_pham' => DuLieuMau::ten($data['san_pham']),
                    'tu_khu' => $data['tu_khu'] ?? null,
                    'den_khu' => $data['den_khu'] ?? null,
                    'ly_do' => $data['ly_do'] ?? null,
                    'nguoi' => self::nguoiHienTai(),
                    'trang_thai' => 'Đã ghi',
                ];

                if ($loai === 'Chuyển khu') {
                    self::them($chung + ['so_luong' => $soLuong], tachChuyenKhu: true);
                    $thongBao = 'Đã ghi 2 dòng chuyển khu';
                } else {
                    self::them($chung + ['so_luong' => in_array($loai, self::LOAI_RA, true) ? -$soLuong : $soLuong]);
                    $thongBao = 'Đã ghi 1 dòng '.mb_strtolower($loai);
                }

                $this->resetTable();
                Notification::make()->title($thongBao.' (chỉ lưu tạm để xem thử)')->success()->send();
            });
    }

    protected function deXuatDieuChinhAction(): Action
    {
        return Action::make('deXuatDieuChinh')
            ->label('Đề xuất điều chỉnh')
            ->icon(Heroicon::OutlinedAdjustmentsHorizontal)
            ->color('gray')
            ->modalDescription('Tồn chỉ đổi khi Admin duyệt.')
            ->modalSubmitActionLabel('Gửi đề xuất')
            ->schema([
                Select::make('san_pham')->label('Sản phẩm')->required()->native(false)->searchable()
                    ->options(DuLieuMau::chonSanPham()),
                Select::make('khu')->label('Khu')->required()->native(false)->options(self::chonKhu()),
                ToggleButtons::make('chieu')->label('Điều chỉnh')->required()->inline()
                    ->options(['tang' => 'Tăng (+)', 'giam' => 'Giảm (−)'])
                    ->colors(['tang' => 'success', 'giam' => 'danger']),
                TextInput::make('so_luong')->label('Số lượng')->required()->integer()->minValue(1)->maxValue(100000),
                Select::make('dong_goc')->label('Dòng ghi sai (nếu có)')->native(false)
                    ->options(fn (): array => self::dong()
                        ->where('loai', '!=', 'Điều chỉnh')
                        ->mapWithKeys(fn (array $r): array => [
                            $r['id'] => "{$r['ngay']} {$r['gio']} · {$r['loai']} · {$r['san_pham']} ".self::dauSo($r['so_luong']),
                        ])->all()),
                Textarea::make('ly_do')->label('Lý do')->required()->rows(3)->maxLength(200),
            ])
            ->action(function (array $data): void {
                $tang = $data['chieu'] === 'tang';
                $goc = filled($data['dong_goc'] ?? null) ? self::dong()->get($data['dong_goc']) : null;

                $maDeXuat = DeXuatMau::them(
                    nguoi: self::nguoiHienTai(),
                    khoaSanPham: $data['san_pham'],
                    soLuong: $tang ? (int) $data['so_luong'] : -(int) $data['so_luong'],
                    lyDo: $data['ly_do'],
                    khu: $data['khu'],
                    nguon: $goc ? "Sửa cho dòng {$goc['ngay']} {$goc['gio']} · {$goc['loai']}" : null,
                );

                $this->resetTable();
                Notification::make()->title('Đã gửi đề xuất, chờ Admin duyệt (chỉ lưu tạm để xem thử)')->success()->send();
            });
    }

    /** Dòng mẫu + dòng ghi thử trong phiên, mới nhất ở trên. */
    protected static function dong(): Collection
    {
        $mau = [];

        foreach (DuLieuMau::soKho() as $id => $r) {
            $r += ['trang_thai' => 'Đã ghi'];

            if ($r['loai'] === 'Chuyển khu') {
                $mau += self::tachHaiDong((string) $id, $r);

                continue;
            }

            $mau[(string) $id] = $r;
        }

        return collect($mau + session('so_kho.them', []) + self::dongTuDeXuat())
            ->map(fn (array $r, string|int $id): array => $r + ['id' => (string) $id])
            // ngay có dạng dd/mm: đảo thành mmdd để sắp xếp.
            ->sortByDesc(fn (array $r): string => substr($r['ngay'], 3, 2).substr($r['ngay'], 0, 2).$r['gio']);
    }

    /**
     * Đề xuất điều chỉnh hiện trong sổ kèm trạng thái; chỉ dòng đã duyệt mới tính vào tồn.
     * Đếm mù: Nhân viên không thấy đề xuất chưa duyệt của đợt đang kiểm, vì nó làm lộ mức chênh.
     */
    protected static function dongTuDeXuat(): array
    {
        return DeXuatMau::tatCa()
            ->reject(fn (array $r): bool => ! VaiTro::laAdmin() && $r['nguon'] === DeXuatMau::DOT_KIEM && $r['trang_thai'] !== DeXuatMau::DA_DUYET)
            ->mapWithKeys(function (array $r): array {
                $tang = $r['so_luong'] > 0;

                return ['dx-'.$r['id'] => [
                    'ngay' => substr($r['tao_luc'], 0, 5),
                    'gio' => substr($r['tao_luc'], -5),
                    'loai' => 'Điều chỉnh',
                    'san_pham' => $r['san_pham'],
                    'so_luong' => $r['so_luong'],
                    'tu_khu' => $tang ? null : $r['khu'],
                    'den_khu' => $tang ? $r['khu'] : null,
                    'ly_do' => $r['ly_do'],
                    'nguoi' => $r['nguoi'],
                    'trang_thai' => match ($r['trang_thai']) {
                        DeXuatMau::DA_DUYET => 'Đã ghi',
                        DeXuatMau::TU_CHOI => DeXuatMau::TU_CHOI,
                        default => self::CHO_DUYET,
                    },
                    'ghi_chu_khu' => "{$r['ma']} · {$r['nguon']}",
                ]];
            })->all();
    }

    /** @return array<string, array<string, mixed>> */
    protected static function tachHaiDong(string $id, array $r): array
    {
        $soLuong = abs($r['so_luong']);

        return [
            "{$id}-ra" => array_merge($r, ['so_luong' => -$soLuong, 'ghi_chu_khu' => "Dòng ra khỏi khu {$r['tu_khu']}"]),
            "{$id}-vao" => array_merge($r, ['so_luong' => $soLuong, 'ghi_chu_khu' => "Dòng vào khu {$r['den_khu']}"]),
        ];
    }

    protected static function them(array $dong, bool $tachChuyenKhu = false): void
    {
        $so = (int) session('so_kho.stt', 0) + 1;
        $id = "moi-{$so}";
        $moi = $tachChuyenKhu ? self::tachHaiDong($id, $dong) : [$id => $dong];

        session()->put('so_kho.stt', $so);
        session()->put('so_kho.them', session('so_kho.them', []) + $moi);
    }

    /** @return array<string, string> */
    protected static function chonKhu(): array
    {
        return collect(DuLieuMau::khu())->map(fn (array $k): string => $k['ten'])->all();
    }

    protected static function nguoiHienTai(): string
    {
        return VaiTro::laAdmin() ? 'Admin' : 'NV Kho 1';
    }

    protected static function dauSo(int $so): string
    {
        return ($so > 0 ? '+' : ($so < 0 ? '−' : '')).number_format(abs($so), 0, ',', '.');
    }
}
