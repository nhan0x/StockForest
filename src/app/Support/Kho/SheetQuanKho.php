<?php

namespace App\Support\Kho;

use App\Filament\Pages\LichSuSua;
use App\Models\OpsPrintDayState;
use App\Models\OpsQuanKhoGuiVn;
use App\Models\OpsQuanKhoImport;
use App\Models\OpsQuanKhoMaster;
use App\Models\OpsQuanKhoRow;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;
use Throwable;

/**
 * Đưa nguyên sheet QUẢN KHO vào web từ file .xlsx (Google Sheets: Tệp → Tải xuống → Microsoft Excel).
 *
 * Mỗi lần nhập thay toàn bộ dòng chép từ sheet của tab XUẤT, Nhập, Master (dòng gõ trên web giữ nguyên), giữ cả màu từng ô.
 * Tab Gui VN (nếu file có) chỉ giữ số để tồn Master bằng cột G của sheet; web không hiện tab này.
 * Ngày chốt mặc định là ngày cuối sheet còn ghi XUẤT: từ ngày sau đó tab XUẤT tự lấy TỔNG của Phiên in đơn.
 */
class SheetQuanKho
{
    /** Cột của từng tab như trên sheet (chữ cái => vị trí bắt đầu từ 0). */
    private const COT = ['A' => 0, 'B' => 1, 'C' => 2, 'D' => 3, 'E' => 4, 'F' => 5, 'G' => 6, 'H' => 7, 'I' => 8, 'J' => 9];

    /** Tên tab trên sheet (bỏ dấu, viết thường) => khoá. */
    private const TAB = ['xuat' => 'xuat', 'nhap' => 'nhap', 'master' => 'master', 'gui vn' => 'gui_vn'];

    // ---------------------------------------------------------------- đọc file

