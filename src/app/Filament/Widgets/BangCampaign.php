<?php

namespace App\Filament\Widgets;

use App\Support\DuLieuMau;
use App\Support\VaiTro;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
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
                TextColumn::make('qua')->label('Tặng')
                    ->formatStateUsing(fn (string $state): string => DuLieuMau::ten($state))
                    ->color('success'),
                TextColumn::make('so_luong')->label('SL')->badge()->color('gray')->alignEnd(),
            ])
            ->headerActions([
                Action::make('themQuyTac')
                    ->label('Thêm quy tắc')
                    ->icon('heroicon-o-plus')
                    ->modalHeading('Thêm quy tắc quà tặng')
                    ->modalSubmitActionLabel('Thêm')
                    ->schema([
                        TextInput::make('giai_doan')
                            ->label('Giai đoạn')
                            ->placeholder('Vd: 27–30/11')
                            ->required()
                            ->maxLength(20),
                        Select::make('chinh')
                            ->label('Mua sản phẩm nào')
                            ->options(DuLieuMau::chonSanPham())
                            ->required()
                            ->native(false),
                        Select::make('qua')
                            ->label('Tặng sản phẩm nào')
                            ->options(DuLieuMau::chonSanPham())
                            ->required()
                            ->native(false),
                        TextInput::make('so_luong')
                            ->label('Số lượng tặng')
                            ->integer()
                            ->minValue(1)
                            ->maxValue(100)
                            ->default(1)
                            ->required(),
                    ])
                    ->action(function (array $data): void {
                        $rules   = self::quyTac();
                        $rules[] = [
                            'id'        => uniqid('rule-'),
                            'chinh'     => $data['chinh'],
                            'qua'       => $data['qua'],
                            'so_luong'  => (int) $data['so_luong'],
                            'giai_doan' => trim($data['giai_doan']),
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
                    ->modalSubmitActionLabel('Lưu')
                    ->fillForm(fn (array $record): array => [
                        'giai_doan' => $record['giai_doan'],
                        'chinh'     => $record['chinh'],
                        'qua'       => $record['qua'],
                        'so_luong'  => (string) $record['so_luong'],
                    ])
                    ->schema([
                        TextInput::make('giai_doan')->label('Giai đoạn')->required()->maxLength(20),
                        Select::make('chinh')->label('Mua sản phẩm nào')->options(DuLieuMau::chonSanPham())->required()->native(false),
                        Select::make('qua')->label('Tặng sản phẩm nào')->options(DuLieuMau::chonSanPham())->required()->native(false),
                        TextInput::make('so_luong')->label('Số lượng tặng')->integer()->minValue(1)->maxValue(100)->required(),
                    ])
                    ->action(function (array $data, array $record): void {
                        $rules = collect(self::quyTac())->map(fn (array $r): array => $r['id'] === $record['id']
                            ? array_merge($r, [
                                'giai_doan' => trim($data['giai_doan']),
                                'chinh'     => $data['chinh'],
                                'qua'       => $data['qua'],
                                'so_luong'  => (int) $data['so_luong'],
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
                    ->modalHeading(fn (array $record): string => 'Xoá: '.DuLieuMau::ten($record['chinh']).' → '.DuLieuMau::ten($record['qua']).'?')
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
