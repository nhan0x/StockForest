<?php

namespace App\Filament\Pages;

use App\Support\DuLieuMau;
use App\Support\VaiTro;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\ToggleButtons;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\TextSize;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Màn đếm kho, ưu tiên dùng trên điện thoại.
 * Đếm mù: tuyệt đối không đưa tồn sổ hay số của người khác vào màn này, kể cả với Admin.
 */
class DemKho extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalculator;

    protected static string|UnitEnum|null $navigationGroup = 'Kho và kiểm kho';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Đếm kho theo khu';

    protected static ?string $title = 'Đếm kho theo khu';

    protected static ?string $slug = 'dem-kho';

    /** Combo đóng sẵn ở khu A, đếm theo bộ. */
    private const COMBO = [
        'kem_u_oil' => 'Kem ủ + Oil',
        'combo_3' => 'Combo 3 Yoneya',
        'xa_oil' => 'Xả + Oil',
        'goi_xa' => 'Gội xả Yoneya',
    ];

    /** Ví dụ chép từ phiếu giấy khu D ngày 25/11. */
    private const VI_DU_KHU_D = [
        'u10' => '3x224+1x462',
        'u50' => '8x186+2x90',
        'x40' => '3x480',
        'x120' => '3x216+2x52+112',
        'g100' => '6x176+10x160+1x56',
        'g330' => '33x54',
        'oil' => '17x50',
        'ku' => '13x40',
    ];

    /** @var array<string, mixed> */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill(session($this->khoaPhien('nhap')) ?? self::duLieuBanDau());
    }

    /** Giữ bản đang nhập qua các lần tải lại trang (chỉ trong session, tách theo vai). */
    public function dehydrate(): void
    {
        session()->put($this->khoaPhien('nhap'), $this->data);
    }

    public function getSubheading(): string
    {
        return 'Đếm mù: chỉ ghi số đang thấy';
    }

    /**
     * Tính biểu thức thùng như trên phiếu giấy, ví dụ "3x224+1x462". Không dùng eval.
     * Nhận x, X, × hoặc * làm dấu nhân. Ô trống tính là 0, sai cú pháp trả về null.
     */
    public static function tinhThung(mixed $bieuThuc): ?int
    {
        $chuoi = trim((string) $bieuThuc);

        if ($chuoi === '') {
            return 0;
        }

        if (strlen($chuoi) > 120) {
            return null;
        }

        $chuoi = str_replace(['×', 'X', '*'], 'x', $chuoi);
        $chuoi = preg_replace('/\s*([x+])\s*/', '$1', $chuoi);

        if (preg_match('/\A\d{1,4}(?:x\d{1,4})?(?:\+\d{1,4}(?:x\d{1,4})?)*\z/', $chuoi) !== 1) {
            return null;
        }

        $tong = 0;

        foreach (explode('+', $chuoi) as $hang) {
            $tong += array_product(array_map('intval', explode('x', $hang)));
        }

        return $tong;
    }

    /** Số lẻ và số bộ: số nguyên không âm. Ô trống tính là 0, sai trả về null. */
    public static function tinhSoLe(mixed $so): ?int
    {
        $chuoi = trim((string) $so);

        if ($chuoi === '') {
            return 0;
        }

        return preg_match('/\A\d{1,5}\z/', $chuoi) === 1 ? (int) $chuoi : null;
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedSchema::make('form'),
            EmbeddedTable::make(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Tabs::make('Khu')
                    ->contained(false)
                    ->persistTabInQueryString('khu')
                    ->tabs(collect(DuLieuMau::khu())
                        ->map(fn (array $khu, string $ma): Tab => $this->tabKhu($ma, $khu))
                        ->values()
                        ->all()),
            ]);
    }

    protected function tabKhu(string $ma, array $khu): Tab
    {
        $daNop = fn (): bool => $this->daNop($ma);
        $thanhPhan = [
            Section::make($khu['ten'])
                ->compact()
                ->columns(['default' => 1, 'sm' => 2])
                ->schema([
                    TimePicker::make("{$ma}.gio")
                        ->label("Giờ đếm khu {$ma}")
                        ->seconds(false)
                        ->disabled($daNop)
                        ->hintAction(
                            Action::make("gioHienTai{$ma}")
                                ->label('Bây giờ')
                                ->icon(Heroicon::OutlinedClock)
                                ->visible(fn (): bool => ! $this->daNop($ma))
                                ->action(function () use ($ma): void {
                                    data_set($this->data, "{$ma}.gio", now()->format('H:i'));
                                    $this->resetErrorBag("data.{$ma}.gio");
                                }),
                        ),
                    TextEntry::make("tien_do_{$ma}")
                        ->label('Đã nhập')
                        ->state(function () use ($ma): string {
                            $tong = count($this->oCanNhap($ma));

                            return ($tong - count($this->oDeTrong($ma))).'/'.$tong.' dòng';
                        })
                        ->helperText(fn (): string => $this->trangThaiKhu($ma)),
                ]),
        ];

        if ($ma === 'D') {
            $thanhPhan[] = Callout::make('Ví dụ: phiếu khu D ngày 25/11')
                ->warning()
                ->visible(fn (): bool => $this->lanDem('D') === 1);
        }

        $thanhPhan[] = Grid::make(['default' => 1, 'xl' => 2])
            ->schema(array_map(fn (string $sp): Fieldset => $this->oSanPham($ma, $sp), $khu['san_pham']));

        if ($ma === 'A') {
            $thanhPhan[] = Section::make('Combo đóng sẵn')
                ->compact()
                ->columns(['default' => 2, 'lg' => 4])
                ->schema(collect(self::COMBO)->map(
                    fn (string $ten, string $k): TextInput => $this->oSoNguyen("A.combo.{$k}", $ten, $daNop)->suffix('bộ'),
                )->values()->all());
        }

        // Phải có key: thiếu key thì Filament không tìm lại được action nằm trong tab, bấm nút không có gì xảy ra.
        $thanhPhan[] = Actions::make([
            $this->nopKhuAction($ma, $khu['ten']),
            $this->demLaiAction($ma, $khu['ten']),
        ])->key("nopKhu.{$ma}")->fullWidth();

        return Tab::make($ma)
            ->label("Khu {$ma}")
            ->badge(fn (): ?string => $this->daNop($ma) ? '✓' : null)
            ->badgeColor('success')
            ->schema($thanhPhan);
    }

    protected function oSanPham(string $ma, string $sp): Fieldset
    {
        $sanPham = DuLieuMau::sanPham()[$sp];
        $daNop = fn (): bool => $this->daNop($ma);

        return Fieldset::make($sanPham['ten'].' · '.$sanPham['ngan'])
            ->columns(['default' => 2, 'md' => 4])
            ->schema([
                TextInput::make("{$ma}.{$sp}.thung")
                    ->label('Thùng nguyên')
                    ->placeholder('vd 3x224 (hoặc 3*224)')
                    ->inputMode('tel')
                    ->autocomplete(false)
                    ->maxLength(120)
                    ->disabled($daNop)
                    ->rules([
                        fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                            if (self::tinhThung($value) === null) {
                                $fail('Sai cú pháp. Chỉ dùng số, x (hoặc *) và +, ví dụ 3x224+1x462.');
                            }
                        },
                    ])
                    ->live(debounce: 800)
                    ->afterStateUpdated(fn (TextInput $component, DemKho $livewire) => $livewire->validateOnly($component->getStatePath()))
                    // Trên điện thoại chiếm trọn hàng để biểu thức dài không bị che.
                    ->columnSpan(['default' => 2]),
                $this->oSoNguyen("{$ma}.{$sp}.le", 'Lẻ', $daNop),
                TextEntry::make("tong_{$ma}_{$sp}")
                    ->label('Tổng')
                    ->state(function (Get $get) use ($ma, $sp): string {
                        $thung = $get("{$ma}.{$sp}.thung");
                        $le = $get("{$ma}.{$sp}.le");

                        if (blank($thung) && blank($le)) {
                            return 'Chưa nhập';
                        }

                        $soThung = self::tinhThung($thung);
                        $soLe = self::tinhSoLe($le);

                        return ($soThung === null || $soLe === null)
                            ? 'Nhập sai'
                            : number_format($soThung + $soLe, 0, ',', '.');
                    })
                    ->size(TextSize::Large)
                    ->weight(FontWeight::Bold)
                    ->color(fn (?string $state): string => match ($state) {
                        'Chưa nhập' => 'gray', 'Nhập sai' => 'danger', default => 'primary',
                    }),
            ]);
    }

    protected function oSoNguyen(string $ten, string $nhan, Closure $daNop): TextInput
    {
        return TextInput::make($ten)
            ->label($nhan)
            ->inputMode('numeric')
            ->autocomplete(false)
            ->maxLength(5)
            ->disabled($daNop)
            ->rules([
                fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                    if (self::tinhSoLe($value) === null) {
                        $fail('Chỉ nhập số nguyên từ 0 trở lên.');
                    }
                },
            ])
            ->live(debounce: 800)
            ->afterStateUpdated(fn (TextInput $component, DemKho $livewire) => $livewire->validateOnly($component->getStatePath()));
    }

    protected function nopKhuAction(string $ma, string $tenKhu): Action
    {
        return Action::make("nopKhu{$ma}")
            ->label("Nộp số khu {$ma}")
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->size('lg')
            ->visible(fn (): bool => ! $this->daNop($ma))
            ->mountUsing(function (Action $action, ?Schema $schema) use ($ma): void {
                if (! $this->kiemTraKhu($ma)) {
                    $action->cancel();
                }

                $schema?->fill();
            })
            ->requiresConfirmation()
            ->modalHeading("Nộp số {$tenKhu}?")
            ->modalDescription(function () use ($ma): string {
                $trong = $this->oDeTrong($ma);

                return 'Giờ đếm '.substr((string) data_get($this->data, "{$ma}.gio"), 0, 5).'. '
                    .($trong === [] ? 'Đã nhập đủ các dòng. ' : 'Còn để trống: '.implode(', ', $trong).'. ')
                    .'Nộp xong sẽ khoá ô nhập, muốn sửa phải đếm lại.';
            })
            ->schema(fn (): array => $this->oDeTrong($ma) === [] ? [] : [
                Checkbox::make('trong_la_0')
                    ->label('Tôi đã đếm các dòng để trống và không có hàng (tính là 0)')
                    ->accepted()
                    ->validationMessages(['accepted' => 'Đánh dấu ô này, hoặc đóng lại và nhập tiếp.']),
            ])
            ->modalSubmitActionLabel('Nộp')
            ->action(function () use ($ma, $tenKhu): void {
                if (! $this->kiemTraKhu($ma)) {
                    return;
                }

                session()->put($this->khoaPhien("nop.{$ma}"), [
                    'lan' => $this->lanDem($ma),
                    'nguoi' => self::nguoiHienTai(),
                    'luc_nop' => now()->format('H:i'),
                    'so_dem' => data_get($this->data, $ma),
                ]);

                Notification::make()->title("Đã nộp số {$tenKhu} (chỉ lưu tạm để xem thử)")->success()->send();
            });
    }

    protected function demLaiAction(string $ma, string $tenKhu): Action
    {
        return Action::make("demLai{$ma}")
            ->label("Đếm lại khu {$ma}")
            ->icon(Heroicon::OutlinedArrowPath)
            ->color('gray')
            ->visible(fn (): bool => $this->daNop($ma))
            ->requiresConfirmation()
            ->modalHeading("Đếm lại {$tenKhu}?")
            ->modalDescription('Số đã nộp vẫn được giữ, không bị sửa đè. Lần đếm mới bắt đầu từ ô trống.')
            ->modalSubmitActionLabel('Bắt đầu đếm lại')
            ->action(function () use ($ma): void {
                $lichSu = session($this->khoaPhien("lich_su.{$ma}"), []);
                $lichSu[] = session($this->khoaPhien("nop.{$ma}"));

                session()->put($this->khoaPhien("lich_su.{$ma}"), $lichSu);
                session()->forget($this->khoaPhien("nop.{$ma}"));

                $this->data[$ma] = self::khuTrong($ma);
                $this->resetErrorBag();
            });
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Hàng ra, vào sau giờ đếm')
            ->records(fn (): array => session('dem_kho.ra_vao', []))
            ->columns([
                TextColumn::make('gio')->label('Giờ'),
                TextColumn::make('khu')->label('Khu')->formatStateUsing(fn (string $state): string => "Khu {$state}"),
                TextColumn::make('san_pham')->label('Sản phẩm')->weight('medium'),
                TextColumn::make('so_luong')->label('Ra (−) / vào (+)')->badge()
                    ->formatStateUsing(fn (int $state): string => ($state > 0 ? '+' : '−').number_format(abs($state), 0, ',', '.'))
                    ->color(fn (int $state): string => $state > 0 ? 'success' : 'danger'),
                TextColumn::make('nguoi')->label('Người ghi'),
            ])
            ->headerActions([
                Action::make('ghiRaVao')
                    ->label('Ghi hàng ra, vào')
                    ->icon(Heroicon::OutlinedArrowsRightLeft)
                    ->modalSubmitActionLabel('Ghi')
                    ->schema([
                        Select::make('khu')->label('Khu')->required()->native(false)
                            ->options(collect(DuLieuMau::khu())->map(fn (array $k): string => $k['ten'])->all()),
                        Select::make('san_pham')->label('Sản phẩm')->required()->native(false)
                            ->options(DuLieuMau::chonSanPham()),
                        ToggleButtons::make('chieu')->label('Chiều')->required()->inline()
                            ->options(['ra' => 'Lấy ra (−)', 'vao' => 'Cho vào (+)'])
                            ->colors(['ra' => 'danger', 'vao' => 'success']),
                        TextInput::make('so_luong')->label('Số lượng (chai)')->required()->integer()->minValue(1)->maxValue(100000),
                        TimePicker::make('gio')->label('Giờ lấy ra hoặc cho vào')->required()->seconds(false)
                            ->default(fn (): string => now()->format('H:i')),
                    ])
                    ->action(function (array $data): void {
                        $stt = (int) session('dem_kho.stt', 0) + 1;
                        $dong = session('dem_kho.ra_vao', []);
                        $dong["rv-{$stt}"] = [
                            'gio' => substr($data['gio'], 0, 5),
                            'khu' => $data['khu'],
                            'san_pham' => DuLieuMau::ten($data['san_pham']),
                            'so_luong' => ($data['chieu'] === 'ra' ? -1 : 1) * (int) $data['so_luong'],
                            'nguoi' => self::nguoiHienTai(),
                        ];

                        session()->put('dem_kho.stt', $stt);
                        session()->put('dem_kho.ra_vao', $dong);
                        $this->resetTable();
                        Notification::make()->title('Đã ghi 1 dòng (chỉ lưu tạm để xem thử)')->success()->send();
                    }),
            ])
            ->recordActions([
                Action::make('boDong')
                    ->label('Bỏ dòng')
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    // Chỉ người ghi mới bỏ được dòng của mình, trước khi chốt đợt kiểm.
                    ->visible(fn (array $record): bool => $record['nguoi'] === self::nguoiHienTai())
                    ->requiresConfirmation()
                    ->modalHeading('Bỏ dòng ghi nhầm?')
                    ->modalDescription('Chỉ bỏ được khi đợt kiểm chưa chốt. Sổ kho không bị ảnh hưởng.')
                    ->action(function (array $record): void {
                        session()->forget('dem_kho.ra_vao.'.$record['__key']);
                        $this->resetTable();
                    }),
            ])
            ->emptyStateHeading('Chưa có dòng nào')
            ->emptyStateDescription('Ghi khi có hàng được lấy ra hoặc cho thêm vào một khu sau lúc đã đếm khu đó.')
            ->emptyStateIcon(Heroicon::OutlinedArrowsRightLeft)
            ->stackedOnMobile()
            ->paginated(false);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('lamLai')
                ->label('Làm lại bản mẫu')
                ->iconButton()
                ->icon(Heroicon::OutlinedArrowPath)
                ->tooltip('Làm lại bản mẫu')
                ->color('gray')
                ->action(function (): void {
                    session()->forget('dem_kho');
                    $this->data = [];
                    $this->form->fill(self::duLieuBanDau());
                    $this->resetErrorBag();
                    $this->resetTable();
                }),
        ];
    }

    /** Kiểm riêng một khu, để ô sai ở khu khác không chặn việc nộp. */
    protected function kiemTraKhu(string $ma): bool
    {
        $loi = [];

        if (blank(data_get($this->data, "{$ma}.gio"))) {
            $loi["{$ma}.gio"] = 'Nhập giờ đếm của khu này.';
        }

        foreach (array_keys($this->oCanNhap($ma)) as $duong) {
            if (str_starts_with($duong, "{$ma}.combo.")) {
                if (self::tinhSoLe(data_get($this->data, $duong)) === null) {
                    $loi[$duong] = 'Chỉ nhập số nguyên từ 0 trở lên.';
                }

                continue;
            }

            if (self::tinhThung(data_get($this->data, "{$duong}.thung")) === null) {
                $loi["{$duong}.thung"] = 'Sai cú pháp. Chỉ dùng số, x (hoặc *) và +, ví dụ 3x224+1x462.';
            }

            if (self::tinhSoLe(data_get($this->data, "{$duong}.le")) === null) {
                $loi["{$duong}.le"] = 'Chỉ nhập số nguyên từ 0 trở lên.';
            }
        }

        $this->resetErrorBag();

        foreach ($loi as $duong => $thongBao) {
            $this->addError("data.{$duong}", $thongBao);
        }

        $tieuDe = null;

        if ($loi !== []) {
            $tieuDe = isset($loi["{$ma}.gio"]) && count($loi) === 1
                ? "Chưa có giờ đếm khu {$ma}"
                : "Khu {$ma} còn ".count($loi).' ô cần sửa';
        } elseif (count($this->oDeTrong($ma)) === count($this->oCanNhap($ma))) {
            $tieuDe = "Khu {$ma} chưa nhập dòng nào";
        }

        if ($tieuDe === null) {
            return true;
        }

        Notification::make()->title($tieuDe)->danger()->send();

        return false;
    }

    /** @return array<string, string> đường dẫn dữ liệu => tên hiển thị */
    protected function oCanNhap(string $ma): array
    {
        $o = [];

        foreach (DuLieuMau::khu()[$ma]['san_pham'] as $sp) {
            $o["{$ma}.{$sp}"] = DuLieuMau::ten($sp);
        }

        if ($ma === 'A') {
            foreach (self::COMBO as $k => $ten) {
                $o["A.combo.{$k}"] = "{$ten} (bộ)";
            }
        }

        return $o;
    }

    /** @return array<int, string> tên các dòng chưa nhập gì (khác với nhập số 0) */
    protected function oDeTrong(string $ma): array
    {
        return array_values(array_filter(
            $this->oCanNhap($ma),
            function (string $duong): bool {
                $giaTri = data_get($this->data, $duong);

                return is_array($giaTri)
                    ? blank($giaTri['thung'] ?? null) && blank($giaTri['le'] ?? null)
                    : blank($giaTri);
            },
            ARRAY_FILTER_USE_KEY,
        ));
    }

    protected function daNop(string $ma): bool
    {
        return session()->has($this->khoaPhien("nop.{$ma}"));
    }

    protected function lanDem(string $ma): int
    {
        return count(session($this->khoaPhien("lich_su.{$ma}"), [])) + 1;
    }

    protected function trangThaiKhu(string $ma): string
    {
        $nop = session($this->khoaPhien("nop.{$ma}"));

        if ($nop) {
            return "Lần {$nop['lan']} · {$nop['nguoi']} nộp lúc {$nop['luc_nop']}";
        }

        return 'Lần '.$this->lanDem($ma).' · '.self::nguoiHienTai().' đang đếm, chưa nộp';
    }

    /** Tách theo vai để đổi vai cũng không thấy số của người kia (đếm mù). */
    protected function khoaPhien(string $duoi): string
    {
        return 'dem_kho.'.VaiTro::hienTai().'.'.$duoi;
    }

    protected static function nguoiHienTai(): string
    {
        return VaiTro::laAdmin() ? 'Admin' : 'NV Kho 1';
    }

    /** @return array<string, mixed> */
    protected static function khuTrong(string $ma): array
    {
        $khu = ['gio' => null];

        foreach (DuLieuMau::khu()[$ma]['san_pham'] as $sp) {
            $khu[$sp] = ['thung' => null, 'le' => null];
        }

        if ($ma === 'A') {
            $khu['combo'] = array_fill_keys(array_keys(self::COMBO), null);
        }

        return $khu;
    }

    /** @return array<string, mixed> */
    protected static function duLieuBanDau(): array
    {
        $duLieu = [];

        foreach (array_keys(DuLieuMau::khu()) as $ma) {
            $duLieu[$ma] = self::khuTrong($ma);
        }

        $duLieu['D']['gio'] = '17:11';

        foreach (self::VI_DU_KHU_D as $sp => $bieuThuc) {
            $duLieu['D'][$sp]['thung'] = $bieuThuc;
        }

        return $duLieu;
    }
}
