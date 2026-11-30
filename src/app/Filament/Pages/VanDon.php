<?php

namespace App\Filament\Pages;

use App\Support\DuLieuMau;
use BackedEnum;
use Filament\Actions\Action;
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

    protected static ?string $title = 'Vận đơn · 27/11';

    protected static ?string $slug = 'van-don';

    public function getSubheading(): string
    {
        return 'Mã vận đơn từng đơn vị vận chuyển · xác nhận khi nhận bàn giao từ ĐVVC';
    }

    /** khóa tab => tên đơn vị vận chuyển hoặc loại đơn. Hai tab cuối chỉ có mã khai tay. */
    private const DON_VI = [
        'spx' => 'SHOPEE EX',
        'jt' => 'J&T',
        'best' => 'BEST',
        'hoa-toc' => 'Giao hàng nhanh · Hoả tốc',
        'ngoai-san' => 'Đơn ngoài sàn',
    ];

    /** Lý do ở "Hàng ngoài file" => tab nhận mã. Lý do khác (quà, bù hàng) không sinh dòng mới. */
    private const TAB_THEO_LY_DO = ['Đơn hỏa tốc' => 'hoa-toc', 'Đơn ngoài sàn' => 'ngoai-san'];

    /** Định dạng theo mẫu mã giả của bản phác thảo. Định dạng thật cần chốt với kho. */
    private const DINH_DANG = [
        '/^SPXVN\d{7}M$/',
        '/^8[56]\d{11}M$/',
        '/^TTVN\d{8}M$/',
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

    /** Mã mẫu, cộng mã hoả tốc và ngoài sàn đã khai khi xác nhận phiếu xuất. */
    public static function danhSach(): array
    {
        $ds = DuLieuMau::vanDon();
        $phieu = PhienInDon::phieuXuat();

        foreach ($phieu['ngoai_file'] ?? [] as $dong) {
            $tab = self::TAB_THEO_LY_DO[$dong['ly_do']] ?? null;
            $ma = self::chuanHoaMa($dong['ma_van_don'] ?? null);

            // Một đơn nhiều sản phẩm được khai nhiều dòng cùng mã: chỉ lấy một lần.
            if ($tab === null || $ma === '' || isset($ds[$ma])) {
                continue;
            }

            $ds[$ma] = [
                'ma' => $ma,
                'don_vi' => self::DON_VI[$tab],
                'kenh' => $tab === 'ngoai-san' ? 'Ngoài sàn' : '—',
                'phien' => 'Phiên 1',
                'gio_them' => $phieu['luc'],
                'trang_thai' => 'Khai tay',
            ];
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

    public function content(Schema $schema): Schema
    {
        $dem = collect(self::danhSach())->countBy('don_vi');

        $tabs = ['tat-ca' => Tab::make('Tất cả')->badge($dem->sum())];

        foreach (self::DON_VI as $khoa => $ten) {
            $tabs[$khoa] = Tab::make($ten)->badge($dem[$ten] ?? 0);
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

                $dong = collect(self::danhSach())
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
            Action::make('danMa')
                ->label('Dán mã hàng loạt')
                ->icon(Heroicon::OutlinedClipboardDocumentList)
                ->modalDescription('Web báo mã trùng và mã sai định dạng. Bản phác thảo không lưu mã.')
                ->modalSubmitActionLabel('Kiểm tra mã')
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

                    $coLoi = $kq['trung'] !== [] || $kq['lap'] !== [] || $kq['sai'] !== [];

                    Notification::make()
                        ->title("Đã kiểm {$kq['tong']} mã dán vào")
                        ->body(implode('<br>', [
                            self::dongBaoCao('Mã mới hợp lệ', $kq['moi']),
                            self::dongBaoCao('Trùng với danh sách', $kq['trung']),
                            self::dongBaoCao('Lặp trong nội dung dán', $kq['lap']),
                            self::dongBaoCao('Sai định dạng', $kq['sai']),
                            'Bản phác thảo: chưa lưu mã nào.',
                        ]))
                        ->status($coLoi ? 'warning' : 'success')
                        ->persistent()
                        ->send();
                }),
        ];
    }
}
