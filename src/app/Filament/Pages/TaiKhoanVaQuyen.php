<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\MaTranQuyen;
use App\Support\VaiTro;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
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

class TaiKhoanVaQuyen extends Page implements HasTable
{
    use InteractsWithTable;

    private const VAI_TRO = ['Admin' => 'Admin', 'Nhân viên' => 'Nhân viên'];

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = 'Báo cáo và quản trị';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Tài khoản và quyền';

    protected static ?string $title = 'Tài khoản và quyền';

    protected static ?string $slug = 'tai-khoan';

    public static function canAccess(): bool
    {
        return VaiTro::laAdmin();
    }

    protected function getFooterWidgets(): array
    {
        return [MaTranQuyen::class];
    }

    public function getFooterWidgetsColumns(): int|array
    {
        return 1;
    }

    protected static function dong(): Collection
    {
        $mau = [
            ['ten' => 'Admin', 'dang_nhap' => 'admin', 'vai_tro' => 'Admin', 'trang_thai' => 'Đang dùng', 'gan_nhat' => '27/11 09:40'],
            ['ten' => 'NV Kho 1', 'dang_nhap' => 'nvkho1', 'vai_tro' => 'Nhân viên', 'trang_thai' => 'Đang dùng', 'gan_nhat' => '27/11 10:10'],
            ['ten' => 'NV Kho 2', 'dang_nhap' => 'nvkho2', 'vai_tro' => 'Nhân viên', 'trang_thai' => 'Đang dùng', 'gan_nhat' => '26/11 18:28'],
        ];

        return collect($mau)
            ->merge(session('qt_tai_khoan', []))
            ->keyBy('dang_nhap');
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

                if (filled($vaiTro = $filters['vai_tro']['value'] ?? null)) {
                    $dong = $dong->where('vai_tro', $vaiTro);
                }

                if (filled($search)) {
                    $tim = Str::lower($search);
                    $dong = $dong->filter(fn (array $r): bool => str_contains(Str::lower("{$r['ten']} {$r['dang_nhap']}"), $tim));
                }

                if (filled($sortColumn)) {
                    $dong = $dong->sortBy($sortColumn, SORT_NATURAL | SORT_FLAG_CASE, $sortDirection === 'desc');
                }

                return $dong->all();
            })
            ->searchable()
            ->columns([
                TextColumn::make('ten')->label('Tên hiển thị')->weight('medium')->sortable(),
                TextColumn::make('dang_nhap')->label('Tên đăng nhập')->sortable(),
                TextColumn::make('vai_tro')->label('Vai trò')->badge()->sortable()
                    ->color(fn (string $state): string => $state === 'Admin' ? 'primary' : 'info'),
                TextColumn::make('trang_thai')->label('Trạng thái')->badge()
                    ->color(fn (string $state): string => $state === 'Đang dùng' ? 'success' : 'warning'),
                TextColumn::make('gan_nhat')->label('Hoạt động gần nhất')->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('vai_tro')->label('Vai trò')->options(self::VAI_TRO),
            ])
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
                ->visible(fn (): bool => VaiTro::laAdmin())
                ->action(function (): void {
                    session()->forget('qt_tai_khoan');
                    $this->resetTable();
                }),
            Action::make('themTaiKhoan')
                ->label('Thêm tài khoản')
                ->icon(Heroicon::OutlinedUserPlus)
                ->visible(fn (): bool => VaiTro::laAdmin())
                ->modalDescription('Bản phác thảo không tạo tài khoản thật và không hỏi mật khẩu.')
                ->modalSubmitActionLabel('Thêm')
                ->schema([
                    TextInput::make('ten')->label('Tên hiển thị')->required()->maxLength(40)->placeholder('NV Kho 3'),
                    TextInput::make('dang_nhap')->label('Tên đăng nhập')->required()->maxLength(30)
                        ->placeholder('nvkho3')
                        ->rule('regex:/^[a-z0-9._-]+$/')
                        ->validationMessages(['regex' => 'Chỉ dùng chữ thường không dấu, số, dấu chấm, gạch ngang hoặc gạch dưới.'])
                        ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                            if (self::dong()->has((string) $value)) {
                                $fail('Tên đăng nhập này đã có.');
                            }
                        }),
                    Select::make('vai_tro')->label('Vai trò')->required()->native(false)
                        ->options(self::VAI_TRO)->default('Nhân viên'),
                ])
                ->action(function (array $data): void {
                    session()->push('qt_tai_khoan', [
                        'ten' => $data['ten'], 'dang_nhap' => $data['dang_nhap'], 'vai_tro' => $data['vai_tro'],
                        'trang_thai' => 'Đang dùng', 'gan_nhat' => null,
                    ]);
                    LichSuSua::ghi('Tài khoản', $data['ten'], 'Thêm tài khoản', 'Chưa có', "Vai trò {$data['vai_tro']}", 'Thêm từ trang tài khoản');
                    $this->flushCachedTableRecords();
                    Notification::make()->title('Đã thêm tài khoản (chỉ lưu tạm để xem thử)')->success()->send();
                }),
        ];
    }
}
