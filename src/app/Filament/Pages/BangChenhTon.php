<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\TomTatBangChenh;
use App\Support\DuLieuMau;
use App\Support\VaiTro;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use UnitEnum;

class BangChenhTon extends Page implements HasTable
{
    use InteractsWithTable;

    /** Ngưỡng làm nổi bật của bản mẫu, chưa phải quy tắc đã chốt. */
    public const NGUONG_CHENH_LON = 5;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPresentationChartBar;

    protected static string|UnitEnum|null $navigationGroup = 'Kho và kiểm kho';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Bảng chênh tồn';

    protected static ?string $title = 'Bảng chênh tồn · đợt kiểm 25/11';

    protected static ?string $slug = 'bang-chenh';

    public static function canAccess(): bool
    {
        return VaiTro::laAdmin();
    }

    public function getSubheading(): string
    {
        $dotMoi = session('qt_kiem.dot_moi');

        return (self::daChot() ? 'Đã chốt' : 'Chưa chốt').($dotMoi ? " · đã mở thêm {$dotMoi['ten']}" : '')
            .' · so tồn sổ với thực đếm · yêu cầu đếm lại hoặc điều chỉnh nếu chênh';
    }

    protected function getHeaderWidgets(): array
    {
        return [TomTatBangChenh::class];
    }

    public static function daChot(): bool
    {
        return (bool) session('qt_kiem.da_chot', false);
    }

    public static function ketQua(int $chenh): string
    {
        return $chenh > 0 ? 'DƯ' : ($chenh < 0 ? 'THIẾU' : 'ĐỦ');
    }

    public static function nhanChenh(int $chenh): string
    {
        return $chenh === 0 ? 'ĐỦ' : self::ketQua($chenh).' '.abs($chenh);
    }

    public static function mauChenh(int $chenh): string
    {
        return $chenh > 0 ? 'warning' : ($chenh < 0 ? 'danger' : 'success');
    }

    public static function chenhLon(int $chenh): bool
    {
        return abs($chenh) >= self::NGUONG_CHENH_LON;
    }

    public static function dong(): Collection
    {
        $demLai = session('qt_kiem.dem_lai', []);
        $lyDo = session('qt_kiem.ly_do', []);
        $deXuat = DuyetDieuChinh::deXuat()
            ->where('nguon', DuyetDieuChinh::DOT_KIEM_HIEN_TAI)
            ->keyBy('khoa');

        return collect(DuLieuMau::kiem2511())->map(function (array $r, string $khoa) use ($demLai, $lyDo, $deXuat): array {
            $yeuCau = $demLai[$khoa] ?? null;
            $dx = $deXuat[$khoa] ?? null;
            $ghi = $lyDo[$khoa] ?? null;

            $trangThai = match (true) {
                $yeuCau !== null && ! $yeuCau['da_nop'] => 'Đang đếm lại',
                ($dx['trang_thai'] ?? null) === 'Đã duyệt' => 'Đã duyệt điều chỉnh',
                $r['chenh'] === 0 => 'Khớp',
                ($dx['trang_thai'] ?? null) === 'Chờ duyệt' => 'Chờ duyệt điều chỉnh',
                $ghi !== null => 'Đã ghi lý do',
                $yeuCau !== null => 'Đã nộp đếm lại',
                default => 'Chờ xử lý',
            };

            $ghiChu = match (true) {
                $trangThai === 'Đang đếm lại' => 'Khu '.implode(', ', $yeuCau['khu']).' · '.$yeuCau['nguoi'],
                in_array($trangThai, ['Chờ duyệt điều chỉnh', 'Đã duyệt điều chỉnh'], true) => $dx['ma'],
                $trangThai === 'Đã ghi lý do' => $ghi['loai'],
                $trangThai === 'Đã nộp đếm lại' => 'Bản mẫu giữ nguyên số cũ',
                default => null,
            };

            return $r + [
                'thay_doi' => $r['lan_truoc'] === null ? null : $r['chenh'] - $r['lan_truoc'],
                'trang_thai' => $trangThai,
                'ghi_chu_trang_thai' => $ghiChu,
            ];
        });
    }