    /**
     * @return array{
     *     xuat: list<array{dong: int, barcode: string, ten_sheet: string, so_luong: ?int, luc: ?string, ghi_chu: ?string, kieu: array<string, mixed>}>,
     *     nhap: list<array{dong: int, barcode: string, ten_sheet: string, so_luong: ?int, luc: ?string, ghi_chu: ?string, kieu: array<string, mixed>}>,
     *     master: list<array{dong: int, barcode: string, ten: string, ton_sheet: ?int, reset: ?string, kiem_ke: ?string, salework: ?string, kieu: array<string, mixed>}>,
     *     gui_vn: list<array{dong: int, barcode: string, ten: string, so_luong: ?int, ky_hieu: ?string, da_check: bool, ghi_chu: ?string}>,
     *     ngay_cuoi_xuat: ?string,
     *     kieu: array<string, array{tieu_de: array<string, mixed>, dong: array<string, mixed>}>
     * }
     *
     * @throws LoiNghiepVu khi không đọc được file hoặc thiếu tab / cột
     */
    public static function doc(string $duongDan): array
    {
        if ($duongDan === '' || ! is_file($duongDan)) {
            throw new LoiNghiepVu('Không đọc được file đã tải lên.');
        }

        $tuyChon = new Options;
        $tuyChon->SHOULD_FORMAT_DATES = false;
        $boDoc = new Reader($tuyChon);

        try {
            $boDoc->open($duongDan);
        } catch (Throwable) {
            throw new LoiNghiepVu('File này không phải Excel .xlsx. Trên Google Sheets bấm Tệp → Tải xuống → Microsoft Excel (.xlsx).');
        }

        $tab = [];
        $tenThat = [];

        try {
            foreach ($boDoc->getSheetIterator() as $sheet) {
                $khoa = self::TAB[trim((string) preg_replace('/\s+/u', ' ', Str::lower(Str::ascii($sheet->getName()))))] ?? null;

                if ($khoa === null || isset($tab[$khoa])) {
                    continue;
                }

                $tab[$khoa] = [];
                $tenThat[$khoa] = $sheet->getName();

                foreach ($sheet->getRowIterator() as $so => $hang) {
                    // Ô công thức (tên hàng VLOOKUP, ngày giờ tự động, cột Master...) lấy giá trị sheet đã tính sẵn.
                    $tab[$khoa][(int) $so] = array_map(
                        fn (Cell $o): mixed => $o instanceof FormulaCell ? $o->getComputedValue() : $o->getValue(),
                        $hang->getCells(),
                    );
                }
            }
        } catch (Throwable) {
            throw new LoiNghiepVu('Không đọc được nội dung file Excel.');
        } finally {
            $boDoc->close();
        }

        // Tab Gui VN không bắt buộc (web không hiện tab này); có thì hàng đã check vẫn vào tồn như cột G của sheet.
        foreach (['xuat' => 'XUẤT', 'nhap' => 'Nhập', 'master' => 'Master'] as $khoa => $nhan) {
            if (! isset($tab[$khoa])) {
                throw new LoiNghiepVu("File không có tab {$nhan}. Hãy tải cả file sheet QUẢN KHO dạng .xlsx.");
            }
        }

        self::kiemTieuDe($tab['xuat'], 'XUẤT', ['B' => 'ten hang', 'C' => 'so luong']);
        self::kiemTieuDe($tab['nhap'], 'Nhập', ['B' => 'ten hang', 'C' => 'so luong']);
        self::kiemTieuDe($tab['master'], 'Master', ['B' => 'ten hang', 'F' => 'xuat']);

        if (isset($tab['gui_vn'])) {
            self::kiemTieuDe($tab['gui_vn'], 'Gui VN', ['B' => 'ten hang', 'C' => 'sl']);
        }

        $kieu = KieuXlsx::doc($duongDan, [
            $tenThat['xuat'] => ['A', 'B', 'C', 'D', 'E'],
            $tenThat['nhap'] => ['A', 'B', 'C', 'D', 'E'],
            $tenThat['master'] => ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J'],
        ]);
        $kieuTab = [];
        $kieuDong = [];

        foreach ($tenThat as $khoa => $ten) {
            $cuaTab = $kieu[$ten] ?? [];
            if ($khoa === 'gui_vn') {
                continue;
            }

            $kieuTab[$khoa] = ['tieu_de' => $cuaTab[1] ?? [], 'dong' => []];
            unset($cuaTab[1]);
            [$kieuTab[$khoa]['dong'], $kieuDong[$khoa]] = in_array($khoa, ['xuat', 'nhap'], true)
                ? self::tachKieu($cuaTab)
                : [[], $cuaTab];
        }

        $xuat = self::docDong($tab['xuat'], $kieuDong['xuat']);
        $ngayXuat = array_filter(array_map(fn (array $d): ?string => $d['luc'] === null ? null : substr($d['luc'], 0, 10), $xuat));

        return [
            'xuat' => $xuat,
            'nhap' => self::docDong($tab['nhap'], $kieuDong['nhap']),
            'master' => self::docMaster($tab['master'], $kieuDong['master']),
            'gui_vn' => self::docGuiVn($tab['gui_vn'] ?? []),
            'ngay_cuoi_xuat' => $ngayXuat === [] ? null : max($ngayXuat),
            'kieu' => $kieuTab,
        ];
    }

    /**
     * Kiểu chung của dòng một tab (kiểu gặp nhiều nhất của từng ô) và, cho từng dòng, những ô khác kiểu chung đó.
     *
     * @param  array<int, array<string, mixed>>  $kieuTheoDong
     * @return array{0: array<string, mixed>, 1: array<int, array<string, mixed>>}
     */
    private static function tachKieu(array $kieuTheoDong): array
    {
        $dem = [];

        foreach ($kieuTheoDong as $dong) {
            foreach ($dong as $o => $k) {
                $dem[$o][json_encode($k)] = ($dem[$o][json_encode($k)] ?? 0) + 1;
            }
        }

        $chung = [];

        foreach ($dem as $o => $cacKieu) {
            arsort($cacKieu);
            $chung[$o] = json_decode((string) array_key_first($cacKieu), true);
        }

        $rieng = [];

        foreach ($kieuTheoDong as $so => $dong) {
            $khac = array_filter($dong, fn (mixed $k, string $o): bool => $k !== ($chung[$o] ?? null), ARRAY_FILTER_USE_BOTH);

            if ($khac !== []) {
                $rieng[$so] = $khac;
            }
        }

        return [$chung, $rieng];
    }

