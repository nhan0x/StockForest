<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\PhienInDonThongKeNgay;
use App\Support\DuLieuMau;
use App\Support\VaiTro;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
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
use Filament\Schemas\Components\Grid;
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
use Livewire\Attributes\On;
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

    public function mount(): void
    {
        self::kiemTraQuaNgayMoi();
    }

    #[On('phien-in-don-updated')]
    public function lamMoiPhien(): void
    {
        $this->resetTable();
    }

    public function getSubheading(): string
    {
        $pending = count(self::ngoaiFilePending());
        $soPhien = self::soPhienHienTai();

        return "Phiên {$soPhien} · nhấp chuột trực tiếp vào bảng thống kê để ghi thủ công · nộp phiên để chuyển sang phiên tiếp theo"
            .($pending > 0 ? " · {$pending} dòng ngoài file chờ xác nhận" : '');
    }

    private const KHOA_PHIEN = 'phieu_xuat_2711';

    private const KHOA_NGOAI_FILE = 'ngoai_file_2711';

    private const KHOA_NHAP_TAY_HIEN_TAI = 'phien_in_don_nhap_tay_hien_tai';

    private const KHOA_SO_PHIEN = 'phien_in_don_so_phien';

    private const KHOA_LICH_SU = 'phien_in_don_lich_su';

    private const KHOA_NGAY_HE_THONG = 'phien_in_don_ngay_he_thong';

    private const KHOA_DA_RESET_NGAY_MOI = 'phien_in_don_da_reset_ngay_moi';

    private const LY_DO_NGOAI_FILE = [
        'Quà không hiện' => 'Quà không hiện',
        'Bù hàng' => 'Bù hàng',
        'Đơn hỏa tốc' => 'Đơn hỏa tốc',
        'Đơn ngoài sàn' => 'Đơn ngoài sàn',
    ];

    /** Tự động reset về Phiên 1 khi bước sang ngày mới trên lịch hệ thống. */
    public static function kiemTraQuaNgayMoi(): void
    {
        $homNay = now()->toDateString();
        $ngayDaLuu = session(self::KHOA_NGAY_HE_THONG);

        if ($ngayDaLuu !== null && $ngayDaLuu !== $homNay) {
            self::resetSangNgayMoi();
        }

        if ($ngayDaLuu !== $homNay) {
            session()->put(self::KHOA_NGAY_HE_THONG, $homNay);
        }
    }

    /** Reset toàn bộ bộ đếm phiên và lịch sử phiên về Phiên 1 cho ngày mới. */
    public static function resetSangNgayMoi(): void
    {
        session()->forget([
            self::KHOA_PHIEN,
            self::KHOA_NGOAI_FILE,
            self::KHOA_NHAP_TAY_HIEN_TAI,
            self::KHOA_LICH_SU,
        ]);
        session()->put(self::KHOA_SO_PHIEN, 1);
        session()->put(self::KHOA_NGAY_HE_THONG, now()->toDateString());
        session()->put(self::KHOA_DA_RESET_NGAY_MOI, true);

        if (session()->has('doi_chieu.da_chot')) {
            session()->put('doi_chieu.da_chot', false);
        }

        if (session()->has('qt_kiem.da_chot')) {
            session()->put('qt_kiem.da_chot', false);
        }
    }

    public static function daChotNgay(): bool
    {
        return DoiChieuSalework::daChot() || BangChenhTon::daChot();
    }

    public static function soPhienHienTai(): int
    {
        self::kiemTraQuaNgayMoi();

        return max(1, (int) session(self::KHOA_SO_PHIEN, 1));
    }

    public static function maPhienHienTai(): string
    {
        return '2711-P'.self::soPhienHienTai();
    }

    /** @return list<array<string, mixed>> */
    public static function lichSuPhien(): array
    {
        self::kiemTraQuaNgayMoi();

        return session(self::KHOA_LICH_SU, []);
    }

    /** Phiếu xuất đã xác nhận (chỉ lưu tạm trong session), null nếu chưa xác nhận. */
    public static function phieuXuat(): ?array
    {
        self::kiemTraQuaNgayMoi();

        return session(self::KHOA_PHIEN);
    }

    /** Hàng ngoài file đã thêm trong ngày, chưa xác nhận phiếu. */
    public static function ngoaiFilePending(): array
    {
        self::kiemTraQuaNgayMoi();

        return session(self::KHOA_NGOAI_FILE, []);
    }

    public static function daNhapTay(): bool
    {
        self::kiemTraQuaNgayMoi();

        return ! empty(session(self::KHOA_NHAP_TAY_HIEN_TAI, []));
    }

    /** @return array<string, array<string, int>> Mã phiếu => sản phẩm => số lượng (chỉ của phiên đang mở). */
    public static function dongPhieuPhienHienTai(): array
    {
        self::kiemTraQuaNgayMoi();

        $soPhien = self::soPhienHienTai();
        $maPhien = self::maPhienHienTai();
        $nhapTay = session(self::KHOA_NHAP_TAY_HIEN_TAI, []);
        $daResetNgayMoi = (bool) session(self::KHOA_DA_RESET_NGAY_MOI, false);

        $ketQua = [];

        if ($soPhien === 1 && ! $daResetNgayMoi) {
            $thongTinMau = DuLieuMau::phieuSalework();
            foreach (DuLieuMau::dongPhieu() as $ma => $dong) {
                $kenh = $thongTinMau[$ma]['kenh'] ?? null;
                if ($kenh !== null && isset($nhapTay[$kenh])) {
                    continue;
                }
                $ketQua[$ma] = $dong;
            }
        }

        foreach (['Shopee', 'TikTok'] as $kenh) {
            if (! isset($nhapTay[$kenh])) {
                continue;
            }
            $dong = array_filter($nhapTay[$kenh]['dong'] ?? [], fn (int $sl): bool => $sl > 0);
            if ($dong === []) {
                continue;
            }
            $ma = $maPhien.'-'.strtoupper($kenh);
            $ketQua[$ma] = $dong;
        }

        return $ketQua;
    }

    /** @return array<string, array<string, mixed>> Thông tin phiếu của phiên đang mở. */
    public static function thongTinPhieuPhienHienTai(): array
    {
        self::kiemTraQuaNgayMoi();

        $soPhien = self::soPhienHienTai();
        $maPhien = self::maPhienHienTai();
        $nhapTay = session(self::KHOA_NHAP_TAY_HIEN_TAI, []);
        $daResetNgayMoi = (bool) session(self::KHOA_DA_RESET_NGAY_MOI, false);

        $ketQua = [];

        if ($soPhien === 1 && ! $daResetNgayMoi) {
            foreach (DuLieuMau::phieuSalework() as $ma => $phieu) {
                if (isset($nhapTay[$phieu['kenh']])) {
                    continue;
                }
                $ketQua[$ma] = $phieu;
            }
        }

        foreach (['Shopee', 'TikTok'] as $kenh) {
            if (! isset($nhapTay[$kenh])) {
                continue;
            }
            $dong = array_filter($nhapTay[$kenh]['dong'] ?? [], fn (int $sl): bool => $sl > 0);
            if ($dong === []) {
                continue;
            }
            $ma = $maPhien.'-'.strtoupper($kenh);
            $ketQua[$ma] = [
                'ma' => $ma,
                'ma_phien' => $maPhien,
                'kenh' => $kenh,
                'gio' => $nhapTay[$kenh]['gio'] ?? now()->format('d/m H:i'),
                'so_don' => (int) ($nhapTay[$kenh]['so_don'] ?? 0),
                'so_sp' => array_sum($dong),
                'phien' => "Phiên {$soPhien}",
                'trang_thai' => 'Ghi thủ công',
            ];
        }

        return $ketQua;
    }

    /**
     * Tổng hợp theo sản phẩm của phiên đang mở: [san_pham => ['Shopee' => int, 'TikTok' => int]].
     *
     * @return array<string, array{Shopee: int, TikTok: int}>
     */
    public static function theoSanPhamPhienHienTai(): array
    {
        $thongTin = self::thongTinPhieuPhienHienTai();
        $ketQua = [];

        foreach (DuLieuMau::sanPham() as $khoa => $sp) {
            $ketQua[$khoa] = ['Shopee' => 0, 'TikTok' => 0];
        }

        foreach (self::dongPhieuPhienHienTai() as $ma => $dong) {
            $kenh = $thongTin[$ma]['kenh'] ?? null;
            if (! in_array($kenh, ['Shopee', 'TikTok'], true)) {
                continue;
            }
            foreach ($dong as $khoa => $soLuong) {
                if (isset($ketQua[$khoa])) {
                    $ketQua[$khoa][$kenh] += (int) $soLuong;
                }
            }
        }

        return $ketQua;
    }

    /** Cập nhật trực tiếp số lượng 1 sản phẩm của 1 kênh trong phiên đang mở (ghi thủ công khi click chuột). */
    public static function capNhatSoLuongThuCong(string $sanPham, string $kenh, int $soLuong): void
    {
        self::kiemTraQuaNgayMoi();

        if (! isset(DuLieuMau::sanPham()[$sanPham]) || ! in_array($kenh, ['Shopee', 'TikTok'], true)) {
            return;
        }

        $soLuong = max(0, min(100000, $soLuong));
        $nhapTay = session(self::KHOA_NHAP_TAY_HIEN_TAI, []);

        if (! isset($nhapTay[$kenh])) {
            $hienTai = self::theoSanPhamPhienHienTai();
            $dongCu = [];
            foreach ($hienTai as $khoa => $kenhSo) {
                if (($kenhSo[$kenh] ?? 0) > 0) {
                    $dongCu[$khoa] = (int) $kenhSo[$kenh];
                }
            }
            $soDonCu = (int) collect(self::thongTinPhieuPhienHienTai())
                ->where('kenh', $kenh)
                ->sum('so_don');

            $nhapTay[$kenh] = [
                'so_don' => $soDonCu,
                'dong' => $dongCu,
                'gio' => now()->format('d/m H:i'),
            ];
        }

        if ($soLuong === 0) {
            unset($nhapTay[$kenh]['dong'][$sanPham]);
        } else {
            $nhapTay[$kenh]['dong'][$sanPham] = $soLuong;
        }

        $nhapTay[$kenh]['gio'] = now()->format('d/m H:i');
        session()->put(self::KHOA_NHAP_TAY_HIEN_TAI, $nhapTay);
    }

    /** @return array<string, array<string, int>> Mã phiếu => sản phẩm => số lượng (gộp các phiên trong ngày). */
    public static function duLieuSkill(): array
    {
        $tongHop = [];

        foreach (self::lichSuPhien() as $phienCu) {
            foreach ($phienCu['dong_phieu'] ?? [] as $ma => $dong) {
                $tongHop[$ma] = $dong;
            }
        }

        foreach (self::dongPhieuPhienHienTai() as $ma => $dong) {
            $tongHop[$ma] = $dong;
        }

        return $tongHop;
    }

    /** @return array<string, array<string, mixed>> Thông tin tất cả phiếu trong ngày (đã nộp + phiên hiện tại). */
    public static function thongTinPhieuSkill(): array
    {
        $tongHop = [];

        foreach (self::lichSuPhien() as $phienCu) {
            foreach ($phienCu['phieu'] ?? [] as $ma => $phieu) {
                $tongHop[$ma] = $phieu;
            }
        }

        foreach (self::thongTinPhieuPhienHienTai() as $ma => $phieu) {
            $tongHop[$ma] = $phieu;
        }

        return $tongHop;
    }

    /** Nộp phiên hiện tại vào lịch sử phiên và chuyển sang phiên tiếp theo. */
    public function nopPhienHienTai(): void
    {
        self::kiemTraQuaNgayMoi();

        if (self::daChotNgay()) {
            Notification::make()
                ->title('Ngày đã chốt kiểm, không thể nộp thêm phiên')
                ->warning()
                ->send();

            return;
        }

        $phieu = self::thongTinPhieuPhienHienTai();
        $dongPhieu = self::dongPhieuPhienHienTai();
        $soSanPham = (int) collect($phieu)->sum('so_sp');

        if ($soSanPham <= 0) {
            Notification::make()
                ->title('Phiên hiện tại chưa có sản phẩm nào để nộp')
                ->body('Nhấp chuột vào bảng Thống kê bên dưới để ghi số lượng trước khi nộp phiên.')
                ->warning()
                ->send();

            return;
        }

        $soPhien = self::soPhienHienTai();
        $maPhien = self::maPhienHienTai();
        $soDon = (int) collect($phieu)->sum('so_don');
        $nguon = match (true) {
            $soPhien === 1 && ! self::daNhapTay() && ! (bool) session(self::KHOA_DA_RESET_NGAY_MOI, false) => 'Skill gửi',
            $soPhien === 1 && ! (bool) session(self::KHOA_DA_RESET_NGAY_MOI, false) && count(session(self::KHOA_NHAP_TAY_HIEN_TAI, [])) < 2 => 'Skill + Ghi tay',
            default => 'Ghi thủ công',
        };

        $lichSu = self::lichSuPhien();
        $lichSu[] = [
            'so_phien' => $soPhien,
            'ma_phien' => $maPhien,
            'nguoi_nop' => VaiTro::laAdmin() ? 'Admin' : 'NV Kho 1',
            'luc_nop' => now()->format('d/m H:i'),
            'nguon' => $nguon,
            'so_don' => $soDon,
            'so_sp' => $soSanPham,
            'phieu' => $phieu,
            'dong_phieu' => $dongPhieu,
            'theo_san_pham' => self::theoSanPhamPhienHienTai(),
        ];

        $phienTiepTheo = $soPhien + 1;
        session()->put(self::KHOA_LICH_SU, $lichSu);
        session()->put(self::KHOA_SO_PHIEN, $phienTiepTheo);
        session()->forget(self::KHOA_NHAP_TAY_HIEN_TAI);

        $this->resetTable();
        $this->dispatch('phien-in-don-updated');

        Notification::make()
            ->title("Đã nộp Phiên {$soPhien} ({$maPhien}) · Chuyển sang Phiên {$phienTiepTheo}")
            ->body("{$soSanPham} sản phẩm đã được lưu vào Lịch sử phiên.")
            ->success()
            ->send();
    }

    /** Chuyển qua ngày mới và reset bộ đếm phiên về Phiên 1. */
    public function quaNgayMoi(): void
    {
        self::resetSangNgayMoi();
        $this->resetTable();
        $this->dispatch('phien-in-don-updated');

        Notification::make()
            ->title('Đã chuyển sang ngày mới · Reset về Phiên 1')
            ->success()
            ->send();
    }

    public static function tomTatSkill(): Collection
    {
        $tong = [];

        foreach (self::duLieuSkill() as $dong) {
            foreach ($dong as $sanPham => $soLuong) {
                $tong[$sanPham] = ($tong[$sanPham] ?? 0) + $soLuong;
            }
        }

        return collect($tong)
            ->map(fn (int $soLuong, string $sanPham): array => [
                'san_pham' => DuLieuMau::ten($sanPham),
                'so_luong' => $soLuong,
            ])
            ->values();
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
            View::make('filament.phien-in-don.tong-quan'),
            Callout::make('Đã chốt kiểm ngày hôm nay')
                ->description('Hết ngày chốt kiểm. Khi qua ngày mới, hệ thống tự động reset về Phiên 1 — hoặc bạn có thể nhấn "Qua ngày mới" để bắt đầu lại ngay.')
                ->info()
                ->visible(fn (): bool => self::daChotNgay()),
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
            Grid::make(['default' => 1, 'xl' => 12])
                ->schema([
                    EmbeddedTable::make()->columnSpan(['xl' => 7]),
                    View::make('filament.phien-in-don.lich-su-phien')->columnSpan(['xl' => 5]),
                ]),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading(fn (): string => 'Phiên '.self::soPhienHienTai().' · '.self::maPhienHienTai())
            ->description(function (): string {
                $phieu = collect(self::thongTinPhieuPhienHienTai());
                $soDon = $phieu->sum('so_don');
                $soSanPham = $phieu->sum('so_sp');

                if ($soSanPham === 0) {
                    return 'Chưa có dữ liệu · Nhấp chuột trực tiếp vào bảng Thống kê bên dưới để ghi thủ công';
                }

                $nguon = self::daNhapTay() ? 'Ghi thủ công' : 'Skill gửi';

                return "{$nguon} · {$soDon} đơn · {$soSanPham} sản phẩm";
            })
            ->records(fn (): array => collect(self::thongTinPhieuPhienHienTai())
                ->map(fn (array $r): array => $r + [
                    'nhan_luc' => $r['gio'],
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
            ->headerActions([
                Action::make('nopPhien')
                    ->label(fn (): string => 'Nộp phiên '.self::soPhienHienTai())
                    ->icon(Heroicon::OutlinedPaperAirplane)
                    ->color('primary')
                    ->disabled(fn (): bool => self::daChotNgay())
                    ->tooltip(fn (): ?string => self::daChotNgay() ? 'Ngày đã chốt kiểm · Chuyển qua ngày mới để bắt đầu lại từ Phiên 1' : 'Nộp phiên hiện tại vào lịch sử và chuyển sang phiên tiếp theo')
                    ->action(fn () => $this->nopPhienHienTai()),
                Action::make('quaNgayMoi')
                    ->label('Qua ngày mới')
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->color('gray')
                    ->visible(fn (): bool => self::daChotNgay())
                    ->requiresConfirmation()
                    ->modalHeading('Bắt đầu ngày mới?')
                    ->modalDescription('Bộ đếm sẽ reset về Phiên 1 và làm trống lịch sử phiên của ngày cũ.')
                    ->modalSubmitActionLabel('Reset về Phiên 1')
                    ->action(fn () => $this->quaNgayMoi()),
            ])
            ->emptyStateHeading(fn (): string => 'Phiên '.self::soPhienHienTai().' chưa có sản phẩm nào')
            ->emptyStateDescription('Nhấp chuột trực tiếp vào ô Shopee hoặc TikTok ở bảng Thống kê bên dưới để ghi thủ công.')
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
        return [
            Action::make('xacNhan')
                ->label('Xác nhận phiếu xuất')
                ->icon(Heroicon::OutlinedCheckCircle)
                ->visible(fn (): bool => self::phieuXuat() === null)
                ->modalHeading(fn (): string => 'Xác nhận phiếu xuất · Phiên '.self::soPhienHienTai())
                ->modalWidth('4xl')
                ->modalSubmitActionLabel('Xác nhận xuất kho')
                ->schema([
                    Section::make(fn (): string => 'Theo dữ liệu trong ngày · '.self::tomTatSkill()->sum('so_luong').' sản phẩm')
                        ->compact()
                        ->schema([
                            RepeatableEntry::make('tom_tat')
                                ->label('Số lượng theo sản phẩm')
                                ->hiddenLabel()
                                ->state(fn (): array => self::tomTatSkill()->all())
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
                        'so_salework' => self::tomTatSkill()->sum('so_luong'),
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
        ];
    }
}
