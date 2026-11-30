<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\PhienInDonThongKeNgay;
use App\Support\DuLieuMau;
use App\Support\VaiTro;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn as CotNhap;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn as CotXem;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use UnitEnum;

class PhienInDon extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPrinter;

    protected static string|UnitEnum|null $navigationGroup = 'Làm việc hằng ngày';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Phiên in đơn';

    protected static ?string $title = 'Phiên in đơn · 27/11';

    protected static ?string $slug = 'phien-in-don';

    public function getSubheading(): string
    {
        $pending = count(self::ngoaiFilePending());

        return 'Xem số lượng skill đã gửi · thêm hàng ngoài file · xác nhận phiếu xuất để trừ tồn'
            .($pending > 0 ? " · {$pending} dòng ngoài file chờ xác nhận" : '');
    }

    private const KHOA_PHIEN = 'phieu_xuat_2711';

    private const KHOA_NGOAI_FILE = 'ngoai_file_2711';

    private const LY_DO_NGOAI_FILE = [
        'Quà không hiện' => 'Quà không hiện',
        'Bù hàng' => 'Bù hàng',
        'Đơn hỏa tốc' => 'Đơn hỏa tốc',
        'Đơn ngoài sàn' => 'Đơn ngoài sàn',
    ];

    /** Phiếu xuất đã xác nhận (chỉ lưu tạm trong session), null nếu chưa xác nhận. */
    public static function phieuXuat(): ?array
    {
        return session(self::KHOA_PHIEN);
    }

    /** Hàng ngoài file đã thêm trong ngày, chưa xác nhận phiếu. */
    public static function ngoaiFilePending(): array
    {
        return session(self::KHOA_NGOAI_FILE, []);
    }

    private function goiYQua(?string $khoaChinh): string
    {
        if (blank($khoaChinh)) {
            return '';
        }
        $rule = collect(DuLieuMau::chuongTrinhQua())->firstWhere('chinh', $khoaChinh);

        return $rule
            ? '✓ Theo quy tắc: tặng '.DuLieuMau::ten($rule['qua']).' ×'.$rule['so_luong'].' — đã điền tự động, có thể sửa bên dưới'
            : '';
    }

    /** Số lượng theo sản phẩm lấy từ file Salework, bỏ dòng bằng 0. */
    protected static function tomTatSalework(): Collection
    {
        return collect(DuLieuMau::ngay2711())
            ->filter(fn (array $r): bool => $r['sw_tong'] > 0)
            ->map(fn (array $r): array => ['san_pham' => $r['san_pham'], 'so_luong' => $r['sw_tong']])
            ->values();
    }

    protected function getFooterWidgets(): array
    {
        return [PhienInDonThongKeNgay::class];
    }

    public function getFooterWidgetsColumns(): int|array
    {
        return 1;
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Callout::make('Phiếu xuất chờ xác nhận')
                ->warning()
                ->visible(fn (): bool => self::phieuXuat() === null),
            Callout::make('Đã xác nhận phiếu xuất')
                ->description(function (): string {
                    $phieu = self::phieuXuat();

                    if ($phieu === null) {
                        return '';
                    }

                    $tong = $phieu['so_salework'] + $phieu['so_ngoai_file'];

                    return "{$phieu['nguoi']} · {$phieu['luc']} · {$tong} sản phẩm";
                })
                ->success()
                ->visible(fn (): bool => self::phieuXuat() !== null),
            View::make('filament.phien-in-don.bang-qua'),
            Section::make('Hàng ngoài file đã xác nhận')
                ->schema([
                    RepeatableEntry::make('ngoai_file')
                        ->label('Danh sách hàng ngoài file')
                        ->hiddenLabel()
                        ->state(fn (): array => self::phieuXuat()['ngoai_file'] ?? [])
                        ->table([
                            CotXem::make('Sản phẩm'),
                            CotXem::make('Số lượng'),
                            CotXem::make('Lý do'),
                            CotXem::make('Mã vận đơn'),
                        ])
                        ->schema([
                            TextEntry::make('san_pham'),
                            TextEntry::make('so_luong'),
                            TextEntry::make('ly_do'),
                            TextEntry::make('ma_van_don')->placeholder('Không có'),
                        ]),
                ])
                ->visible(fn (): bool => ! empty(self::phieuXuat()['ngoai_file'] ?? [])),
            EmbeddedTable::make(),
        ]);
    }

    public function table(Table $table): Table
    {
        $lanGui = collect(DuLieuMau::lanGuiTuSkill());
        $phieu = collect(DuLieuMau::phieuSalework());

        return $table
            ->heading('Phiên 1 · '.$lanGui->first()['ma_phien'])
            ->description("Skill gửi · {$phieu->sum('so_don')} đơn · {$lanGui->sum('so_van_don')} mã vận đơn")
            ->records(fn (): array => collect(DuLieuMau::phieuSalework())
                ->map(fn (array $r): array => $r + [
                    'nhan_luc' => $lanGui->firstWhere('kenh', $r['kenh'])['nhan_luc'],
                ])
                ->all())
            ->columns([
                TextColumn::make('ma')->label('Mã phiếu')->weight('medium')->copyable(),
                TextColumn::make('kenh')->label('Kênh')->badge()
                    ->color(fn (string $state): string => $state === 'Shopee' ? 'warning' : 'gray'),
                TextColumn::make('so_don')->label('Số đơn')->numeric()->alignEnd(),
                TextColumn::make('so_sp')->label('Sản phẩm')->numeric()->alignEnd(),
                TextColumn::make('nhan_luc')->label('Nhận lúc'),
            ])
            ->paginated(false);
    }

    protected function themNgoaiFileAction(): Action
    {
        return Action::make('themNgoaiFile')
            ->label('Thêm quà · hàng ngoài file')
            ->icon(Heroicon::OutlinedPlus)
            ->color('gray')
            ->visible(fn (): bool => self::phieuXuat() === null)
            ->modalHeading('Thêm hàng ngoài file')
            ->modalDescription('Dùng khi quà tặng không hiện trong file, cần bù hàng, hoặc đơn hỏa tốc / ngoài sàn.')
            ->modalSubmitActionLabel('Thêm vào phiếu')
            ->schema([
                Select::make('san_pham_chinh')
                    ->label('Mua sản phẩm nào? (để app tự điền quy tắc)')
                    ->placeholder('Chọn để app tự điền...')
                    ->options(DuLieuMau::chonSanPham())
                    ->native(false)
                    ->live()
                    ->afterStateUpdated(function (?string $state, Set $set): void {
                        if (blank($state)) {
                            return;
                        }
                        $rule = collect(DuLieuMau::chuongTrinhQua())->firstWhere('chinh', $state);
                        if ($rule) {
                            $set('san_pham', $rule['qua']);
                            $set('so_luong', (string) $rule['so_luong']);
                            $set('ly_do', 'Quà không hiện');
                        }
                    }),
                Text::make(fn (Get $get): string => $this->goiYQua($get('san_pham_chinh')))
                    ->color('info')
                    ->visible(fn (Get $get): bool => $this->goiYQua($get('san_pham_chinh')) !== ''),
                Select::make('san_pham')
                    ->label('Sản phẩm cần thêm')
                    ->options(DuLieuMau::chonSanPham())
                    ->required()
                    ->native(false),
                TextInput::make('so_luong')
                    ->label('Số lượng')
                    ->integer()
                    ->minValue(1)
                    ->maxValue(10000)
                    ->required(),
                Select::make('ly_do')
                    ->label('Lý do')
                    ->options(self::LY_DO_NGOAI_FILE)
                    ->required()
                    ->native(false),
                TextInput::make('ma_van_don')
                    ->label('Mã vận đơn (nếu có)')
                    ->maxLength(30),
            ])
            ->action(function (array $data): void {
                $pending   = self::ngoaiFilePending();
                $pending[] = [
                    'san_pham' => $data['san_pham'],
                    'so_luong' => (int) $data['so_luong'],
                    'ly_do'    => $data['ly_do'],
                    'ma_van_don' => VanDon::chuanHoaMa($data['ma_van_don'] ?? null) ?: null,
                    'luc'      => now()->format('H:i'),
                ];
                session()->put(self::KHOA_NGOAI_FILE, $pending);

                Notification::make()
                    ->title(DuLieuMau::ten($data['san_pham']).' ×'.$data['so_luong'].' — đã thêm')
                    ->success()
                    ->send();
            });
    }

    protected function getHeaderActions(): array
    {
        $phu = [
            Action::make('lamLai')
                ->label('Làm lại bản mẫu')
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('gray')
                ->action(function (): void {
                    session()->forget(self::KHOA_PHIEN);
                    session()->forget(self::KHOA_NGOAI_FILE);
                    $this->resetTable();
                }),
            Action::make('sangDoiChieu')
                ->label('Đối chiếu cuối ngày')
                ->icon(Heroicon::OutlinedScale)
                ->color('gray')
                ->url(url('/admin/doi-chieu-salework')),
            Action::make('napFile')
                ->label('Không chạy skill? Lập từ file')
                ->icon(Heroicon::OutlinedArrowUpTray)
                ->color('gray')
                ->modalHeading('Lập thống kê từ file Salework')
                ->modalDescription('Chỉ dùng cho ngày không chạy skill.')
                ->modalSubmitActionLabel('Lập thống kê')
                ->schema([
                    FileUpload::make('file')
                        ->label('File xuất nhập của Salework (.xlsx)')
                        ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])
                        ->maxSize(5120)
                        ->storeFiles(false)
                        ->required()
                        ->validationMessages([
                            'required' => 'Chọn file Excel Salework trước.',
                            'mimetypes' => 'File này không phải Excel .xlsx. Hãy chọn đúng file xuất từ Salework.',
                            'max' => 'File quá lớn (tối đa 5 MB).',
                        ]),
                ])
                ->action(function (array $data): void {
                    // Bản phác thảo không đọc nội dung file: xoá luôn file tải tạm.
                    $data['file']?->delete();

                    Notification::make()
                        ->title('Bản phác thảo: chưa đọc nội dung file')
                        ->body('File tạm đã được xoá. Số trên màn hình vẫn là dữ liệu mẫu ngày 27/11.')
                        ->info()
                        ->send();
                }),
        ];

        return [
            Action::make('xacNhan')
                ->label('Xác nhận phiếu xuất')
                ->icon(Heroicon::OutlinedCheckCircle)
                ->visible(fn (): bool => self::phieuXuat() === null)
                ->modalHeading('Xác nhận phiếu xuất · Phiên 1')
                ->modalWidth('4xl')
                ->modalSubmitActionLabel('Xác nhận xuất kho')
                ->schema([
                    Section::make('Theo phiếu skill đã gửi · '.self::tomTatSalework()->sum('so_luong').' sản phẩm')
                        ->compact()
                        ->schema([
                            RepeatableEntry::make('tom_tat')
                                ->label('Số lượng theo sản phẩm')
                                ->hiddenLabel()
                                ->state(fn (): array => self::tomTatSalework()->all())
                                ->table([
                                    CotXem::make('Sản phẩm'),
                                    CotXem::make('Số lượng'),
                                ])
                                ->schema([
                                    TextEntry::make('san_pham'),
                                    TextEntry::make('so_luong'),
                                ]),
                        ]),
                    Repeater::make('ngoai_file')
                        ->label('Hàng ngoài file')
                        ->helperText('Đã tự điền từ những dòng bạn thêm trong ngày. Có thể sửa hoặc thêm thêm.')
                        ->default(fn (): array => array_map(fn (array $r): array => [
                            'san_pham'   => $r['san_pham'],
                            'so_luong'   => (string) $r['so_luong'],
                            'ly_do'      => $r['ly_do'],
                            'ma_van_don' => $r['ma_van_don'] ?? '',
                        ], self::ngoaiFilePending()))
                        ->table([
                            CotNhap::make('Sản phẩm')->markAsRequired(),
                            CotNhap::make('Số lượng')->markAsRequired()->width('110px'),
                            CotNhap::make('Lý do')->markAsRequired(),
                            CotNhap::make('Mã vận đơn (nếu có)'),
                        ])
                        ->schema([
                            Select::make('san_pham')->label('Sản phẩm')->options(DuLieuMau::chonSanPham())->required()->native(false),
                            TextInput::make('so_luong')->label('Số lượng')->integer()->minValue(1)->maxValue(10000)->required(),
                            Select::make('ly_do')->label('Lý do')->options(self::LY_DO_NGOAI_FILE)->required()->native(false),
                            TextInput::make('ma_van_don')->label('Mã vận đơn')->maxLength(30)
                                ->rules([fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                                    $loi = VanDon::loiMaKhaiTay((string) $value, $get('ly_do'), $get('../../ngoai_file') ?? []);

                                    if ($loi !== null) {
                                        $fail($loi);
                                    }
                                }]),
                        ])
                        ->defaultItems(0)
                        ->reorderable(false)
                        ->addActionLabel('Thêm hàng ngoài file'),
                ])
                ->action(function (array $data): void {
                    $ngoaiFile = collect($data['ngoai_file'] ?? [])
                        ->map(fn (array $r): array => [
                            'san_pham' => DuLieuMau::ten($r['san_pham']),
                            'so_luong' => (int) $r['so_luong'],
                            'ly_do' => $r['ly_do'],
                            'ma_van_don' => VanDon::chuanHoaMa($r['ma_van_don'] ?? null) ?: null,
                        ])
                        ->values();

                    session()->put(self::KHOA_PHIEN, [
                        'nguoi' => VaiTro::laAdmin() ? 'Admin' : 'NV Kho 1',
                        'luc' => now()->format('d/m H:i'),
                        'so_salework' => self::tomTatSalework()->sum('so_luong'),
                        'so_ngoai_file' => $ngoaiFile->sum('so_luong'),
                        'ngoai_file' => $ngoaiFile->all(),
                    ]);

                    session()->forget(self::KHOA_NGOAI_FILE);

                    $this->resetTable();

                    $soMaMoi = count(VanDon::danhSach()) - count(DuLieuMau::vanDon());

                    Notification::make()
                        ->title('Đã xác nhận phiếu xuất (chỉ lưu tạm để xem thử)')
                        ->body($soMaMoi > 0 ? "Đã thêm {$soMaMoi} mã vào màn Vận đơn." : null)
                        ->success()
                        ->send();
                }),
            $this->themNgoaiFileAction(),
            ActionGroup::make($phu)->label('Khác')->icon(Heroicon::OutlinedEllipsisVertical)->color('gray')->button(),
        ];
    }
}
