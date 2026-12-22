<?php

namespace App\Filament\Pages;

use App\Models\OpsQuanKhoRow;
use App\Support\Kho\LoiNghiepVu;
use App\Support\Kho\QuanKho;
use App\Support\Kho\Quyen;
use App\Support\Kho\SheetQuanKho;
use App\Support\VaiTro;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Url;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use UnitEnum;

/**
 * Nhập · Xuất · Tồn kho: chép y sheet QUẢN KHO với 3 tab XUẤT, Nhập, Master (thanh tab ở đáy như Google Sheets).
 * Tab Gui VN không hiện (chủ kho không dùng, 10/12/2026); hàng Gui VN đã check trên sheet vẫn tính vào tồn như cột G của sheet.
 * Ô sửa thẳng trên lưới như sheet; dòng cuối của XUẤT / Nhập là ô bắn barcode. Cách tính ở QuanKho.
 */
class NhapXuatKho extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected static string|UnitEnum|null $navigationGroup = 'Làm việc hằng ngày';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Nhập · Xuất · Tồn';

    protected static ?string $title = 'Nhập · Xuất · Tồn kho';

    protected static ?string $slug = 'nhap-xuat-ton';

    /** Tab như sheet QUẢN KHO: khoá trên URL => tên tab và màu tab trên sheet. */
    public const TAB = [
        'xuat' => ['XUẤT', '#ff0000'],
        'nhap' => ['Nhập', '#ffff00'],
        'master' => ['Master', '#00ff00'],
    ];

    /** Số dòng cuối hiện trên XUẤT / Nhập (như cuộn lên trên sheet để xem dòng cũ). */
    public const SO_DONG_HIEN = 200;

    public const SO_DONG_TIM = 500;

    #[Url]
    public string $tab = 'xuat';

    public int $soDongHien = self::SO_DONG_HIEN;

    /** Tìm trên tab đang mở (như Ctrl+F). */
    public string $tim = '';

    /** Master: hiện các cột C–F (Chưa nhận, Nhập tay, Nhập tự động, Xuất) đang ẩn trên sheet. */
    public bool $hienCotAn = false;

    /** ID dòng Master đang mở popup truy vết công thức tồn & chốt kiểm kê. */
    public ?int $chiTietMasterId = null;

    public function mount(): void
    {
        if (! isset(self::TAB[$this->tab])) {
            $this->tab = 'xuat';
        }
    }

    public function updatedTab(): void
    {
        $this->mount();
        $this->soDongHien = self::SO_DONG_HIEN;
        $this->tim = '';
        $this->chiTietMasterId = null;
    }

    public function updatedTim(): void
    {
        $this->tim = mb_substr($this->tim, 0, 100);
    }

    public function getSubheading(): string
    {
        $chot = QuanKho::lanNhapCuoi()?->cutoff_date;
        $tuDong = $chot === null
            ? 'XUẤT theo đơn tự lấy TỔNG của Phiên in đơn mỗi ngày'
            : 'Từ '.date('d/m', strtotime($chot.' +1 day')).' XUẤT theo đơn tự lấy TỔNG của Phiên in đơn mỗi ngày';

        return match ($this->tab) {
            'nhap' => 'Như tab Nhập của sheet QUẢN KHO · bắn barcode vào dòng cuối, số lượng để trống là 1',
            'master' => 'Như tab Master · tồn = Nhập tay + Nhập tự động − Xuất, cộng theo tên hàng như sheet',
            default => 'Như tab XUẤT của sheet QUẢN KHO · '.$tuDong.' · ghi thêm xuất khác ở dòng cuối',
        };
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.nhap-xuat-ton.quan-kho')->viewData(fn (): array => $this->duLieuTrang()),
        ]);
    }

    /** @return array<string, mixed> */
    private function duLieuTrang(): array
    {
        $coQuyen = Quyen::co('ghi_so');
        $chung = [
            'tab' => $this->tab,
            'cacTab' => self::TAB,
            'coQuyen' => $coQuyen,
            'laAdmin' => VaiTro::laAdmin(),
            'kieu' => QuanKho::kieuTab(),
            'lanNhap' => QuanKho::lanNhapCuoi(),
            'hienCotAn' => $this->hienCotAn,
            'dangTim' => trim($this->tim) !== '',
        ];

        if ($this->tab === 'master') {
            $chiTietTon = null;
            if ($this->chiTietMasterId !== null) {
                try {
                    $chiTietTon = QuanKho::chiTietTon($this->chiTietMasterId);
                } catch (ModelNotFoundException) {
                    $this->chiTietMasterId = null;
                }
            }

            return $chung + [
                'master' => $this->loc(QuanKho::bangMaster(), ['barcode', 'ten', 'reset', 'kiem_ke', 'salework']),
                'chiTietTon' => $chiTietTon,
            ];
        }

        $ten = QuanKho::tenTheoBarcode();

        $tatCa = QuanKho::dong($this->tab === 'nhap' ? QuanKho::NHAP : QuanKho::XUAT, $ten);
        $tong = count($tatCa);
        $dangTim = $chung['dangTim'];
        $dong = $dangTim
            ? array_slice($this->loc($tatCa, ['barcode', 'ten', 'ghi_chu', 'gio', 'so_luong']), -self::SO_DONG_TIM)
            : array_slice($tatCa, -$this->soDongHien);

        foreach ($dong as $i => $d) {
            $dong[$i]['gio'] = self::gio($d['luc']);
            $dong[$i]['sua'] = $coQuyen && QuanKho::coTheSuaDong($d['nguon'], $d['nguoi'], $d['sua_tay']);
            $dong[$i]['dieu_chinh'] = QuanKho::laDieuChinh($d['ghi_chu']);
        }

        return $chung + [
            'dong' => $dong,
            'tong' => $tong,
            'conDongCu' => ! $dangTim && $tong > count($dong),
            'tenTheoBarcode' => $ten,
        ];
    }

    /**
     * Lọc dòng chứa chữ đang tìm (không phân biệt hoa thường, ngày giờ tìm theo cách hiện dd/mm/yyyy).
     *
     * @param  list<array<string, mixed>>  $dong
     * @param  list<string>  $cot
     * @return list<array<string, mixed>>
     */
    private function loc(array $dong, array $cot): array
    {
        $tim = mb_strtolower(trim($this->tim));

        if ($tim === '') {
            return $dong;
        }

        return array_values(array_filter($dong, function (array $d) use ($cot, $tim): bool {
            foreach ($cot as $c) {
                $chu = $c === 'gio' ? self::gio($d['luc'] ?? null) : (string) ($d[$c] ?? '');

                if (str_contains(mb_strtolower($chu), $tim)) {
                    return true;
                }
            }

            return false;
        }));
    }

    /** 'Y-m-d H:i:s' thành dd/mm/yyyy HH:mm:ss như ô ngày giờ của sheet. */
    public static function gio(?string $luc): string
    {
        if ($luc === null || preg_match('/\A(\d{4})-(\d{2})-(\d{2}) (\d{2}:\d{2}:\d{2})\z/', $luc, $m) !== 1) {
            return '';
        }

        return "{$m[3]}/{$m[2]}/{$m[1]} {$m[4]}";
    }

    public function hienThem(): void
    {
        $this->soDongHien += 500;
    }

    // ---------------------------------------------------------------- sửa ô (gọi từ lưới)

    /**
     * Thêm dòng XUẤT / Nhập ở tab đang mở.
     *
     * @return array{loi: bool} loi để trình duyệt kêu bíp và giữ chữ vừa gõ
     */
    public function themDong(string $barcode, string $soLuong = '', string $ghiChu = ''): array
    {
        return $this->lam(function () use ($barcode, $soLuong, $ghiChu): void {
            QuanKho::themDong($this->tab === 'nhap' ? QuanKho::NHAP : QuanKho::XUAT, $barcode, $soLuong, $ghiChu);
            $this->tim = '';

            $maChuan = QuanKho::chuanMa($barcode);
            if ($maChuan !== '' && ! isset(QuanKho::tenTheoBarcode()[$maChuan])) {
                Notification::make()
                    ->title("Đã ghi dòng nhưng barcode {$maChuan} chưa có trong tab Master")
                    ->body('Dòng này chưa có tên hàng nên chưa được cộng/trừ vào Tồn Master.')
                    ->warning()
                    ->send();
            }
        });
    }

    /** @return array{loi: bool} */
    public function suaDong(int $id, string $cot, string $giaTri): array
    {
        return $this->lam(fn () => QuanKho::suaDong($id, $cot, $giaTri));
    }

    /** Sửa số lượng dòng XUẤT tự lấy từ Phiên in đơn ($id = "tu-dong:ngày:sản phẩm"). @return array{loi: bool} */
    public function suaDongTuDong(string $id, string $cot, string $giaTri): array
    {
        return $this->lam(fn () => QuanKho::suaDongTuDong($id, $cot, $giaTri));
    }

    /** @return array{loi: bool} */
    public function xoaDong(int $id): array
    {
        $suaTay = OpsQuanKhoRow::query()->whereKey($id)->whereNotNull('auto_key')->exists();

        return $this->lam(fn () => QuanKho::xoaDong($id), $suaTay ? 'Đã lấy lại TỔNG của Phiên in đơn' : 'Đã xoá dòng');
    }

    /** @return array{loi: bool} */
    public function suaMaster(int $id, string $cot, string $giaTri): array
    {
        return $this->lam(fn () => QuanKho::suaMaster($id, $cot, $giaTri));
    }

    /** @return array{loi: bool} */
    public function themMaster(string $barcode, string $ten): array
    {
        return $this->lam(fn () => QuanKho::themMaster($barcode, $ten));
    }

    /** @return array{loi: bool} */
    public function xoaMaster(int $id): array
    {
        return $this->lam(function () use ($id): void {
            QuanKho::xoaMaster($id);
            if ($this->chiTietMasterId === $id) {
                $this->chiTietMasterId = null;
            }
        }, 'Đã xoá dòng Master');
    }

    public function moChiTietTon(int $id): void
    {
        $this->chiTietMasterId = $id;
    }

    public function dongChiTietTon(): void
    {
        $this->chiTietMasterId = null;
    }

    /** @return array{loi: bool} */
    public function chotTonMaster(int $id, string $soThucTe, string $moc = 'hom_qua', bool $capNhatReset = true, string $ghiChu = ''): array
    {
        $thongBao = null;
        $kq = $this->lam(function () use ($id, $soThucTe, $moc, $capNhatReset, $ghiChu, &$thongBao): void {
            $r = QuanKho::chotTonMaster($id, $soThucTe, $moc, $capNhatReset, $ghiChu);
            $thongBao = $r['thong_bao'];
        });

        if (! $kq['loi'] && $thongBao !== null) {
            Notification::make()->title($thongBao)->success()->send();
        }

        return $kq;
    }

    /** @return array{loi: bool} */
    private function lam(Closure $viec, ?string $xong = null): array
    {
        try {
            $viec();
        } catch (LoiNghiepVu $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            return ['loi' => true];
        } catch (ModelNotFoundException) {
            Notification::make()->title('Dòng này không còn, có người vừa xoá. Trang đã tải lại.')->warning()->send();

            return ['loi' => true];
        }

        if ($xong !== null) {
            Notification::make()->title($xong)->success()->send();
        }

        return ['loi' => false];
    }

    // ---------------------------------------------------------------- nhập sheet

    protected function getHeaderActions(): array
    {
        return [$this->nhapSheetAction()];
    }

    private function nhapSheetAction(): Action
    {
        return Action::make('nhapSheet')
            ->label('Nhập từ sheet QUẢN KHO')
            ->icon(Heroicon::OutlinedArrowUpTray)
            ->color('gray')
            ->visible(fn (): bool => VaiTro::laAdmin())
            ->modalHeading('Nhập từ sheet QUẢN KHO')
            ->modalDescription('Trên Google Sheets mở file QUẢN KHO, bấm Tệp → Tải xuống → Microsoft Excel (.xlsx), rồi chọn file đó ở đây. '
                .'Tab XUẤT, Nhập, Master được chép y vào web (cả màu). Nhập lại bản mới thì thay bản cũ; dòng gõ trên web giữ nguyên.')
            ->modalWidth(Width::FiveExtraLarge)
            ->modalSubmitActionLabel('Nhập vào web')
            ->schema([
                FileUpload::make('file')->label('File .xlsx của sheet QUẢN KHO')
                    ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])
                    ->maxSize(20480)->storeFiles(false)->required()->live()
                    ->validationMessages([
                        'required' => 'Chọn file .xlsx tải từ sheet QUẢN KHO.',
                        'mimetypes' => 'File này không phải Excel .xlsx. Trên Google Sheets chọn Tải xuống → Microsoft Excel (.xlsx).',
                        'max' => 'File quá lớn (tối đa 20 MB).',
                    ]),
                DatePicker::make('ngay_chot')->label('Ngày cuối lấy XUẤT từ sheet')
                    ->helperText('Để trống là ngày cuối sheet còn ghi XUẤT. Từ ngày sau đó, tab XUẤT tự lấy TỔNG của Phiên in đơn.')
                    ->native(false)->displayFormat('d/m/Y')->maxDate(now())->closeOnDateSelection()->live(),
                Toggle::make('xoa_web')->label('Xoá dòng XUẤT / Nhập gõ trên web có ngày tới hết ngày chốt')
                    ->helperText('Bật khi sheet mới đã có các dòng đó (thủ kho ghi cả hai nơi), để không bị tính hai lần.')
                    ->live(),
                Text::make(fn (Get $get): HtmlString => $this->xemTruocSheet($get('file'), $get('ngay_chot'), (bool) $get('xoa_web')))
                    ->visible(fn (Get $get): bool => self::tepTam($get('file')) !== null),
            ])
            ->action(function (array $data, Action $action): void {
                $tep = self::tepTam($data['file'] ?? null);

                try {
                    $duLieu = SheetQuanKho::doc((string) $tep?->getRealPath());
                    $kq = SheetQuanKho::nhap(
                        $duLieu,
                        ($data['ngay_chot'] ?? null) ?: SheetQuanKho::ngayChotMacDinh($duLieu),
                        (string) $tep?->getClientOriginalName(),
                        VaiTro::ten(),
                        (bool) ($data['xoa_web'] ?? false),
                    );
                } catch (LoiNghiepVu $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                    $action->halt();
                } finally {
                    $tep?->delete();
                }

                Notification::make()
                    ->title('Đã nhập sheet QUẢN KHO')
                    ->body(new HtmlString(implode('<br>', array_filter([
                        "XUẤT {$kq['xuat']} dòng · Nhập {$kq['nhap']} dòng · Master {$kq['master']} dòng.",
                        'XUẤT theo đơn từ '.date('d/m', strtotime($kq['ngay_chot'].' +1 day')).' tự lấy từ Phiên in đơn.',
                        $kq['da_xoa_web'] > 0 ? "Đã xoá {$kq['da_xoa_web']} dòng gõ trên web tới ngày chốt." : null,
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

    /** Đọc file đã đọc trong lượt vẽ này thì dùng lại (ô xem trước vẽ lại mỗi lần đổi ngày chốt). */
    private array $daDoc = [];

    /** Xem trước khi nhập: đọc file vừa chọn, so tồn sheet với tồn web tính lại, chưa lưu gì. */
    private function xemTruocSheet(mixed $file, ?string $ngayChot, bool $xoaWeb): HtmlString
    {
        $tep = self::tepTam($file);

        try {
            $duLieu = $this->daDoc[$tep?->getFilename()] ??= SheetQuanKho::doc((string) $tep?->getRealPath());
            $kh = SheetQuanKho::xemTruoc($duLieu, $ngayChot ?: SheetQuanKho::ngayChotMacDinh($duLieu));
        } catch (LoiNghiepVu $e) {
            return new HtmlString('<p style="color:var(--danger-600);font-size:.875rem">'.e($e->getMessage()).'</p>');
        }

        return new HtmlString(view('filament.nhap-xuat-ton.xem-truoc-sheet', ['kh' => $kh, 'xoaWeb' => $xoaWeb])->render());
    }
}
