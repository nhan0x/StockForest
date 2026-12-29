<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\PhienInDonThongKeNgay;
use App\Models\OpsPrintDayState;
use App\Support\DuLieuMau;
use App\Support\Kho\KhoTam;
use App\Support\Kho\VanDonKho;
use App\Support\VaiTro;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use UnitEnum;

class PhienInDon extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPrinter;

    protected static string|UnitEnum|null $navigationGroup = 'Làm việc hằng ngày';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Phiên in đơn';

    protected static ?string $slug = 'phien-in-don';

    /** Ngày đang xem (Y-m-d) lấy từ ô chọn ngày, lưu trên URL `?ngay=`. Trống hoặc không hợp lệ là hôm nay. */
    #[Url(as: 'ngay')]
    public ?string $ngayXem = null;

    /** Ô nhập của bảng note thiếu quà: mã vận đơn / mã đơn (tuỳ chọn) và nội dung note. */
    public string $ghiChuMa = '';

    public string $ghiChuNoiDung = '';

    /** Phiên gắn với note đang ghi. Mặc định là phiên vừa in xong gần nhất; nhập mã bot đã gửi thì tự đổi sang phiên của mã đó. */
    public ?int $ghiChuPhien = null;

    /** Ô Phiên đang theo mã vận đơn / mã đơn vừa nhập (hiện dòng "tự nhận từ mã"). */
    public bool $ghiChuPhienTuNhan = false;

    /** @var array<string, int> Quà thiếu đang chọn cho note sắp thêm: khoá sản phẩm => số lượng. */
    public array $ghiChuQua = [];

    /** Nút chọn nhanh quà thiếu hay gặp: khoá nút => quà được cộng thêm mỗi lần bấm. */
    public const QUA_NHANH = [
        'x100' => ['x100' => 1],
        'g100' => ['g100' => 1],
        'goi-xa-100' => ['g100' => 1, 'x100' => 1],
    ];

    /** Số lượng tối đa 1 sản phẩm trong 1 note, chặn bấm nhầm hoặc số gửi sai. */
    private const QUA_TOI_DA = 100;

    public function getTitle(): string
    {
        $ngay = $this->ngayXemIso();

        return 'Phiên in đơn · '.($ngay === null ? now('Asia/Ho_Chi_Minh')->format('d/m') : Carbon::parse($ngay)->format('d/m'));
    }

    public function mount(): void
    {
        self::kiemTraQuaNgayMoi();
        $this->ghiChuPhien = self::phienMacDinhGhiChu();
    }

    /** Ngày cũ đang xem (Y-m-d), hoặc null khi đang xem hôm nay. */
    public function ngayXemIso(): ?string
    {
        $ngay = $this->ngayXem;

        if (! is_string($ngay) || ! array_key_exists($ngay, self::danhSachNgayXem()) || $ngay === now()->toDateString()) {
            return null;
        }

        return $ngay;
    }

    public function dangXemNgayCu(): bool
    {
        return $this->ngayXemIso() !== null;
    }

    public function updatedNgayXem(): void
    {
        if ($this->ngayXemIso() === null) {
            $this->ngayXem = null;
        }
    }

    /**
     * Các ngày xem được trong ô chọn ngày: hôm nay và những ngày (60 ngày gần nhất) có phiên đã nộp hoặc nhập tay.
     *
     * @return array<string, string> Y-m-d => nhãn hiển thị
     */
    public static function danhSachNgayXem(): array
    {
        $homNay = now()->toDateString();
        $ds = [$homNay => now('Asia/Ho_Chi_Minh')->format('d/m/Y').' · Hôm nay'];

        $cacNgay = OpsPrintDayState::query()
            ->where('business_date', '<', $homNay)
            ->where('business_date', '>=', now()->subDays(60)->toDateString())
            ->orderByDesc('business_date')
            ->get(['business_date', 'submitted_sessions', 'draft_manual_entries']);

        foreach ($cacNgay as $state) {
            $soPhien = is_array($state->submitted_sessions) ? count($state->submitted_sessions) : 0;
            $coNhapTay = ! empty($state->draft_manual_entries);
            if ($soPhien === 0 && ! $coNhapTay) {
                continue;
            }

            $ds[(string) $state->business_date] = Carbon::parse((string) $state->business_date)->format('d/m/Y')
                .' · '.($soPhien > 0 ? "{$soPhien} phiên" : 'chỉ có nhập tay');
        }

        return $ds;
    }

    #[On('phien-in-don-updated')]
    public function lamMoiPhien(): void
    {
        // Chỉ cần render lại trang để các khối cùng trang lấy số liệu mới.
    }

    public function getSubheading(): string
    {
        if ($this->dangXemNgayCu()) {
            return 'Đang xem ngày cũ · chỉ xem, không sửa được · chọn "Hôm nay" ở ô chọn ngày để quay lại làm việc';
        }

        $soPhien = self::soPhienHienTai();

        return "Phiên {$soPhien} · nhấp chuột trực tiếp vào bảng thống kê để ghi thủ công · bot in đơn gửi phiên mới thì bảng tự sang cặp cột kế tiếp";
    }

    /**
     * Lấy (hoặc tự khởi tạo) bản ghi trạng thái phiên in đơn của ngày hiện tại từ DB `ops_print_day_states`.
     * Truyền `$ngay` (Y-m-d) của ngày đã qua để đọc dữ liệu ngày đó; ngày cũ chưa có bản ghi thì trả bản rỗng, không lưu.
     */
    private static function trangThaiNgay(?string $ngay = null): OpsPrintDayState
    {
        $homNay = now()->toDateString();

        if ($ngay !== null && $ngay !== $homNay) {
            return OpsPrintDayState::query()->where('business_date', $ngay)->first()
                ?? new OpsPrintDayState([
                    'business_date' => $ngay,
                    'current_session_no' => 1,
                    'is_new_day_reset' => true,
                    'draft_manual_entries' => [],
                    'pending_extra_items' => [],
                    'submitted_sessions' => [],
                    'confirmed_export_slip' => null,
                ]);
        }

        $hienTai = OpsPrintDayState::query()->where('business_date', $homNay)->first();
        if ($hienTai !== null) {
            return $hienTai;
        }

        $coNgayCu = OpsPrintDayState::query()->where('business_date', '<', $homNay)->exists();
        if ($coNgayCu) {
            DoiChieuSalework::moKhoaChotNgay();
        }

        return OpsPrintDayState::query()->create([
            'business_date' => $homNay,
            'current_session_no' => 1,
            'is_new_day_reset' => true,
            'draft_manual_entries' => [],
            'pending_extra_items' => [],
            'submitted_sessions' => [],
            'confirmed_export_slip' => null,
        ]);
    }

    /** Tự động reset về Phiên 1 khi bước sang ngày mới trên lịch hệ thống. */
    public static function kiemTraQuaNgayMoi(): void
    {
        self::trangThaiNgay();
    }

    public static function daChotNgay(): bool
    {
        return DoiChieuSalework::daChot();
    }

    public static function soPhienHienTai(?string $ngay = null): int
    {
        return max(1, (int) self::trangThaiNgay($ngay)->current_session_no);
    }

    public static function maPhienHienTai(?string $ngay = null): string
    {
        return self::tienToMaPhien(self::trangThaiNgay($ngay)).'-P'.self::soPhienHienTai($ngay);
    }

    /** Ngày có phiên bot in đơn gửi hoặc phần nhập tay chưa nộp. Hôm nay luôn coi là có. `$ngay` dạng Y-m-d. */
    public static function coDuLieuNgay(string $ngay): bool
    {
        if ($ngay === now()->toDateString()) {
            return true;
        }

        $state = self::trangThaiNgay($ngay);

        return ! empty($state->submitted_sessions) || ! empty($state->draft_manual_entries);
    }

    /** @return list<array<string, mixed>> */
    public static function lichSuPhien(?string $ngay = null): array
    {
        $ds = self::trangThaiNgay($ngay)->submitted_sessions;

        return is_array($ds) ? $ds : [];
    }

    /** Các cột nhập tay cả ngày của bảng THỐNG KÊ, đúng thứ tự và tiêu đề trong sheet ĐƠN HÀNG (sau các cặp phiên). */
    public const COT_PHU = [
        'thieu' => 'Thiếu',
        'tiktok' => 'Tiktok',
        'ns' => 'NS',
        'ht' => 'HT',
        'ht_tiktok' => 'HT TikTok',
    ];

    /** Số cặp cột phiên (Shopee | Tiktok) tối thiểu của bảng THỐNG KÊ, như sheet: B/C đến L/M. */
    public const SO_CAP_PHIEN_TOI_THIEU = 6;

    /**
     * Số ở các cột cả ngày (Thiếu, Tiktok, NS, HT) theo sản phẩm, chỉ gồm ô đã có số.
     * Cột Thiếu = số gõ tay trên bảng + quà đã chọn trong các note thiếu quà của ngày. Quà của note được tính lúc đọc,
     * không chép sang chỗ khác: xoá hoặc sửa note là số tự đổi theo, không bao giờ cộng hai lần.
     *
     * @return array<string, array<string, int>> san_pham => cot => số lượng
     */
    public static function cotPhuNgay(?string $ngay = null): array
    {
        $state = self::trangThaiNgay($ngay);
        $ketQua = self::cotPhuGoTay($state);

        foreach (self::quaTuNote($state) as $khoa => $so) {
            $ketQua[$khoa]['thieu'] = ($ketQua[$khoa]['thieu'] ?? 0) + $so;
        }

        return $ketQua;
    }

    /** @return array<string, array<string, int>> Phần gõ tay của các cột cả ngày: san_pham => cot => số lượng. */
    private static function cotPhuGoTay(OpsPrintDayState $state): array
    {
        $luu = $state->sheet_extra_columns;
        $ketQua = [];

        foreach (is_array($luu) ? $luu : [] as $khoa => $cot) {
            foreach (array_keys(self::COT_PHU) as $tenCot) {
                $so = (int) ($cot[$tenCot] ?? 0);

                if ($so > 0) {
                    $ketQua[(string) $khoa][$tenCot] = $so;
                }
            }
        }

        return $ketQua;
    }

    /** @return array<string, int> Tổng quà đã chọn trong các note thiếu quà của một ngày: san_pham => số lượng. */
    private static function quaTuNote(OpsPrintDayState $state): array
    {
        $ds = $state->gift_shortage_notes;
        $tong = [];

        foreach (is_array($ds) ? $ds : [] as $note) {
            foreach ($note['qua'] ?? [] as $khoa => $so) {
                if ((int) $so > 0) {
                    $tong[(string) $khoa] = ($tong[(string) $khoa] ?? 0) + (int) $so;
                }
            }
        }

        return $tong;
    }

    /**
     * Ghi số cho 1 ô cột cả ngày của hôm nay. Số 0 là xoá phần gõ tay.
     * Ở cột Thiếu, số gõ vào là số hiện trên ô (gồm cả quà từ note) nên chỉ lưu phần vượt quá số của note.
     *
     * @return ?int số hiện trên ô sau khi ghi; null nếu sản phẩm hoặc cột không hợp lệ
     */
    public static function capNhatCotPhuThuCong(string $sanPham, string $cot, int $soLuong): ?int
    {
        self::kiemTraQuaNgayMoi();

        if (! isset(DuLieuMau::sanPham()[$sanPham]) || ! array_key_exists($cot, self::COT_PHU)) {
            return null;
        }

        $soLuong = max(0, min(100000, $soLuong));

        return DB::transaction(function () use ($sanPham, $cot, $soLuong): int {
            $state = self::khoaNgayHomNay();
            $tuNote = $cot === 'thieu' ? (self::quaTuNote($state)[$sanPham] ?? 0) : 0;
            $goTay = max(0, $soLuong - $tuNote);
            $luu = is_array($state->sheet_extra_columns) ? $state->sheet_extra_columns : [];

            if ($goTay === 0) {
                unset($luu[$sanPham][$cot]);

                if (($luu[$sanPham] ?? []) === []) {
                    unset($luu[$sanPham]);
                }
            } else {
                $luu[$sanPham][$cot] = $goTay;
            }

            $state->update(['sheet_extra_columns' => $luu]);

            return $goTay + $tuNote;
        });
    }

    /** Dòng của hôm nay, khoá lại đến hết transaction để hai người ghi cùng lúc không đè mất số của nhau. */
    private static function khoaNgayHomNay(): OpsPrintDayState
    {
        return OpsPrintDayState::query()
            ->where('business_date', now()->toDateString())
            ->lockForUpdate()
            ->firstOrFail();
    }

    /**
     * Dữ liệu bảng "THỐNG KÊ NGÀY dd/mm" giống tab THỐNG KÊ MỚI của sheet ĐƠN HÀNG: mỗi phiên một cặp cột
     * (Shopee | Tiktok), rồi Thiếu, Tiktok, NS, HT và TỔNG = cộng tất cả các cột đó.
     *
     * `da_nop` là số các phiên bot in đơn đã gửi: ô của các phiên này sửa được như ô cũ trong sheet.
     *
     * `tu_note` là phần của ô Thiếu đến từ note thiếu quà.
     *
     * @return array{so_cap: int, phien_hien_tai: int, da_nop: list<int>, dong: list<array{khoa: string, ten: string, cap: array<int, array{shopee: int, tiktok: int}>, phu: array<string, int>, tu_note: int, tong: int}>}
     */
    public static function bangThongKe(?string $ngay = null): array
    {
        $phienHienTai = self::soPhienHienTai($ngay);

        $daNop = [];
        foreach (self::lichSuPhien($ngay) as $phien) {
            $daNop[(int) ($phien['so_phien'] ?? 0)] = is_array($phien['theo_san_pham'] ?? null) ? $phien['theo_san_pham'] : [];
        }

        $dangMo = self::theoSanPhamPhienHienTai($ngay);
        $cotPhu = self::cotPhuNgay($ngay);
        $tuNote = self::quaTuNote(self::trangThaiNgay($ngay));
        $soCap = max(self::SO_CAP_PHIEN_TOI_THIEU, $phienHienTai, $daNop === [] ? 0 : max(array_keys($daNop)));

        // Sản phẩm trong danh mục theo đúng thứ tự hàng của sheet; sản phẩm đã tắt nhưng còn số liệu trong ngày vẫn hiện thêm ở cuối.
        $khoaSanPham = array_keys(DuLieuMau::sanPham());
        $khoaCoSo = array_merge(array_keys($cotPhu), ...array_map('array_keys', array_values($daNop)));
        foreach (array_unique($khoaCoSo) as $khoa) {
            if (! in_array($khoa, $khoaSanPham, true)) {
                $khoaSanPham[] = (string) $khoa;
            }
        }

        $dong = [];
        foreach ($khoaSanPham as $khoa) {
            $cap = [];
            $tong = 0;

            for ($i = 1; $i <= $soCap; $i++) {
                $nguon = $daNop[$i][$khoa] ?? ($i === $phienHienTai ? ($dangMo[$khoa] ?? []) : []);
                $cap[$i] = ['shopee' => (int) ($nguon['Shopee'] ?? 0), 'tiktok' => (int) ($nguon['TikTok'] ?? 0)];
                $tong += $cap[$i]['shopee'] + $cap[$i]['tiktok'];
            }

            $phu = [];
            foreach (array_keys(self::COT_PHU) as $tenCot) {
                $phu[$tenCot] = (int) ($cotPhu[$khoa][$tenCot] ?? 0);
                $tong += $phu[$tenCot];
            }

            $dong[] = [
                'khoa' => $khoa, 'ten' => DuLieuMau::ten($khoa), 'cap' => $cap, 'phu' => $phu,
                'tu_note' => (int) ($tuNote[$khoa] ?? 0), 'tong' => $tong,
            ];
        }

        $soDaNop = array_keys($daNop);
        sort($soDaNop);

        return ['so_cap' => $soCap, 'phien_hien_tai' => $phienHienTai, 'da_nop' => $soDaNop, 'dong' => $dong];
    }

    /**
     * Bảng note thiếu quà do nhân viên ghi khi kiểm đơn. Note có chọn quà (`qua`) thì số đó cộng vào cột Thiếu
     * của bảng thống kê và trừ tồn; note chỉ có chữ thì không cộng.
     *
     * @return list<array{id: string, ma: ?string, noi_dung: string, nguoi: string, luc: string, phien: int, qua?: array<string, int>}>
     */
    public static function ghiChuThieuQua(?string $ngay = null): array
    {
        $ds = self::trangThaiNgay($ngay)->gift_shortage_notes;

        return is_array($ds) ? array_values($ds) : [];
    }

    /**
     * Ghi 1 note thiếu quà vào phiên `$phien`. Không truyền phiên (hoặc phiên không có trong ngày) thì lấy phiên
     * của mã vận đơn / mã đơn bot đã gửi hôm nay, không thấy mã thì lấy phiên vừa in xong gần nhất.
     * Ngày đã chốt thì không nhận quà, note chỉ còn chữ.
     *
     * @param  array<string, int|string>  $qua  khoá sản phẩm => số lượng thiếu
     */
    public static function themGhiChuThieuQua(?string $ma, string $noiDung, ?int $phien = null, array $qua = []): void
    {
        $noiDung = trim($noiDung);
        $qua = self::daChotNgay() ? [] : self::chuanHoaQua($qua);

        if ($noiDung === '' && $qua === []) {
            return;
        }

        if ($phien === null || ! array_key_exists($phien, self::luaChonPhienGhiChu())) {
            $phien = self::phienTheoMa($ma) ?? self::phienMacDinhGhiChu();
        }

        $note = [
            'id' => (string) Str::uuid(),
            'ma' => trim((string) $ma) !== '' ? trim((string) $ma) : null,
            'noi_dung' => $noiDung,
            'nguoi' => auth()->user()?->name ?: (VaiTro::laAdmin() ? 'Admin' : 'NV Kho 1'),
            'luc' => now('Asia/Ho_Chi_Minh')->format('H:i'),
            'phien' => $phien,
        ] + ($qua === [] ? [] : ['qua' => $qua]);

        self::suaDanhSachNote(fn (array $ds): array => [...$ds, $note]);
    }

    /** Đổi phiên của 1 note hôm nay (bấm vào ô Phiên trong danh sách note). */
    public static function doiPhienGhiChuThieuQua(string $id, int $phien): void
    {
        if (! array_key_exists($phien, self::luaChonPhienGhiChu())) {
            return;
        }

        self::suaDanhSachNote(fn (array $ds): array => array_map(
            fn (array $r): array => ($r['id'] ?? null) === $id ? ['phien' => $phien] + $r : $r,
            $ds,
        ));
    }

    /**
     * Cộng thêm quà vào 1 note đã ghi, hoặc bỏ 1 sản phẩm khỏi note (`$boSanPham`). Ngày đã chốt thì không đổi.
     *
     * @param  array<string, int>  $them  khoá sản phẩm => số lượng cộng thêm
     */
    public static function doiQuaGhiChuThieuQua(string $id, array $them = [], ?string $boSanPham = null): void
    {
        if (self::daChotNgay()) {
            return;
        }

        self::suaDanhSachNote(fn (array $ds): array => array_map(function (array $r) use ($id, $them, $boSanPham): array {
            if (($r['id'] ?? null) !== $id) {
                return $r;
            }

            $qua = $r['qua'] ?? [];
            foreach (self::chuanHoaQua($them) as $khoa => $so) {
                $qua[$khoa] = min(self::QUA_TOI_DA, (int) ($qua[$khoa] ?? 0) + $so);
            }
            if ($boSanPham !== null) {
                unset($qua[$boSanPham]);
            }

            unset($r['qua']);

            return $qua === [] ? $r : $r + ['qua' => $qua];
        }, $ds));
    }

    /**
     * Chỉ giữ sản phẩm có trong danh mục và số lượng dương.
     *
     * @param  array<array-key, mixed>  $qua
     * @return array<string, int>
     */
    private static function chuanHoaQua(array $qua): array
    {
        $sanPham = DuLieuMau::sanPham();
        $ketQua = [];

        foreach ($qua as $khoa => $so) {
            $so = is_numeric($so) ? (int) $so : 0;

            if ($so > 0 && isset($sanPham[$khoa])) {
                $ketQua[(string) $khoa] = min(self::QUA_TOI_DA, $so);
            }
        }

        return $ketQua;
    }

    /** @param  callable(list<array<string, mixed>>): array<int, array<string, mixed>>  $sua */
    private static function suaDanhSachNote(callable $sua): void
    {
        self::kiemTraQuaNgayMoi();

        DB::transaction(function () use ($sua): void {
            $state = self::khoaNgayHomNay();
            $ds = is_array($state->gift_shortage_notes) ? array_values($state->gift_shortage_notes) : [];

            $state->update(['gift_shortage_notes' => array_values($sua($ds))]);
        });
    }

    /**
     * Các phiên hôm nay gắn note được: Phiên 1 đến phiên đang mở.
     *
     * @return array<int, string> số phiên => nhãn
     */
    public static function luaChonPhienGhiChu(): array
    {
        $dangMo = self::soPhienHienTai();
        $ds = [];

        for ($i = 1; $i <= $dangMo; $i++) {
            $ds[$i] = $i === $dangMo ? "Phiên {$i} (đang mở)" : "Phiên {$i}";
        }

        return $ds;
    }

    /** Phiên mặc định của note: phiên bot vừa in xong gần nhất (nhân viên kiểm đơn sau khi in), chưa có thì phiên đang mở. */
    public static function phienMacDinhGhiChu(): int
    {
        $daNop = array_map(fn (array $p): int => (int) ($p['so_phien'] ?? 0), self::lichSuPhien());

        return $daNop === [] ? self::soPhienHienTai() : max($daNop);
    }

    /** Phiên của mã vận đơn (hoặc mã đơn) bot in đơn đã gửi hôm nay; null nếu không thấy hoặc là mã hoả tốc gửi riêng. */
    public static function phienTheoMa(?string $ma): ?int
    {
        $ma = VanDonKho::chuanHoa($ma);

        if ($ma === '') {
            return null;
        }

        $homNay = now()->toDateString();
        $vanDon = KhoTam::lay('van_don', []);
        $banGhi = $vanDon[$ma] ?? collect($vanDon)->first(
            fn (array $d): bool => ($d['ngay'] ?? null) === $homNay && VanDonKho::chuanHoa($d['ma_don'] ?? null) === $ma,
        );

        if (! is_array($banGhi) || ($banGhi['ngay'] ?? null) !== $homNay
            || preg_match('/^Phiên (\d+)$/u', (string) ($banGhi['phien'] ?? ''), $khop) !== 1) {
            return null;
        }

        $phien = (int) $khop[1];

        return array_key_exists($phien, self::luaChonPhienGhiChu()) ? $phien : null;
    }

    /** Xoá 1 note hôm nay. Ngày đã chốt thì note có quà giữ nguyên, vì xoá sẽ đổi số đã chốt. */
    public static function xoaGhiChuThieuQua(string $id): void
    {
        $daChot = self::daChotNgay();

        self::suaDanhSachNote(fn (array $ds): array => array_filter(
            $ds,
            fn (array $r): bool => ($r['id'] ?? null) !== $id || ($daChot && ! empty($r['qua'])),
        ));
    }

    /** @return array<string, array<string, int>> Mã phiếu => sản phẩm => số lượng (chỉ của phiên đang mở). */
    public static function dongPhieuPhienHienTai(?string $ngay = null): array
    {
        $state = self::trangThaiNgay($ngay);
        $soPhien = max(1, (int) $state->current_session_no);
        $maPhien = self::tienToMaPhien($state).'-P'.$soPhien;
        $nhapTay = is_array($state->draft_manual_entries) ? $state->draft_manual_entries : [];
        $daResetNgayMoi = (bool) $state->is_new_day_reset;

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
    public static function thongTinPhieuPhienHienTai(?string $ngay = null): array
    {
        $state = self::trangThaiNgay($ngay);
        $soPhien = max(1, (int) $state->current_session_no);
        $maPhien = self::tienToMaPhien($state).'-P'.$soPhien;
        $nhapTay = is_array($state->draft_manual_entries) ? $state->draft_manual_entries : [];
        $daResetNgayMoi = (bool) $state->is_new_day_reset;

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
    public static function theoSanPhamPhienHienTai(?string $ngay = null): array
    {
        $thongTin = self::thongTinPhieuPhienHienTai($ngay);
        $ketQua = [];

        foreach (DuLieuMau::sanPham() as $khoa => $sp) {
            $ketQua[$khoa] = ['Shopee' => 0, 'TikTok' => 0];
        }

        foreach (self::dongPhieuPhienHienTai($ngay) as $ma => $dong) {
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

    /**
     * Tổng hợp theo sản phẩm của cả ngày (tất cả phiên đã nộp + phiên đang mở):
     * [san_pham => ['Shopee' => int, 'TikTok' => int, 'tong' => int]].
     *
     * @return array<string, array{Shopee: int, TikTok: int, tong: int}>
     */
    public static function theoSanPhamCaNgay(?string $ngay = null): array
    {
        $ketQua = [];

        foreach (DuLieuMau::sanPham() as $khoa => $sp) {
            $ketQua[$khoa] = ['Shopee' => 0, 'TikTok' => 0, 'tong' => 0];
        }

        foreach (self::lichSuPhien($ngay) as $phien) {
            foreach ($phien['theo_san_pham'] ?? [] as $khoa => $so) {
                $shopee = (int) ($so['Shopee'] ?? 0);
                $tiktok = (int) ($so['TikTok'] ?? 0);
                if (! isset($ketQua[$khoa])) {
                    $ketQua[$khoa] = ['Shopee' => 0, 'TikTok' => 0, 'tong' => 0];
                }
                $ketQua[$khoa]['Shopee'] += $shopee;
                $ketQua[$khoa]['TikTok'] += $tiktok;
                $ketQua[$khoa]['tong'] += $shopee + $tiktok;
            }
        }

        foreach (self::theoSanPhamPhienHienTai($ngay) as $khoa => $so) {
            $shopee = (int) ($so['Shopee'] ?? 0);
            $tiktok = (int) ($so['TikTok'] ?? 0);
            if (! isset($ketQua[$khoa])) {
                $ketQua[$khoa] = ['Shopee' => 0, 'TikTok' => 0, 'tong' => 0];
            }
            $ketQua[$khoa]['Shopee'] += $shopee;
            $ketQua[$khoa]['TikTok'] += $tiktok;
            $ketQua[$khoa]['tong'] += $shopee + $tiktok;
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

        DB::transaction(function () use ($sanPham, $kenh, $soLuong): void {
            $state = self::khoaNgayHomNay();
            $nhapTay = is_array($state->draft_manual_entries) ? $state->draft_manual_entries : [];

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
            $state->update(['draft_manual_entries' => $nhapTay]);
        });
    }

    /**
     * Sửa số 1 ô của phiên bot in đơn đã gửi hôm nay (giống sửa ô cũ trong sheet). Cập nhật cùng lúc số theo sản phẩm
     * (tồn kho, báo cáo tuần) và dòng phiếu của kênh đó (đối chiếu Salework). Số 0 là xoá ô. Trả về false nếu không có phiên đó.
     */
    public static function suaSoPhienDaNop(int $soPhien, string $sanPham, string $kenh, int $soLuong): bool
    {
        self::kiemTraQuaNgayMoi();

        if (! in_array($kenh, ['Shopee', 'TikTok'], true)) {
            return false;
        }

        $soLuong = max(0, min(100000, $soLuong));

        // Khoá dòng của ngày: bot in đơn gửi phiên mới đúng lúc này thì chờ bot ghi xong rồi mới sửa, không làm mất phiên của bot.
        return DB::transaction(function () use ($soPhien, $sanPham, $kenh, $soLuong): bool {
            $state = OpsPrintDayState::query()
                ->where('business_date', now()->toDateString())
                ->lockForUpdate()
                ->first();
            $lichSu = is_array($state?->submitted_sessions) ? $state->submitted_sessions : [];
            $viTri = collect($lichSu)->search(fn (array $p): bool => (int) ($p['so_phien'] ?? 0) === $soPhien);

            if ($viTri === false) {
                return false;
            }

            $phien = $lichSu[$viTri];
            $theoSp = is_array($phien['theo_san_pham'] ?? null) ? $phien['theo_san_pham'] : [];

            if (! isset(DuLieuMau::sanPham()[$sanPham]) && ! isset($theoSp[$sanPham])) {
                return false;
            }

            $cu = (int) ($theoSp[$sanPham][$kenh] ?? 0);
            if ($cu === $soLuong) {
                return true;
            }

            $theoSp[$sanPham] = [
                'Shopee' => (int) ($theoSp[$sanPham]['Shopee'] ?? 0),
                'TikTok' => (int) ($theoSp[$sanPham]['TikTok'] ?? 0),
            ];
            $theoSp[$sanPham][$kenh] = $soLuong;

            // Phiếu của kênh trong phiên: mã "<mã phiên>-SHOPEE" / "-TIKTOK" như lúc bot gửi.
            $maPhien = (string) ($phien['ma_phien'] ?? '');
            $ma = $maPhien.'-'.strtoupper($kenh);
            $dongPhieu = is_array($phien['dong_phieu'] ?? null) ? $phien['dong_phieu'] : [];
            $phieu = is_array($phien['phieu'] ?? null) ? $phien['phieu'] : [];

            $dong = $dongPhieu[$ma] ?? [];
            $moi = max(0, (int) ($dong[$sanPham] ?? 0) + $soLuong - $cu);
            if ($moi > 0) {
                $dong[$sanPham] = $moi;
            } else {
                unset($dong[$sanPham]);
            }

            if ($dong === []) {
                unset($dongPhieu[$ma], $phieu[$ma]);
            } else {
                $dongPhieu[$ma] = $dong;
                $phieu[$ma] = array_merge([
                    'ma' => $ma,
                    'ma_phien' => $maPhien,
                    'kenh' => $kenh,
                    'gio' => $phien['luc_nop'] ?? now('Asia/Ho_Chi_Minh')->format('d/m H:i'),
                    'so_don' => (int) ($phien['so_don'] ?? 0),
                    'phien' => "Phiên {$soPhien}",
                    'trang_thai' => 'Đã nộp',
                ], $phieu[$ma] ?? [], ['so_sp' => array_sum($dong)]);
            }

            $phien['theo_san_pham'] = $theoSp;
            $phien['dong_phieu'] = $dongPhieu;
            $phien['phieu'] = $phieu;
            $phien['so_sp'] = array_sum(array_map('array_sum', $dongPhieu));
            $phien['sua_tay'] = [...($phien['sua_tay'] ?? []), [
                'san_pham' => $sanPham,
                'kenh' => $kenh,
                'tu' => $cu,
                'thanh' => $soLuong,
                'nguoi' => auth()->user()?->name ?: (VaiTro::laAdmin() ? 'Admin' : 'NV Kho 1'),
                'luc' => now('Asia/Ho_Chi_Minh')->format('d/m H:i'),
            ]];
            $lichSu[$viTri] = $phien;

            $state->update(['submitted_sessions' => $lichSu]);

            return true;
        });
    }

    /** "ddmm" của ngày làm việc trong bản ghi, dùng làm tiền tố mã phiên. */
    private static function tienToMaPhien(OpsPrintDayState $state): string
    {
        $ngay = (string) $state->business_date;

        return $ngay !== '' && $ngay !== now()->toDateString()
            ? Carbon::parse($ngay)->format('dm')
            : now('Asia/Ho_Chi_Minh')->format('dm');
    }

    /** @return array<string, array<string, int>> Mã phiếu => sản phẩm => số lượng (gộp các phiên bot in đơn gửi và nhập tay trong ngày). */
    public static function duLieuSkill(?string $ngay = null): array
    {
        $tongHop = [];

        foreach (self::lichSuPhien($ngay) as $phienCu) {
            foreach ($phienCu['dong_phieu'] ?? [] as $ma => $dong) {
                $tongHop[$ma] = $dong;
            }
        }

        foreach (self::dongPhieuPhienHienTai($ngay) as $ma => $dong) {
            $tongHop[$ma] = $dong;
        }

        return $tongHop;
    }

    /** @return array<string, array<string, mixed>> Thông tin tất cả phiếu trong ngày (đã nộp + phiên hiện tại). */
    public static function thongTinPhieuSkill(?string $ngay = null): array
    {
        $tongHop = [];

        foreach (self::lichSuPhien($ngay) as $phienCu) {
            foreach ($phienCu['phieu'] ?? [] as $ma => $phieu) {
                $tongHop[$ma] = $phieu;
            }
        }

        foreach (self::thongTinPhieuPhienHienTai($ngay) as $ma => $phieu) {
            $tongHop[$ma] = $phieu;
        }

        return $tongHop;
    }

    /** Thêm 1 dòng vào bảng note thiếu quà (nhân viên ghi khi kiểm đơn). Phải chọn quà hoặc ghi chữ. */
    public function themGhiChu(): void
    {
        if ($this->dangXemNgayCu()) {
            return;
        }

        $qua = self::daChotNgay() ? [] : self::chuanHoaQua($this->ghiChuQua);

        $this->validate([
            'ghiChuMa' => ['nullable', 'string', 'max:60'],
            'ghiChuNoiDung' => [$qua === [] ? 'required' : 'nullable', 'string', 'max:300'],
            'ghiChuPhien' => ['required', 'integer', 'in:'.implode(',', array_keys(self::luaChonPhienGhiChu()))],
        ], [
            'ghiChuNoiDung.required' => self::daChotNgay() ? 'Nhập nội dung note thiếu quà.' : 'Chọn quà thiếu hoặc ghi nội dung note.',
            'ghiChuNoiDung.max' => 'Nội dung tối đa 300 ký tự.',
            'ghiChuPhien.*' => 'Chọn phiên của đơn thiếu quà.',
        ]);

        self::themGhiChuThieuQua($this->ghiChuMa, $this->ghiChuNoiDung, (int) $this->ghiChuPhien, $qua);
        $this->reset('ghiChuMa', 'ghiChuNoiDung', 'ghiChuPhienTuNhan', 'ghiChuQua');
        $this->ghiChuPhien = self::phienMacDinhGhiChu();

        if ($qua !== []) {
            $this->dispatch('phien-in-don-updated');
        }
    }

    /** Bấm nút quà nhanh hoặc chọn ở ô "Quà khác": cộng thêm vào quà của note sắp thêm. */
    public function chonQua(string $chon): void
    {
        foreach (self::quaCuaNut($chon) as $khoa => $so) {
            $this->ghiChuQua[$khoa] = min(self::QUA_TOI_DA, (int) ($this->ghiChuQua[$khoa] ?? 0) + $so);
        }

        $this->resetValidation('ghiChuNoiDung');
    }

    /** Bớt 1 ở quà đang chọn cho note sắp thêm; về 0 thì bỏ hẳn. */
    public function botQua(string $sanPham): void
    {
        $so = (int) ($this->ghiChuQua[$sanPham] ?? 0) - 1;

        if ($so > 0) {
            $this->ghiChuQua[$sanPham] = $so;
        } else {
            unset($this->ghiChuQua[$sanPham]);
        }
    }

    /** Chọn quà cho note đã ghi (kể cả note cũ chỉ có chữ). */
    public function themQuaGhiChu(string $id, string $chon): void
    {
        if ($this->dangXemNgayCu() || $chon === '') {
            return;
        }

        self::doiQuaGhiChuThieuQua($id, self::quaCuaNut($chon));
        $this->dispatch('phien-in-don-updated');
    }

    /** Bỏ 1 sản phẩm khỏi quà của note; note vẫn còn. */
    public function boQuaGhiChu(string $id, string $sanPham): void
    {
        if ($this->dangXemNgayCu()) {
            return;
        }

        self::doiQuaGhiChuThieuQua($id, boSanPham: $sanPham);
        $this->dispatch('phien-in-don-updated');
    }

    /** @return array<string, int> Quà ứng với 1 nút nhanh hoặc 1 khoá sản phẩm. */
    private static function quaCuaNut(string $chon): array
    {
        return self::chuanHoaQua(self::QUA_NHANH[$chon] ?? [$chon => 1]);
    }

    /** Nhập / quét mã vận đơn hoặc mã đơn bot đã gửi hôm nay thì ô Phiên tự chọn đúng phiên của đơn đó. */
    public function updatedGhiChuMa(): void
    {
        $phien = self::phienTheoMa($this->ghiChuMa);

        if ($phien !== null) {
            $this->ghiChuPhien = $phien;
            $this->ghiChuPhienTuNhan = true;
        } elseif ($this->ghiChuPhienTuNhan) {
            $this->ghiChuPhien = self::phienMacDinhGhiChu();
            $this->ghiChuPhienTuNhan = false;
        }
    }

    /** Nhân viên tự chọn phiên thì không còn là phiên tự nhận từ mã. */
    public function updatedGhiChuPhien(): void
    {
        $this->ghiChuPhienTuNhan = false;
    }

    public function doiPhienGhiChu(string $id, int|string $phien): void
    {
        if ($this->dangXemNgayCu()) {
            return;
        }

        self::doiPhienGhiChuThieuQua($id, (int) $phien);
    }

    public function xoaGhiChu(string $id): void
    {
        if ($this->dangXemNgayCu()) {
            return;
        }

        self::xoaGhiChuThieuQua($id);
        $this->dispatch('phien-in-don-updated');
    }

    public function content(Schema $schema): Schema
    {
        $duLieuView = fn (): array => [
            'ngay' => $this->ngayXemIso(),
            'chiXem' => $this->dangXemNgayCu(),
            'daChot' => ! $this->dangXemNgayCu() && self::daChotNgay(),
            'phienTuNhan' => $this->ghiChuPhienTuNhan,
            'quaDangChon' => self::chuanHoaQua($this->ghiChuQua),
            'maDangNhap' => $this->ghiChuMa,
        ];

        return $schema->components([
            View::make('filament.phien-in-don.chon-ngay')
                ->viewData(fn (): array => ['dsNgay' => self::danhSachNgayXem(), 'chiXem' => $this->dangXemNgayCu()]),
            Callout::make('Đã chốt ngày hôm nay')
                ->description('Hết ngày đã chốt, bảng chỉ xem. Sang ngày mới hệ thống tự mở bảng trống, bắt đầu từ Phiên 1.')
                ->info()
                ->visible(fn (): bool => ! $this->dangXemNgayCu() && self::daChotNgay()),
            // Bảng THỐNG KÊ NGÀY giống tab THỐNG KÊ MỚI của sheet ĐƠN HÀNG; khoá theo ngày để đổi ngày là dựng lại bảng.
            Livewire::make(PhienInDonThongKeNgay::class, fn (): array => ['ngay' => $this->ngayXemIso()])
                ->key(fn (): string => 'thong-ke-'.($this->ngayXemIso() ?? 'hom-nay')),
            View::make('filament.phien-in-don.note-thieu-qua')->viewData($duLieuView),
        ]);
    }
}
