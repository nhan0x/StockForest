<?php

namespace App\Filament\Pages;

use App\Models\OpsReconciliation;
use App\Support\DuLieuMau;
use App\Support\SaleworkExcelReader;
use App\Support\VaiTro;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn as CotXem;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema as DbSchema;
use Throwable;
use UnitEnum;

/**
 * Đối chiếu dữ liệu skill hoặc nhập tay với file Excel xuất từ Salework.
 */
class DoiChieuSalework extends Page implements HasTable
{
    use InteractsWithTable;

    public static function ngayHienTai(): string
    {
        return now('Asia/Ho_Chi_Minh')->format('d/m');
    }

    /** @return array<string, string> */
    public static function danhSachNgayChon(): array
    {
        $out = [];
        for ($i = 0; $i < 7; $i++) {
            $d = now('Asia/Ho_Chi_Minh')->subDays($i);
            $out[$d->format('d/m')] = $d->format('d/m/Y');
        }

        return $out;
    }

    private const KHOA = 'doi_chieu';

    public const KHOP = 'Khớp';

    public const LECH_SO_LUONG = 'Lệch số lượng';

    public const SKILL_THIEU = 'Skill gửi thiếu';

    public const KHONG_CO_TRONG_EXCEL = 'Không có trong Excel';

    private const CHO_FILE = 'Chờ file Excel';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    protected static string|UnitEnum|null $navigationGroup = 'Làm việc hằng ngày';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Đối chiếu Salework';

    protected static ?string $title = 'Đối chiếu Salework';

    protected static ?string $slug = 'doi-chieu-salework';

