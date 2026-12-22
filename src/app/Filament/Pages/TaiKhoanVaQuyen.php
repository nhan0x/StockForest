<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\MaTranQuyen;
use App\Models\User;
use App\Support\VaiTro;
use BackedEnum;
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
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use UnitEnum;

class TaiKhoanVaQuyen extends Page implements HasTable
{
    use InteractsWithTable;

    private const VAI_TRO = [
        VaiTro::ADMIN => 'Admin',
        VaiTro::NHAN_VIEN => 'Nhân viên',
    ];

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
        return User::query()
            ->orderByDesc('role')
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (User $user): array => [
                (string) $user->id => [
                    'id' => $user->id,
                    'ten' => (string) $user->name,
                    'dang_nhap' => (string) $user->email,
                    'role' => (string) $user->role,
                    'vai_tro' => $user->role === VaiTro::ADMIN ? 'Admin' : 'Nhân viên',
                    'is_active' => (bool) $user->is_active && $user->locked_at === null,
                    'trang_thai' => ($user->is_active && $user->locked_at === null) ? 'Đang dùng' : 'Tạm khoá',
                    'gan_nhat' => $user->last_login_at
                        ? Carbon::parse($user->last_login_at)->timezone('Asia/Ho_Chi_Minh')->format('d/m H:i')
                        : null,
                ],
            ]);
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
                    $dong = $dong->where('role', $vaiTro);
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
                TextColumn::make('dang_nhap')->label('Email đăng nhập')->sortable()->copyable(),
                TextColumn::make('vai_tro')->label('Vai trò')->badge()->sortable()
                    ->color(fn (string $state): string => $state === 'Admin' ? 'primary' : 'info'),
                TextColumn::make('trang_thai')->label('Trạng thái')->badge()
                    ->color(fn (string $state): string => $state === 'Đang dùng' ? 'success' : 'warning'),
                TextColumn::make('gan_nhat')->label('Đăng nhập gần nhất')->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('vai_tro')->label('Vai trò')->options(self::VAI_TRO),
            ])
            ->recordActions([
                Action::make('doiVaiTro')
                    ->label('Đổi vai trò')
                    ->icon(Heroicon::OutlinedShieldCheck)
                    ->color('gray')
                    ->visible(fn (array $record): bool => VaiTro::laAdmin() && (int) $record['id'] !== (int) auth()->id())
                    ->modalHeading(fn (array $record): string => 'Đổi vai trò · '.$record['ten'])
                    ->fillForm(fn (array $record): array => ['role' => $record['role']])
                    ->schema([
                        Select::make('role')->label('Vai trò')->options(self::VAI_TRO)->required()->native(false),
                    ])
                    ->action(function (array $data, array $record): void {
                        $user = User::query()->find($record['id']);
                        $vaiMoi = (string) ($data['role'] ?? '');
                        if ($user === null || ! isset(self::VAI_TRO[$vaiMoi]) || $user->role === $vaiMoi) {
                            return;
                        }

                        if ($user->role === VaiTro::ADMIN && $vaiMoi !== VaiTro::ADMIN && ! self::conAdminKhacDangDung((int) $user->id)) {
                            Notification::make()->title('Phải còn ít nhất một Admin đang hoạt động')->danger()->send();

                            return;
                        }

                        $cu = self::VAI_TRO[$user->role] ?? $user->role;
                        $moi = self::VAI_TRO[$vaiMoi];
                        $user->update(['role' => $vaiMoi]);

                        LichSuSua::ghi('Tài khoản', $user->name, 'Vai trò', $cu, $moi, 'Admin đổi vai trò tài khoản');
                        $this->flushCachedTableRecords();
                        Notification::make()->title("Đã đổi vai trò {$user->name} thành {$moi}")->success()->send();
                    }),
                Action::make('doiTrangThai')
                    ->label(fn (array $record): string => $record['is_active'] ? 'Tạm khoá' : 'Mở khoá')
                    ->icon(fn (array $record): Heroicon => $record['is_active'] ? Heroicon::OutlinedLockClosed : Heroicon::OutlinedLockOpen)
                    ->color(fn (array $record): string => $record['is_active'] ? 'warning' : 'success')
                    ->visible(fn (array $record): bool => VaiTro::laAdmin() && (int) $record['id'] !== (int) auth()->id())
                    ->requiresConfirmation()
                    ->action(function (array $record): void {
                        $user = User::query()->find($record['id']);
                        if ($user === null) {
                            return;
                        }

                        $moMoi = ! $record['is_active'];
                        if (! $moMoi && $user->role === VaiTro::ADMIN && ! self::conAdminKhacDangDung((int) $user->id)) {
                            Notification::make()->title('Phải còn ít nhất một Admin đang hoạt động')->danger()->send();

                            return;
                        }

                        $user->update([
                            'is_active' => $moMoi,
                            'locked_at' => $moMoi ? null : now(),
                        ]);

                        LichSuSua::ghi(
                            'Tài khoản',
                            $user->name,
                            'Trạng thái',
                            $record['trang_thai'],
                            $moMoi ? 'Đang dùng' : 'Tạm khoá',
                            $moMoi ? 'Admin mở khoá tài khoản' : 'Admin tạm khoá tài khoản',
                        );

                        $this->flushCachedTableRecords();
                        Notification::make()->title($moMoi ? 'Đã mở khoá tài khoản' : 'Đã tạm khoá tài khoản')->success()->send();
                    }),
            ])
            ->paginated(false);
    }

    private static function conAdminKhacDangDung(int $boQuaUserId): bool
    {
        return User::query()
            ->where('id', '!=', $boQuaUserId)
            ->where('role', VaiTro::ADMIN)
            ->where('is_active', true)
            ->whereNull('locked_at')
            ->exists();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('themTaiKhoan')
                ->label('Thêm tài khoản')
                ->icon(Heroicon::OutlinedUserPlus)
                ->visible(fn (): bool => VaiTro::laAdmin())
                ->modalHeading('Thêm tài khoản mới')
                ->modalSubmitActionLabel('Tạo tài khoản')
                ->schema([
                    TextInput::make('ten')->label('Tên hiển thị')->required()->maxLength(80)->placeholder('NV Kho 3'),
                    TextInput::make('email')->label('Email đăng nhập')->email()->required()->maxLength(120)
                        ->placeholder('nvkho3@stockforest.vn')
                        ->unique(User::class, 'email'),
                    TextInput::make('password')->label('Mật khẩu')->password()->revealable()->required()->minLength(8)->maxLength(64),
                    Select::make('role')->label('Vai trò')->required()->native(false)
                        ->options(self::VAI_TRO)->default(VaiTro::NHAN_VIEN),
                ])
                ->action(function (array $data): void {
                    $user = User::query()->create([
                        'name' => trim((string) $data['ten']),
                        'email' => Str::lower(trim((string) $data['email'])),
                        'password' => (string) $data['password'],
                        'role' => (string) $data['role'],
                        'is_active' => true,
                    ]);

                    $tenVaiTro = self::VAI_TRO[$user->role] ?? $user->role;
                    LichSuSua::ghi('Tài khoản', $user->name, 'Thêm tài khoản', 'Chưa có', "Vai trò {$tenVaiTro}", 'Admin tạo tài khoản mới');

                    $this->flushCachedTableRecords();
                    Notification::make()->title('Đã tạo tài khoản '.$user->name)->success()->send();
                }),
        ];
    }
}