    /**
     * @param  array<int, list<mixed>>  $dong
     * @param  array<string, string>  $can  chữ cái cột => chữ phải có trong tiêu đề dòng 1 (bỏ dấu, viết thường)
     */
    private static function kiemTieuDe(array $dong, string $tenTab, array $can): void
    {
        foreach ($can as $cot => $chu) {
            $tieuDe = trim((string) preg_replace('/\s+/u', ' ', Str::lower(Str::ascii((string) ($dong[1][self::COT[$cot]] ?? '')))));

            if (! str_contains($tieuDe, $chu)) {
                throw new LoiNghiepVu("Tab {$tenTab}: dòng 1 cột {$cot} phải là tiêu đề \"{$chu}\" như sheet QUẢN KHO.");
            }
        }
    }

    /**
     * Tab XUẤT / Nhập: A barcode, B tên (VLOOKUP), C số lượng, D ngày giờ, E ghi chú. Bỏ dòng trống (chỉ có công thức).
     *
     * @param  array<int, list<mixed>>  $dong
     * @param  array<int, array<string, mixed>>  $kieu  ô khác kiểu chung của tab, theo số dòng
     */
    private static function docDong(array $dong, array $kieu): array
    {
        $ra = [];

        foreach ($dong as $so => $o) {
            if ($so <= 1) {
                continue;
            }

            $ma = self::maVach($o[0] ?? null);
            $soLuong = self::soNguyen($o[2] ?? null);
            $ghiChu = self::chu($o[4] ?? null);

            if ($ma === '' && $soLuong === null && $ghiChu === null) {
                continue;
            }

            $ra[] = [
                'dong' => $so,
                'barcode' => $ma,
                'ten_sheet' => (string) self::chu($o[1] ?? null),
                'so_luong' => $soLuong,
                'luc' => self::gio($o[3] ?? null),
                'ghi_chu' => $ghiChu,
                'kieu' => $kieu[$so] ?? [],
            ];
        }

        return $ra;
    }

    /**
     * Tab Master: A barcode, B tên hàng, C–F cột tính (ẩn), G tồn (tiêu đề là ngày hôm nay), H Phong reset, I Kiểm kê,
     * J mã hàng Salework. Tên giữ nguyên cả khoảng trắng vì SUMIF của sheet so đúng từng chữ.
     *
     * @param  array<int, list<mixed>>  $dong
     * @param  array<int, array<string, array<string, mixed>>>  $kieu
     */
    private static function docMaster(array $dong, array $kieu): array
    {
        $ra = [];

        foreach ($dong as $so => $o) {
            if ($so <= 1) {
                continue;
            }

            $ma = self::maVach($o[0] ?? null);
            $ten = is_scalar($o[1] ?? null) ? (string) $o[1] : '';

            if ($ma === '' && trim($ten) === '') {
                continue;
            }

            $ra[] = [
                'dong' => $so,
                'barcode' => $ma,
                'ten' => mb_substr($ten, 0, 255),
                'ton_sheet' => self::soNguyen($o[6] ?? null),
                'reset' => self::chu($o[7] ?? null),
                'kiem_ke' => self::chu($o[8] ?? null),
                'salework' => self::chu($o[9] ?? null),
                'kieu' => $kieu[$so] ?? [],
            ];
        }

        return $ra;
    }

    /**
     * Tab Gui VN: A barcode, B tên hàng, C SL, D kí hiệu thùng, E check (đã nhận đủ), F / G tính từ C và E, H ghi chú thực tế.
     * Không hiện trên web, chỉ giữ để tính cột Chưa nhận / Nhập tự động của Master.
     *
     * @param  array<int, list<mixed>>  $dong
     */
    private static function docGuiVn(array $dong): array
    {
        $ra = [];

        foreach ($dong as $so => $o) {
            if ($so <= 1) {
                continue;
            }

            $ma = self::maVach($o[0] ?? null);
            $ten = is_scalar($o[1] ?? null) ? (string) $o[1] : '';
            $soLuong = self::soNguyen($o[2] ?? null);

            if ($ma === '' && trim($ten) === '' && $soLuong === null) {
                continue;
            }

            $check = $o[4] ?? null;
            $ra[] = [
                'dong' => $so,
                'barcode' => $ma,
                'ten' => mb_substr($ten, 0, 255),
                'so_luong' => $soLuong,
                'ky_hieu' => self::chu($o[3] ?? null),
                'da_check' => $check === true || in_array(Str::lower(trim((string) $check)), ['1', 'true'], true),
                'ghi_chu' => self::chu($o[7] ?? null),
            ];
        }

        return $ra;
    }

