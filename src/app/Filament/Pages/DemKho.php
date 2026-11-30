<?php

namespace App\Filament\Pages;

use App\Support\Kho\DanhMuc;
use App\Support\Kho\DongHo;
use App\Support\Kho\DotKiem;
use App\Support\Kho\LoiNghiepVu;
use App\Support\Kho\Quyen;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Màn đếm kho theo khu, dùng được trên điện thoại: mỗi sản phẩm một dòng (Thùng nguyên · Lẻ · Tổng),
 * tiến độ và nút Nộp luôn nằm trên cùng khi cuộn.
 * Đếm mù: chỉ dùng DotKiem::manHinhDem(), demLaiCuaToi(), raVao() và các hàm ghi; không bao giờ có tồn sổ.
 */
class DemKho extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalculator;

    protected static string|UnitEnum|null $navigationGroup = 'Kho và kiểm kho';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Đếm kho';

    protected static ?string $title = 'Đếm kho theo khu';

    protected static ?string $slug = 'dem-kho';

    #[Url(as: 'khu')]
    public string $khu = 'A';

    /** @var array<string, array<string, array{thung: ?string, le: ?string}>> khu => sản phẩm => số nhập */
    public array $so = [];

    /** @var array<string, ?string> id combo => số bộ (chỉ khu A) */
    public array $combo = [];

    /** @var array<string, ?string> khu => giờ đếm HH:MM */
    public array $gio = [];

    /** @var array<string, array{thung?: ?string, le?: ?string, gio?: ?string}> id yêu cầu => số đếm lại */
    public array $demLai = [];

    private ?array $manCache = null;

    public function mount(): void
    {
        $man = $this->man();

        if ($man === null) {
            return;
        }

        // Vào thẳng khu mà người này đếm được (khu đã do người khác nộp thì bị khoá).
        $dem = collect($man['khu'])->filter(fn (array $k): bool => $k['duoc_nop'])->keys();

        if (! isset($man['khu'][$this->khu]) || (! request()->has('khu') && $dem->isNotEmpty() && ! $dem->contains($this->khu))) {
            $this->khu = $dem->first() ?? array_key_first($man['khu']);
        }

        foreach ($man['khu'] as $ma => $k) {
            $this->napKhu($ma, $k);
        }
    }

    /** Màn Đếm kho của người đang dùng. null nếu không có đợt đang mở. */
    public function man(): ?array
    {
        return $this->manCache ??= DotKiem::manHinhDem();
    }

    public function demLaiCuaToi(): Collection
    {
        return DotKiem::demLaiCuaToi();
    }

    /** @return array<string, string> id combo => tên */
    public function dsCombo(): array
    {
        return DanhMuc::chonCombo();
    }

    /** Điền ô nhập từ số đã nộp của chính mình hoặc bản nháp; trống nếu chưa có. */
    private function napKhu(string $ma, array $k): void
    {
        $nop = $k['nop']['cua_toi'] ?? false ? $k['nop'] : null;
        $nhap = $nop === null ? ($k['nhap'] ?? null) : null;

        foreach ($k['san_pham'] as $sp) {
            $this->so[$ma][$sp] = [
                'thung' => $nop['so_dem'][$sp]['thung'] ?? $nhap['so'][$sp]['thung'] ?? null,
                'le' => $nop['so_dem'][$sp]['le'] ?? $nhap['so'][$sp]['le'] ?? null,
            ];
        }

        if ($ma === DotKiem::KHU_COMBO) {
            foreach (array_keys($this->dsCombo()) as $id) {
                $bo = $nop['combo'][$id] ?? $nhap['combo'][$id] ?? null;
                $this->combo[$id] = $bo === null ? null : (string) $bo;
            }
        }

        $this->gio[$ma] = $nop['gio_dem'] ?? $nhap['gio'] ?? $this->gio[$ma] ?? null;
    }

    public function chonKhu(string $ma): void
    {
        if (isset($this->man()['khu'][$ma])) {
            $this->khu = $ma;
        }
    }

    public function gioHienTai(): void
    {
        $this->gio[$this->khu] = DongHo::gioBayGio();
        $this->luuNhap($this->khu);
    }

    /** Lưu nháp mỗi khi một ô đổi, để tải lại trang hay đổi khu không mất số. */
    public function updated(string $name): void
    {
        if (preg_match('/^(?:so|gio)\.([A-Z])(?:\.|$)/', $name, $m) === 1) {
            $this->luuNhap($m[1]);
        } elseif (str_starts_with($name, 'combo.')) {
            $this->luuNhap(DotKiem::KHU_COMBO);
        }
    }

    private function luuNhap(string $ma): void
    {
        $man = $this->man();

        if ($man === null || ! ($man['khu'][$ma]['duoc_nop'] ?? false)) {
            return;
        }

        try {
            DotKiem::luuNhap($man['dot']['id'], $ma, [
                'so' => $this->so[$ma] ?? [],
                'combo' => $ma === DotKiem::KHU_COMBO ? $this->combo : [],
                'gio' => $this->gio[$ma] ?? null,
            ]);
        } catch (LoiNghiepVu) {
            // Đợt vừa đóng hoặc mất quyền: bỏ qua, lần nộp sẽ báo lỗi rõ ràng.
        }
    }

    /** Số dòng đã nhập (khác trống) của một khu, kể cả combo. */
    public function soDongDaNhap(string $ma): int
    {
        $dong = collect($this->so[$ma] ?? [])->filter(fn (array $o): bool => filled($o['thung'] ?? null) || filled($o['le'] ?? null))->count();

        return $dong + ($ma === DotKiem::KHU_COMBO ? collect($this->combo)->filter(fn (?string $v): bool => filled($v))->count() : 0);
    }

    // ---------------------------------------------------------------- nộp

    public function nopAction(): Action
    {
        return Action::make('nop')
            ->label(fn (): string => "Nộp khu {$this->khu}")
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->mountUsing(function (Action $action): void {
                if (($loi = $this->loiTruocKhiNop()) !== null) {
                    Notification::make()->title($loi)->danger()->send();
                    $action->cancel();
                }
            })
            ->modalHeading(fn (): string => "Nộp số khu {$this->khu}?")
            ->modalDescription(function (): string {
                $trong = $this->kiemTra()['de_trong'];

                return 'Giờ đếm '.($this->gio[$this->khu] ?? '').'. '.($trong === [] ? 'Đã nhập đủ.' : 'Còn trống: '.implode(', ', $trong).'.');
            })
            ->schema(fn (): array => $this->kiemTra()['de_trong'] === [] ? [] : [
                Checkbox::make('trong_la_0')->label('Các dòng trống là không có hàng (tính 0)')->accepted()
                    ->validationMessages(['accepted' => 'Đánh dấu ô này, hoặc đóng lại và nhập tiếp.']),
            ])
            ->modalSubmitActionLabel('Nộp')
            ->action(function (array $data, Action $action): void {
                $man = $this->man();

                try {
                    DotKiem::nopKhu($man['dot']['id'], $this->khu, $this->gio[$this->khu] ?? null, $this->soKhu($this->khu), $this->comboKhu($this->khu), isset($data['trong_la_0']));
                } catch (LoiNghiepVu $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                    $action->halt();
                }

                $this->manCache = null;
                $this->napKhu($this->khu, $this->man()['khu'][$this->khu]);
                Notification::make()->title("Đã nộp khu {$this->khu}")->success()->send();
            });
    }

    /** @return array<string, array{thung: ?string, le: ?string}> */
    private function soKhu(string $ma): array
    {
        return $this->so[$ma] ?? [];
    }

    /** @return array<string, ?string> */
    private function comboKhu(string $ma): array
    {
        return $ma === DotKiem::KHU_COMBO ? $this->combo : [];
    }

    /** @return array{loi: array<string, string>, de_trong: list<string>, tat_ca_trong: bool} */
    private function kiemTra(): array
    {
        return DotKiem::kiemTraSoDem($this->man()['dot']['id'], $this->khu, $this->soKhu($this->khu), $this->comboKhu($this->khu));
    }

    private function loiTruocKhiNop(): ?string
    {
        if (blank($this->gio[$this->khu] ?? null)) {
            return 'Nhập giờ đếm của khu này.';
        }

        $kiem = $this->kiemTra();

        return match (true) {
            $kiem['loi'] !== [] => 'Còn '.count($kiem['loi']).' ô cần sửa.',
            $kiem['tat_ca_trong'] => "Khu {$this->khu} chưa nhập dòng nào.",
            default => null,
        };
    }

    // ---------------------------------------------------------------- đếm lại, hàng ra vào

    public function nopDemLai(string $id): void
    {
        $o = $this->demLai[$id] ?? [];

        try {
            DotKiem::nopDemLai($this->man()['dot']['id'], $id, $o['thung'] ?? null, $o['le'] ?? null, $o['gio'] ?? DongHo::gioBayGio());
        } catch (LoiNghiepVu $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            return;
        }

        unset($this->demLai[$id]);
        Notification::make()->title('Đã nộp số đếm lại')->success()->send();
    }

    public function raVaoAction(): Action
    {
        return Action::make('raVao')
            ->label('Ghi hàng chuyển, ra, vào')
            ->icon(Heroicon::OutlinedArrowsRightLeft)
            ->color('gray')
            ->size('sm')
            ->modalHeading(fn (): string => "Hàng di chuyển · khu {$this->khu}")
            ->modalSubmitActionLabel('Ghi')
            ->schema(fn (): array => [
                Select::make('sp')->label('Sản phẩm')->required()->native(false)
                    ->options(fn (): array => collect($this->man()['khu'][$this->khu]['san_pham'] ?? [])->mapWithKeys(fn (string $sp): array => [$sp => DanhMuc::ten($sp)])->all()),
                ToggleButtons::make('chieu')->label('Hàng của khu này')->required()->inline()->default('ra')->live()
                    ->options(['ra' => 'Lấy đi (−)', 'vao' => 'Nhận về (+)'])->colors(['ra' => 'danger', 'vao' => 'success']),
                Select::make('doi_tac')->required()->native(false)->live()
                    ->label(fn (Get $get): string => $get('chieu') === 'vao' ? 'Lấy từ đâu' : 'Lấy đi đâu')
                    ->options(fn (): array => collect(DanhMuc::chonKhu())->except($this->khu)->all() + ['ngoai' => 'Ngoài kho']),
                Select::make('ly_do')->required()->native(false)
                    ->label(fn (Get $get): string => $get('chieu') === 'vao' ? 'Nguồn hàng' : 'Lý do')
                    ->options(fn (Get $get): array => collect($get('chieu') === 'vao' ? DotKiem::LY_DO_VAO_NGOAI : DotKiem::LY_DO_RA_NGOAI)->mapWithKeys(fn (string $l): array => [$l => $l])->all())
                    ->visible(fn (Get $get): bool => $get('doi_tac') === 'ngoai'),
                TextInput::make('so')->label('Số lượng (chai)')->required()->integer()->minValue(1)->maxValue(100000),
                TimePicker::make('gio')->label('Giờ')->required()->seconds(false)->default(fn (): string => DongHo::gioBayGio()),
                Text::make(fn (Get $get): string => $this->moTaRaVao($get))->color('gray'),
            ])
            ->action(function (array $data, Action $action): void {
                $doiTac = $data['doi_tac'] === 'ngoai' ? null : $data['doi_tac'];

                try {
                    DotKiem::ghiRaVao(
                        $this->man()['dot']['id'], $this->khu, $data['sp'], ($data['chieu'] === 'ra' ? -1 : 1) * (int) $data['so'],
                        $data['gio'], null, $doiTac, (string) ($data['ly_do'] ?? ''),
                    );
                } catch (LoiNghiepVu $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                    $action->halt();
                }
            });
    }

    /** Một câu nói rõ kho sẽ cập nhật khu nào: khu kia tự được ghi đầu đối diện. */
    private function moTaRaVao(Get $get): string
    {
        $doiTac = $get('doi_tac');
        $so = (int) $get('so');

        if (blank($doiTac) || $so < 1) {
            return '';
        }

        $ra = $get('chieu') !== 'vao';
        $khu = $this->khu;

        if ($doiTac === 'ngoai') {
            return $ra ? "Khu {$khu} −{$so}. Hàng ra khỏi kho." : "Khu {$khu} +{$so}. Hàng từ ngoài vào kho.";
        }

        $trongDot = isset($this->man()['khu'][$doiTac]);

        return $ra
            ? "Khu {$khu} −{$so}".($trongDot ? ", khu {$doiTac} +{$so} (tự ghi)." : ". Khu {$doiTac} không đếm đợt này.")
            : "Khu {$khu} +{$so}".($trongDot ? ", khu {$doiTac} −{$so} (tự ghi)." : ". Khu {$doiTac} không đếm đợt này.");
    }

    public function boRaVao(string $id): void
    {
        try {
            DotKiem::boRaVao($this->man()['dot']['id'], $id);
        } catch (LoiNghiepVu $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    // ---------------------------------------------------------------- trang

    protected function getHeaderActions(): array
    {
        return [
            Action::make('moDot')
                ->label('Mở đợt kiểm')
                ->icon(Heroicon::OutlinedPlus)
                ->visible(fn (): bool => DotKiem::lyDoKhongMo() === null)
                ->modalHeading('Mở đợt kiểm')
                ->schema([
                    TextInput::make('ten')->label('Tên đợt')->required()->maxLength(60)->default('Kiểm kho '.DongHo::ngayNgan(DongHo::HOM_NAY)),
                    TimePicker::make('moc')->label('Mốc chốt số')->required()->seconds(false)->default(fn (): string => DongHo::gioBayGio()),
                    CheckboxList::make('khu')->label('Khu')->required()->options(DanhMuc::chonKhu())->default(array_keys(DanhMuc::khu()))->columns(3),
                ])
                ->action(function (array $data, Action $action): void {
                    abort_unless(Quyen::co('quan_ly_dot'), 403);

                    try {
                        DotKiem::mo($data['ten'], $data['moc'], $data['khu']);
                    } catch (LoiNghiepVu $e) {
                        Notification::make()->title($e->getMessage())->danger()->send();
                        $action->halt();
                    }

                    $this->manCache = null;
                    $this->mount();
                }),
        ];
    }

    public function getSubheading(): ?string
    {
        $man = $this->man();

        return $man === null ? null : "{$man['dot']['ten']} · đã nộp {$man['da_nop']}/{$man['tong_khu']} khu";
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([View::make('filament.dem-kho.khung')]);
    }
}