    /** @return array<string, array{ten: string, dat: bool, chi_tiet: string}> */
    public static function dieuKienChot(): array
    {
        $dangCho = collect(session('qt_kiem.dem_lai', []))->where('da_nop', false);
        $khuCho = $dangCho->pluck('khu')->flatten()->unique()->sort()->values();
        $phieuOk = (bool) session('qt_kiem.phieu_ok', false);
        $chuyenOk = (bool) session('qt_kiem.chuyen_ok', false);

        return [
            'khu' => [
                'ten' => 'Mọi khu đã nộp số đếm',
                'dat' => $khuCho->isEmpty(),
                'chi_tiet' => $khuCho->isEmpty()
                    ? 'Đủ 6 khu, từ A đến F'
                    : 'Đang chờ đếm lại ở khu '.$khuCho->implode(', '),
            ],
            'phieu' => [
                'ten' => 'Phiếu xuất đã xác nhận',
                'dat' => $phieuOk,
                'chi_tiet' => $phieuOk
                    ? 'Không còn phiếu xuất nháp'
                    : 'Còn 1 phiếu nháp: xuất bổ sung 25/11 lúc 18:41 (đơn không hiện quà)',
            ],
            'chuyen' => [
                'ten' => 'Chuyển khu đủ hai đầu',
                'dat' => $chuyenOk,
                'chi_tiet' => $chuyenOk
                    ? 'Mọi lượt chuyển có đủ khu đi và khu đến'
                    : 'Xịt 40ml: đã ghi ra khỏi khu D, chưa ghi vào khu A',
            ],
        ];
    }