    public function getSubheading(): string
    {
        return 'So sánh dữ liệu skill hoặc nhập tay với Excel Salework · ghi lý do các phiếu lệch · Admin chốt ngày';
    }

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill(['ngay' => self::ngayHienTai()]);
    }

    // ---------------------------------------------------------------- trạng thái

    /** File Excel đã đọc cho ngày đối chiếu (đọc từ bảng `ops_reconciliations`), null nếu chưa nạp. */
    public static function daNap(): ?array
    {
        try {
            if (DbSchema::hasTable('ops_reconciliations')) {
                $row = OpsReconciliation::query()->where('business_date', self::ngayHienTai())->first();

                if ($row === null) {
                    return null;
                }

                return [
                    'ten_file' => (string) $row->file_name,
                    'excel' => is_array($row->excel_slips) ? $row->excel_slips : [],
                    'chua_ghep' => is_array($row->unmapped_lines) ? $row->unmapped_lines : [],
                    'luc' => (string) ($row->uploaded_at_label ?? ''),
                    'ly_do' => is_array($row->discrepancy_reasons) ? $row->discrepancy_reasons : [],
                    'da_chot' => (bool) $row->is_closed,
                ];
            }
        } catch (Throwable) {
            // Fallback khi test không có DB.
        }

        return null;
    }

    /**
     * Dòng trong file bị bỏ khỏi phần so vì mã sản phẩm Salework chưa ghép với danh mục.
     *
     * @return array<string, array{so_luong: int, phieu: list<string>}>
     */
    public static function chuaGhep(): array
    {
        return self::daNap()['chua_ghep'] ?? [];
    }

    /** "MÃ: số lượng (phiếu …)" cho từng mã chưa ghép, ngăn bằng " · ". */
    public static function moTaChuaGhep(array $chuaGhep): string
    {
        return collect($chuaGhep)
            ->map(fn (array $dong, string $ma): string => "{$ma}: {$dong['so_luong']} (phiếu ".implode(', ', $dong['phieu']).')')
            ->implode(' · ');
    }

    public static function daChot(): bool
    {
        return (bool) (self::daNap()['da_chot'] ?? false);
    }

    /** Mở khoá trạng thái chốt khi chuyển sang ngày mới. */
    public static function moKhoaChotNgay(): void
    {
        try {
            if (DbSchema::hasTable('ops_reconciliations')) {
                OpsReconciliation::query()
                    ->where('business_date', self::ngayHienTai())
                    ->update(['is_closed' => false, 'closed_at' => null, 'closed_by' => null]);
            }
        } catch (Throwable) {
            // Bỏ qua nếu chưa có bảng DB.
        }
    }

    /** Số sản phẩm lệch mà chưa ghi lý do. */
    public static function soPhieuChuaXuLy(): int
    {
        if (self::daNap() === null) {
            return 0;
        }

        return self::sanPhamCanXem()
            ->filter(fn (array $r): bool => self::canLyDoSanPham($r) && $r['ly_do'] === null)
            ->count();
    }

    private static function canLyDoSanPham(array $r): bool
    {
        return $r['chenh'] !== 0;
    }

    /** Hợp của phiếu skill gửi và phiếu trong file Excel, ghép theo mã phiếu. */
    public static function phieu(): Collection
    {
        $daNap = self::daNap();
        $skill = PhienInDon::duLieuSkill();
        $excel = $daNap['excel'] ?? [];
        $thongTin = PhienInDon::thongTinPhieuSkill();

        return collect(array_keys($skill + $excel))->mapWithKeys(function (string $ma) use ($daNap, $skill, $excel, $thongTin): array {
            $s = $skill[$ma] ?? null;
            $e = $excel[$ma]['dong'] ?? null;
            $soDonSkill = $thongTin[$ma]['so_don'] ?? null;
            $soDonExcel = $excel[$ma]['so_don'] ?? null;
            $lechSoDon = $soDonExcel !== null && $soDonExcel > 0 && $soDonSkill !== $soDonExcel;

            $ketQua = match (true) {
                $daNap === null => self::CHO_FILE,
                $s === null => self::SKILL_THIEU,
                $e === null => self::KHONG_CO_TRONG_EXCEL,
                self::bangNhau($s, $e) && ! $lechSoDon => self::KHOP,
                default => self::LECH_SO_LUONG,
            };

            return [$ma => [
                'ma' => $ma,
                'kenh' => $thongTin[$ma]['kenh'] ?? $excel[$ma]['kenh'] ?? 'Khác',
                'dong_skill' => $s,
                'dong_excel' => $e,
                'so_don_skill' => $soDonSkill,
                'so_don_excel' => $soDonExcel,
                'sp_skill' => $s === null ? null : array_sum($s),
                'sp_excel' => $e === null ? null : array_sum($e),
                'ket_qua' => $ketQua,
                'ly_do' => $daNap['ly_do'][$ma] ?? null,
            ]];
        });
    }

    private static function bangNhau(array $a, array $b): bool
    {
        ksort($a);
        ksort($b);

        return $a === $b;
    }

    /** Hàng ngoài file đã khai khi xác nhận phiếu xuất, gộp theo tên sản phẩm. */
    private static function ngoaiFile(): Collection
    {
        return collect(PhienInDon::phieuXuat()['ngoai_file'] ?? [])
            ->groupBy('san_pham')
            ->map(fn (Collection $nhom): int => $nhom->sum('so_luong'));
    }

    /** So theo sản phẩm (gộp cả ngày), kèm số theo kênh và lý do đã ghi. Tổng xuất chỉ có số sau khi phiếu xuất được xác nhận. */
    public static function theoSanPham(): Collection
    {
        $phieu = self::phieu();
        $ngoaiFile = self::ngoaiFile();
        $daXacNhan = PhienInDon::phieuXuat() !== null;
        $lyDo = self::daNap()['ly_do'] ?? [];

        return collect(DuLieuMau::sanPham())
            ->map(function (array $sp, string $khoa) use ($phieu, $ngoaiFile, $daXacNhan, $lyDo): array {
                $skill = $phieu->sum(fn (array $r): int => $r['dong_skill'][$khoa] ?? 0);
                $excel = $phieu->sum(fn (array $r): int => $r['dong_excel'][$khoa] ?? 0);
                $them = $ngoaiFile[$sp['ten']] ?? 0;

                $theoKenh = $phieu
                    ->groupBy('kenh')
                    ->map(fn (Collection $nhom, string $kenh): array => [
                        'kenh' => $kenh,
                        'skill' => $nhom->sum(fn (array $r): int => $r['dong_skill'][$khoa] ?? 0),
                        'excel' => $nhom->sum(fn (array $r): int => $r['dong_excel'][$khoa] ?? 0),
                    ])
                    ->filter(fn (array $k): bool => $k['skill'] > 0 || $k['excel'] > 0)
                    ->values()
                    ->all();

                return [
                    'khoa' => $khoa,
                    'san_pham' => $sp['ten'],
                    'skill' => $skill,
                    'excel' => $excel,
                    'chenh' => $skill - $excel,
                    'theo_kenh' => $theoKenh,
                    'ngoai_file' => $them,
                    'tong_xuat' => $daXacNhan ? (string) ($skill + $them) : 'Chưa xác nhận',
                    'ly_do' => $lyDo[$khoa] ?? null,
                ];
            })
            ->filter(fn (array $r): bool => $r['skill'] > 0 || $r['excel'] > 0 || $r['ngoai_file'] > 0);
    }

    private static function daXacNhanXuat(): bool
    {
        return PhienInDon::phieuXuat() !== null;
    }

    /** Chỉ hiện dòng đáng chú ý: có chênh, hoặc có hàng ngoài file. */
    public static function sanPhamCanXem(): Collection
    {
        return self::theoSanPham()
            ->filter(fn (array $r): bool => $r['chenh'] !== 0 || $r['ngoai_file'] > 0);
    }

    private static function dauSo(int $so): string
    {
        return $so > 0 ? "+{$so}" : (string) $so;
    }

    private function dangXemNgayCoDuLieu(): bool
    {
        return ($this->data['ngay'] ?? null) === self::ngayHienTai();
    }

    // ---------------------------------------------------------------- menu

    public static function getNavigationBadge(): ?string
    {
        if (self::daNap() === null) {
            return 'Chờ file';
        }

        $con = self::soPhieuChuaXuLy();

        return $con > 0 ? (string) $con : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return self::daNap() === null ? 'warning' : 'danger';
    }

    // ---------------------------------------------------------------- giao diện

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Grid::make(['default' => 1, 'lg' => 4])->schema([
                    Select::make('ngay')->label('Ngày đối chiếu')->native(false)->selectablePlaceholder(false)->live()
                        ->options(fn (): array => self::danhSachNgayChon())
                        ->afterStateUpdated(fn () => $this->resetTable()),
                    FileUpload::make('file')->label('File Excel Salework (.xlsx)')
                        ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])
                        ->maxSize(5120)
                        ->storeFiles(false)
                        ->required()
                        ->validationMessages([
                            'required' => 'Chọn file Excel Salework trước khi so sánh.',
                            'mimetypes' => 'File này không phải Excel .xlsx. Hãy chọn đúng file xuất từ Salework.',
                            'max' => 'File quá lớn (tối đa 5 MB).',
                        ])
                        ->columnSpan(['lg' => 2]),
                ]),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        $daSo = fn (): bool => $this->dangXemNgayCoDuLieu() && self::daNap() !== null;

        return $schema->components([
            Section::make()
                ->compact()
                ->schema([
                    Form::make([EmbeddedSchema::make('form')])
                        ->livewireSubmitHandler('soSanh')
                        ->footer([
                            Actions::make([
                                Action::make('nutSoSanh')->label('Đọc file và so sánh')->icon(Heroicon::OutlinedArrowsRightLeft)->submit('soSanh'),
                            ])->key('hanh-dong-so-sanh'),
                        ]),
                ]),

            Callout::make('Ngày này chưa có dữ liệu skill hoặc nhập tay')
                ->warning()
                ->visible(fn (): bool => ! $this->dangXemNgayCoDuLieu()),

            Callout::make('Chưa có file để so')
                ->info()
                ->visible(fn (): bool => $this->dangXemNgayCoDuLieu() && self::daNap() === null),

            Callout::make(fn (): string => 'Còn '.PhienInDon::soPhienChoKiemQua().' phiên đang gắn cờ "Cần kiểm tra quà"')
                ->description('Mở lại Phiên in đơn để bổ sung quà hoặc xác nhận không thiếu trước khi chốt ngày.')
                ->warning()
                ->actions([
                    Action::make('moPhienInDon')
                        ->label('Mở Phiên in đơn')
                        ->url(url('/admin/phien-in-don')),
                ])
                ->visible(fn (): bool => $this->dangXemNgayCoDuLieu() && ! self::daChot() && PhienInDon::soPhienChoKiemQua() > 0),

            Callout::make(fn (): string => count(self::chuaGhep()).' mã sản phẩm trong file chưa ghép, không được đưa vào so sánh')
                ->description(fn (): string => self::moTaChuaGhep(self::chuaGhep()).'. Ghép mã Salework cho sản phẩm rồi so lại file, hoặc bỏ qua nếu đó là hàng không theo dõi.')
                ->warning()
                ->actions([
                    Action::make('ghepMaSalework')
                        ->label('Mở Sản phẩm và combo')
                        ->url(url('/admin/san-pham')),
                ])
                ->visible(fn (): bool => $daSo() && self::chuaGhep() !== []),

            Callout::make(function (): string {
                $con = self::soPhieuChuaXuLy();

                return $con > 0 ? "Còn {$con} sản phẩm lệch cần ghi lý do" : 'Không còn sản phẩm thiếu lý do';
            })
                ->color(fn (): string => self::soPhieuChuaXuLy() > 0 ? 'danger' : 'success')
                ->visible(fn (): bool => $daSo() && ! self::daChot()),

            Callout::make('Ngày '.self::ngayHienTai().' đã chốt')
                ->success()
                ->visible(fn (): bool => $daSo() && self::daChot()),

            EmbeddedTable::make()->visible($daSo),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Sản phẩm bị chênh')
            ->description(function (): string {
                $daNap = self::daNap();
                if ($daNap === null) {
                    return '';
                }
                $tatCa = self::theoSanPham();
                $khop = $tatCa->where('chenh', 0)->count();

                return "{$daNap['ten_file']} · khớp {$khop}/{$tatCa->count()} sản phẩm";
            })
            ->records(fn (): array => $this->dangXemNgayCoDuLieu() && self::daNap() !== null ? self::sanPhamCanXem()->all() : [])
            ->columns([
                TextColumn::make('san_pham')->label('Sản phẩm')->weight('medium'),
                TextColumn::make('skill')->label('Skill / nhập tay')->alignEnd(),
                TextColumn::make('excel')->label('File Excel')->alignEnd(),
                TextColumn::make('chenh')->label('Chênh')->badge()->alignEnd()
                    ->formatStateUsing(fn (int $state): string => self::dauSo($state))
                    ->color(fn (int $state): string => $state === 0 ? 'gray' : 'danger'),
                TextColumn::make('ngoai_file')->label('Ngoài file')->alignEnd()
                    ->visible(fn (): bool => self::daXacNhanXuat()),
                TextColumn::make('tong_xuat')->label('Tổng xuất')->alignEnd()
                    ->visible(fn (): bool => self::daXacNhanXuat()),
                TextColumn::make('ly_do')->label('Lý do')->wrap()
                    ->placeholder(fn (array $record): string => self::canLyDoSanPham($record) ? 'Chưa ghi' : '—')
                    ->color(fn (array $record): ?string => self::canLyDoSanPham($record) && $record['ly_do'] === null ? 'danger' : null),
            ])
            ->emptyStateHeading('Khớp hết, không có sản phẩm lệch')
            ->emptyStateIcon(Heroicon::OutlinedCheckCircle)
            ->recordActions([
                Action::make('chiTiet')
                    ->label('Theo kênh')
                    ->icon(Heroicon::OutlinedEye)
                    ->iconButton()
                    ->tooltip('Xem theo kênh')
                    ->color('gray')
                    ->modalHeading(fn (array $record): string => $record['san_pham'])
                    ->schema(fn (array $record): array => [
                        RepeatableEntry::make('theo_kenh')->hiddenLabel()
                            ->state(array_map(fn (array $k): array => $k + ['chenh' => self::dauSo($k['skill'] - $k['excel'])], $record['theo_kenh']))
                            ->table([CotXem::make('Kênh'), CotXem::make('Skill / nhập tay'), CotXem::make('File Excel'), CotXem::make('Chênh')])
                            ->schema([
                                TextEntry::make('kenh'),
                                TextEntry::make('skill'),
                                TextEntry::make('excel'),
                                TextEntry::make('chenh'),
                            ]),
                    ])
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Đóng'),
                Action::make('ghiLyDo')
                    ->label(fn (array $record): string => $record['ly_do'] === null ? 'Ghi lý do' : 'Sửa lý do')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->visible(fn (array $record): bool => self::canLyDoSanPham($record) && ! self::daChot())
                    ->modalHeading(fn (array $record): string => $record['san_pham'].' · chênh '.self::dauSo($record['chenh']))
                    ->schema([
                        Select::make('loai')->label('Lý do')->required()->native(false)->options([
                            'Skill đọc sai số lượng' => 'Skill đọc sai số lượng',
                            'Skill bỏ sót phiên' => 'Skill bỏ sót phiên',
                            'File Excel lọc thiếu phiếu' => 'File Excel lọc thiếu phiếu',
                            'Phiếu bị huỷ' => 'Phiếu bị huỷ',
                            'Đơn tặng / bù hàng' => 'Đơn tặng / bù hàng',
                            'Khác' => 'Khác',
                        ]),
                        Textarea::make('ghi_chu')->label('Ghi chú')->rows(2)->maxLength(200),
                    ])
                    ->action(function (array $data, array $record): void {
                        $lyDo = $data['loai'].(filled($data['ghi_chu'] ?? null) ? " ({$data['ghi_chu']})" : '');
                        $row = OpsReconciliation::query()->where('business_date', self::ngayHienTai())->first();
                        if ($row !== null) {
                            $reasons = is_array($row->discrepancy_reasons) ? $row->discrepancy_reasons : [];
                            $cu = (string) ($reasons[$record['khoa']] ?? 'Chưa có');
                            $reasons[$record['khoa']] = $lyDo;
                            $row->update(['discrepancy_reasons' => $reasons]);

                            LichSuSua::ghi('Thống kê ngày', "Đối chiếu · {$record['san_pham']}", 'Lý do chênh lệch', $cu, $lyDo, $lyDo);
                        }
                        $this->flushCachedTableRecords();
                        $this->dispatch('refresh-sidebar');
                        Notification::make()->title('Đã lưu lý do chênh lệch')->success()->send();
                    }),
            ])
            ->paginated(false);
    }

    // ---------------------------------------------------------------- thao tác

    public function soSanh(): void
    {
        $data = $this->form->getState();

        if (($data['ngay'] ?? null) !== self::ngayHienTai()) {
            Notification::make()->title('Ngày này chưa có dữ liệu skill gửi để so')->warning()->send();

            return;
        }

        $tenFile = $data['file']->getClientOriginalName();

        try {
            $duongDan = $data['file']->getRealPath();
            if (! is_string($duongDan) || ! is_file($duongDan)) {
                throw new \RuntimeException('Không đọc được tệp Excel đã tải lên.');
            }

            $boDoc = new SaleworkExcelReader;
            $excel = $boDoc->read($duongDan);
            $chuaGhep = $boDoc->maChuaGhep();
        } catch (\RuntimeException $exception) {
            $data['file']->delete();
            Notification::make()->title($exception->getMessage())->danger()->send();

            return;
        }

        $data['file']->delete();

        // Nạp file mới thì lý do cũ và trạng thái chốt không còn giá trị.
        OpsReconciliation::query()->updateOrCreate(
            ['business_date' => self::ngayHienTai()],
            [
                'file_name' => $tenFile,
                'excel_slips' => $excel,
                'unmapped_lines' => $chuaGhep,
                'uploaded_at_label' => now()->timezone('Asia/Ho_Chi_Minh')->format('d/m H:i'),
                'discrepancy_reasons' => [],
                'is_closed' => false,
                'closed_at' => null,
                'closed_by' => null,
            ]
        );

        $this->form->fill(['ngay' => $data['ngay']]);
        $this->flushCachedTableRecords();
        $this->dispatch('refresh-sidebar');

        if ($chuaGhep === []) {
            Notification::make()
                ->title('Đã đọc Excel và so sánh '.count($excel).' mã phiếu')
                ->success()
                ->send();

            return;
        }

        Notification::make()
            ->title('Đã so sánh '.count($excel).' mã phiếu, bỏ qua '.count($chuaGhep).' mã sản phẩm chưa ghép')
            ->body(self::moTaChuaGhep($chuaGhep))
            ->warning()
            ->persistent()
            ->send();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('lamLai')
                ->label('Xoá file đối chiếu')
                ->iconButton()
                ->icon(Heroicon::OutlinedArrowPath)
                ->tooltip('Xoá file đối chiếu đã nạp')
                ->color('gray')
                ->requiresConfirmation()
                ->action(function (): void {
                    OpsReconciliation::query()->where('business_date', self::ngayHienTai())->delete();
                    $this->form->fill(['ngay' => self::ngayHienTai()]);
                    $this->resetTable();
                    $this->dispatch('refresh-sidebar');
                }),
            Action::make('chotNgay')
                ->label('Duyệt đối chiếu và chốt ngày')
                ->icon(Heroicon::OutlinedLockClosed)
                ->visible(fn (): bool => VaiTro::laAdmin() && $this->dangXemNgayCoDuLieu() && ! self::daChot())
                ->disabled(fn (): bool => self::daNap() === null)
                ->tooltip(fn (): ?string => self::daNap() === null ? 'Nạp file Excel và so sánh trước' : null)
                ->requiresConfirmation()
                ->modalDescription(fn (): string => 'Sau khi chốt, sửa gì cũng phải ghi lý do.'
                    .(self::chuaGhep() === [] ? '' : ' File còn '.count(self::chuaGhep()).' mã chưa ghép không được so: '.self::moTaChuaGhep(self::chuaGhep()).'.'))
                ->action(function (): void {
                    if (self::daNap() === null) {
                        return;
                    }

                    if (($choQua = PhienInDon::soPhienChoKiemQua()) > 0) {
                        Notification::make()
                            ->title("Chưa chốt được: còn {$choQua} phiên đang gắn cờ \"Cần kiểm tra quà\"")
                            ->body('Mở Phiên in đơn → Lịch sử phiên để bổ sung quà hoặc xác nhận không thiếu trước khi chốt ngày.')
                            ->warning()
                            ->send();

                        return;
                    }

                    $con = self::soPhieuChuaXuLy();

                    if ($con > 0) {
                        Notification::make()->title("Chưa chốt được: còn {$con} sản phẩm lệch chưa có lý do")->danger()->send();

                        return;
                    }

                    OpsReconciliation::query()
                        ->where('business_date', self::ngayHienTai())
                        ->update([
                            'is_closed' => true,
                            'closed_at' => now(),
                            'closed_by' => auth()->user()?->name ?: 'Admin',
                        ]);

                    LichSuSua::ghi('Thống kê ngày', 'Đối chiếu '.self::ngayHienTai(), 'Trạng thái', 'Chưa chốt', 'Đã chốt', 'Admin duyệt đối chiếu và chốt ngày');

                    $this->flushCachedTableRecords();
                    $this->dispatch('refresh-sidebar');
                    Notification::make()->title('Đã chốt ngày '.self::ngayHienTai())->success()->send();
                }),
        ];
    }
}