    /** Barcode dạng chữ: số lớn sheet lưu thành số thực (1.2345678912341E13) được viết lại đủ chữ số. */
    public static function maVach(mixed $o): string
    {
        if (is_int($o)) {
            return (string) $o;
        }

        if (is_float($o)) {
            return $o === floor($o) ? sprintf('%.0f', $o) : rtrim(rtrim(sprintf('%.6F', $o), '0'), '.');
        }

        $chu = trim(is_scalar($o) ? (string) $o : '');

        if (preg_match('/\A(\d+)\.0+\z/', $chu, $m) === 1) {
            return $m[1];
        }

        if (preg_match('/\A(\d+)(?:\.(\d+))?E\+?(\d+)\z/i', $chu, $m) === 1 && strlen($m[2] ?? '') <= (int) $m[3]) {
            return ltrim($m[1].str_pad($m[2] ?? '', (int) $m[3], '0'), '0');
        }

        return Str::upper(mb_substr($chu, 0, 64));
    }

    private static function soNguyen(mixed $o): ?int
    {
        if (is_int($o)) {
            return $o;
        }

        if (is_float($o)) {
            return (int) round($o);
        }

        if (is_bool($o) || ! is_scalar($o)) {
            return null;
        }

        $chu = str_replace([' ', ','], ['', '.'], trim((string) $o));

        return is_numeric($chu) ? (int) round((float) $chu) : null;
    }

    /** Chữ trong ô (số nguyên viết không có ".0"); ô trống là null. */
    private static function chu(mixed $o): ?string
    {
        if ($o instanceof DateTimeInterface) {
            $o = $o->format('d/m/Y H:i:s');
        } elseif (is_float($o) && $o === floor($o) && abs($o) < 1e15) {
            $o = sprintf('%.0f', $o);
        } elseif (is_bool($o)) {
            $o = $o ? 'TRUE' : 'FALSE';
        }

        $chu = is_scalar($o) ? trim((string) $o) : '';

        return $chu === '' ? null : mb_substr($chu, 0, 2000);
    }

    /** Ngày giờ trên sheet thành 'Y-m-d H:i:s'; ô ngày của Excel, số ngày kiểu Excel, hoặc chữ d/m/Y H:i:s. */
    private static function gio(mixed $o): ?string
    {
        if ($o instanceof DateTimeInterface) {
            return (int) $o->format('Y') >= 2000 ? $o->format('Y-m-d H:i:s') : null;
        }

        if (is_int($o) || is_float($o)) {
            return SheetBomHuy::gio((string) $o);
        }

        $chu = trim(is_scalar($o) ? (string) $o : '');

        if (preg_match('/\A(\d{1,2})\/(\d{1,2})\/(\d{4})(?:\s+(\d{1,2}):(\d{2})(?::(\d{2}))?)?/', $chu, $m) === 1
            && checkdate((int) $m[2], (int) $m[1], (int) $m[3]) && (int) $m[3] >= 2000) {
            return sprintf('%04d-%02d-%02d %02d:%02d:%02d', $m[3], $m[2], $m[1], $m[4] ?? 0, $m[5] ?? 0, $m[6] ?? 0);
        }

        return null;
    }

    // ---------------------------------------------------------------- xem trước và nhập

    /** Ngày chốt mặc định: ngày cuối sheet còn ghi XUẤT, không có thì hôm qua. */
    public static function ngayChotMacDinh(array $duLieu): string
    {
        return $duLieu['ngay_cuoi_xuat'] ?? now('Asia/Ho_Chi_Minh')->subDay()->toDateString();
    }