    /** Ba ô trạng thái điều kiện chốt, dùng cả trên trang và trong modal chốt. */
    protected static function oDieuKien(string $tienTo): array
    {
        return collect(['khu', 'phieu', 'chuyen'])->map(fn (string $k): TextEntry => TextEntry::make("{$tienTo}_{$k}")
            ->label(fn (): string => self::dieuKienChot()[$k]['ten'])
            ->state(fn (): string => self::dieuKienChot()[$k]['dat'] ? 'Đạt' : 'Chưa đạt')
            ->badge()
            ->color(fn (): string => self::dieuKienChot()[$k]['dat'] ? 'success' : 'danger')
            ->icon(fn (): Heroicon => self::dieuKienChot()[$k]['dat'] ? Heroicon::OutlinedCheck : Heroicon::OutlinedXMark)
            ->belowContent(fn (): string => self::dieuKienChot()[$k]['chi_tiet']))
            ->all();
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Điều kiện chốt đợt kiểm')
                ->schema(self::oDieuKien('trang'))
                ->columns(['default' => 1, 'md' => 3])
                ->compact()
                ->collapsed(),
            EmbeddedTable::make(),
        ]);
    }

    public function table(Table $table): Table
    {
        $dauSo = fn (int $state): string => DuyetDieuChinh::dauSo($state);
        // Không có bản build giao diện riêng nên tô nền dòng chênh lớn bằng style trực tiếp trên ô.
        $nenNoiBat = fn (array $record): array => self::chenhLon($record['chenh'])
            ? ['style' => 'background-color: rgba(239, 68, 68, .10)']
            : [];

        return $table
            ->records(function (array $filters, ?string $search, ?string $sortColumn, ?string $sortDirection): array {
                $dong = self::dong();

                if (filled($ketQua = $filters['ket_qua']['value'] ?? null)) {
                    $dong = $dong->filter(fn (array $r): bool => self::ketQua($r['chenh']) === $ketQua);
                }

                if ($filters['chi_lon']['isActive'] ?? false) {
                    $dong = $dong->filter(fn (array $r): bool => self::chenhLon($r['chenh']));
                }

                if (filled($search)) {
                    $tim = Str::lower($search);
                    $dong = $dong->filter(fn (array $r): bool => str_contains(Str::lower($r['san_pham']), $tim));
                }

                // Mặc định: chênh lớn nhất lên đầu.
                return (filled($sortColumn)
                    ? $dong->sortBy($sortColumn, SORT_REGULAR, $sortDirection === 'desc')
                    : $dong->sortByDesc(fn (array $r): int => abs($r['chenh'])))
                    ->all();
            })
            ->searchable()
            ->columns([
                TextColumn::make('san_pham')->label('Sản phẩm')->sortable()
                    ->weight(fn (array $record): string => self::chenhLon($record['chenh']) ? 'bold' : 'medium')
                    ->icon(fn (array $record): ?Heroicon => self::chenhLon($record['chenh']) ? Heroicon::OutlinedExclamationTriangle : null)
                    ->iconColor('danger')
                    ->extraCellAttributes($nenNoiBat),
                TextColumn::make('ton_so')->label('Tồn sổ')->numeric()->alignEnd()->sortable()
                    ->extraCellAttributes($nenNoiBat),
                TextColumn::make('thuc_dem')->label('Thực đếm')->numeric()->alignEnd()->sortable()
                    ->extraCellAttributes($nenNoiBat),
                TextColumn::make('chenh')->label('Chênh')->badge()->alignCenter()->sortable()
                    ->formatStateUsing(fn (int $state): string => self::nhanChenh($state))
                    ->color(fn (int $state): string => self::mauChenh($state))
                    ->extraCellAttributes($nenNoiBat),
                TextColumn::make('lan_truoc')->label('Chênh lần trước')->wrapHeader()->alignCenter()
                    ->formatStateUsing($dauSo)->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->extraCellAttributes($nenNoiBat),
                TextColumn::make('thay_doi')->label('Thay đổi')->alignCenter()->sortable()
                    ->formatStateUsing($dauSo)->placeholder('—')
                    ->weight(fn (?int $state): string => abs((int) $state) >= self::NGUONG_CHENH_LON ? 'bold' : 'normal')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->extraCellAttributes($nenNoiBat),
                TextColumn::make('trang_thai')->label('Trạng thái')->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'Khớp', 'Đã duyệt điều chỉnh' => 'success',
                        'Chờ duyệt điều chỉnh', 'Đã ghi lý do' => 'warning',
                        'Đang đếm lại', 'Đã nộp đếm lại' => 'info',
                        default => 'danger',
                    })
                    ->tooltip(fn (array $record): ?string => $record['ghi_chu_trang_thai'])
                    ->extraCellAttributes($nenNoiBat),
            ])
            ->filters([
                SelectFilter::make('ket_qua')->label('Kết quả')->options(['DƯ' => 'DƯ', 'THIẾU' => 'THIẾU', 'ĐỦ' => 'ĐỦ']),
                Filter::make('chi_lon')->label('Chỉ hiện dòng chênh lớn (từ '.self::NGUONG_CHENH_LON.' trở lên)')->toggle(),
            ])
            ->recordActions([
                $this->chiTietTheoKhu(),
                ActionGroup::make([
                    $this->yeuCauDemLai(),
                    $this->ghiLyDo(),
                ]),
            ])
            ->paginated(false);
    }

    protected function chiTietTheoKhu(): Action
    {
        return Action::make('chiTietKhu')
            ->label('Chi tiết theo khu')
            ->color('gray')
            ->visible(fn (): bool => VaiTro::laAdmin())
            ->modalHeading(fn (array $record): string => 'Chi tiết theo khu · '.$record['san_pham'])
            ->modalDescription(fn (array $record): ?string => $record['khoa'] === 'g330'
                ? 'Ô khu A trên phiếu giấy bị viết đè nên đọc chưa chắc. Một chữ số này không đủ giải thích mức chênh.'
                : null)
            ->schema(function (array $record): array {
                $soTheoKhu = collect($record['khu'])->map(fn (int $so, string $khu): array => [
                    'khu' => strlen($khu) === 1 ? "Khu {$khu}" : $khu,
                    'so' => $so,
                ])->values()->all();

                $giaoDich = collect(DuLieuMau::soKho())
                    ->where('san_pham', $record['san_pham'])
                    ->map(fn (array $g): array => [
                        'luc' => "{$g['ngay']} {$g['gio']}",
                        'loai' => $g['loai'],
                        'so' => DuyetDieuChinh::dauSo($g['so_luong']),
                        'khu' => ($g['tu_khu'] ?? '—').' → '.($g['den_khu'] ?? '—'),
                    ])->values()->all();

                return [
                    RepeatableEntry::make('so_theo_khu')
                        ->label('Số đếm từng khu (khu A đã trừ phần lấy ra sau khi đếm)')
                        ->state($soTheoKhu)
                        ->table([
                            TableColumn::make('Khu'),
                            TableColumn::make('Số đếm')->alignment(Alignment::End),
                        ])
                        ->schema([
                            TextEntry::make('khu'),
                            TextEntry::make('so')->numeric()->alignEnd(),
                        ]),
                    Grid::make(3)->schema([
                        TextEntry::make('tong_dem')->label('Thực đếm')->state($record['thuc_dem'])->numeric()->weight('bold'),
                        TextEntry::make('tong_so')->label('Tồn sổ')->state($record['ton_so'])->numeric()->weight('bold'),
                        TextEntry::make('tong_chenh')->label('Chênh')->state(self::nhanChenh($record['chenh']))
                            ->badge()->color(self::mauChenh($record['chenh'])),
                    ]),
                    $giaoDich === []
                        ? Text::make('Sổ kho mẫu chưa có giao dịch của sản phẩm này.')
                        : RepeatableEntry::make('giao_dich')
                            ->label('Giao dịch trong sổ kho mẫu')
                            ->state($giaoDich)
                            ->table([
                                TableColumn::make('Lúc ghi'),
                                TableColumn::make('Loại'),
                                TableColumn::make('Số lượng')->alignment(Alignment::End),
                                TableColumn::make('Khu đi → đến'),
                            ])
                            ->schema([
                                TextEntry::make('luc'),
                                TextEntry::make('loai'),
                                TextEntry::make('so')->alignEnd(),
                                TextEntry::make('khu'),
                            ]),
                ];
            })
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Đóng');
    }

    protected function yeuCauDemLai(): Action
    {
        return Action::make('yeuCauDemLai')
            ->label('Yêu cầu đếm lại')
            ->icon(Heroicon::OutlinedArrowPath)
            ->visible(fn (array $record): bool => VaiTro::laAdmin()
                && ! self::daChot()
                && $record['chenh'] !== 0
                && ! in_array($record['trang_thai'], ['Đang đếm lại', 'Đã duyệt điều chỉnh'], true))
            ->modalHeading(fn (array $record): string => 'Yêu cầu đếm lại · '.$record['san_pham'])
            ->modalDescription('Đếm mù: người đếm lại chỉ thấy tên sản phẩm và khu cần đếm, không thấy tồn sổ, số đã đếm hay mức chênh. Lần đếm mới được lưu thêm, không ghi đè lần cũ.')
            ->modalSubmitActionLabel('Gửi yêu cầu')
            ->schema(fn (array $record): array => [
                CheckboxList::make('khu')
                    ->label('Khu cần đếm lại')
                    ->required()
                    ->columns(3)
                    ->options(collect(DuLieuMau::khu())
                        ->filter(fn (array $k): bool => in_array($record['khoa'], $k['san_pham'], true))
                        ->map(fn (array $k): string => $k['ten'])
                        ->all()),
                Select::make('nguoi')
                    ->label('Người đếm lại')
                    ->required()
                    ->native(false)
                    ->options(['NV Kho 1' => 'NV Kho 1', 'NV Kho 2' => 'NV Kho 2']),
                Text::make("Phiếu người đếm nhận được chỉ ghi: Đếm lại {$record['san_pham']} ở các khu đã chọn. Không kèm lời nhắn tự do để tránh lộ số."),
            ])
            ->action(function (array $data, array $record): void {
                $khu = array_values($data['khu']);
                session()->put("qt_kiem.dem_lai.{$record['khoa']}", ['khu' => $khu, 'nguoi' => $data['nguoi'], 'da_nop' => false]);
                $this->flushCachedTableRecords();
                Notification::make()->title('Đã gửi yêu cầu đếm lại (chỉ lưu tạm để xem thử)')->success()->send();
            });
    }

    protected function ghiLyDo(): Action
    {
        return Action::make('ghiLyDo')
            ->label('Ghi lý do')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->visible(fn (array $record): bool => VaiTro::laAdmin()
                && ! self::daChot()
                && in_array($record['trang_thai'], ['Chờ xử lý', 'Đã nộp đếm lại'], true))
            ->modalHeading(fn (array $record): string => "Ghi lý do · {$record['san_pham']} · ".self::nhanChenh($record['chenh']))
            ->modalDescription('Ghi lý do không đổi tồn sổ. Muốn đổi tồn phải có đề xuất điều chỉnh được duyệt.')
            ->schema([
                Select::make('loai')->label('Lý do')->required()->native(false)->options(
                    collect([
                        'Đếm sai',
                        'Đếm trùng hoặc bỏ sót khu',
                        'Hàng di chuyển giữa lúc đếm và mốc chốt',
                        'Phiếu xuất ghi thiếu hoặc thừa',
                        'Chuyển khu thiếu một đầu',
                        'Chưa rõ nguyên nhân',
                        'Khác',
                    ])->mapWithKeys(fn (string $s): array => [$s => $s])->all(),
                ),
                Textarea::make('ghi_chu')->label('Ghi chú')->rows(2)
                    ->helperText('Bắt buộc khi chọn "Khác".')
                    ->requiredIf('loai', 'Khác'),
            ])
            ->action(function (array $data, array $record): void {
                session()->put("qt_kiem.ly_do.{$record['khoa']}", ['loai' => $data['loai'], 'ghi_chu' => $data['ghi_chu'] ?? null]);
                LichSuSua::ghi('Đợt kiểm', "{$record['san_pham']} · đợt 25/11", 'Lý do chênh', 'Chưa có', $data['loai'], filled($data['ghi_chu'] ?? null) ? $data['ghi_chu'] : 'Ghi lý do trên bảng chênh');
                $this->flushCachedTableRecords();
                Notification::make()->title('Đã ghi lý do (chỉ lưu tạm để xem thử)')->success()->send();
            });
    }

    protected function getHeaderActions(): array
    {
        return [
            ActionGroup::make([
                Action::make('giaLapDuDieuKien')
                    ->label('Giả lập đủ điều kiện chốt')
                    ->icon(Heroicon::OutlinedPlayCircle)
                    ->visible(fn (): bool => VaiTro::laAdmin())
                    ->action(function (): void {
                        session()->put('qt_kiem.phieu_ok', true);
                        session()->put('qt_kiem.chuyen_ok', true);
                        foreach (array_keys(session('qt_kiem.dem_lai', [])) as $khoa) {
                            session()->put("qt_kiem.dem_lai.{$khoa}.da_nop", true);
                        }
                        $this->flushCachedTableRecords();
                        Notification::make()->title('Đã giả lập: ba điều kiện đều đạt')->info()->send();
                    }),
                Action::make('lamLai')
                    ->label('Làm lại bản mẫu')
                    ->iconButton()
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->tooltip('Làm lại bản mẫu')
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->visible(fn (): bool => VaiTro::laAdmin())
                    ->action(function (): void {
                        session()->forget('qt_kiem');
                        $this->resetTable();
                    }),
            ])->label('Xem thử')->button()->color('gray'),
            Action::make('moDotKiem')
                ->label('Mở đợt kiểm')
                ->icon(Heroicon::OutlinedPlus)
                ->color('gray')
                ->visible(fn (): bool => VaiTro::laAdmin() && ! session()->has('qt_kiem.dot_moi'))
                ->modalDescription('Mỗi khu có giờ đếm riêng, cả đợt dùng chung một mốc chốt. Hàng di chuyển giữa lúc đếm và mốc chốt phải được ghi cho mọi khu, cả hai chiều.')
                ->modalSubmitActionLabel('Mở đợt')
                ->schema([
                    TextInput::make('ten')->label('Tên đợt')->required()->maxLength(60)->default('Đợt kiểm 27/11'),
                    TimePicker::make('moc')->label('Mốc chốt chung')->required()->seconds(false)->default('18:00'),
                    CheckboxList::make('khu')->label('Khu tham gia')->required()->columns(3)
                        ->options(collect(DuLieuMau::khu())->map(fn (array $k): string => $k['ten'])->all())
                        ->default(array_keys(DuLieuMau::khu())),
                ])
                ->action(function (array $data): void {
                    session()->put('qt_kiem.dot_moi', ['ten' => $data['ten'], 'moc' => substr((string) $data['moc'], 0, 5)]);
                    Notification::make()
                        ->title("Đã mở {$data['ten']} (bản mẫu)")
                        ->body('Bảng bên dưới vẫn là số của đợt 25/11.')
                        ->success()
                        ->send();
                }),
            Action::make('chotDotKiem')
                ->label('Chốt đợt kiểm')
                ->icon(Heroicon::OutlinedLockClosed)
                ->visible(fn (): bool => VaiTro::laAdmin() && ! self::daChot())
                ->modalHeading('Chốt đợt kiểm 25/11')
                ->modalDescription(function (): string {
                    $chuaDat = collect(self::dieuKienChot())->where('dat', false)->count();

                    return $chuaDat > 0
                        ? "Chưa chốt được: còn {$chuaDat} trong 3 điều kiện chưa đạt."
                        : 'Cả 3 điều kiện đã đạt. Sau khi chốt, số đếm của đợt này bị khoá. Tồn sổ không đổi.';
                })
                ->schema(self::oDieuKien('modal'))
                ->modalSubmitActionLabel('Chốt đợt kiểm')
                ->action(function (Action $action): void {
                    $chuaDat = collect(self::dieuKienChot())->where('dat', false);

                    if ($chuaDat->isNotEmpty()) {
                        Notification::make()
                            ->title("Chưa chốt được: còn {$chuaDat->count()} điều kiện chưa đạt")
                            ->body($chuaDat->map(fn (array $d): string => "{$d['ten']}: {$d['chi_tiet']}")->implode('. '))
                            ->danger()
                            ->persistent()
                            ->send();
                        $action->halt();
                    }

                    session()->put('qt_kiem.da_chot', true);
                    LichSuSua::ghi('Đợt kiểm', 'Đợt kiểm 25/11', 'Trạng thái', 'Chưa chốt', 'Đã chốt', 'Đủ 3 điều kiện chốt');
                    $this->flushCachedTableRecords();
                    Notification::make()->title('Đã chốt đợt kiểm 25/11 (bản mẫu)')->success()->send();
                }),
        ];
    }
}
