<?php

namespace App\Filament\Pages;

use App\Support\DeXuatMau;
use App\Support\DuLieuMau;
use App\Support\VaiTro;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use UnitEnum;

class DuyetDieuChinh extends Page implements HasTable
{
    use InteractsWithTable;

    /** Tài khoản đang xem ở vai Admin, dùng để minh hoạ quy tắc không tự duyệt. */
    public const NGUOI_DANG_XEM = 'Admin';

    public const DOT_KIEM_HIEN_TAI = DeXuatMau::DOT_KIEM;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCheckBadge;

    protected static string|UnitEnum|null $navigationGroup = 'Kho và kiểm kho';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Duyệt điều chỉnh';

    protected static ?string $title = 'Duyệt điều chỉnh tồn';

    protected static ?string $slug = 'duyet-dieu-chinh';

    public static function canAccess(): bool
    {
        return VaiTro::laAdmin();
    }

    public static function getNavigationBadge(): ?string
    {
        $cho = self::deXuat()->where('trang_thai', 'Chờ duyệt')->count();

        return $cho > 0 ? (string) $cho : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    /** Đề xuất lấy từ nguồn chung với Sổ kho, kèm tồn sổ trước khi duyệt. */
    public static function deXuat(): Collection
    {
        $tonSo = DuLieuMau::kiem2511();

        return DeXuatMau::tatCa()->map(fn (array $r): array => $r + [
            'ton_truoc' => $r['trang_thai'] === DeXuatMau::CHO_DUYET ? ($tonSo[$r['khoa']]['ton_so'] ?? null) : null,
        ]);
    }

    public static function laCuaMinh(array $record): bool
    {
        return $record['nguoi'] === self::NGUOI_DANG_XEM;
    }

    public static function dauSo(int $so): string
    {
        return $so > 0 ? "+{$so}" : (string) $so;
    }

    protected static function so(int $so): string
    {
        return number_format($so, 0, ',', '.');
    }

    public function getSubheading(): string
    {
        return 'Điều chỉnh tồn chỉ có hiệu lực khi Admin duyệt · người đề xuất không được tự duyệt';
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedTable::make(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(function (array $filters, ?string $search, ?string $sortColumn, ?string $sortDirection): array {
                $dong = self::deXuat();

                if (filled($trangThai = $filters['trang_thai']['value'] ?? null)) {
                    $dong = $dong->where('trang_thai', $trangThai);
                }

                if (filled($search)) {
                    $tim = Str::lower($search);
                    $dong = $dong->filter(fn (array $r): bool => str_contains(
                        Str::lower("{$r['ma']} {$r['san_pham']} {$r['nguoi']} {$r['ly_do']} {$r['nguon']}"),
                        $tim,
                    ));
                }

                // Mặc định: đề xuất chờ duyệt nằm trên, mới nhất trước.
                $dong = filled($sortColumn)
                    ? $dong->sortBy($sortColumn, SORT_REGULAR, $sortDirection === 'desc')
                    : $dong->sortBy([
                        fn (array $a, array $b): int => ($b['trang_thai'] === 'Chờ duyệt') <=> ($a['trang_thai'] === 'Chờ duyệt'),
                        fn (array $a, array $b): int => $b['sap_xep'] <=> $a['sap_xep'],
                    ]);

                // sortBy() nhiều tiêu chí làm mất khóa, nên gắn lại khóa theo mã đề xuất.
                return $dong->mapWithKeys(fn (array $r): array => [(int) Str::after($r['ma'], 'DC-') => $r])->all();
            })
            ->searchable()
            ->columns([
                TextColumn::make('nguoi')->label('Người đề xuất')->weight('medium')
                    ->description(fn (array $record): string => $record['tao_luc'])
                    ->tooltip(fn (array $record): string => $record['ma']),
                TextColumn::make('san_pham')->label('Sản phẩm')->weight('medium')->sortable()
                    ->tooltip(fn (array $record): string => $record['nguon']),
                TextColumn::make('so_luong')->label('Số lượng')->badge()->alignCenter()->sortable()
                    ->formatStateUsing(fn (int $state): string => self::dauSo($state))
                    ->color(fn (int $state): string => $state > 0 ? 'warning' : 'danger')
                    ->description(fn (array $record): ?string => $record['ton_truoc'] === null
                        ? null
                        : 'Tồn '.self::so($record['ton_truoc']).' → '.self::so($record['ton_truoc'] + $record['so_luong'])),
                TextColumn::make('ly_do')->label('Lý do')->wrap()
                    // Không có bản build giao diện riêng nên giữ bề rộng cột bằng style trực tiếp, tránh xuống dòng từng chữ.
                    ->extraCellAttributes(['style' => 'min-width: 11rem']),
                TextColumn::make('trang_thai')->label('Trạng thái')->badge()->wrap()
                    ->color(fn (string $state): string => match ($state) {
                        'Đã duyệt' => 'success', 'Từ chối' => 'gray', default => 'warning',
                    })
                    ->description(fn (array $record): ?string => $record['trang_thai'] === 'Chờ duyệt' && self::laCuaMinh($record)
                        ? 'Không tự duyệt được'
                        : null)
                    ->tooltip(fn (array $record): ?string => $record['xu_ly'])
                    ->extraCellAttributes(['style' => 'min-width: 11rem']),
            ])
            ->filters([
                SelectFilter::make('trang_thai')->label('Trạng thái')->options([
                    'Chờ duyệt' => 'Chờ duyệt',
                    'Đã duyệt' => 'Đã duyệt',
                    'Từ chối' => 'Từ chối',
                ]),
            ])
            ->recordActions([
                Action::make('duyet')
                    ->label('Duyệt')
                    ->icon(Heroicon::OutlinedCheck)
                    ->button()
                    ->color(fn (array $record): string => self::laCuaMinh($record) ? 'gray' : 'success')
                    ->visible(fn (array $record): bool => VaiTro::laAdmin() && $record['trang_thai'] === 'Chờ duyệt')
                    ->disabled(fn (array $record): bool => self::laCuaMinh($record))
                    ->tooltip(fn (array $record): ?string => self::laCuaMinh($record)
                        ? 'Bạn là người đề xuất. Không được tự duyệt, cần một Admin khác duyệt.'
                        : null)
                    ->requiresConfirmation()
                    ->modalHeading(fn (array $record): string => "Duyệt {$record['ma']} · {$record['san_pham']}")
                    ->modalDescription(fn (array $record): string => 'Sổ kho sẽ thêm một dòng "Điều chỉnh" '.self::dauSo($record['so_luong'])
                        .($record['ton_truoc'] === null ? '.' : ', tồn sổ từ '.self::so($record['ton_truoc']).' thành '.self::so($record['ton_truoc'] + $record['so_luong']).'.')
                        .' Các dòng cũ giữ nguyên.')
                    ->modalSubmitActionLabel('Duyệt')
                    ->action(function (array $record): void {
                        if (self::laCuaMinh($record)) {
                            Notification::make()->title('Không được tự duyệt đề xuất của chính mình')->danger()->send();

                            return;
                        }

                        $soLuong = self::dauSo($record['so_luong']);
                        $this->luuXuLy($record, 'Đã duyệt', "Admin duyệt · đã thêm dòng Điều chỉnh {$soLuong}", "Duyệt đề xuất {$record['ma']}, thêm dòng Điều chỉnh {$soLuong}");
                        Notification::make()
                            ->title("Đã duyệt {$record['ma']} (chỉ lưu tạm để xem thử)")
                            ->body('Dòng Điều chỉnh đã hiện trong Sổ kho.')
                            ->success()
                            ->send();
                    }),
                Action::make('tuChoi')
                    ->label('Từ chối')
                    ->icon(Heroicon::OutlinedXMark)
                    ->color('danger')
                    ->visible(fn (array $record): bool => VaiTro::laAdmin() && $record['trang_thai'] === 'Chờ duyệt')
                    ->modalHeading(fn (array $record): string => "Từ chối {$record['ma']} · {$record['san_pham']}")
                    ->modalDescription('Tồn sổ giữ nguyên.')
                    ->modalSubmitActionLabel('Từ chối')
                    ->schema([Textarea::make('ly_do_tu_choi')->label('Lý do từ chối')->required()->rows(3)])
                    ->action(function (array $data, array $record): void {
                        $this->luuXuLy($record, 'Từ chối', "Admin từ chối: {$data['ly_do_tu_choi']}", $data['ly_do_tu_choi']);
                        Notification::make()->title("Đã từ chối {$record['ma']} (chỉ lưu tạm để xem thử)")->success()->send();
                    }),
            ])
            ->paginated(false);
    }

    protected function luuXuLy(array $record, string $trangThai, string $xuLy, string $lyDo): void
    {
        $id = (int) Str::after($record['ma'], 'DC-');
        session()->put("qt_de_xuat.{$id}", ['trang_thai' => $trangThai, 'xu_ly' => $xuLy]);

        LichSuSua::ghi('Đề xuất điều chỉnh', "{$record['ma']} · {$record['san_pham']}", 'Trạng thái', 'Chờ duyệt', $trangThai, $lyDo);

        $this->flushCachedTableRecords();
        $this->dispatch('refresh-sidebar');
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
                    DeXuatMau::lamLai();
                    $this->resetTable();
                    $this->dispatch('refresh-sidebar');
                }),
        ];
    }
}