    /**
     * Xem trước, chưa ghi gì: số dòng mỗi tab, tồn từng sản phẩm theo sheet và theo cách web tính lại từ chính các dòng đó
     * (phải bằng nhau), dòng gõ trên web có ngày trước ngày chốt (dễ bị trùng với sheet), các ngày XUẤT tự động sau ngày chốt.
     *
     * @return array{
     *     ngay_chot: string, xuat: int, nhap: int, master: int, gui_vn: int,
     *     san_pham: list<array{ten: string, barcode: string, ton_sheet: ?int, ton_tinh: int, khop: bool}>,
     *     web_truoc_chot: int, ngay_tu_dong: list<string>
     * }
     */
    public static function xemTruoc(array $duLieu, ?string $ngayChot): array
    {
        $ngayChot = self::kiemNgayChot($ngayChot);
        $tinh = QuanKho::tinhMaster($duLieu['master'], $duLieu['nhap'], $duLieu['xuat'], $duLieu['gui_vn']);

        return [
            'ngay_chot' => $ngayChot,
            'xuat' => count($duLieu['xuat']),
            'nhap' => count($duLieu['nhap']),
            'master' => count($duLieu['master']),
            'gui_vn' => count($duLieu['gui_vn']),
            'san_pham' => array_map(fn (array $m, array $t): array => [
                'ten' => $m['ten'],
                'barcode' => $m['barcode'],
                'ton_sheet' => $m['ton_sheet'],
                'ton_tinh' => $t['ton'],
                'khop' => $m['ton_sheet'] === null || $m['ton_sheet'] === $t['ton'],
            ], $duLieu['master'], $tinh),
            'web_truoc_chot' => OpsQuanKhoRow::query()->where('source', QuanKho::NGUON_WEB)->whereNull('auto_key')
                ->where('occurred_at', '<=', $ngayChot.' 23:59:59')->count(),
            'ngay_tu_dong' => OpsPrintDayState::query()->where('business_date', '>', $ngayChot)
                ->where('business_date', '<=', DongHo::homNay())->orderBy('business_date')->pluck('business_date')->map(fn ($n): string => (string) $n)->all(),
        ];
    }

