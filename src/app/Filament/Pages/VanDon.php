<?php

namespace App\Filament\Pages;

use App\Support\DuLieuMau;
use App\Support\Kho\DanhMuc;
use App\Support\Kho\DongHo;
use App\Support\Kho\VanDonKho;
use App\Support\SheetDonHangData;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Url;
use UnitEnum;

class VanDon extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static string|UnitEnum|null $navigationGroup = 'Làm việc hằng ngày';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Vận đơn';

    protected static ?string $slug = 'van-don';

    #[Url]
    public string $ngay = '';

    public function mount(): void
    {
        if ($this->ngay === '') {
            $this->ngay = now('Asia/Ho_Chi_Minh')->toDateString();
        }
    }

    public function getTitle(): string
    {
        $chon = $this->ngay !== '' ? $this->ngay : now('Asia/Ho_Chi_Minh')->toDateString();

        return 'Vận đơn · '.(self::cacMocNgay()[$chon] ?? DongHo::ngayNgan($chon));
    }

    public function getSubheading(): string
    {
        return 'Mã vận đơn lưu theo từng ngày · bấm "Xem ngày" ở góc trên phải để xem hôm qua hoặc 7 ngày gần nhất';
    }

    /** @return array<string, string> */
    public static function cacMocNgay(): array
    {
        $homNay = now('Asia/Ho_Chi_Minh');
        $homNayIso = $homNay->toDateString();
        $homQuaIso = $homNay->copy()->subDay()->toDateString();
        $tu7Ngay = $homNay->copy()->subDays(6)->toDateString();

        $cacNgay = collect(array_replace(VanDonKho::tatCaTho(), SheetDonHangData::vanDon()))
            ->pluck('ngay')
            ->filter()
            ->unique()
            ->sortDesc()
            ->values();

        $ds = [
            $homNayIso => 'Hôm nay ('.DongHo::ngayNgan($homNayIso).')',
            $homQuaIso => 'Hôm qua ('.DongHo::ngayNgan($homQuaIso).')',
            '7-ngay' => '7 ngày gần nhất ('.DongHo::ngayNgan($tu7Ngay).' – '.DongHo::ngayNgan($homNayIso).')',
        ];

        foreach ($cacNgay as $n) {
            if (! isset($ds[$n])) {
                $ds[$n] = 'Ngày '.DongHo::ngayNgan((string) $n);
            }
        }

        $ds['tat-ca'] = 'Toàn bộ lịch sử';

        return $ds;
    }

    /** khóa tab => tên đơn vị vận chuyển hoặc loại đơn. Hai tab cuối chỉ có mã khai tay. */
    private const DON_VI = [
        'spx' => 'SHOPEE EX',
        'jt' => 'J&T',
        'best' => 'BEST',
        'ghn' => 'GHN',
        'hoa-toc' => 'Giao hàng nhanh · Hoả tốc',
        'ngoai-san' => 'Đơn ngoài sàn',
    ];

    /** Lý do ở "Hàng ngoài file" => tab nhận mã. Lý do khác (quà, bù hàng) không sinh dòng mới. */
    private const TAB_THEO_LY_DO = ['Đơn hỏa tốc' => 'hoa-toc', 'Đơn ngoài sàn' => 'ngoai-san'];

    /** Định dạng mã vận đơn thực tế (SPX Express gồm cả đơn ngoài sàn, J&T, BEST, GHN) và mã mẫu test. */
    private const DINH_DANG = [
        '/^SPXVN[A-Z0-9]{7,15}$/',
        '/^8[56]\d{10,12}M?$/',
        '/^TTVN\d{8,12}M?$/',
        '/^GHNVN[A-Z0-9]{7,15}$/',
    ];

    #[Url(as: 'don-vi')]
    public string $donVi = 'tat-ca';

    public function updatedDonVi(): void
    {
        $this->resetPage();
    }

    public static function chuanHoaMa(?string $ma): string
    {
        return Str::upper(trim((string) $ma));
    }

    /** Mã vận đơn thực tế hôm nay (từ Sheet/DB) cộng mã hoả tốc & ngoài sàn khai tay khi xác nhận phiếu xuất. */
    public static function danhSach(): array
    {
        $homNayIso = now('Asia/Ho_Chi_Minh')->toDateString();
        $ds = self::locTheoMoc($homNayIso);
        $phieu = PhienInDon::phieuXuat();

        foreach ($phieu['ngoai_file'] ?? [] as $dong) {
            $tab = self::TAB_THEO_LY_DO[$dong['ly_do']] ?? null;
            $ma = self::chuanHoaMa($dong['ma_van_don'] ?? null);

            // Một đơn nhiều sản phẩm được khai nhiều dòng cùng mã: chỉ lấy một lần.
            if ($tab === null || $ma === '' || isset($ds[$ma])) {
                continue;
            }

            $donViTheoMa = DanhMuc::donViTheoMa($ma);
            $laSpx = $donViTheoMa === 'spx';

            $ds[$ma] = [
                'ma' => $ma,
                'don_vi' => $laSpx ? self::DON_VI['spx'] : self::DON_VI[$tab],
                'kenh' => $laSpx ? 'Shopee' : ($tab === 'ngoai-san' ? 'Ngoài sàn' : '—'),
                'phien' => 'Phiên 1',
                'gio_them' => $phieu['luc'],
                'trang_thai' => 'Khai tay',
            ];
        }

        return $ds;
    }

    /** @return array<string, array<string, mixed>> */
    private static function locTheoMoc(string $moc): array
    {
        $ds = [];
        $homNayIso = now('Asia/Ho_Chi_Minh')->toDateString();
        $tu7Ngay = now('Asia/Ho_Chi_Minh')->subDays(6)->toDateString();

        // Ưu tiên dữ liệu vận đơn thật từ file Google Sheet ĐƠN HÀNG & dữ liệu đã lưu trong DB.
        $nguon = array_replace(VanDonKho::tatCaTho(), SheetDonHangData::vanDon());

        foreach ($nguon as $ma => $d) {
            $ngay = (string) ($d['ngay'] ?? '');
            $khop = match ($moc) {
                'tat-ca' => true,
                '7-ngay' => $ngay >= $tu7Ngay && $ngay <= $homNayIso,
                default => $ngay === $moc,
            };

            if (! $khop) {
                continue;
            }

            $ds[$ma] = [
                'ma' => $ma,
                'don_vi' => DanhMuc::tenDonVi($d['don_vi']),
                'kenh' => (string) ($d['kenh'] ?? '—'),
                'phien' => $d['phien'] ? (string) $d['phien'] : '—',
                'gio_them' => DongHo::ngayNgan($ngay).' '.substr((string) ($d['them_luc'] ?? ''), 11, 5),
                'trang_thai' => VanDonKho::TRANG_THAI[$d['trang_thai'] ?? VanDonKho::DA_IN][0] ?? 'Đã in',
            ];
        }

        return $ds;
    }

    /**
     * Danh sách mã vận đơn theo mốc ngày đang chọn.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function danhSachTheoNgay(?string $chonNgay = null): array
    {
        $homNayIso = now('Asia/Ho_Chi_Minh')->toDateString();
        $moc = ($chonNgay !== null && $chonNgay !== '') ? $chonNgay : $homNayIso;

        if ($moc === $homNayIso) {
            return self::danhSach();
        }

        $ds = self::locTheoMoc($moc);

        // Gộp thêm mã hoả tốc / ngoài sàn khai tay hôm nay nếu đang xem 7 ngày hoặc toàn bộ.
        if (in_array($moc, ['7-ngay', 'tat-ca'], true)) {
            foreach (self::danhSach() as $ma => $d) {
                if (! isset($ds[$ma])) {
                    $ds[$ma] = $d;
                }
            }
        }

        return $ds;
    }

    /**
     * Kiểm mã nhập ở một dòng "Hàng ngoài file", để không có mã nào bị bỏ qua mà người nhập không biết.
     *
     * @param  array<array{ly_do?: ?string, ma_van_don?: ?string}>  $cacDong
     */
    public static function loiMaKhaiTay(string $ma, ?string $lyDo, array $cacDong): ?string
    {
        $tab = self::TAB_THEO_LY_DO[$lyDo] ?? null;
        $ma = self::chuanHoaMa($ma);

        // Quà hoặc bù hàng đi kèm đơn có sẵn thì được dùng lại mã của đơn đó.
        if ($tab === null || $ma === '') {
            return null;
        }

        if (preg_match('/[\s,;]/u', $ma) === 1) {
            return 'Mỗi dòng chỉ nhập một mã vận đơn, không có dấu cách.';
        }

        if (isset(DuLieuMau::vanDon()[$ma])) {
            return 'Mã này đã có trong danh sách vận đơn của phiên.';
        }

        foreach ($cacDong as $dong) {
            $tabKhac = self::TAB_THEO_LY_DO[$dong['ly_do'] ?? null] ?? null;

            if ($tabKhac !== null && $tabKhac !== $tab && self::chuanHoaMa($dong['ma_van_don'] ?? null) === $ma) {
                return 'Một mã không thể vừa là đơn hoả tốc vừa là đơn ngoài sàn.';
            }
        }

        return null;
    }

    /** @var array<string, Collection> Số mã theo đơn vị cho từng mốc ngày, chỉ giữ trong một request. */
    private array $demTheoNgay = [];

    /** Số mã theo đơn vị vận chuyển của mốc ngày đang chọn. */
    private function demTheoDonVi(): Collection
    {
        return $this->demTheoNgay[$this->ngay] ??= collect(self::danhSachTheoNgay($this->ngay))->countBy('don_vi');
    }

    public function content(Schema $schema): Schema
    {
        // Số trên tab tính lúc hiển thị (closure), không tính lúc dựng schema:
        // schema được giữ lại trong cùng request nên đổi ngày hoặc dán mã xong vẫn phải ra số mới ngay.
        $tabs = ['tat-ca' => Tab::make('Tất cả')->badge(fn (): int => $this->demTheoDonVi()->sum())];

        foreach (self::DON_VI as $khoa => $ten) {
            $tabs[$khoa] = Tab::make($ten)->badge(fn (): int => $this->demTheoDonVi()[$ten] ?? 0);
        }

        return $schema->components([
            Tabs::make('Đơn vị vận chuyển')
                ->livewireProperty('donVi')
                ->tabPanels(false)
                ->tabs($tabs),
            EmbeddedTable::make(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(function (?string $search, ?string $sortColumn, ?string $sortDirection, int $page, int $recordsPerPage): LengthAwarePaginator {
                $donVi = self::DON_VI[$this->donVi] ?? null;
                $tuKhoa = trim((string) $search);

                $dong = collect(self::danhSachTheoNgay($this->ngay))
                    ->when($donVi, fn (Collection $d): Collection => $d->where('don_vi', $donVi))
                    ->when($tuKhoa !== '', fn (Collection $d): Collection => $d->filter(
                        fn (array $r): bool => Str::contains($r['ma'], $tuKhoa, ignoreCase: true),
                    ))
                    ->when(filled($sortColumn), fn (Collection $d): Collection => $d->sortBy($sortColumn, SORT_STRING, $sortDirection === 'desc'));

                return new LengthAwarePaginator(
                    $dong->forPage($page, $recordsPerPage),
                    total: $dong->count(),
                    perPage: $recordsPerPage,
                    currentPage: $page,
                );
            })
            ->columns([
                TextColumn::make('ma')->label('Mã vận đơn')->weight('medium')->fontFamily('mono')->copyable()->sortable(),
                TextColumn::make('don_vi')->label('Đơn vị vận chuyển')->badge()->sortable()
                    ->color(fn (string $state): string => match ($state) {
                        'SHOPEE EX' => 'warning', 'J&T' => 'danger', 'BEST' => 'info', default => 'gray',
                    }),
                TextColumn::make('kenh')->label('Kênh')->sortable(),
                TextColumn::make('phien')->label('Phiên'),
                TextColumn::make('gio_them')->label('Giờ thêm')->sortable(),
                TextColumn::make('trang_thai')->label('Trạng thái')->badge()->color('gray'),
            ])
            ->searchable()
            ->searchPlaceholder('Tìm mã vận đơn')
            ->paginated([10, 25, 50, 100])
            ->defaultPaginationPageOption(25)
            ->emptyStateHeading(fn (): string => blank($this->getTableSearch())
                ? 'Chưa có mã vận đơn nào'
                : 'Không có mã vận đơn nào khớp')
            ->emptyStateDescription(fn (): ?string => blank($this->getTableSearch()) && in_array($this->donVi, self::TAB_THEO_LY_DO, true)
                ? 'Khai ở Phiên in đơn → Xác nhận phiếu xuất → Hàng ngoài file'
                : null);
    }

    /**
     * Phân loại khối mã dán vào. Mỗi mã chỉ rơi vào đúng một nhóm nên bốn nhóm cộng lại bằng tổng số mã.
     *
     * @return array{tong: int, moi: array<string>, trung: array<string>, lap: array<string>, sai: array<string>}
     */
    public static function phanTich(string $khoi): array
    {
        $ma = preg_split('/[\s,;]+/u', trim($khoi), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $daCo = self::danhSach();
        $daGap = [];
        $ketQua = ['tong' => count($ma), 'moi' => [], 'trung' => [], 'lap' => [], 'sai' => []];

        foreach ($ma as $goc) {
            $m = Str::upper($goc);

            if (isset($daGap[$m])) {
                $ketQua['lap'][] = $m;

                continue;
            }

            $daGap[$m] = true;

            $nhom = match (true) {
                isset($daCo[$m]) => 'trung',
                ! collect(self::DINH_DANG)->contains(fn (string $mau): bool => preg_match($mau, $m) === 1) => 'sai',
                default => 'moi',
            };

            $ketQua[$nhom][] = $m;
        }

        return $ketQua;
    }

    /** Một dòng báo cáo cho thông báo: tên nhóm, số lượng và tối đa 10 mã. */
    private static function dongBaoCao(string $nhan, array $ma): string
    {
        $dong = e($nhan).': <strong>'.count($ma).'</strong>';

        if ($ma === []) {
            return $dong;
        }

        $hien = collect($ma)->take(10)->map(fn (string $m): string => e(Str::limit($m, 30)))->implode(', ');
        $conLai = count($ma) - 10;

        return $dong.' ('.$hien.($conLai > 0 ? " và {$conLai} mã nữa" : '').')';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('chonNgay')
                ->label(fn (): string => 'Xem ngày: '.(self::cacMocNgay()[$this->ngay] ?? DongHo::ngayNgan($this->ngay)))
                ->icon(Heroicon::OutlinedCalendarDays)
                ->color('gray')
                ->modalHeading('Chọn ngày xem mã vận đơn')
                ->modalSubmitActionLabel('Xem danh sách')
                ->fillForm(fn (): array => ['ngay' => $this->ngay])
                ->schema([
                    Select::make('ngay')
                        ->label('Khoảng ngày')
                        ->options(fn (): array => self::cacMocNgay())
                        ->native(false)
                        ->required(),
                ])
                ->action(function (array $data): void {
                    $this->ngay = (string) ($data['ngay'] ?? now('Asia/Ho_Chi_Minh')->toDateString());
                    $this->demTheoNgay = [];
                    $this->resetPage();
                    $this->resetTable();
                }),
            Action::make('danMa')
                ->label('Dán mã hàng loạt')
                ->icon(Heroicon::OutlinedClipboardDocumentList)
                ->modalDescription('Dán mã vận đơn (SPXVN..., J&T, BEST, GHN). Mã hợp lệ sẽ được lưu ngay; mã SPXVN ngoài sàn tự động vào SHOPEE EX · Shopee.')
                ->modalSubmitActionLabel('Lưu mã vận đơn')
                ->schema([
                    Textarea::make('khoi')
                        ->label('Mã vận đơn')
                        ->rows(10)
                        ->maxLength(20000)
                        ->required(),
                ])
                ->action(function (array $data): void {
                    $kq = self::phanTich($data['khoi']);

                    if ($kq['tong'] === 0) {
                        Notification::make()->title('Không tìm thấy mã nào trong nội dung dán')->warning()->send();

                        return;
                    }

                    $ngayLuu = preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->ngay) === 1
                        ? $this->ngay
                        : now('Asia/Ho_Chi_Minh')->toDateString();
                    $luc = $ngayLuu.' '.now('Asia/Ho_Chi_Minh')->format('H:i');
                    $banGhiMoi = [];

                    foreach ($kq['moi'] as $m) {
                        $donVi = DanhMuc::donViTheoMa($m) ?? 'spx';
                        $kenh = DanhMuc::DON_VI[$donVi]['kenh'] ?? 'Shopee';
                        $banGhiMoi[] = VanDonKho::banGhiMoi(
                            ma: $m,
                            ngay: $ngayLuu,
                            maPhien: 'Phiên '.PhienInDon::soPhienHienTai(),
                            donVi: $donVi,
                            kenh: $kenh,
                            nguon: 'dan',
                            luc: $luc,
                        );
                    }

                    if ($banGhiMoi !== []) {
                        VanDonKho::themMa($banGhiMoi);
                        $this->demTheoNgay = [];
                        $this->resetTable();
                    }

                    $coLoi = $kq['trung'] !== [] || $kq['lap'] !== [] || $kq['sai'] !== [];

                    Notification::make()
                        ->title('Đã lưu '.count($kq['moi'])."/{$kq['tong']} mã vận đơn")
                        ->body(implode('<br>', [
                            self::dongBaoCao('Đã lưu (mới hợp lệ)', $kq['moi']),
                            self::dongBaoCao('Trùng với danh sách', $kq['trung']),
                            self::dongBaoCao('Lặp trong nội dung dán', $kq['lap']),
                            self::dongBaoCao('Sai định dạng', $kq['sai']),
                        ]))
                        ->status($coLoi ? 'warning' : 'success')
                        ->persistent($coLoi)
                        ->send();
                }),
        ];
    }
}
