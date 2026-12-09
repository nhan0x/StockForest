<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\PhienInDonThongKeNgay;
use App\Models\OpsPrintDayState;
use App\Support\DuLieuMau;
use App\Support\Kho\DanhMuc;
use App\Support\Kho\VanDonKho;
use App\Support\VaiTro;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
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
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use UnitEnum;

class PhienInDon extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPrinter;

    protected static string|UnitEnum|null $navigationGroup = 'Làm việc hằng ngày';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Phiên in đơn';

    protected static ?string $slug = 'phien-in-don';

    /** Ngày đang xem (Y-m-d) lấy từ ô chọn ngày, lưu trên URL `?ngay=`. Trống hoặc không hợp lệ là hôm nay. */
    #[Url(as: 'ngay')]
    public ?string $ngayXem = null;

    public function getTitle(): string
    {
        $ngay = $this->ngayXemIso();

        return 'Phiên in đơn · '.($ngay === null ? now('Asia/Ho_Chi_Minh')->format('d/m') : Carbon::parse($ngay)->format('d/m'));
    }

    public function mount(): void
    {
        self::kiemTraQuaNgayMoi();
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

        $this->resetTable();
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
        $this->resetTable();
    }

    public function getSubheading(): string
    {
        if ($this->dangXemNgayCu()) {
            return 'Đang xem ngày cũ · chỉ xem, không sửa được · chọn "Hôm nay" ở ô chọn ngày để quay lại làm việc';
        }

        $pending = count(self::ngoaiFilePending());
        $soPhien = self::soPhienHienTai();

        return "Phiên {$soPhien} · nhấp chuột trực tiếp vào bảng thống kê để ghi thủ công · nộp phiên để chuyển sang phiên tiếp theo"
            .($pending > 0 ? " · {$pending} dòng ngoài file chờ xác nhận" : '');
    }

    private const LY_DO_NGOAI_FILE = [
        'Quà không hiện' => 'Quà không hiện',
        'Bù hàng' => 'Bù hàng',
        'Đơn hỏa tốc' => 'Đơn hỏa tốc',
        'Đơn ngoài sàn' => 'Đơn ngoài sàn',
    ];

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

    /** Reset toàn bộ bộ đếm phiên và lịch sử phiên về Phiên 1 cho ngày mới. */
    public static function resetSangNgayMoi(): void
    {
        OpsPrintDayState::query()->updateOrCreate(
            ['business_date' => now()->toDateString()],
            [
                'current_session_no' => 1,
                'is_new_day_reset' => true,
                'draft_manual_entries' => [],
                'pending_extra_items' => [],
                'submitted_sessions' => [],
                'confirmed_export_slip' => null,
            ],
        );

        DoiChieuSalework::moKhoaChotNgay();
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

    /** Phiếu xuất đã xác nhận (đọc từ DB `ops_print_day_states`), null nếu chưa xác nhận. */
    public static function phieuXuat(?string $ngay = null): ?array
    {
        $phieu = self::trangThaiNgay($ngay)->confirmed_export_slip;

        return is_array($phieu) ? $phieu : null;
    }

    /** Hàng ngoài file đã thêm trong ngày, chưa xác nhận phiếu. */
    public static function ngoaiFilePending(): array
    {
        $ds = self::trangThaiNgay()->pending_extra_items;

        return is_array($ds) ? $ds : [];
    }

    /**
     * Đối chiếu số lượng sản phẩm của một phiên với bảng "Quà tặng đang áp dụng".
     * Trả về danh sách sản phẩm quà nghi ngờ bị thiếu (số trong file + đã bổ sung < mức dự kiến theo quy tắc).
     *
     * @param  array<string, array{Shopee: int, TikTok: int}>  $theoSp
     * @param  list<array<string, mixed>>  $ngoaiFile
     * @return list<array{qua: string, ten_qua: string, du_kien: int, hien_co: int, thieu: int, tu_sp: list<string>}>
     */
    public static function tinhCanhBaoQua(array $theoSp, array $ngoaiFile = []): array
    {
        $soSp = [];
        foreach ($theoSp as $khoa => $kenh) {
            $soSp[$khoa] = (int) ($kenh['Shopee'] ?? 0) + (int) ($kenh['TikTok'] ?? 0);
        }

        $quaDaBoSung = [];
        foreach ($ngoaiFile as $item) {
            if (($item['ly_do'] ?? '') === 'Quà không hiện') {
                $khoa = (string) ($item['san_pham'] ?? '');
                $quaDaBoSung[$khoa] = ($quaDaBoSung[$khoa] ?? 0) + (int) ($item['so_luong'] ?? 0);
            }
        }

        $nhomTheoQua = [];
        foreach (DuLieuMau::chuongTrinhQua() as $rule) {
            $slChinh = $soSp[$rule['chinh']] ?? 0;
            $slMua = max(1, (int) ($rule['so_luong_mua'] ?? 1));
            $soLan = intdiv($slChinh, $slMua);
            if ($soLan <= 0) {
                continue;
            }
            $dsQua = $rule['qua_tang'] ?? [['san_pham' => $rule['qua'], 'so_luong' => $rule['so_luong']]];
            foreach ($dsQua as $itemQua) {
                $qua = (string) $itemQua['san_pham'];
                $slQua = max(1, (int) $itemQua['so_luong']);
                $nhomTheoQua[$qua]['du_kien'] = ($nhomTheoQua[$qua]['du_kien'] ?? 0) + ($soLan * $slQua);
                $nhomTheoQua[$qua]['tu_sp'][] = $slMua > 1
                    ? DuLieuMau::ten($rule['chinh'])." ({$slChinh}, mua {$slMua} tặng {$slQua})"
                    : DuLieuMau::ten($rule['chinh'])." ({$slChinh})";
            }
        }

        $canhBao = [];
        foreach ($nhomTheoQua as $qua => $info) {
            $hienCo = ($soSp[$qua] ?? 0) + ($quaDaBoSung[$qua] ?? 0);
            if ($hienCo < $info['du_kien']) {
                $canhBao[] = [
                    'qua' => $qua,
                    'ten_qua' => DuLieuMau::ten($qua),
                    'du_kien' => $info['du_kien'],
                    'hien_co' => $hienCo,
                    'thieu' => $info['du_kien'] - $hienCo,
                    'tu_sp' => $info['tu_sp'],
                ];
            }
        }

        return $canhBao;
    }

    /**
     * Lọc ra từng đơn nghi thiếu quà: áp quy tắc quà lên sản phẩm của chính đơn đó (bot gửi kèm theo mã vận đơn).
     * Đơn không có danh sách sản phẩm thì bỏ qua (không đủ dữ liệu để kết luận).
     *
     * @param  list<array<string, mixed>>  $dsDon  Mỗi phần tử: code, carrier, channel?, order_code?, items?: list<{product_key, units}>
     * @return list<array{ma_van_don: string, ma_don: ?string, kenh: string, san_pham: string, thieu: string}>
     */
    public static function donNghiThieuQua(array $dsDon): array
    {
        $ketQua = [];
        foreach ($dsDon as $don) {
            $items = $don['items'] ?? [];
            if (! is_array($items) || $items === []) {
                continue;
            }

            $theoSp = [];
            foreach ($items as $it) {
                $pk = (string) ($it['product_key'] ?? '');
                $sl = (int) ($it['units'] ?? 0);
                if ($pk === '' || $sl <= 0) {
                    continue;
                }
                $theoSp[$pk]['Shopee'] = ($theoSp[$pk]['Shopee'] ?? 0) + $sl;
                $theoSp[$pk]['TikTok'] = 0;
            }

            $canhBao = self::tinhCanhBaoQua($theoSp);
            if ($canhBao === []) {
                continue;
            }

            $maDon = trim((string) ($don['order_code'] ?? ''));
            $ketQua[] = [
                'ma_van_don' => VanDon::chuanHoaMa((string) ($don['code'] ?? '')),
                'ma_don' => $maDon !== '' ? $maDon : null,
                'kenh' => (string) ($don['channel'] ?? match ((string) ($don['carrier'] ?? '')) {
                    'spx', 'hoa-toc' => 'Shopee',
                    'ngoai-san' => 'Ngoài sàn',
                    default => 'TikTok',
                }),
                'san_pham' => collect($theoSp)
                    ->map(fn (array $so, string $pk): string => DuLieuMau::ten($pk).' ×'.$so['Shopee'])
                    ->implode(', '),
                'thieu' => collect($canhBao)
                    ->map(fn (array $c): string => $c['ten_qua'].' ×'.$c['thieu'])
                    ->implode(', '),
            ];
        }

        return $ketQua;
    }

    /** @return list<array{qua: string, ten_qua: string, du_kien: int, hien_co: int, thieu: int, tu_sp: list<string>}> */
    public static function canhBaoQuaPhienHienTai(): array
    {
        // Không tính cảnh báo thiếu quà theo tổng cả phiên vì không biết từng đơn mua gì
        // (tránh cộng dồn đơn mua lẻ hoặc lẫn hàng khách tự mua vào quà tặng).
        return [];
    }

    /** Số phiên đã nộp đang gắn cờ "Cần kiểm tra quà" (chỉ tính phiên có đơn cụ thể nghi thiếu quà theo rule). */
    public static function soPhienChoKiemQua(?string $ngay = null): int
    {
        return collect(self::lichSuPhien($ngay))
            ->filter(fn (array $p): bool => ($p['kiem_tra_qua']['trang_thai'] ?? null) === 'cho_kiem_tra'
                && ! empty($p['kiem_tra_qua']['don_nghi_thieu'] ?? []))
            ->count();
    }

    /** Toàn bộ dòng quà bổ sung vào các phiên đã nộp trong ngày. @return list<array<string, mixed>> */
    public static function quaBoSungTrongNgay(): array
    {
        $ds = [];
        foreach (self::lichSuPhien() as $p) {
            foreach ($p['kiem_tra_qua']['bo_sung'] ?? [] as $row) {
                $ds[] = $row;
            }
        }

        return $ds;
    }

    public static function daNhapTay(): bool
    {
        $nhapTay = self::trangThaiNgay()->draft_manual_entries;

        return ! empty($nhapTay);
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
        $state = self::trangThaiNgay();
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

    /** Nộp phiên hiện tại vào lịch sử phiên và chuyển sang phiên tiếp theo. */
    public function nopPhienHienTai(?string $xuLyQua = null, ?string $ghiChuQua = null): void
    {
        self::kiemTraQuaNgayMoi();

        if (self::daChotNgay()) {
            Notification::make()
                ->title('Ngày đã chốt, không thể nộp thêm phiên')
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
        $theoSp = self::theoSanPhamPhienHienTai();
        $pending = self::ngoaiFilePending();
        $canhBao = [];

        $trangThaiQua = empty($pending) ? 'binh_thuong' : 'da_bo_sung';

        $state = self::trangThaiNgay();
        $daResetNgayMoi = (bool) $state->is_new_day_reset;
        $nhapTayHienTai = is_array($state->draft_manual_entries) ? $state->draft_manual_entries : [];

        $nguon = match (true) {
            $soPhien === 1 && ! self::daNhapTay() && ! $daResetNgayMoi => 'Bot in đơn gửi',
            $soPhien === 1 && ! $daResetNgayMoi && count($nhapTayHienTai) < 2 => 'Bot in đơn + Ghi tay',
            default => 'Ghi thủ công',
        };

        $lichSu = self::lichSuPhien();
        $lichSu[] = [
            'so_phien' => $soPhien,
            'ma_phien' => $maPhien,
            'nguoi_nop' => auth()->user()?->name ?: (VaiTro::laAdmin() ? 'Admin' : 'NV Kho 1'),
            'luc_nop' => now()->format('d/m H:i'),
            'nguon' => $nguon,
            'so_don' => $soDon,
            'so_sp' => $soSanPham,
            'phieu' => $phieu,
            'dong_phieu' => $dongPhieu,
            'theo_san_pham' => $theoSp,
            'kiem_tra_qua' => [
                'trang_thai' => $trangThaiQua,
                'canh_bao' => $canhBao,
                'ghi_chu' => trim((string) $ghiChuQua),
                'bo_sung' => $pending,
            ],
        ];

        $phienTiepTheo = $soPhien + 1;
        $state->update([
            'submitted_sessions' => $lichSu,
            'current_session_no' => $phienTiepTheo,
            'draft_manual_entries' => [],
            'pending_extra_items' => [],
        ]);

        $this->resetTable();
        $this->dispatch('phien-in-don-updated');

        $thongBao = Notification::make()
            ->title("Đã nộp Phiên {$soPhien} ({$maPhien}) · Chuyển sang Phiên {$phienTiepTheo}");

        if ($trangThaiQua === 'cho_kiem_tra') {
            $thongBao
                ->body("{$soSanPham} sản phẩm đã lưu · Phiên {$soPhien} đang gắn cờ \"Cần kiểm tra quà\" trong Lịch sử phiên.")
                ->warning()
                ->send();

            return;
        }

        $thongBao
            ->body("{$soSanPham} sản phẩm đã được lưu vào Lịch sử phiên.")
            ->success()
            ->send();
    }

    /** Đánh dấu một phiên đã nộp là đã kiểm tra và không thiếu quà. */
    public function xacNhanKhongThieuQua(int $soPhien): void
    {
        if ($this->dangXemNgayCu() || self::daChotNgay()) {
            return;
        }

        $lichSu = self::lichSuPhien();
        foreach ($lichSu as $i => $item) {
            if (($item['so_phien'] ?? null) === $soPhien) {
                $lichSu[$i]['kiem_tra_qua']['trang_thai'] = 'khong_thieu';
                $lichSu[$i]['kiem_tra_qua']['canh_bao'] = [];
                $lichSu[$i]['kiem_tra_qua']['xac_nhan_luc'] = now()->format('H:i');
                $lichSu[$i]['kiem_tra_qua']['xac_nhan_boi'] = VaiTro::laAdmin() ? 'Admin' : 'NV Kho 1';
                break;
            }
        }

        self::trangThaiNgay()->update(['submitted_sessions' => $lichSu]);
        $this->dispatch('phien-in-don-updated');

        Notification::make()
            ->title("Phiên {$soPhien} · Đã xác nhận không thiếu quà")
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

    private function apDungQuyTacQua(?string $khoaChinh, mixed $soLuongMua, Set $set): void
    {
        if (blank($khoaChinh)) {
            return;
        }

        $slMua = max(1, (int) ($soLuongMua ?: 1));
        $ketQua = DuLieuMau::tinhQuaTheoQuyTac($khoaChinh, $slMua);

        if ($ketQua === null || ! $ketQua['du_dieu_kien']) {
            return;
        }

        $set('san_pham', $ketQua['rule']['qua']);
        $set('so_luong', (string) $ketQua['tong_qua']);
        $set('ly_do', 'Quà không hiện');
    }

    /** @return array{text: string, color: string} */
    private function goiYQua(?string $khoaChinh, mixed $soLuongMua = 1): array
    {
        if (blank($khoaChinh)) {
            return ['text' => '', 'color' => 'info'];
        }

        $slMua = max(1, (int) ($soLuongMua ?: 1));
        $ketQua = DuLieuMau::tinhQuaTheoQuyTac($khoaChinh, $slMua);

        if ($ketQua === null) {
            return ['text' => '', 'color' => 'info'];
        }

        $rule = $ketQua['rule'];
        $tenChinh = DuLieuMau::ten($rule['chinh']);
        $moTaQuaRule = DuLieuMau::moTaQuaTang($rule);
        $slMuaRule = (int) ($rule['so_luong_mua'] ?? 1);

        if (! $ketQua['du_dieu_kien']) {
            return [
                'text' => "⚠ Quy tắc yêu cầu mua tối thiểu {$slMuaRule} × {$tenChinh} mới được tặng {$moTaQuaRule} (đang nhập {$slMua})",
                'color' => 'warning',
            ];
        }

        $moTaQuaThucTe = DuLieuMau::moTaQuaTang($rule, $ketQua['so_lan']);

        return [
            'text' => "✓ Theo quy tắc (mua {$slMuaRule} × {$tenChinh} → tặng {$moTaQuaRule}): khách mua {$slMua} → tặng {$moTaQuaThucTe} — đã điền tự động, có thể sửa bên dưới",
            'color' => 'info',
        ];
    }

    protected function getFooterWidgets(): array
    {
        // Bảng nhập số lượng chỉ dành cho phiên đang mở của hôm nay; ngày cũ xem tổng ở Lịch sử phiên.
        return $this->dangXemNgayCu() ? [] : [PhienInDonThongKeNgay::class];
    }

    public function getFooterWidgetsColumns(): int|array
    {
        return 1;
    }

    public function content(Schema $schema): Schema
    {
        $ngay = fn (): ?string => $this->ngayXemIso();
        $duLieuView = fn (): array => ['ngay' => $this->ngayXemIso(), 'chiXem' => $this->dangXemNgayCu()];

        return $schema->components([
            View::make('filament.phien-in-don.chon-ngay')
                ->viewData(fn (): array => ['dsNgay' => self::danhSachNgayXem(), 'chiXem' => $this->dangXemNgayCu()]),
            View::make('filament.phien-in-don.tong-quan')->viewData($duLieuView),
            Callout::make('Đã chốt ngày hôm nay')
                ->description('Hết ngày đã chốt. Khi qua ngày mới, hệ thống tự động reset về Phiên 1 — hoặc bạn có thể nhấn "Qua ngày mới" để bắt đầu lại ngay.')
                ->info()
                ->visible(fn (): bool => ! $this->dangXemNgayCu() && self::daChotNgay()),
            Callout::make(fn (): string => $this->dangXemNgayCu() ? 'Ngày này chưa xác nhận phiếu xuất' : 'Phiếu xuất chờ xác nhận')
                ->color(fn (): string => $this->dangXemNgayCu() ? 'gray' : 'warning')
                ->visible(fn (): bool => self::phieuXuat($ngay()) === null),
            Callout::make('Đã xác nhận phiếu xuất')
                ->description(function () use ($ngay): string {
                    $phieu = self::phieuXuat($ngay());

                    if ($phieu === null) {
                        return '';
                    }

                    $tong = $phieu['so_salework'] + $phieu['so_ngoai_file'];

                    return "{$phieu['nguoi']} · {$phieu['luc']} · {$tong} sản phẩm";
                })
                ->success()
                ->visible(fn (): bool => self::phieuXuat($ngay()) !== null),
            View::make('filament.phien-in-don.bang-qua')
                ->visible(fn (): bool => ! $this->dangXemNgayCu()),
            Section::make('Hàng ngoài file đã xác nhận')
                ->schema([
                    RepeatableEntry::make('ngoai_file')
                        ->label('Danh sách hàng ngoài file')
                        ->hiddenLabel()
                        ->state(fn (): array => self::phieuXuat($ngay())['ngoai_file'] ?? [])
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
                ->visible(fn (): bool => ! empty(self::phieuXuat($ngay())['ngoai_file'] ?? [])),
            Grid::make(['default' => 1, 'xl' => 12])
                ->schema([
                    EmbeddedTable::make()
                        ->columnSpan(['xl' => 7])
                        ->visible(fn (): bool => ! $this->dangXemNgayCu()),
                    View::make('filament.phien-in-don.lich-su-phien')
                        ->viewData($duLieuView)
                        ->columnSpan(fn (): array => $this->dangXemNgayCu() ? ['xl' => 12] : ['xl' => 5]),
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

                $nguon = self::daNhapTay() ? 'Ghi thủ công' : 'Bot in đơn gửi';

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
                    ->tooltip(fn (): ?string => self::daChotNgay() ? 'Ngày đã chốt · Chuyển qua ngày mới để bắt đầu lại từ Phiên 1' : 'Nộp phiên hiện tại vào lịch sử và chuyển sang phiên tiếp theo')
                    ->modalHeading(fn (): string => 'Nộp phiên '.self::soPhienHienTai().' · Đang có dấu hiệu thiếu quà')
                    ->modalDescription(function (): ?string {
                        $cb = self::canhBaoQuaPhienHienTai();
                        if ($cb === []) {
                            return null;
                        }
                        $dong = array_map(
                            fn (array $r): string => "{$r['ten_qua']} (trong file {$r['hien_co']} / dự kiến {$r['du_kien']})",
                            $cb,
                        );

                        return 'Phát hiện chênh lệch quà tặng: '.implode('; ', $dong).'. Chọn cách xử lý trước khi nộp phiên:';
                    })
                    ->modalSubmitActionLabel(fn (): string => 'Xác nhận nộp phiên '.self::soPhienHienTai())
                    ->schema(fn (): array => self::canhBaoQuaPhienHienTai() === [] ? [] : [
                        Radio::make('xu_ly_qua')
                            ->label('Trạng thái kiểm tra quà')
                            ->options([
                                'cho_kiem_tra' => 'Chưa kịp kiểm — Nộp phiên & gắn cờ "Cần kiểm tra quà" để xử lý sau',
                                'khong_thieu' => 'Đã kiểm tra — Không thiếu quà (đơn không đủ điều kiện tặng)',
                            ])
                            ->default('cho_kiem_tra')
                            ->required(),
                        TextInput::make('ghi_chu_qua')
                            ->label('Ghi chú (tuỳ chọn)')
                            ->placeholder('VD: Đang hỏi CSKH kiểm lại đơn Shopee...')
                            ->maxLength(160),
                    ])
                    ->action(fn (array $data) => $this->nopPhienHienTai(
                        $data['xu_ly_qua'] ?? null,
                        $data['ghi_chu_qua'] ?? null,
                    )),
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

    public function themNgoaiFileAction(): Action
    {
        return Action::make('themNgoaiFile')
            ->label('Thêm quà · hàng ngoài file')
            ->icon(Heroicon::OutlinedPlus)
            ->color('gray')
            ->visible(fn (): bool => ! $this->dangXemNgayCu() && ! self::daChotNgay())
            ->modalHeading('Thêm quà · hàng ngoài file')
            ->modalDescription('Dùng khi đơn không hiện quà trong file, cần bù hàng, hoặc đơn hỏa tốc / ngoài sàn.')
            ->modalSubmitActionLabel('Thêm vào phiên hiện tại')
            ->fillForm(function (array $arguments): array {
                if (blank($arguments['qua'] ?? null)) {
                    return [];
                }

                return [
                    'san_pham' => (string) $arguments['qua'],
                    'so_luong' => '1',
                    'ly_do' => 'Quà không hiện',
                ];
            })
            ->schema([
                Grid::make(3)->schema([
                    Select::make('san_pham_chinh')
                        ->label('Mua sản phẩm nào? (để app tự điền quy tắc)')
                        ->placeholder('Chọn để app tự điền...')
                        ->options(DuLieuMau::chonSanPham())
                        ->native(false)
                        ->live()
                        ->afterStateUpdated(function (?string $state, Get $get, Set $set): void {
                            $this->apDungQuyTacQua($state, $get('so_luong_mua'), $set);
                        })
                        ->columnSpan(2),
                    TextInput::make('so_luong_mua')
                        ->label('Số lượng mua')
                        ->integer()
                        ->minValue(1)
                        ->maxValue(1000)
                        ->default(1)
                        ->live()
                        ->afterStateUpdated(function (mixed $state, Get $get, Set $set): void {
                            $this->apDungQuyTacQua($get('san_pham_chinh'), $state, $set);
                        })
                        ->columnSpan(1),
                ]),
                Text::make(fn (Get $get): string => $this->goiYQua($get('san_pham_chinh'), $get('so_luong_mua'))['text'])
                    ->color(fn (Get $get): string => $this->goiYQua($get('san_pham_chinh'), $get('so_luong_mua'))['color'])
                    ->visible(fn (Get $get): bool => $this->goiYQua($get('san_pham_chinh'), $get('so_luong_mua'))['text'] !== ''),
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
                $pending = self::ngoaiFilePending();
                $pending[] = [
                    'san_pham' => $data['san_pham'],
                    'so_luong' => (int) $data['so_luong'],
                    'ly_do' => $data['ly_do'],
                    'ma_van_don' => VanDon::chuanHoaMa($data['ma_van_don'] ?? null) ?: null,
                    'luc' => now()->format('H:i'),
                ];
                self::trangThaiNgay()->update(['pending_extra_items' => $pending]);

                Notification::make()
                    ->title(DuLieuMau::ten($data['san_pham']).' ×'.$data['so_luong'].' — đã thêm')
                    ->success()
                    ->send();
            });
    }

    /**
     * Mã vận đơn của một phiên đã nộp hôm nay, kèm trạng thái gắn quà bổ sung.
     *
     * @return list<array{ma: string, kenh: string, don_vi: string, qua: ?string}>
     */
    public static function maVanDonPhien(int $soPhien, ?string $ngay = null): array
    {
        $homNay = $ngay ?? now('Asia/Ho_Chi_Minh')->toDateString();
        $daGan = [];

        foreach (self::lichSuPhien($ngay) as $item) {
            if (($item['so_phien'] ?? null) !== $soPhien) {
                continue;
            }
            foreach ($item['kiem_tra_qua']['bo_sung'] ?? [] as $b) {
                $ma = VanDon::chuanHoaMa($b['ma_van_don'] ?? null);
                if ($ma !== '') {
                    $daGan[$ma][] = DuLieuMau::ten((string) $b['san_pham']).' ×'.(int) $b['so_luong'];
                }
            }
        }

        return collect(VanDonKho::tatCaTho())
            ->filter(fn (array $d): bool => ($d['ngay'] ?? null) === $homNay && ($d['phien'] ?? null) === "Phiên {$soPhien}")
            ->map(fn (array $d, string $ma): array => [
                'ma' => (string) $ma,
                'kenh' => (string) ($d['kenh'] ?? '—'),
                'don_vi' => DanhMuc::tenDonVi($d['don_vi'] ?? null),
                'qua' => isset($daGan[$ma]) ? implode(', ', $daGan[$ma]) : null,
            ])
            ->sortBy(fn (array $r): int => $r['qua'] === null ? 0 : 1)
            ->values()
            ->all();
    }

    /** Pop-up xem mã vận đơn của một phiên: mã nào đã gắn quà bổ sung, mã nào chưa. */
    public function xemMaVanDonAction(): Action
    {
        return Action::make('xemMaVanDon')
            ->modalHeading(fn (array $arguments): string => 'Mã vận đơn · Phiên '.($arguments['soPhien'] ?? ''))
            ->modalWidth('5xl')
            ->modalContent(function (array $arguments): \Illuminate\Contracts\View\View {
                $soPhien = (int) ($arguments['soPhien'] ?? 0);
                $ngay = $this->ngayXemIso();
                $phien = collect(self::lichSuPhien($ngay))->firstWhere('so_phien', $soPhien) ?? [];

                return view('filament.phien-in-don.ma-van-don-phien', [
                    'soPhien' => $soPhien,
                    'canhBao' => [],
                    'donNghiThieu' => $phien['kiem_tra_qua']['don_nghi_thieu'] ?? [],
                    'maVanDon' => self::maVanDonPhien($soPhien, $ngay),
                ]);
            })
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Đóng');
    }

    /** Bổ sung quà cho một phiên đã nộp trong Lịch sử phiên (Case chưa biết trong phiên, kiểm tra xong bổ sung sau). */
    public function boSungQuaPhienAction(): Action
    {
        return Action::make('boSungQuaPhien')
            ->label('Bổ sung quà cho phiên')
            ->modalHeading(fn (array $arguments): string => 'Bổ sung quà · Phiên '.($arguments['soPhien'] ?? ''))
            ->modalDescription('Ghi nhận sản phẩm quà không hiện trong file cho phiên đã nộp. Tự động cập nhật vào tổng ngày và tắt cờ cảnh báo.')
            ->modalSubmitActionLabel('Lưu quà bổ sung')
            ->fillForm(fn (array $arguments): array => [
                'san_pham' => $arguments['qua'] ?? null,
                'so_luong' => '1',
                'ly_do' => 'Quà không hiện',
            ])
            ->schema([
                Select::make('san_pham')
                    ->label('Sản phẩm quà cần bổ sung')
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
                    ->default('Quà không hiện')
                    ->required()
                    ->native(false),
                TextInput::make('ma_van_don')
                    ->label('Mã vận đơn (nếu có)')
                    ->maxLength(30),
                TextInput::make('ghi_chu')
                    ->label('Ghi chú')
                    ->placeholder('VD: Đơn Shopee không hiện quà tặng kèm')
                    ->maxLength(160),
            ])
            ->action(function (array $data, array $arguments): void {
                if ($this->dangXemNgayCu()) {
                    return;
                }

                $soPhien = (int) ($arguments['soPhien'] ?? 0);
                $lichSu = self::lichSuPhien();
                $dongMoi = [
                    'san_pham' => $data['san_pham'],
                    'so_luong' => (int) $data['so_luong'],
                    'ly_do' => $data['ly_do'] ?? 'Quà không hiện',
                    'ma_van_don' => VanDon::chuanHoaMa($data['ma_van_don'] ?? null) ?: null,
                    'ghi_chu' => trim((string) ($data['ghi_chu'] ?? '')),
                    'luc' => now()->format('H:i'),
                ];

                foreach ($lichSu as $i => $item) {
                    if (($item['so_phien'] ?? null) === $soPhien) {
                        $boSung = $item['kiem_tra_qua']['bo_sung'] ?? [];
                        $boSung[] = $dongMoi;
                        $lichSu[$i]['kiem_tra_qua']['bo_sung'] = $boSung;
                        $lichSu[$i]['kiem_tra_qua']['trang_thai'] = 'da_bo_sung';
                        $lichSu[$i]['kiem_tra_qua']['canh_bao'] = [];
                        break;
                    }
                }

                $state = self::trangThaiNgay();
                $updates = ['submitted_sessions' => $lichSu];

                // Nếu phiếu xuất cả ngày đã xác nhận từ trước thì cộng luôn dòng quà mới vào phiếu xuất.
                if (($phieuXuat = self::phieuXuat()) !== null) {
                    $phieuXuat['ngoai_file'][] = [
                        'san_pham' => DuLieuMau::ten($dongMoi['san_pham']),
                        'so_luong' => $dongMoi['so_luong'],
                        'ly_do' => $dongMoi['ly_do'],
                        'ma_van_don' => $dongMoi['ma_van_don'],
                    ];
                    $phieuXuat['so_ngoai_file'] = (int) ($phieuXuat['so_ngoai_file'] ?? 0) + $dongMoi['so_luong'];
                    $updates['confirmed_export_slip'] = $phieuXuat;
                }

                $state->update($updates);

                $this->dispatch('phien-in-don-updated');

                Notification::make()
                    ->title('Đã bổ sung '.DuLieuMau::ten($dongMoi['san_pham'])." ×{$dongMoi['so_luong']} cho Phiên {$soPhien}")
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
                ->visible(fn (): bool => ! $this->dangXemNgayCu() && self::phieuXuat() === null)
                ->modalHeading(fn (): string => 'Xác nhận phiếu xuất · Phiên '.self::soPhienHienTai())
                ->modalWidth('4xl')
                ->modalSubmitActionLabel('Xác nhận phiếu xuất')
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
                        ->helperText('Đã tự điền từ những dòng bạn thêm trong ngày và quà bổ sung của các phiên. Có thể sửa hoặc thêm.')
                        ->default(fn (): array => array_map(fn (array $r): array => [
                            'san_pham' => $r['san_pham'],
                            'so_luong' => (string) $r['so_luong'],
                            'ly_do' => $r['ly_do'],
                            'ma_van_don' => $r['ma_van_don'] ?? '',
                        ], array_merge(self::quaBoSungTrongNgay(), self::ngoaiFilePending())))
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

                    self::trangThaiNgay()->update([
                        'confirmed_export_slip' => [
                            'nguoi' => auth()->user()?->name ?: (VaiTro::laAdmin() ? 'Admin' : 'NV Kho 1'),
                            'luc' => now()->format('d/m H:i'),
                            'so_salework' => self::tomTatSkill()->sum('so_luong'),
                            'so_ngoai_file' => $ngoaiFile->sum('so_luong'),
                            'ngoai_file' => $ngoaiFile->all(),
                        ],
                        'pending_extra_items' => [],
                    ]);

                    $this->resetTable();

                    $soMaMoi = count(VanDon::danhSach()) - count(DuLieuMau::vanDon());

                    Notification::make()
                        ->title('Đã xác nhận phiếu xuất')
                        ->body($soMaMoi > 0 ? "Đã thêm {$soMaMoi} mã vào màn Vận đơn." : null)
                        ->success()
                        ->send();
                }),
            $this->themNgoaiFileAction(),
        ];
    }
}
