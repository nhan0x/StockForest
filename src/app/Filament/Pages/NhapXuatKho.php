<?php

namespace App\Filament\Pages;

use App\Support\Kho\LoiNghiepVu;
use App\Support\Kho\NhapXuatTon as Kho;
use App\Support\Kho\SheetQuanKho;
use App\Support\VaiTro;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\Size;
use Filament\Support\Enums\TextSize;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Url;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use UnitEnum;

/** Nhập · Xuất · Tồn kho: thay các tab "Nhập", "XUẤT", "Master" của sheet QUẢN KHO. */
class NhapXuatKho extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected static string|UnitEnum|null $navigationGroup = 'Làm việc hằng ngày';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Nhập · Xuất · Tồn';

    protected static ?string $title = 'Nhập · Xuất · Tồn kho';

    protected static ?string $slug = 'nhap-xuat-ton';

    #[Url]
    public string $tab = 'nhap';

    /** Ngày đang xem (Y-m-d) trên URL `?ngay=`. Trống là hôm nay. */
    #[Url(as: 'ngay')]
    public ?string $ngay = null;

    public function getSubheading(): string
    {
        return match ($this->tab) {
            'xuat' => 'Xuất theo đơn tự lấy từ tab Thống kê của Phiên in đơn · ghi thêm xuất khác (gửi kho Shopee, mẫu, hỏng) nếu có',
            'ton' => 'Tồn = Số ban đầu − Xuất + Nhập · chọn ngày để xem tồn cuối ngày đó',
            default => 'Ghi hàng mới về và hàng bom · huỷ · hoàn quay lại kho',
        };
    }

    /** Kết quả tính trong một lượt vẽ trang (tab, mô tả và bảng dùng chung), xoá sau mỗi lần ghi. */
    private array $nho = [];

    private function nho(string $khoa, Closure $tinh): mixed
    {
        $khoa .= ':'.$this->ngayIso();

        return $this->nho[$khoa] ??= $tinh();
    }

    private function dongNhap(): Collection
    {
        return $this->nho('nhap', fn (): Collection => Kho::phieu(Kho::NHAP, $this->ngayIso()));
    }

    private function dongXuatKhac(): Collection
    {
        return $this->nho('xuat_khac', fn (): Collection => Kho::phieu(Kho::XUAT, $this->ngayIso()));
    }

    private function dongXuat(): Collection
    {
        return $this->nho('xuat', fn (): Collection => Kho::bangXuat($this->ngayIso()));
    }

    private function dongTon(): Collection
    {
        return $this->nho('ton', fn (): Collection => Kho::bangTon($this->ngayIso()));
    }

    private function lamMoi(): void
    {
        $this->nho = [];
        $this->resetTable();
    }

    private static function so(int $n): string
    {
        return number_format($n, 0, ',', '.');
    }

    /** "+1.234" / "−56"; số 0 thì chỉ "0". */
    private static function coDau(string $dau, int $n): string
    {
        return $n === 0 ? '0' : $dau.self::so($n);
    }

    public function ngayIso(): string
    {
        return Kho::chuanNgay($this->ngay);
    }

    public function laHomNay(): bool
    {
        return $this->ngayIso() === Kho::homNay();
    }

    public function updatedNgay(): void
    {
        if (! Kho::ngayHopLe($this->ngay) || $this->ngay === Kho::homNay()) {
            $this->ngay = null;
        }

        $this->lamMoi();
    }

    public function updatedTab(): void
    {
        if (! in_array($this->tab, ['nhap', 'xuat', 'ton'], true)) {
            $this->tab = 'nhap';
        }

        $this->lamMoi();
    }

    /** Lùi / tiến một ngày từ nút trên thanh ngày (không tiến quá hôm nay). */
    public function doiNgay(int $buoc): void
    {
        $moi = Carbon::parse($this->ngayIso())->addDays($buoc > 0 ? 1 : -1)->toDateString();
        $this->ngay = $moi >= Kho::homNay() ? null : $moi;
        $this->lamMoi();
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.nhap-xuat-ton.thanh-ngay')
                ->viewData(fn (): array => [
                    'ngay' => $this->ngayIso(),
                    'homNay' => Kho::homNay(),
                    'laHomNay' => $this->laHomNay(),
                    'tab' => $this->tab,
                ]),
            Tabs::make('Nhập xuất tồn')
                ->livewireProperty('tab')
                ->tabPanels(false)
                ->tabs([
                    'nhap' => Tab::make('Nhập')
                        ->icon(Heroicon::OutlinedArrowDownTray)
                        ->badge(fn (): ?string => ($so = $this->dongNhap()->sum('so_luong')) > 0 ? '+'.self::so($so) : null)
                        ->badgeColor('success'),
                    'xuat' => Tab::make('Xuất')
                        ->icon(Heroicon::OutlinedArrowUpTray)
                        ->badge(fn (): ?string => ($so = $this->dongXuat()->sum('tong')) > 0 ? '−'.self::so($so) : null)
                        ->badgeColor('gray'),
                    'ton' => Tab::make('Tồn kho (Master)')
                        ->icon(Heroicon::OutlinedCircleStack)
                        ->badge(fn (): ?string => ($thieu = $this->dongTon()->whereNull('tu_ngay')->count()) > 0
                            ? "{$thieu} chưa có số ban đầu" : null)
                        ->badgeColor('warning'),
                ]),
            EmbeddedTable::make(),
            View::make('filament.nhap-xuat-ton.xuat-khac')
                ->viewData(fn (): array => ['dong' => $this->dongXuatKhac()])
                ->visible(fn (): bool => $this->tab === 'xuat'),
            View::make('filament.nhap-xuat-ton.sheet-cu')
                ->viewData(fn (): array => [
                    'chieu' => $this->tab,
                    'ngay' => $this->ngayIso(),
                    'dong' => $this->dongSheetCu(),
                ])
                ->visible(fn (): bool => in_array($this->tab, ['nhap', 'xuat'], true) && $this->dongSheetCu()->isNotEmpty()),
        ]);
    }

    /** Dòng đã ghi ở sheet QUẢN KHO cũ trong ngày đang xem (tab Nhập hoặc XUẤT của sheet). */
    private function dongSheetCu(): Collection
    {
        return $this->nho('sheet_'.$this->tab, fn (): Collection => in_array($this->tab, ['nhap', 'xuat'], true)
            ? SheetQuanKho::lichSu($this->tab, $this->ngayIso())
            : collect());
    }

    // ---------------------------------------------------------------- bảng

    public function table(Table $table): Table
    {
        return match ($this->tab) {
            'xuat' => $this->bangXuat($table),
            'ton' => $this->bangTon($table),
            default => $this->bangNhap($table),
        };
    }

    private function bangNhap(Table $table): Table
    {
        return $table
            ->heading(fn (): string => 'Hàng nhập ngày '.Carbon::parse($this->ngayIso())->format('d/m/Y'))
            ->description(function (): string {
                $dong = $this->dongNhap();

                if ($dong->isEmpty()) {
                    return 'Chưa ghi dòng nào.';
                }

                $theoLoai = $dong->groupBy('ten_loai')
                    ->map(fn (Collection $c, string $loai): string => $loai.' '.self::so($c->sum('so_luong')))
                    ->implode(' · ');

                return $dong->count().' dòng · '.self::so($dong->sum('so_luong')).' sản phẩm · '.$theoLoai;
            })
            ->records(function (array $filters, ?string $search): array {
                $loai = $filters['loai']['value'] ?? null;
                $tim = mb_strtolower(trim((string) $search));

                return $this->dongNhap()
                    ->when(filled($loai), fn (Collection $c): Collection => $c->where('loai', $loai))
                    ->when($tim !== '', fn (Collection $c): Collection => $c->filter(
                        fn (array $r): bool => str_contains(mb_strtolower("{$r['ten_sp']} {$r['barcode']} {$r['ghi_chu']}"), $tim),
                    ))
                    ->keyBy('id')
                    ->all();
            })
            ->searchable()
            ->searchPlaceholder('Tìm sản phẩm, barcode, ghi chú')
            ->columns([
                TextColumn::make('gio')->label('Giờ ghi')->color('gray'),
                TextColumn::make('ten_loai')->label('Loại')->badge()
                    ->color(fn (array $record): string => $record['loai'] === 'hang_moi_ve' ? 'success' : 'info'),
                TextColumn::make('ten_sp')->label('Sản phẩm')->weight(FontWeight::Medium)
                    ->description(fn (array $record): ?string => $record['barcode']),
                TextColumn::make('so_luong')->label('Số lượng')->alignEnd()->weight(FontWeight::Bold)->color('success')
                    ->formatStateUsing(fn (int $state): string => '+'.self::so($state)),
                TextColumn::make('ghi_chu')->label('Ghi chú')->placeholder('—')->wrap(),
                TextColumn::make('nguoi')->label('Người ghi')->color('gray'),
            ])
            ->filters([
                SelectFilter::make('loai')->label('Loại nhập')->native(false)->options(Kho::LOAI_NHAP),
            ])
            ->recordActions([$this->xoaPhieuAction()])
            ->emptyStateHeading('Chưa có hàng nhập ngày này')
            ->emptyStateDescription('Bấm "Ghi nhập hàng" để ghi hàng mới về hoặc hàng bom · huỷ · hoàn.')
            ->emptyStateIcon(Heroicon::OutlinedArrowDownTray)
            ->paginated(false);
    }

    private function bangXuat(Table $table): Table
    {
        $so = fn (int $state): string => $state === 0 ? '—' : self::so($state);

        return $table
            ->heading(fn (): string => 'Hàng xuất ngày '.Carbon::parse($this->ngayIso())->format('d/m/Y'))
            ->description(function (): string {
                $dong = $this->dongXuat();

                return 'Tổng xuất '.self::so($dong->sum('tong')).' sản phẩm'
                    .' · theo thống kê '.self::so($dong->sum('thong_ke'))
                    .' · quà · ngoài file '.self::so($dong->sum('ngoai_file'))
                    .' · xuất khác '.self::so($dong->sum('xuat_khac'));
            })
            ->records(fn (): array => $this->dongXuat()->all())
            ->columns([
                TextColumn::make('ten_sp')->label('Sản phẩm')->weight(FontWeight::Medium)
                    ->description(fn (array $record): ?string => $record['barcode']),
                TextColumn::make('shopee')->label('Shopee')->alignEnd()->formatStateUsing($so),
                TextColumn::make('tiktok')->label('TikTok')->alignEnd()->formatStateUsing($so),
                TextColumn::make('thong_ke')->label('Theo thống kê')->alignEnd()->formatStateUsing($so)
                    ->tooltip('Tổng cả ngày ở tab Thống kê của Phiên in đơn (Shopee + TikTok)'),
                TextColumn::make('ngoai_file')->label('Quà · ngoài file')->alignEnd()->formatStateUsing($so)
                    ->tooltip('Quà không hiện, bù hàng, đơn hoả tốc, đơn ngoài sàn đã thêm ở Phiên in đơn, cộng các cột Thiếu / Tiktok / NS / HT của bảng Thống kê'),
                TextColumn::make('xuat_khac')->label('Xuất khác')->alignEnd()->formatStateUsing($so)
                    ->tooltip('Ghi tay bên dưới: gửi kho Shopee, mẫu, hỏng...'),
                TextColumn::make('tong')->label('Tổng xuất')->alignEnd()->weight(FontWeight::Bold)
                    ->formatStateUsing(fn (int $state): string => '−'.self::so($state)),
            ])
            ->emptyStateHeading('Chưa có hàng xuất ngày này')
            ->emptyStateDescription('Số xuất theo đơn tự lấy từ tab Thống kê của Phiên in đơn khi có phiên.')
            ->emptyStateIcon(Heroicon::OutlinedArrowUpTray)
            ->paginated(false);
    }

    private function bangTon(Table $table): Table
    {
        $soHoacGach = fn (?int $state): string => $state === null ? '—' : self::so($state);

        return $table
            ->heading(fn (): string => ($this->laHomNay() ? 'Tồn hiện tại' : 'Tồn cuối ngày').' · '.Carbon::parse($this->ngayIso())->format('d/m/Y'))
            ->description(function (): string {
                $dong = $this->dongTon();
                $thieu = $dong->whereNull('tu_ngay')->count();
                $sauNgay = $dong->where('co_ban_dau', false)->whereNotNull('tu_ngay')->count();
                $am = $dong->filter(fn (array $r): bool => ($r['ton'] ?? 0) < 0)->count();

                return 'Tồn = Số ban đầu − Xuất + Nhập. Xuất gồm đơn theo Phiên in đơn, quà · ngoài file và xuất khác.'
                    .($thieu > 0 ? " · {$thieu} sản phẩm chưa có số ban đầu" : '')
                    .($sauNgay > 0 ? " · {$sauNgay} sản phẩm có số ban đầu tính từ sau ngày này, xem ngày cũ ở sheet hoặc mục Sheet QUẢN KHO cũ" : '')
                    .($am > 0 ? " · {$am} sản phẩm tồn âm, cần kiểm lại" : '');
            })
            ->records(function (?string $search): array {
                $tim = mb_strtolower(trim((string) $search));

                return $this->dongTon()
                    ->when($tim !== '', fn (Collection $c): Collection => $c->filter(
                        fn (array $r): bool => str_contains(mb_strtolower("{$r['ten_sp']} {$r['barcode']} {$r['ma_salework']}"), $tim),
                    ))
                    ->all();
            })
            ->searchable()
            ->searchPlaceholder('Tìm sản phẩm, barcode, mã Salework')
            ->columns([
                TextColumn::make('ten_sp')->label('Tên hàng')->weight(FontWeight::Medium)
                    ->description(fn (array $record): ?string => $record['barcode']),
                TextColumn::make('ban_dau')->label('Số ban đầu')->alignEnd()
                    ->formatStateUsing($soHoacGach)
                    ->placeholder('Chưa có')
                    ->description(fn (array $record): ?string => $record['tu_ngay'] !== null ? 'từ đầu '.Kho::ngayNgan($record['tu_ngay']) : null),
                TextColumn::make('nhap')->label('Nhập')->alignEnd()->color('success')
                    ->formatStateUsing(fn (int $state): string => self::coDau('+', $state))
                    ->placeholder('—'),
                TextColumn::make('xuat')->label('Xuất')->alignEnd()
                    ->formatStateUsing(fn (int $state): string => self::coDau('−', $state))
                    ->placeholder('—'),
                TextColumn::make('ton')->label(fn (): string => $this->laHomNay() ? 'Tồn hiện tại' : 'Tồn cuối ngày')
                    ->alignEnd()->weight(FontWeight::Bold)->size(TextSize::Large)
                    ->formatStateUsing($soHoacGach)
                    ->placeholder('Chưa có số ban đầu')
                    ->color(fn (array $record): string => match (true) {
                        $record['ton'] === null => 'warning',
                        $record['ton'] < 0 => 'danger',
                        default => 'primary',
                    }),
                TextColumn::make('trong_ngay')->label(fn (): string => $this->laHomNay() ? 'Hôm nay' : 'Trong ngày')
                    ->alignEnd()->color('gray')
                    ->state(fn (array $record): string => self::coDau('+', $record['nhap_ngay']).' / '.self::coDau('−', $record['xuat_ngay'])),
                TextColumn::make('ma_salework')->label('Mã Salework')->badge()->color('gray')->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->emptyStateHeading('Chưa có sản phẩm')
            ->paginated(false);
    }

    // ---------------------------------------------------------------- thao tác

    protected function getHeaderActions(): array
    {
        return [
            $this->ghiPhieuAction(Kho::NHAP),
            $this->ghiPhieuAction(Kho::XUAT),
            $this->nhapSheetAction(),
            $this->datSoBanDauAction(),
        ];
    }

    private function ghiPhieuAction(string $chieu): Action
    {
        $nhap = $chieu === Kho::NHAP;

        return Action::make($nhap ? 'ghiNhap' : 'ghiXuatKhac')
            ->label($nhap ? 'Ghi nhập hàng' : 'Ghi xuất khác')
            ->icon($nhap ? Heroicon::OutlinedPlus : Heroicon::OutlinedMinus)
            ->color($nhap ? 'primary' : 'gray')
            ->visible(fn (): bool => $this->tab === ($nhap ? 'nhap' : 'xuat'))
            ->modalHeading($nhap ? 'Ghi nhập hàng' : 'Ghi xuất khác')
            ->modalDescription($nhap
                ? 'Hàng mới về hoặc hàng bom · huỷ · hoàn đã về kho. Mỗi dòng một sản phẩm; gõ tên hoặc quét barcode vào ô sản phẩm.'
                : 'Chỉ ghi hàng ra kho NGOÀI đơn in (đơn in đã tự tính từ Phiên in đơn): gửi kho Shopee, mẫu · KOC · live, hỏng · đổ vỡ...')
            ->modalWidth(Width::ThreeExtraLarge)
            ->modalSubmitActionLabel($nhap ? 'Lưu nhập' : 'Lưu xuất')
            ->fillForm(fn (): array => [
                'ngay' => $this->ngayIso(),
                'loai' => $nhap ? 'hang_moi_ve' : 'gui_shopee',
                'dong' => [['san_pham' => null, 'so_luong' => null]],
            ])
            ->schema([
                Grid::make(['default' => 1, 'md' => 2])->schema([
                    DatePicker::make('ngay')->label($nhap ? 'Ngày nhập' : 'Ngày xuất')
                        ->required()->native(false)->displayFormat('d/m/Y')->maxDate(now())->closeOnDateSelection(),
                    ToggleButtons::make('loai')->label($nhap ? 'Loại nhập' : 'Loại xuất')
                        ->options(Kho::dsLoai($chieu))->required()->inline()
                        ->colors($nhap ? ['hang_moi_ve' => 'success', 'bom_huy_hoan' => 'info'] : []),
                ]),
                Repeater::make('dong')
                    ->label('Sản phẩm')
                    ->table([
                        TableColumn::make('Sản phẩm')->markAsRequired(),
                        TableColumn::make('Số lượng')->markAsRequired()->width('140px'),
                    ])
                    ->schema([
                        Select::make('san_pham')->label('Sản phẩm')
                            ->options(Kho::chonSanPham())->searchable()->required()->native(false),
                        TextInput::make('so_luong')->label('Số lượng')
                            ->integer()->minValue(1)->maxValue(Kho::SO_TOI_DA)->required(),
                    ])
                    ->minItems(1)
                    ->reorderable(false)
                    ->addActionLabel('Thêm dòng'),
                TextInput::make('ghi_chu')->label('Ghi chú')->maxLength(200)
                    ->placeholder($nhap ? 'VD: lô hàng VN gửi sang, kiện hoàn J&T...' : 'VD: gửi kho Shopee đợt 2, mẫu cho KOC...')
                    ->required(fn (Get $get): bool => ! $nhap && $get('loai') === 'khac'),
            ])
            ->action(function (array $data, Action $action) use ($chieu, $nhap): void {
                try {
                    $soDong = Kho::ghi($chieu, $data['ngay'] ?? null, $data['loai'] ?? null, $data['dong'] ?? [], $data['ghi_chu'] ?? null);
                } catch (LoiNghiepVu $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                    $action->halt();
                }

                // Ghi cho ngày khác ngày đang xem thì chuyển sang ngày đó để thấy ngay dòng vừa ghi.
                $this->ngay = $data['ngay'] === Kho::homNay() ? null : $data['ngay'];
                $this->lamMoi();

                Notification::make()
                    ->title(($nhap ? 'Đã lưu nhập ' : 'Đã lưu xuất ').$soDong.' dòng · ngày '.Kho::ngayNgan($data['ngay']))
                    ->success()
                    ->send();
            });
    }

    /** Dòng phiếu mà nút xoá đang trỏ tới: dòng của bảng Nhập, hoặc dòng Xuất khác truyền qua `id`. */
    private function dongCanXoa(array $arguments, mixed $record): ?array
    {
        if (is_array($record)) {
            return $record;
        }

        $id = (int) ($arguments['id'] ?? 0);

        return $this->dongXuatKhac()->firstWhere('id', $id) ?? $this->dongNhap()->firstWhere('id', $id);
    }

    /** Xoá một dòng phiếu (bảng Nhập và danh sách Xuất khác dùng chung). */
    public function xoaPhieuAction(): Action
    {
        return Action::make('xoaPhieu')
            ->label('Xoá')
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->size(Size::Small)
            ->link()
            ->visible(fn (array $arguments, mixed $record = null): bool => ($d = $this->dongCanXoa($arguments, $record)) !== null && Kho::coTheXoa($d))
            ->requiresConfirmation()
            ->modalHeading(function (array $arguments, mixed $record = null): string {
                $d = $this->dongCanXoa($arguments, $record);

                return $d === null ? 'Xoá dòng' : "Xoá dòng {$d['ten_loai']}: {$d['ten_sp']} ×{$d['so_luong']}?";
            })
            ->modalDescription('Dòng bị xoá không còn tính vào tồn. Lịch sử sửa vẫn giữ người xoá và lý do.')
            ->modalSubmitActionLabel('Xoá')
            ->schema([
                TextInput::make('ly_do')->label('Lý do xoá')->required()->maxLength(150)->placeholder('VD: ghi nhầm số lượng'),
            ])
            ->action(function (array $data, array $arguments, mixed $record = null): void {
                $d = $this->dongCanXoa($arguments, $record);

                try {
                    Kho::xoa((int) ($d['id'] ?? 0), $data['ly_do'] ?? null);
                } catch (LoiNghiepVu $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();

                    return;
                }

                $this->lamMoi();
                Notification::make()->title('Đã xoá dòng')->warning()->send();
            });
    }

    /** Đưa sheet QUẢN KHO vào web: số ban đầu từ tab Master, lịch sử tab Nhập / XUẤT, sản phẩm còn thiếu. */
    private function nhapSheetAction(): Action
    {
        return Action::make('nhapSheet')
            ->label('Nhập từ sheet QUẢN KHO')
            ->icon(Heroicon::OutlinedArrowUpTray)
            ->color('gray')
            ->visible(fn (): bool => $this->tab === 'ton' && VaiTro::laAdmin())
            ->modalHeading('Nhập từ sheet QUẢN KHO')
            ->modalDescription('Trên Google Sheets mở file QUẢN KHO, bấm Tệp → Tải xuống → Microsoft Excel (.xlsx), rồi chọn file đó ở đây. '
                .'Tồn ở tab Master thành số ban đầu; tab Nhập, XUẤT được chép vào web để tra cứu theo ngày. Nhập lại lần nữa thì thay bằng bản mới.')
            ->modalWidth(Width::FiveExtraLarge)
            ->modalSubmitActionLabel('Nhập vào web')
            ->fillForm(fn (): array => ['tu_ngay' => Kho::homNay(), 'them_san_pham' => true])
            ->schema([
                FileUpload::make('file')->label('File .xlsx của sheet QUẢN KHO')
                    ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])
                    ->maxSize(20480)->storeFiles(false)->required()->live()
                    ->validationMessages([
                        'required' => 'Chọn file .xlsx tải từ sheet QUẢN KHO.',
                        'mimetypes' => 'File này không phải Excel .xlsx. Trên Google Sheets chọn Tải xuống → Microsoft Excel (.xlsx).',
                        'max' => 'File quá lớn (tối đa 20 MB).',
                    ]),
                Grid::make(['default' => 1, 'md' => 2])->schema([
                    DatePicker::make('tu_ngay')->label('Số ban đầu tính từ đầu ngày')
                        ->helperText('Thường là hôm nay, nếu sheet chưa ghi gì của hôm nay. Dòng trên sheet từ ngày này trở đi được trừ ngược ra.')
                        ->required()->native(false)->displayFormat('d/m/Y')->maxDate(now())->closeOnDateSelection()->live(),
                    Toggle::make('them_san_pham')->label('Thêm vào danh mục sản phẩm có trên Master mà web chưa có')
                        ->helperText('Khớp theo barcode. Sản phẩm đã ngưng bán trong danh mục thì bỏ qua.')
                        ->live(),
                ]),
                Text::make(fn (Get $get): HtmlString => $this->xemTruocSheet($get('file'), $get('tu_ngay'), (bool) $get('them_san_pham')))
                    ->visible(fn (Get $get): bool => self::tepTam($get('file')) !== null),
            ])
            ->action(function (array $data, Action $action): void {
                $tep = self::tepTam($data['file'] ?? null);

                try {
                    $kq = SheetQuanKho::nhap(
                        SheetQuanKho::doc((string) $tep?->getRealPath()),
                        $data['tu_ngay'] ?? null,
                        (bool) ($data['them_san_pham'] ?? false),
                        VaiTro::ten(),
                    );
                } catch (LoiNghiepVu $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                    $action->halt();
                } finally {
                    $tep?->delete();
                }

                $this->ngay = $kq['tu_ngay'] === Kho::homNay() ? null : $kq['tu_ngay'];
                $this->lamMoi();

                Notification::make()
                    ->title('Đã nhập sheet QUẢN KHO: số ban đầu cho '.$kq['da_dat'].' sản phẩm')
                    ->body(new HtmlString(implode('<br>', array_filter([
                        'Tính từ đầu ngày '.Kho::ngayNgan($kq['tu_ngay']).'.',
                        $kq['da_them'] > 0 ? 'Đã thêm '.$kq['da_them'].' sản phẩm vào danh mục.' : null,
                        'Đã chép '.self::so($kq['dong_nhap']).' dòng Nhập và '.self::so($kq['dong_xuat']).' dòng XUẤT để tra cứu theo ngày.',
                    ]))))
                    ->success()->persistent()->send();
            });
    }

    /** @return TemporaryUploadedFile|null file vừa chọn (ô tải lên trả về một file hoặc mảng một file) */
    private static function tepTam(mixed $trangThai): ?TemporaryUploadedFile
    {
        $tep = is_array($trangThai) ? (array_values($trangThai)[0] ?? null) : $trangThai;

        return $tep instanceof TemporaryUploadedFile ? $tep : null;
    }

    /** Xem trước khi nhập: đọc file vừa chọn, tính số ban đầu, chưa lưu gì. */
    private function xemTruocSheet(mixed $file, ?string $tuNgay, bool $themSanPham): HtmlString
    {
        $tep = self::tepTam($file);

        try {
            $duLieu = $this->nho('sheet_doc:'.$tep?->getFilename(), fn (): array => SheetQuanKho::doc((string) $tep?->getRealPath()));
            $kh = SheetQuanKho::xemTruoc($duLieu, $tuNgay, $themSanPham);
        } catch (LoiNghiepVu $e) {
            return new HtmlString('<p style="color:var(--danger-600);font-size:.875rem">'.e($e->getMessage()).'</p>');
        }

        return new HtmlString(view('filament.nhap-xuat-ton.xem-truoc-sheet', ['kh' => $kh])->render());
    }

    private function datSoBanDauAction(): Action
    {
        return Action::make('datSoBanDau')
            ->label('Đặt số ban đầu')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->color('gray')
            ->visible(fn (): bool => $this->tab === 'ton' && VaiTro::laAdmin())
            ->modalHeading('Đặt số ban đầu')
            ->modalDescription('Số ban đầu là tồn ĐẦU ngày đã chọn, trước mọi nhập · xuất của ngày đó (VD: cột ngày ở sheet Master, lấy buổi sáng trước khi xuất). Ô để trống thì giữ nguyên.')
            ->modalWidth(Width::ThreeExtraLarge)
            ->modalSubmitActionLabel('Lưu số ban đầu')
            ->fillForm(fn (): array => [
                'tu_ngay' => Kho::homNay(),
                'so' => collect(Kho::soBanDau())->map(fn (array $b): int => $b['so'])->all(),
            ])
            ->schema(function (): array {
                $banDau = Kho::soBanDau();

                return [
                    DatePicker::make('tu_ngay')->label('Tính từ đầu ngày')
                        ->required()->native(false)->displayFormat('d/m/Y')->maxDate(now())->closeOnDateSelection(),
                    Grid::make(['default' => 1, 'md' => 2])->schema(
                        collect(Kho::chonSanPham())
                            ->map(fn (string $ten, string $khoa): TextInput => TextInput::make("so.{$khoa}")
                                ->label($ten)
                                ->integer()->minValue(0)->maxValue(Kho::SO_BAN_DAU_TOI_DA)
                                ->helperText(isset($banDau[$khoa])
                                    ? 'Đang có '.self::so($banDau[$khoa]['so']).' từ đầu '.Kho::ngayNgan($banDau[$khoa]['tu_ngay'])
                                    : 'Chưa có'))
                            ->values()
                            ->all(),
                    ),
                    TextInput::make('ly_do')->label('Lý do (bắt buộc khi sửa số đã có)')->maxLength(150)
                        ->placeholder('VD: lấy theo sheet Master sáng 08/12'),
                ];
            })
            ->action(function (array $data, Action $action): void {
                try {
                    $doi = Kho::datSoBanDau($data['tu_ngay'] ?? null, $data['so'] ?? [], $data['ly_do'] ?? null);
                } catch (LoiNghiepVu $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                    $action->halt();
                }

                $this->lamMoi();

                $thongBao = Notification::make()->title($doi > 0 ? "Đã lưu số ban đầu cho {$doi} sản phẩm" : 'Không có gì thay đổi');
                ($doi > 0 ? $thongBao->success() : $thongBao->info())->send();
            });
    }
}