    /**
     * Ghi vào web: thay mọi dòng chép từ sheet, giữ dòng XUẤT / Nhập / Master gõ trên web (Master xếp sau dòng sheet).
     * $xoaWebTruocChot: xoá dòng XUẤT / Nhập gõ trên web có ngày tới hết ngày chốt, khi sheet mới đã có các dòng đó.
     *
     * @return array{xuat: int, nhap: int, master: int, gui_vn: int, ngay_chot: string, da_xoa_web: int}
     */
    public static function nhap(array $duLieu, ?string $ngayChot, string $tenFile, string $nguoi, bool $xoaWebTruocChot = false): array
    {
        $ngayChot = self::kiemNgayChot($ngayChot);
        $bayGio = now();
        $daXoaWeb = 0;

        DB::transaction(function () use ($duLieu, $ngayChot, $tenFile, $nguoi, $bayGio, $xoaWebTruocChot, &$daXoaWeb): void {
            OpsQuanKhoRow::query()->where('source', QuanKho::NGUON_SHEET)->delete();
            // Số sửa tay của dòng Phiên in đơn tới hết ngày chốt: ngày đó giờ lấy XUẤT từ sheet, nên bỏ luôn.
            OpsQuanKhoRow::query()->whereNotNull('auto_key')->where('occurred_at', '<=', $ngayChot.' 23:59:59')->delete();

            if ($xoaWebTruocChot) {
                $daXoaWeb = OpsQuanKhoRow::query()->where('source', QuanKho::NGUON_WEB)
                    ->where('occurred_at', '<=', $ngayChot.' 23:59:59')->delete();
            }

            foreach (['xuat' => QuanKho::XUAT, 'nhap' => QuanKho::NHAP] as $khoa => $tab) {
                foreach (array_chunk($duLieu[$khoa], 500) as $lo) {
                    OpsQuanKhoRow::query()->insert(array_map(fn (array $d): array => [
                        'tab' => $tab,
                        'barcode' => $d['barcode'],
                        'quantity' => $d['so_luong'],
                        'occurred_at' => $d['luc'],
                        'note' => $d['ghi_chu'],
                        'source' => QuanKho::NGUON_SHEET,
                        'sheet_row' => $d['dong'],
                        'style' => $d['kieu'] === [] ? null : json_encode($d['kieu']),
                        'created_at' => $bayGio,
                        'updated_at' => $bayGio,
                    ], $lo));
                }
            }

            OpsQuanKhoMaster::query()->where('source', QuanKho::NGUON_SHEET)->delete();

            foreach ($duLieu['master'] as $i => $m) {
                OpsQuanKhoMaster::query()->create([
                    'position' => $i + 1, 'barcode' => $m['barcode'], 'name' => $m['ten'], 'reset_note' => $m['reset'],
                    'check_note' => $m['kiem_ke'], 'salework' => $m['salework'], 'style' => $m['kieu'], 'source' => QuanKho::NGUON_SHEET,
                ]);
            }

            self::xepSauSheet(OpsQuanKhoMaster::query(), count($duLieu['master']));
            // Gui VN không sửa được trên web nữa: luôn đúng bằng tab Gui VN của file (file không có tab này thì trống).
            OpsQuanKhoGuiVn::query()->delete();

            foreach ($duLieu['gui_vn'] as $i => $g) {
                OpsQuanKhoGuiVn::query()->create([
                    'position' => $i + 1, 'barcode' => $g['barcode'], 'name' => $g['ten'], 'quantity' => $g['so_luong'],
                    'box_note' => $g['ky_hieu'], 'checked' => $g['da_check'], 'actual_note' => $g['ghi_chu'],
                    'source' => QuanKho::NGUON_SHEET,
                ]);
            }

            OpsQuanKhoImport::query()->create([
                'file_name' => mb_substr($tenFile, 0, 255),
                'cutoff_date' => $ngayChot,
                'counts' => [
                    'xuat' => count($duLieu['xuat']), 'nhap' => count($duLieu['nhap']),
                    'master' => count($duLieu['master']), 'gui_vn' => count($duLieu['gui_vn']),
                ],
                'styles' => $duLieu['kieu'] ?? null,
                'imported_by' => mb_substr($nguoi, 0, 120),
            ]);
        });

        $kq = [
            'xuat' => count($duLieu['xuat']), 'nhap' => count($duLieu['nhap']),
            'master' => count($duLieu['master']), 'gui_vn' => count($duLieu['gui_vn']), 'ngay_chot' => $ngayChot,
            'da_xoa_web' => $daXoaWeb,
        ];
        LichSuSua::ghi(
            'Kho', 'Sheet QUẢN KHO', 'Nhập sheet', '',
            "XUẤT {$kq['xuat']} dòng, Nhập {$kq['nhap']} dòng, Master {$kq['master']}".($kq['gui_vn'] > 0 ? ", Gui VN {$kq['gui_vn']}" : '').', chốt '.DongHo::ngayNgan($ngayChot)
                .($daXoaWeb > 0 ? ", xoá {$daXoaWeb} dòng gõ trên web tới ngày chốt" : ''),
            'Nhập sheet QUẢN KHO: '.$tenFile,
        );

        return $kq;
    }

    /** Dòng gõ trên web của Master xếp ngay sau các dòng sheet, giữ thứ tự cũ. */
    private static function xepSauSheet(mixed $truyVan, int $soDongSheet): void
    {
        foreach ($truyVan->where('source', QuanKho::NGUON_WEB)->orderBy('position')->orderBy('id')->get() as $i => $dong) {
            $dong->forceFill(['position' => $soDongSheet + $i + 1])->save();
        }
    }

    private static function kiemNgayChot(?string $ngay): string
    {
        $ngay = trim((string) $ngay);

        if (preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $ngay) !== 1 || ! checkdate((int) substr($ngay, 5, 2), (int) substr($ngay, 8, 2), (int) substr($ngay, 0, 4))
            || $ngay > DongHo::homNay()) {
            throw new LoiNghiepVu('Ngày chốt không hợp lệ hoặc ở tương lai.');
        }

        return $ngay;
    }
}
