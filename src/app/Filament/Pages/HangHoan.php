<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\HangHoanSoLieu;
use App\Support\Kho\DanhMuc;
use App\Support\Kho\DongHo;
use App\Support\Kho\HoanHang;
use App\Support\Kho\LoiNghiepVu;
use App\Support\Kho\Quyen;
use App\Support\Kho\SheetBomHuy;
use App\Support\Kho\VanDonKho;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use UnitEnum;

/**
 * Hàng bom, huỷ: một màn bắn mã giống tab Bom-Hủy của sheet ĐƠN HÀNG. Không thông tin khách.
 * Các màn Quét bàn giao, Kiện về (kiểm hàng), Hồ sơ trả hàng vẫn còn code nhưng tạm ẩn, xem HIEN_CAC_TAB_KHAC.
 */
class HangHoan extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUturnLeft;

    protected static string|UnitEnum|null $navigationGroup = 'Làm việc hằng ngày';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Hàng hoàn';

    protected static ?string $title = 'Hàng hoàn & huỷ';

    protected static ?string $slug = 'hang-hoan';

    public function getSubheading(): string
    {
        return self::HIEN_CAC_TAB_KHAC
            ? 'Bắn đơn hoàn, huỷ · quét bàn giao · kiểm hàng thực tế · tạo hồ sơ trả hàng hoàn tiền'
            : 'Bắn mã đơn bom, đơn huỷ khi hàng về kho, như tab Bom-Hủy của sheet ĐƠN HÀNG';
    }

    /**
     * Chủ kho muốn trang này chỉ có một màn giống tab Bom-Hủy (08/12/2026), nên các tab Quét bàn giao, Kiện về,
     * Hồ sơ trả hàng và ô số liệu trên cùng tạm ẩn. Đổi thành true (và thêm lại #[Url] cho $tab) để hiện lại.
     */
    private const HIEN_CAC_TAB_KHAC = false;

    public string $tab = 'ban-hoan';

    /** Lần bắn gần nhất của màn này, để người bắn thấy ngay kết quả cả khi mã sai không vào bảng. @var list<array<string, mixed>> */
    #[Locked]
    public array $lanBan = [];

    private const SO_LAN_BAN_HIEN = 1;

    public static function getNavigationBadge(): ?string
    {
        $so = self::HIEN_CAC_TAB_KHAC ? (HoanHang::demKien()['cho_kiem'] ?? 0) : 0;

        return $so > 0 ? (string) $so : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    public function updatedTab(): void
    {
        $this->resetTable();
    }

    protected function getHeaderWidgets(): array
    {
        return self::HIEN_CAC_TAB_KHAC ? [HangHoanSoLieu::class] : [];
    }

    public function getHeaderWidgetsColumns(): int|array
    {
        return 1;
    }

    public function content(Schema $schema): Schema
    {
        // Số trên tab tính lúc hiển thị (closure) để thao tác trong trang xong là số đổi ngay, không chờ lần bấm sau.
        return $schema->components([
            Tabs::make('Hàng hoàn')
                ->visible(self::HIEN_CAC_TAB_KHAC)
                ->livewireProperty('tab')
                ->tabPanels(false)
                ->tabs([
                    'ban-hoan' => Tab::make('Bắn đơn hoàn')
                        ->badge(fn (): ?int => HoanHang::demBan(DongHo::homNay())['hom_nay'] ?: null)
                        ->badgeColor('success'),
                    'ban-giao' => Tab::make('Quét bàn giao')
                        ->badge(fn (): ?int => HoanHang::tienDoBanGiao(DongHo::homNay())['con_lai'] ?: null)
                        ->badgeColor('gray'),
                    'kien-ve' => Tab::make('Kiện về')
                        ->badge(function (): ?int {
                            $kien = HoanHang::demKien();

                            return ($kien['cho_ve'] + $kien['cho_kiem']) ?: null;
                        })
                        ->badgeColor('warning'),
                    'ho-so' => Tab::make('Hồ sơ trả hàng')
                        ->badge(function (): ?int {
                            $ho = HoanHang::demHoSo();

                            return ($ho['can_lam'] + $ho['dang_khieu_nai']) ?: null;
                        })
                        ->badgeColor('warning'),
                ]),
            View::make('filament.hang-hoan.o-ban')
                ->visible(fn (): bool => $this->tab === 'ban-hoan')
                ->viewData(fn (): array => [
                    'dem' => HoanHang::demBan(DongHo::homNay()),
                    'lanBan' => $this->lanBan,
                    'coQuyen' => Quyen::co('hang_hoan'),
                ]),
            EmbeddedTable::make(),
        ]);
    }

    // ---------------------------------------------------------------- bắn đơn hoàn

    /**
     * Ô bắn gọi khi máy quét gửi Enter. Nhận một mã, hoặc vài mã dán cùng lúc.
     *
     * @return array{loi: bool} để trình duyệt kêu bíp khi bắn trùng hoặc sai mã
     */
    public function banMa(string $khoi): array
    {
        $cacMa = array_slice(VanDonKho::tachKhoi(mb_substr($khoi, 0, 5000)), 0, 200);
        $coLoi = false;

        try {
            foreach ($cacMa as $ma) {
                // Như sheet, không chọn loại: chưa bàn giao là đơn huỷ, đã bàn giao là bom hàng.
                $kq = HoanHang::banMa($ma);
                $coLoi = $coLoi || $kq['loi'];
                array_unshift($this->lanBan, array_intersect_key($kq, array_flip([
                    'ma', 'ma2', 'luc', 'ket_qua', 'ten_ket_qua', 'loi', 'thong_diep', 'khop_don',
                ])));
            }
        } catch (LoiNghiepVu $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
            $coLoi = true;
        }

        $this->lanBan = array_slice($this->lanBan, 0, self::SO_LAN_BAN_HIEN);
        $this->flushCachedTableRecords();
        $this->dispatch(HangHoanSoLieu::SU_KIEN_LAM_MOI);

        return ['loi' => $coLoi];
    }

    /** '2026-12-08 14:45:19' => '08/12/2026 14:45:19' (kiện cũ chỉ có giờ phút). */
    private static function ngayGio(string $luc): string
    {
        return DongHo::ngayDu($luc).' '.substr($luc, 11);
    }

    // ---------------------------------------------------------------- bảng

    public function table(Table $table): Table
    {
        $table = match ($this->tab) {
            'ban-giao' => $this->bangBanGiao($table),
            'kien-ve' => $this->bangKien($table),
            'ho-so' => $this->bangHoSo($table),
            default => $this->bangBan($table),
        };

        return $table
            ->records(function (?string $search, ?array $filters, ?string $sortColumn, ?string $sortDirection, int $page, int $recordsPerPage): LengthAwarePaginator {
                // Bảng bắn đơn hoàn không có ô lọc nên Filament gửi null.
                $filters ??= [];
                $dong = match ($this->tab) {
                    'ban-giao' => $this->dongBanGiao($search, $filters),
                    'kien-ve' => $this->dongKien($search, $filters),
                    'ho-so' => $this->dongHoSo($search, $filters),
                    default => $this->dongBanHoan($search),
                };

                if (filled($sortColumn)) {
                    $dong = $dong->sortBy($sortColumn, SORT_STRING, $sortDirection === 'desc');
                }

                return new LengthAwarePaginator($dong->forPage($page, $recordsPerPage), $dong->count(), $recordsPerPage, $page);
            })
            ->paginated([10, 25, 50, 100])
            ->defaultPaginationPageOption($this->tab === 'ban-hoan' ? 50 : 25);
    }

    private function loc(array $filters, string $khoa): ?string
    {
        return $filters[$khoa]['value'] ?? null;
    }

    // ---- bắn đơn hoàn: cùng cột với tab Bom-Hủy của sheet ĐƠN HÀNG

    private function bangBan(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('ma')->label('Mã đơn hàng')->fontFamily('mono')->weight('medium')->copyable()
                    ->color(fn (array $record): ?string => $record['so_lan_trung'] > 0 ? 'danger' : null)
                    ->description(fn (array $record): ?string => match (true) {
                        $record['so_lan_trung'] > 0 => "Bắn trùng {$record['so_lan_trung']} lần · lần cuối ".substr((string) $record['trung_cuoi'], 11),
                        ! $record['khop_don'] => 'Chưa có trong danh sách vận đơn',
                        default => null,
                    }),
                TextColumn::make('luc')->label('Ngày giờ xử lý')->formatStateUsing(fn (string $state): string => self::ngayGio($state)),
                TextColumn::make('ma2')->label('Mã2')->fontFamily('mono'),
                TextColumn::make('ten_don_vi')->label('Đơn vị'),
            ])
            ->recordClasses(fn (array $record): ?string => $record['so_lan_trung'] > 0 ? 'sf-dong-trung' : null)
            ->searchable()
            ->searchPlaceholder('Tìm mã vận đơn')
            ->recordActions($this->thaoTacKien(coDoiLoai: false))
            ->emptyStateHeading('Chưa bắn mã nào')
            ->emptyStateDescription('Bắn mã vận đơn vào ô phía trên, mỗi mã một lần.')
            ->emptyStateIcon(Heroicon::OutlinedQrCode);
    }

    /** Như sheet: mọi mã đã bắn, mới nhất trước, không lọc ngày. */
    private function dongBanHoan(?string $search): Collection
    {
        return HoanHang::dongBan(null, null, $search);
    }

    /** Đổi loại và huỷ dòng quét nhầm, dùng chung cho bảng Bắn đơn hoàn (chỉ huỷ dòng, như xoá dòng trên sheet) và Kiện về. @return list<Action> */
    private function thaoTacKien(bool $coDoiLoai = true): array
    {
        return [
            Action::make('doiLoai')->label('Đổi loại')->icon(Heroicon::OutlinedTag)->color('gray')
                ->visible(fn (array $record): bool => $coDoiLoai && in_array($record['trang_thai'], ['cho_ve', 'cho_kiem'], true))
                ->fillForm(fn (array $record): array => ['loai' => $record['loai']])
                ->schema([Select::make('loai')->label('Loại kiện')->options(HoanHang::LOAI_KIEN)->native(false)->required()])
                ->action(fn (array $data, array $record, Action $action) => $this->chay($action, fn () => HoanHang::doiLoai($record['id'], $data['loai']))),
            Action::make('bo')->label('Huỷ dòng')->icon(Heroicon::OutlinedXMark)->color('danger')
                ->visible(fn (array $record): bool => in_array($record['trang_thai'], ['cho_ve', 'cho_kiem'], true))
                ->modalHeading('Huỷ dòng quét nhầm')
                ->schema([Textarea::make('ly_do')->label('Lý do')->rows(2)->required()->maxLength(200)])
                ->action(fn (array $data, array $record, Action $action) => $this->chay($action, fn () => HoanHang::boKien($record['id'], $data['ly_do']))),
        ];
    }

    // ---- quét bàn giao

    private function bangBanGiao(Table $table): Table
    {
        $tien = HoanHang::tienDoBanGiao(DongHo::homNay());
        $theo = collect($tien['theo_don_vi'])->map(fn (array $d): string => "{$d['ten']} {$d['da_ban_giao']}/{$d['tong_in']}")->implode(' · ');

        return $table
            ->description("Đã bàn giao {$tien['da_ban_giao']}/{$tien['tong_in']}".($theo === '' ? '' : " · {$theo}"))
            ->columns([
                TextColumn::make('ma')->label('Mã vận đơn')->fontFamily('mono')->weight('medium')->copyable(),
                TextColumn::make('ten_don_vi')->label('Đơn vị')->badge()->color(fn (array $record): string => $record['mau']),
                TextColumn::make('kenh')->label('Kênh'),
                TextColumn::make('luc')->label('Giờ')->formatStateUsing(fn (string $state): string => DongHo::gon($state)),
                TextColumn::make('nguoi')->label('Người'),
            ])
            ->filters([
                SelectFilter::make('tinh_trang')->label('Hiển thị')->native(false)->selectablePlaceholder(false)->default('chua')
                    ->options(['chua' => 'Chưa bàn giao', 'da' => 'Đã bàn giao']),
                SelectFilter::make('don_vi')->label('Đơn vị')->native(false)->options(DanhMuc::chonDonVi()),
            ])
            ->searchable()
            ->searchPlaceholder('Tìm mã vận đơn')
            ->emptyStateHeading('Đã bàn giao hết')
            ->emptyStateIcon(Heroicon::OutlinedCheckCircle);
    }

    private function dongBanGiao(?string $search, array $filters): Collection
    {
        $tim = Str::upper(trim((string) $search));
        $donVi = $this->loc($filters, 'don_vi');

        $dong = ($this->loc($filters, 'tinh_trang') ?? 'chua') === 'da'
            ? HoanHang::nhatKyBanGiao(300)->map(fn (array $r): array => [
                'ma' => $r['ma'], 'don_vi' => $r['don_vi'], 'ten_don_vi' => $r['ten_don_vi'], 'mau' => 'info',
                'kenh' => DanhMuc::DON_VI[$r['don_vi']]['kenh'] ?? '—', 'luc' => $r['luc'], 'nguoi' => $r['ten_nguoi'],
            ])
            : HoanHang::chuaBanGiao(DongHo::homNay())->map(fn (array $r): array => [
                'ma' => $r['ma'], 'don_vi' => $r['don_vi'], 'ten_don_vi' => $r['ten_don_vi'], 'mau' => $r['mau_don_vi'],
                'kenh' => $r['kenh'], 'luc' => $r['them_luc'], 'nguoi' => $r['ten_nguoi'],
            ]);

        return $dong
            ->when($donVi, fn (Collection $c): Collection => $c->where('don_vi', $donVi))
            ->when($tim !== '', fn (Collection $c): Collection => $c->filter(fn (array $r): bool => str_contains($r['ma'], $tim)));
    }

    // ---- kiện về

    private function bangKien(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('ma')->label('Mã vận đơn')->fontFamily('mono')->weight('medium')->copyable()
                    ->description(fn (array $record): ?string => $record['khop_don'] ? null : 'Chưa khớp danh sách vận đơn'),
                TextColumn::make('ten_don_vi')->label('Đơn vị')->badge()->color('gray'),
                TextColumn::make('ten_loai')->label('Loại')->badge()->color(fn (array $record): string => match ($record['loai']) {
                    'bom' => 'danger', 'huy' => 'gray', 'khach_tra' => 'info', default => 'warning',
                }),
                TextColumn::make('ten_trang_thai')->label('Trạng thái')->badge()->color(fn (array $record): string => $record['mau']),
                TextColumn::make('moc')->label('Về kho')->formatStateUsing(fn (string $state): string => DongHo::gon($state)),
                TextColumn::make('ten_nguoi_nhan')->label('Người nhận')->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('trang_thai')->label('Trạng thái')->native(false)->selectablePlaceholder(false)->default('can_lam')
                    ->options(['can_lam' => 'Cần xử lý', 'cho_ve' => 'Chờ về', 'cho_kiem' => 'Chờ kiểm', 'da_kiem' => 'Đã kiểm', 'tat_ca' => 'Tất cả']),
                SelectFilter::make('loai')->label('Loại')->native(false)->options(HoanHang::LOAI_KIEN),
            ])
            ->searchable()
            ->searchPlaceholder('Tìm mã vận đơn')
            ->recordActions([
                Action::make('kiem')->label('Kiểm hàng')->icon(Heroicon::OutlinedClipboardDocumentCheck)
                    ->visible(fn (array $record): bool => $record['trang_thai'] === 'cho_kiem')
                    ->modalHeading(fn (array $record): string => "Kiểm hàng · {$record['ma']}")
                    ->modalWidth('5xl')
                    ->fillForm(fn (array $record): array => ['kien' => [$record['id']], 'khu' => 'A', 'dong' => self::dongMacDinh([$record['id']])])
                    ->schema(fn (): array => $this->bieuMauKiem())
                    ->action(fn (array $data, Action $action) => $this->chay($action, fn () => $this->ghiKiem($data))),
                Action::make('xem')->label('Phiếu kiểm')->icon(Heroicon::OutlinedEye)->color('gray')
                    ->visible(fn (array $record): bool => $record['phieu_kiem'] !== null)
                    ->modalHeading(fn (array $record): string => "Phiếu kiểm {$record['phieu_kiem']}")
                    ->modalSubmitAction(false)->modalCancelActionLabel('Đóng')
                    ->modalContent(fn (array $record): HtmlString => self::noiDungPhieu($record['phieu_kiem'])),
                ...$this->thaoTacKien(),
            ]);
    }

    private function dongKien(?string $search, array $filters): Collection
    {
        $tt = $this->loc($filters, 'trang_thai') ?? 'can_lam';

        return HoanHang::kien(['tim' => $search, 'loai' => $this->loc($filters, 'loai')])
            ->filter(fn (array $k): bool => match ($tt) {
                'can_lam' => in_array($k['trang_thai'], ['cho_ve', 'cho_kiem'], true),
                'tat_ca' => true,
                default => $k['trang_thai'] === $tt,
            })
            ->map(fn (array $k): array => $k + ['moc' => $k['nhan_luc'] ?? $k['tao_luc']]);
    }

    /** @param list<string> $kien @return list<array<string, mixed>> */
    private static function dongMacDinh(array $kien): array
    {
        $du = HoanHang::duKienKiem($kien);

        if ($du === []) {
            return [['sp' => null, 'dat' => 0, 'be' => 0, 'da_dung' => 0, 'trao' => 0, 'thieu' => 0, 'kien' => null]];
        }

        return array_values(array_map(
            fn (string $sp, int $so): array => ['sp' => $sp, 'dat' => $so, 'be' => 0, 'da_dung' => 0, 'trao' => 0, 'thieu' => 0, 'kien' => null],
            array_keys($du),
            $du,
        ));
    }

    /** @return list<mixed> */
    private function bieuMauKiem(): array
    {
        $so = fn (string $ten, string $nhan): TextInput => TextInput::make($ten)->label($nhan)->numeric()->minValue(0)->maxValue(10000)->default(0);

        return [
            Select::make('kien')->label('Kiện')->multiple()->native(false)->required()->live()
                ->options(fn (): array => HoanHang::kien(['trang_thai' => 'cho_kiem'])->mapWithKeys(fn (array $k): array => [$k['id'] => "{$k['ma']} · {$k['ten_loai']}"])->all())
                ->afterStateUpdated(fn (?array $state, Set $set) => $set('dong', self::dongMacDinh($state ?? []))),
            Select::make('khu')->label('Cất hàng đạt về khu')->options(DanhMuc::chonKhu())->native(false)->default('A')->required(),
            Repeater::make('dong')->label('Hàng nhận về')
                ->table([
                    TableColumn::make('Sản phẩm'), TableColumn::make('Đạt'), TableColumn::make('Bể'), TableColumn::make('Đã dùng'),
                    TableColumn::make('Tráo'), TableColumn::make('Thiếu'), TableColumn::make('Kiện'),
                ])
                ->schema([
                    Select::make('sp')->options(DanhMuc::chon())->native(false)->searchable()->required(),
                    $so('dat', 'Đạt'), $so('be', 'Bể'), $so('da_dung', 'Đã dùng'), $so('trao', 'Tráo'), $so('thieu', 'Thiếu'),
                    Select::make('kien')->native(false)->placeholder('Theo kiện duy nhất')
                        ->options(fn (Get $get): array => collect($get('../../kien') ?? [])->mapWithKeys(fn (string $id): array => [$id => HoanHang::timKien($id)['ma'] ?? $id])->all()),
                ])
                ->defaultItems(1)->addActionLabel('Thêm sản phẩm')->minItems(1),
            Textarea::make('ghi_chu')->label('Ghi chú')->rows(2)->maxLength(200),
        ];
    }

    private function ghiKiem(array $data): void
    {
        $kq = HoanHang::kiem($data['kien'] ?? [], $data['dong'] ?? [], $data['khu'] ?? 'A', (string) ($data['ghi_chu'] ?? ''));
        $ho = count($kq['ho_so']);

        Notification::make()
            ->title("Đã kiểm · đạt {$kq['cong_kho']}".($kq['khong_cong'] > 0 ? " · lỗi/thiếu {$kq['khong_cong']}" : ''))
            ->body(implode('<br>', array_filter([
                $ho > 0 ? "Đã mở {$ho} hồ sơ trả hàng" : null,
                $kq['khong_cong_vi'],
            ])) ?: null)
            ->success()->send();
        $this->flushCachedTableRecords();
    }

    private static function noiDungPhieu(string $id): HtmlString
    {
        $p = HoanHang::phieuKiem($id);

        if ($p === null) {
            return new HtmlString('');
        }

        $dong = collect($p['dong_chi_tiet'])->map(fn (array $d): string => '<tr><td>'.e($d['ten_sp']).'</td>'.collect(array_keys(HoanHang::COT_KIEM))
            ->map(fn (string $c): string => '<td style="text-align:right">'.(int) $d[$c].'</td>')->implode('').'</tr>')->implode('');
        $dau = collect(HoanHang::COT_KIEM)->map(fn (string $nhan): string => '<th style="text-align:right">'.e($nhan).'</th>')->implode('');
        $tt = $p['tom_tat'];

        return new HtmlString(
            '<div style="font-size:.875rem"><p>'.e($p['ten_nguoi']).' · '.e(DongHo::gon($p['luc'])).' · khu '.e($p['khu']).'</p>'
            .'<table style="width:100%;margin-block:.75rem"><thead><tr><th style="text-align:left">Sản phẩm</th>'.$dau.'</tr></thead><tbody>'.$dong.'</tbody></table>'
            .'<p>Đạt '.$tt['cong_kho'].' · lỗi/thiếu '.$tt['khong_cong'].($p['ghi_chu'] !== '' ? ' · '.e($p['ghi_chu']) : '').'</p></div>',
        );
    }

    // ---- hồ sơ trả hàng

    private function bangHoSo(Table $table): Table
    {
        $sua = fn (): bool => Quyen::co('sua_ho_so');

        return $table
            ->columns([
                TextColumn::make('id')->label('Hồ sơ')->weight('medium')->description(fn (array $record): string => "{$record['san']} · {$record['shop']}"),
                TextColumn::make('ma_tham_chieu')->label('Mã')->fontFamily('mono')
                    ->state(fn (array $record): string => $record['ma_van_don'] !== '' ? $record['ma_van_don'] : $record['ma_don'])
                    ->description(fn (array $record): ?string => $record['ma_van_don'] !== '' && $record['ma_don'] !== '' ? $record['ma_don'] : null),
                TextColumn::make('mo_ta_san_pham')->label('Sản phẩm')->wrap(),
                TextColumn::make('ten_tinh_trang')->label('Tình trạng')->badge()->color(fn (array $record): string => $record['tinh_trang'] === 'nguyen_ven' ? 'success' : 'warning'),
                TextColumn::make('ten_trang_thai')->label('Trạng thái')->badge()->color(fn (array $record): string => $record['mau']),
                TextColumn::make('con_lai')->label('Hạn')->placeholder('—')
                    ->color(fn (array $record): string => $record['qua_han'] ? 'danger' : ($record['sap_het_han'] ? 'warning' : 'gray'))
                    ->description(fn (array $record): ?string => $record['han'] !== null && $record['dang_mo'] ? DongHo::gon($record['han']) : null),
            ])
            ->filters([
                SelectFilter::make('nhom')->label('Hiển thị')->native(false)->selectablePlaceholder(false)->default('can_lam_va_khieu_nai')
                    ->options(['can_lam_va_khieu_nai' => 'Đang mở', 'can_lam' => 'Chờ quay video', 'dang_khieu_nai' => 'Đang khiếu nại', 'da_dong' => 'Đã đóng', 'tat_ca' => 'Tất cả']),
                SelectFilter::make('san')->label('Sàn')->native(false)->options(array_combine(HoanHang::SAN, HoanHang::SAN)),
                SelectFilter::make('tinh_trang')->label('Tình trạng')->native(false)->options(HoanHang::TINH_TRANG),
            ])
            ->searchable()
            ->searchPlaceholder('Tìm hồ sơ, mã đơn, mã vận đơn')
            ->recordActions([
                Action::make('xem')->label('Xem')->icon(Heroicon::OutlinedEye)->color('gray')
                    ->modalHeading(fn (array $record): string => "Hồ sơ {$record['id']}")
                    ->modalSubmitAction(false)->modalCancelActionLabel('Đóng')
                    ->modalContent(fn (array $record): HtmlString => self::noiDungHoSo($record['id'])),
                Action::make('chuyen')->label('Chuyển bước')->icon(Heroicon::OutlinedArrowRight)
                    ->visible($sua)
                    ->modalHeading(fn (array $record): string => "Chuyển bước · {$record['id']}")
                    ->schema(fn (array $record): array => [
                        Select::make('trang_thai')->label('Trạng thái mới')->native(false)->required()->options(HoanHang::chonTrangThaiTiep($record['id'])),
                        Textarea::make('ghi_chu')->label('Ghi chú')->rows(2)->maxLength(200)->required(! $record['dang_mo']),
                    ])
                    ->action(fn (array $data, array $record, Action $action) => $this->chay($action, fn () => HoanHang::chuyenTrangThaiHoSo($record['id'], $data['trang_thai'], (string) ($data['ghi_chu'] ?? '')))),
                Action::make('sua')->label('Sửa')->icon(Heroicon::OutlinedPencilSquare)->color('gray')
                    ->visible($sua)
                    ->modalHeading(fn (array $record): string => "Sửa hồ sơ {$record['id']}")
                    ->fillForm(fn (array $record): array => $record + [
                        'san_pham' => collect($record['san_pham'])->map(fn (int $so, string $sp): array => ['sp' => $sp, 'so' => $so])->values()->all(),
                    ])
                    ->schema(fn (): array => $this->bieuMauHoSo())
                    ->action(fn (array $data, array $record, Action $action) => $this->chay($action, function () use ($data, $record): void {
                        $so = HoanHang::suaHoSo($record['id'], $this->duLieuHoSo($data), (string) ($data['ghi_chu_sua'] ?? ''));
                        Notification::make()->title($so > 0 ? "Đã sửa {$so} trường" : 'Không có gì thay đổi')->success()->send();
                    })),
            ]);
    }

    private function dongHoSo(?string $search, array $filters): Collection
    {
        return HoanHang::hoSo([
            'nhom' => $this->loc($filters, 'nhom') ?? 'can_lam_va_khieu_nai',
            'san' => $this->loc($filters, 'san'),
            'tinh_trang' => $this->loc($filters, 'tinh_trang'),
            'tim' => $search,
        ]);
    }

    /** @return list<mixed> */
    private function bieuMauHoSo(): array
    {
        return [
            Select::make('san')->label('Sàn')->options(array_combine(HoanHang::SAN, HoanHang::SAN))->native(false)->required(),
            Select::make('shop')->label('Shop')->options(array_combine(HoanHang::SHOP, HoanHang::SHOP))->native(false)->required(),
            TextInput::make('ma_don')->label('Mã đơn')->maxLength(40),
            TextInput::make('ma_van_don')->label('Mã vận đơn')->maxLength(40),
            Repeater::make('san_pham')->label('Sản phẩm')
                ->table([TableColumn::make('Sản phẩm'), TableColumn::make('Số lượng')])
                ->schema([
                    Select::make('sp')->options(DanhMuc::chon())->native(false)->searchable()->required(),
                    TextInput::make('so')->numeric()->minValue(1)->maxValue(1000)->default(1)->required(),
                ])
                ->defaultItems(1)->minItems(1)->addActionLabel('Thêm sản phẩm'),
            Select::make('tinh_trang')->label('Tình trạng hàng nhận về')->options(HoanHang::TINH_TRANG)->native(false)->required(),
            DateTimePicker::make('han')->label('Hạn xử lý')->seconds(false),
            TextInput::make('ly_do')->label('Lý do')->maxLength(200),
            TextInput::make('bang_chung')->label('Bằng chứng')->maxLength(200),
            TextInput::make('ghi_chu_sua')->label('Ghi chú thay đổi')->maxLength(200)->visible(fn (): bool => true)->dehydratedWhenHidden(),
        ];
    }

    /** @return array<string, mixed> */
    private function duLieuHoSo(array $data): array
    {
        $data['san_pham'] = collect($data['san_pham'] ?? [])->mapWithKeys(fn (array $d): array => [(string) $d['sp'] => (int) $d['so']])->all();

        return $data;
    }

    private static function noiDungHoSo(string $id): HtmlString
    {
        $h = HoanHang::timHoSo($id);

        if ($h === null) {
            return new HtmlString('');
        }

        $dong = collect($h['lich_su'])->map(fn (array $l): string => '<li>'.e(DongHo::gon($l['luc'])).' · '.e($l['ten_nguoi']).' · '
            .e(($l['ten_tu'] !== null ? "{$l['ten_tu']} → " : '').$l['ten_den']).($l['ghi_chu'] !== '' ? ' · '.e($l['ghi_chu']) : '').'</li>')->implode('');

        return new HtmlString(
            '<div style="font-size:.875rem"><p>'.e("{$h['san']} · {$h['shop']} · {$h['ten_tinh_trang']}").'</p>'
            .'<p>'.e($h['mo_ta_san_pham']).'</p>'
            .($h['ly_do'] !== '' ? '<p>Lý do: '.e($h['ly_do']).'</p>' : '')
            .($h['bang_chung'] !== '' ? '<p>Bằng chứng: '.e($h['bang_chung']).'</p>' : '')
            .($h['dang_mo'] ? '<p>Hạn: '.e(DongHo::gon($h['han'])).' · '.e($h['con_lai']).'</p>' : '')
            .'<ul style="margin-top:.75rem;list-style:disc;padding-inline-start:1.25rem">'.$dong.'</ul></div>',
        );
    }

    // ---------------------------------------------------------------- thao tác đầu trang

    protected function getHeaderActions(): array
    {
        return [
            Action::make('quetBanGiao')->label('Quét bàn giao')->icon(Heroicon::OutlinedQrCode)
                ->visible(fn (): bool => $this->tab === 'ban-giao')
                ->modalHeading('Quét bàn giao')->modalSubmitActionLabel('Lưu')
                ->schema([Textarea::make('khoi')->label('Mã vận đơn')->rows(8)->required()->maxLength(20000)->autofocus()])
                ->action(fn (array $data, Action $action) => $this->chay($action, function () use ($data): void {
                    $kq = HoanHang::quetBanGiao($data['khoi']);
                    $loi = count($kq['trung']) + count($kq['khong_co']) + count($kq['khong_giao_duoc']) + count($kq['lap']);
                    Notification::make()->title('Đã bàn giao '.count($kq['moi']).' mã')
                        ->body($loi === 0 ? null : implode('<br>', array_filter([
                            $kq['trung'] !== [] ? 'Đã quét trước đó: '.count($kq['trung']) : null,
                            $kq['lap'] !== [] ? 'Lặp trong nội dung dán: '.count($kq['lap']) : null,
                            $kq['khong_co'] !== [] ? 'Không có trong danh sách: '.count($kq['khong_co']).' ('.implode(', ', array_slice($kq['khong_co'], 0, 5)).')' : null,
                            $kq['khong_giao_duoc'] !== [] ? 'Mã huỷ hoặc in lỗi: '.count($kq['khong_giao_duoc']) : null,
                        ])))
                        ->status($loi === 0 ? 'success' : 'warning')->persistent($loi > 0)->send();
                    $this->flushCachedTableRecords();
                })),
            Action::make('quetKienVe')
                ->label(fn (): string => $this->tab === 'ban-hoan' ? 'Dán nhiều mã' : 'Quét kiện về')
                ->icon(fn (): Heroicon => $this->tab === 'ban-hoan' ? Heroicon::OutlinedClipboardDocumentList : Heroicon::OutlinedQrCode)
                ->color(fn (): string => $this->tab === 'ban-hoan' ? 'gray' : 'primary')
                ->visible(fn (): bool => in_array($this->tab, ['ban-hoan', 'kien-ve'], true))
                ->modalHeading(fn (): string => $this->tab === 'ban-hoan' ? 'Dán nhiều mã hàng hoàn' : 'Quét kiện về')->modalSubmitActionLabel('Nhận')
                ->schema([
                    Select::make('loai')->label('Loại kiện')->options(HoanHang::chonLoaiBan())->native(false)->default(HoanHang::TU_NHAN_BIET)->required()
                        ->visible(fn (): bool => $this->tab !== 'ban-hoan')
                        ->helperText('Tự nhận biết: mã chưa bàn giao là đơn huỷ, đã bàn giao là bom hàng.'),
                    Textarea::make('khoi')->label('Mã vận đơn')->rows(6)->required()->maxLength(20000)->autofocus(),
                ])
                ->action(fn (array $data, Action $action) => $this->chay($action, function () use ($data): void {
                    $kq = HoanHang::quetKienVe($data['khoi'], $data['loai'] ?? HoanHang::TU_NHAN_BIET);
                    $loi = count($kq['trung']) + count($kq['sai']) + count($kq['lap']);
                    Notification::make()->title('Đã nhận '.count($kq['kien']).' kiện')
                        ->body(implode('<br>', array_filter([
                            $kq['chua_khop'] !== [] ? 'Chưa khớp danh sách vận đơn: '.count($kq['chua_khop']) : null,
                            $kq['trung'] !== [] ? 'Đã nhận trước đó: '.count($kq['trung']) : null,
                            $kq['sai'] !== [] ? 'Sai định dạng: '.count($kq['sai']) : null,
                            $kq['lap'] !== [] ? 'Lặp: '.count($kq['lap']) : null,
                        ])) ?: null)
                        ->status($loi === 0 ? 'success' : 'warning')->persistent($loi > 0)->send();
                    $this->flushCachedTableRecords();
                })),
            Action::make('nhapSheet')->label('Nhập từ sheet Bom-Hủy')->icon(Heroicon::OutlinedArrowUpTray)->color('gray')
                ->visible(fn (): bool => $this->tab === 'ban-hoan')
                ->modalHeading('Nhập từ sheet Bom-Hủy')
                ->modalDescription('Trên Google Sheets mở tab Bom-Hủy, bấm Tệp → Tải xuống → Giá trị được phân tách bằng dấu phẩy (.csv), rồi chọn file đó ở đây. Giờ bắn trên sheet được giữ nguyên.')
                ->modalSubmitActionLabel('Nhập')
                ->schema([
                    FileUpload::make('file')->label('File .csv của tab Bom-Hủy')
                        ->acceptedFileTypes(['text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel'])
                        ->maxSize(5120)->storeFiles(false)->required()->live()
                        ->validationMessages([
                            'required' => 'Chọn file .csv tải từ tab Bom-Hủy.',
                            'mimetypes' => 'File này không phải .csv. Trên Google Sheets chọn Tải xuống → .csv.',
                            'max' => 'File quá lớn (tối đa 5 MB).',
                        ]),
                    Text::make(fn (Get $get): HtmlString => self::xemTruocSheet($get('file')))
                        ->visible(fn (Get $get): bool => self::tepTam($get('file')) !== null),
                ])
                ->action(fn (array $data, Action $action) => $this->chay($action, function () use ($data): void {
                    try {
                        $kq = HoanHang::nhapSheetBomHuy(SheetBomHuy::doc((string) $data['file']->getRealPath()), ghi: true);
                    } finally {
                        $data['file']->delete();
                    }

                    Notification::make()->title('Đã nhập '.self::so($kq['nhap']).' mã từ sheet Bom-Hủy')
                        ->body(new HtmlString(self::tomTatNhapSheet($kq, daNhap: true)))
                        ->status($kq['nhap'] > 0 ? 'success' : 'warning')->persistent()->send();
                })),
            Action::make('baoDangHoan')->label('Báo đang hoàn')->icon(Heroicon::OutlinedArrowUturnLeft)->color('gray')
                ->visible(fn (): bool => $this->tab === 'kien-ve')
                ->modalHeading('Sàn báo mã đang hoàn về')
                ->schema([
                    TextInput::make('ma')->label('Mã vận đơn')->required()->maxLength(40),
                    Select::make('loai')->label('Loại kiện')->options(HoanHang::LOAI_KIEN)->native(false)->default('bom')->required(),
                    Repeater::make('du_kien')->label('Hàng dự kiến nhận lại')
                        ->table([TableColumn::make('Sản phẩm'), TableColumn::make('Số lượng')])
                        ->schema([
                            Select::make('sp')->options(DanhMuc::chon())->native(false)->searchable()->required(),
                            TextInput::make('so')->numeric()->minValue(1)->maxValue(1000)->default(1)->required(),
                        ])->defaultItems(0)->addActionLabel('Thêm sản phẩm'),
                ])
                ->action(fn (array $data, Action $action) => $this->chay($action, function () use ($data): void {
                    $du = collect($data['du_kien'] ?? [])->mapWithKeys(fn (array $d): array => [(string) $d['sp'] => (int) $d['so']])->all();
                    HoanHang::baoDangHoan($data['ma'], $data['loai'], $du);
                    Notification::make()->title('Đã báo đang hoàn')->success()->send();
                    $this->flushCachedTableRecords();
                })),
            Action::make('kiemHang')->label('Kiểm hàng')->icon(Heroicon::OutlinedClipboardDocumentCheck)
                ->visible(fn (): bool => $this->tab === 'kien-ve')
                ->modalHeading('Kiểm hàng')->modalWidth('5xl')
                ->fillForm(fn (): array => ['khu' => 'A', 'kien' => [], 'dong' => self::dongMacDinh([])])
                ->schema(fn (): array => $this->bieuMauKiem())
                ->action(fn (array $data, Action $action) => $this->chay($action, fn () => $this->ghiKiem($data))),
            Action::make('taoHoSo')->label('Tạo hồ sơ')->icon(Heroicon::OutlinedPlus)
                ->visible(fn (): bool => $this->tab === 'ho-so' && Quyen::co('sua_ho_so'))
                ->modalHeading('Tạo hồ sơ trả hàng')
                ->fillForm(fn (): array => ['san' => 'TikTok', 'shop' => HoanHang::SHOP[0], 'san_pham' => [['sp' => null, 'so' => 1]]])
                ->schema(fn (): array => array_slice($this->bieuMauHoSo(), 0, -1))
                ->action(fn (array $data, Action $action) => $this->chay($action, function () use ($data): void {
                    $id = HoanHang::taoHoSo($this->duLieuHoSo($data));
                    Notification::make()->title("Đã tạo hồ sơ {$id}")->success()->send();
                    $this->flushCachedTableRecords();
                })),
        ];
    }

    /** Chạy một thao tác của kho: lỗi nghiệp vụ hiện thành thông báo đỏ và giữ cửa sổ mở. */
    private static function tepTam(mixed $trangThai): ?TemporaryUploadedFile
    {
        $tep = is_array($trangThai) ? (array_values($trangThai)[0] ?? null) : $trangThai;

        return $tep instanceof TemporaryUploadedFile ? $tep : null;
    }

    /** Xem trước khi nhập: đọc file vừa chọn và chạy thử trên bản sao kho, chưa lưu gì. */
    private static function xemTruocSheet(mixed $trangThai): HtmlString
    {
        $tep = self::tepTam($trangThai);

        try {
            $kq = HoanHang::nhapSheetBomHuy(SheetBomHuy::doc((string) $tep?->getRealPath()));
        } catch (LoiNghiepVu $e) {
            return new HtmlString('<p style="color:var(--danger-600);font-size:.875rem">'.e($e->getMessage()).'</p>');
        }

        return new HtmlString('<div style="font-size:.875rem;display:grid;gap:.25rem">'.self::tomTatNhapSheet($kq, daNhap: false).'</div>');
    }

    /** @param  array<string, mixed>  $kq  kết quả HoanHang::nhapSheetBomHuy() */
    private static function tomTatNhapSheet(array $kq, bool $daNhap): string
    {
        $gio = fn (?string $luc): string => $luc === null ? '' : Carbon::parse($luc)->format('d/m/Y H:i');
        $loai = collect($kq['loai'])->filter()->map(fn (int $so, string $k): string => HoanHang::LOAI_KIEN[$k].' '.self::so($so))->implode(', ');
        $boQua = array_filter([
            $kq['da_co'] > 0 ? self::so($kq['da_co']).' mã đã bắn trên web' : null,
            $kq['ngoai_web'] > 0 ? self::so($kq['ngoai_web']).' mã không có trong danh sách vận đơn của web (đơn cũ hoặc đơn web chưa có)' : null,
            $kq['sai'] > 0 ? self::so($kq['sai']).' mã sai định dạng ('.e(implode(', ', $kq['vi_du_sai'])).')' : null,
            $kq['lap'] > 0 ? self::so($kq['lap']).' mã lặp trong file' : null,
        ]);

        return implode('', array_filter([
            '<p>File có '.self::so($kq['tong']).' mã.</p>',
            '<p><strong>'.($daNhap ? 'Đã nhập' : 'Sẽ nhập').' '.self::so($kq['nhap']).' mã</strong>'
                .($kq['nhap'] > 0 ? ': '.e($loai).', giờ bắn '.$gio($kq['tu']).' – '.$gio($kq['den']) : '').'.</p>',
            $kq['nhan_cho_ve'] > 0 ? '<p>Trong đó '.self::so($kq['nhan_cho_ve']).' kiện "Chờ về" được nhận.</p>' : null,
            $kq['khong_gio'] > 0 ? '<p>'.self::so($kq['khong_gio']).' mã không có giờ trên sheet, lấy giờ lúc nhập.</p>' : null,
            $boQua !== [] ? '<p>Bỏ qua:</p><ul style="list-style:disc;padding-inline-start:1.25rem">'.implode('', array_map(fn (string $o): string => '<li>'.$o.'</li>', $boQua)).'</ul>' : null,
        ]));
    }

    private static function so(int $so): string
    {
        return number_format($so, 0, ',', '.');
    }

    private function chay(Action $action, Closure $viec): void
    {
        try {
            $viec();
        } catch (LoiNghiepVu $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
            $action->halt();
        }

        $this->flushCachedTableRecords();
        $this->dispatch(HangHoanSoLieu::SU_KIEN_LAM_MOI);
    }
}
