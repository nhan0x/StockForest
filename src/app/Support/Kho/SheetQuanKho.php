<?php

namespace App\Support\Kho;

use App\Filament\Pages\LichSuSua;
use App\Models\OpsStockMovement;
use App\Models\OpsStockOpening;
use App\Models\OpsStockSheetRow;
use App\Modules\Catalog\Contracts\ProductCatalog;
use App\Modules\Catalog\Database\Seeders\CatalogDemoSeeder;
use App\Modules\Catalog\Infrastructure\Persistence\Product\ProductRecord;
use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;
use Throwable;

/**
 * Đưa sheet QUẢN KHO vào web từ file .xlsx (Google Sheets: Tệp → Tải xuống → Microsoft Excel).
 *
 * - Tab Master: tồn hiện tại của từng sản phẩm (cột ngày, ngay sau cột "Xuất") thành SỐ BAN ĐẦU tính từ đầu một ngày.
 *   Dòng Nhập / XUẤT trên sheet từ ngày đó trở đi được trừ ngược ra, nên số ban đầu = tồn cuối ngày hôm trước theo sheet.
 * - Tab Nhập, XUẤT: chép nguyên vào bảng lịch sử để tra cứu theo ngày; không cộng lại vào tồn.
 * - Sản phẩm có trên Master mà danh mục chưa có (khớp theo barcode) được thêm vào danh mục nếu chọn.
 */
class SheetQuanKho
{
    public const NGUON = 'Sheet QUẢN KHO';

    // ---------------------------------------------------------------- đọc file

    /**
     * @return array{
     *     master: list<array{dong: int, barcode: string, ten: string, ton: int, ma_salework: ?string}>,
     *     nhap: list<array{dong: int, barcode: string, ten: string, so: int, luc: string, ngay: string, ghi_chu: ?string}>,
     *     xuat: list<array{dong: int, barcode: string, ten: string, so: int, luc: string, ngay: string, ghi_chu: ?string}>,
     *     bo_qua: array{nhap: list<int>, xuat: list<int>}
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

        try {
            foreach ($boDoc->getSheetIterator() as $sheet) {
                $ten = Str::lower(Str::ascii(trim($sheet->getName())));

                if (! in_array($ten, ['master', 'nhap', 'xuat'], true) || isset($tab[$ten])) {
                    continue;
                }

                $tab[$ten] = [];

                foreach ($sheet->getRowIterator() as $so => $hang) {
                    // Ô công thức (cột Master, ô ngày giờ tự động...) lấy giá trị sheet đã tính sẵn, không lấy chữ công thức.
                    $tab[$ten][(int) $so] = array_map(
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

        foreach (['master' => 'Master', 'nhap' => 'Nhập', 'xuat' => 'XUẤT'] as $khoa => $nhan) {
            if (! isset($tab[$khoa])) {
                throw new LoiNghiepVu("File không có tab {$nhan}. Hãy tải cả file sheet QUẢN KHO dạng .xlsx.");
            }
        }

        [$nhap, $boQuaNhap] = self::docPhieu($tab['nhap'], 'Nhập');
        [$xuat, $boQuaXuat] = self::docPhieu($tab['xuat'], 'XUẤT');

        return [
            'master' => self::docMaster($tab['master']),
            'nhap' => $nhap,
            'xuat' => $xuat,
            'bo_qua' => ['nhap' => $boQuaNhap, 'xuat' => $boQuaXuat],
        ];
    }

    /** @param  array<int, list<mixed>>  $dong */
    private static function docMaster(array $dong): array
    {
        $tieuDe = self::timTieuDe($dong, fn (array $cot): bool => isset($cot['ten hang'], $cot['xuat']));

        if ($tieuDe === null) {
            throw new LoiNghiepVu('Tab Master không có cột "Tên hàng" và "Xuất".');
        }

        [$soTieuDe, $cot] = $tieuDe;
        $cotTen = $cot['ten hang'];
        $cotMa = $cot['barcode'] ?? max(0, $cotTen - 1);
        $cotXuat = $cot['xuat'];
        $cotSalework = collect($cot)->first(fn (int $i, string $chu): bool => str_contains($chu, 'salework'));
        $ra = [];

        foreach ($dong as $so => $o) {
            $ma = $so > $soTieuDe ? self::maVach($o[$cotMa] ?? null) : '';

            if ($ma === '' || isset($ra[$ma])) {
                continue;
            }

            // Tồn là cột ngay sau "Xuất" (tiêu đề là ngày); ô trống thì tính lại như công thức sheet.
            $ton = self::soNguyen($o[$cotXuat + 1] ?? null)
                ?? (self::soNguyen($o[$cot['nhap tay'] ?? -1] ?? null) ?? 0)
                + (self::soNguyen($o[$cot['nhap tu dong'] ?? -1] ?? null) ?? 0)
                - (self::soNguyen($o[$cotXuat] ?? null) ?? 0)
                - (self::soNguyen($o[$cot['chua nhan'] ?? -1] ?? null) ?? 0);

            $ra[$ma] = [
                'dong' => $so,
                'barcode' => $ma,
                'ten' => trim((string) ($o[$cotTen] ?? '')) ?: $ma,
                'ton' => $ton,
                'ma_salework' => $cotSalework === null ? null : self::maSalework($o[$cotSalework] ?? null),
            ];
        }

        if ($ra === []) {
            throw new LoiNghiepVu('Tab Master không có dòng sản phẩm nào có barcode.');
        }

        return array_values($ra);
    }

    /**
     * @param  array<int, list<mixed>>  $dong
     * @return array{0: list<array<string, mixed>>, 1: list<int>} các dòng đọc được và số dòng bị bỏ (thiếu số lượng hoặc ngày giờ)
     */
    private static function docPhieu(array $dong, string $tenTab): array
    {
        $tieuDe = self::timTieuDe($dong, fn (array $cot): bool => self::cot($cot, 'so luong') !== null && self::cot($cot, 'ngay gio') !== null);

        if ($tieuDe === null) {
            throw new LoiNghiepVu("Tab {$tenTab} không có cột \"Số lượng\" và \"Ngày giờ\".");
        }

        [$soTieuDe, $cot] = $tieuDe;
        $cotMa = self::cot($cot, 'barcode') ?? 0;
        $cotTen = self::cot($cot, 'ten hang') ?? $cotMa + 1;
        $cotSo = self::cot($cot, 'so luong');
        $cotLuc = self::cot($cot, 'ngay gio');
        $cotGhiChu = self::cot($cot, 'ghi chu');
        $ra = [];
        $boQua = [];

        foreach ($dong as $so => $o) {
            if ($so <= $soTieuDe) {
                continue;
            }

            $ma = self::maVach($o[$cotMa] ?? null);
            $ten = trim((string) ($o[$cotTen] ?? ''));
            $soLuong = self::soNguyen($o[$cotSo] ?? null);
            $luc = self::gio($o[$cotLuc] ?? null);

            if ($ma === '' && $ten === '' && $soLuong === null) {
                continue;
            }

            if ($soLuong === null || $soLuong === 0 || $luc === null || $ma === '') {
                $boQua[] = $so;

                continue;
            }

            $ghiChu = $cotGhiChu === null ? '' : trim((string) ($o[$cotGhiChu] ?? ''));
            $ra[] = [
                'dong' => $so, 'barcode' => $ma, 'ten' => $ten !== '' ? $ten : $ma, 'so' => $soLuong,
                'luc' => $luc, 'ngay' => substr($luc, 0, 10), 'ghi_chu' => $ghiChu !== '' ? mb_substr($ghiChu, 0, 255) : null,
            ];
        }

        return [$ra, $boQua];
    }

    /**
     * Dòng tiêu đề trong 10 dòng đầu: chữ đã bỏ dấu, viết thường, gộp khoảng trắng => vị trí cột.
     *
     * @param  array<int, list<mixed>>  $dong
     * @return array{0: int, 1: array<string, int>}|null
     */
    private static function timTieuDe(array $dong, callable $dung): ?array
    {
        foreach (array_slice($dong, 0, 10, true) as $so => $o) {
            $cot = [];

            foreach ($o as $i => $o1) {
                $chu = is_string($o1) ? trim((string) preg_replace('/\s+/u', ' ', Str::lower(Str::ascii($o1)))) : '';

                if ($chu !== '' && ! isset($cot[$chu])) {
                    $cot[$chu] = $i;
                }
            }

            if ($dung($cot)) {
                return [$so, $cot];
            }
        }

        return null;
    }

    /** @param  array<string, int>  $cot */
    private static function cot(array $cot, string $chua): ?int
    {
        foreach ($cot as $chu => $i) {
            if (str_contains($chu, $chua)) {
                return $i;
            }
        }

        return null;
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

        $chu = trim((string) $o);

        if (preg_match('/\A(\d+)\.0+\z/', $chu, $m) === 1) {
            return $m[1];
        }

        if (preg_match('/\A(\d+)(?:\.(\d+))?E\+?(\d+)\z/i', $chu, $m) === 1 && strlen($m[2] ?? '') <= (int) $m[3]) {
            return ltrim($m[1].str_pad($m[2] ?? '', (int) $m[3], '0'), '0');
        }

        return $chu;
    }

    private static function soNguyen(mixed $o): ?int
    {
        if (is_int($o)) {
            return $o;
        }

        if (is_float($o)) {
            return (int) round($o);
        }

        $chu = str_replace([' ', ','], ['', '.'], trim((string) $o));

        return is_numeric($chu) ? (int) round((float) $chu) : null;
    }

    private static function maSalework(mixed $o): ?string
    {
        $chu = is_float($o) ? self::maVach($o) : trim((string) $o);

        return $chu !== '' ? mb_substr($chu, 0, 80) : null;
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

        $chu = trim((string) $o);

        if (preg_match('/\A(\d{1,2})\/(\d{1,2})\/(\d{4})(?:\s+(\d{1,2}):(\d{2})(?::(\d{2}))?)?/', $chu, $m) === 1
            && checkdate((int) $m[2], (int) $m[1], (int) $m[3]) && (int) $m[3] >= 2000) {
            return sprintf('%04d-%02d-%02d %02d:%02d:%02d', $m[3], $m[2], $m[1], $m[4] ?? 0, $m[5] ?? 0, $m[6] ?? 0);
        }

        return null;
    }

    // ---------------------------------------------------------------- xem trước và nhập

    /**
     * Kế hoạch nhập, chưa ghi gì.
     *
     * @param  array<string, mixed>  $duLieu  kết quả doc()
     * @return array{
     *     tu_ngay: string,
     *     san_pham: list<array{barcode: string, ten: string, ton_sheet: int, sau_ngay: int, so_ban_dau: int, khoa: ?string, trang_thai: string, ma_salework: ?string}>,
     *     dong_nhap: int, dong_xuat: int, bo_qua: int,
     *     tu_ngay_nhap: int, tu_ngay_xuat: int, ma_la: array<string, string>, web_truoc_ngay: int
     * }
     */
    public static function xemTruoc(array $duLieu, ?string $tuNgay, bool $themSanPham): array
    {
        if (! NhapXuatTon::ngayHopLe($tuNgay)) {
            throw new LoiNghiepVu('Ngày tính số ban đầu không hợp lệ hoặc ở tương lai.');
        }

        $danhMuc = self::danhMucTheoBarcode();
        $daNgung = self::sanPhamDaNgung();
        $sauNgay = [];
        $tuNgayNhap = $tuNgayXuat = 0;

        foreach (['nhap' => 1, 'xuat' => -1] as $tab => $dau) {
            foreach ($duLieu[$tab] as $d) {
                if ($d['ngay'] >= $tuNgay) {
                    $sauNgay[$d['barcode']] = ($sauNgay[$d['barcode']] ?? 0) + $dau * $d['so'];
                    $tab === 'nhap' ? $tuNgayNhap++ : $tuNgayXuat++;
                }
            }
        }

        $sanPham = [];

        foreach ($duLieu['master'] as $m) {
            // Không khớp barcode nhưng trùng tên một sản phẩm đã ngưng bán (VD Cốc tạo bọt): coi là đã ngưng, không thêm lại.
            $sp = $danhMuc[$m['barcode']] ?? self::timDaNgungTheoTen($daNgung, $m['ten']);
            $trangThai = match (true) {
                $sp !== null && $sp['dang_ban'] => 'khop',
                $sp !== null => 'da_ngung',
                $themSanPham => 'them_moi',
                default => 'bo_qua',
            };

            $sanPham[] = [
                'barcode' => $m['barcode'],
                'ten' => $m['ten'],
                'ton_sheet' => $m['ton'],
                'sau_ngay' => $sauNgay[$m['barcode']] ?? 0,
                'so_ban_dau' => $m['ton'] - ($sauNgay[$m['barcode']] ?? 0),
                'khoa' => $sp['khoa'] ?? null,
                'ten_web' => $sp['ten'] ?? null,
                'trang_thai' => $trangThai,
                'ma_salework' => $m['ma_salework'],
            ];
        }

        $trenMaster = array_flip(array_column($duLieu['master'], 'barcode'));
        $maLa = collect([...$duLieu['nhap'], ...$duLieu['xuat']])
            ->reject(fn (array $d): bool => isset($trenMaster[$d['barcode']]))
            ->mapWithKeys(fn (array $d): array => [$d['barcode'] => $d['ten']])
            ->all();

        $khoaNhap = collect($sanPham)->whereIn('trang_thai', ['khop'])->pluck('khoa')->all();

        return [
            'tu_ngay' => (string) $tuNgay,
            'san_pham' => $sanPham,
            'dong_nhap' => count($duLieu['nhap']),
            'dong_xuat' => count($duLieu['xuat']),
            'bo_qua' => count($duLieu['bo_qua']['nhap']) + count($duLieu['bo_qua']['xuat']),
            'tu_ngay_nhap' => $tuNgayNhap,
            'tu_ngay_xuat' => $tuNgayXuat,
            'ma_la' => $maLa,
            // Dòng đã ghi trên web trước ngày tính số ban đầu sẽ không còn tính vào tồn.
            'web_truoc_ngay' => $khoaNhap === [] ? 0 : OpsStockMovement::query()
                ->whereIn('product_key', $khoaNhap)->where('business_date', '<', $tuNgay)->count(),
        ];
    }

    /**
     * Ghi vào web: thêm sản phẩm thiếu (nếu chọn), đặt số ban đầu, thay toàn bộ lịch sử sheet.
     *
     * @param  array<string, mixed>  $duLieu  kết quả doc()
     * @return array<string, mixed> kết quả xemTruoc() kèm 'da_them' (số sản phẩm mới) và 'da_dat' (số sản phẩm có số ban đầu)
     */
    public static function nhap(array $duLieu, ?string $tuNgay, bool $themSanPham, string $nguoi): array
    {
        $keHoach = self::xemTruoc($duLieu, $tuNgay, $themSanPham);
        $cu = NhapXuatTon::soBanDau();
        $daThem = [];

        DB::transaction(function () use (&$keHoach, &$daThem, $duLieu, $nguoi): void {
            if (! ProductRecord::query()->exists()) {
                CatalogDemoSeeder::seedProductsIfMissing();
            }

            foreach ($keHoach['san_pham'] as $i => $sp) {
                if ($sp['trang_thai'] !== 'them_moi') {
                    continue;
                }

                $khoa = self::themSanPham($sp);
                $keHoach['san_pham'][$i]['khoa'] = $khoa;
                $keHoach['san_pham'][$i]['ten_web'] = $sp['ten'];
                $daThem[] = $sp['ten'];
            }

            foreach ($keHoach['san_pham'] as $sp) {
                if (! in_array($sp['trang_thai'], ['khop', 'them_moi'], true)) {
                    continue;
                }

                OpsStockOpening::query()->updateOrCreate(
                    ['product_key' => $sp['khoa']],
                    ['quantity' => $sp['so_ban_dau'], 'as_of_date' => $keHoach['tu_ngay'], 'set_by' => mb_substr(self::NGUON.' · '.$nguoi, 0, 120)],
                );
            }

            $khoaTheoMa = collect($keHoach['san_pham'])->whereNotNull('khoa')->pluck('khoa', 'barcode')->all();
            $bayGio = now();
            OpsStockSheetRow::query()->delete();

            foreach (['nhap' => NhapXuatTon::NHAP, 'xuat' => NhapXuatTon::XUAT] as $tab => $chieu) {
                foreach (array_chunk($duLieu[$tab], 500) as $phan) {
                    OpsStockSheetRow::query()->insert(array_map(fn (array $d): array => [
                        'direction' => $chieu,
                        'business_date' => $d['ngay'],
                        'occurred_at' => $d['luc'],
                        'barcode' => mb_substr($d['barcode'], 0, 40),
                        'product_key' => $khoaTheoMa[$d['barcode']] ?? null,
                        'product_name' => mb_substr($d['ten'], 0, 160),
                        'quantity' => $d['so'],
                        'note' => $d['ghi_chu'],
                        'sheet_row' => $d['dong'],
                        'created_at' => $bayGio,
                        'updated_at' => $bayGio,
                    ], $phan));
                }
            }
        });

        if ($daThem !== []) {
            app(ProductCatalog::class)->invalidateCache();
        }

        $tuNgayNgan = NhapXuatTon::ngayNgan($keHoach['tu_ngay']);
        $daDat = 0;

        foreach ($keHoach['san_pham'] as $sp) {
            if (! in_array($sp['trang_thai'], ['khop', 'them_moi'], true)) {
                continue;
            }

            $daDat++;
            $truoc = $cu[$sp['khoa']] ?? null;
            LichSuSua::ghi(
                'Số ban đầu',
                $sp['ten_web'] ?? $sp['ten'],
                'Số ban đầu',
                $truoc !== null ? $truoc['so'].' (từ '.NhapXuatTon::ngayNgan($truoc['tu_ngay']).')' : '—',
                $sp['so_ban_dau'].' (từ '.$tuNgayNgan.')',
                'Nhập từ '.self::NGUON,
            );
        }

        foreach ($daThem as $ten) {
            LichSuSua::ghi('Sản phẩm', $ten, 'Thêm sản phẩm', '—', $ten, 'Có trên tab Master của '.self::NGUON);
        }

        LichSuSua::ghi(
            'Số ban đầu', self::NGUON, 'Nhập từ sheet', '—',
            "{$daDat} sản phẩm từ {$tuNgayNgan} · {$keHoach['dong_nhap']} dòng Nhập · {$keHoach['dong_xuat']} dòng XUẤT",
            'Nhập từ '.self::NGUON,
        );

        return $keHoach + ['da_them' => count($daThem), 'da_dat' => $daDat];
    }

    /** @return array<string, array{khoa: string, ten: string, dang_ban: bool}> barcode => sản phẩm; ưu tiên sản phẩm đang bán */
    private static function danhMucTheoBarcode(): array
    {
        $ds = [];

        foreach (ProductRecord::query()->whereNotNull('barcode')->orderByDesc('is_active')->orderBy('created_at')->get() as $r) {
            $ma = self::maVach($r->barcode);
            $ds[$ma] ??= ['khoa' => (string) $r->key, 'ten' => (string) $r->name, 'dang_ban' => (bool) $r->is_active];
        }

        return $ds;
    }

    /** @return list<array{khoa: string, ten: string, dang_ban: bool, chu: string}> sản phẩm đã ngưng bán, kèm tên đã bỏ dấu */
    private static function sanPhamDaNgung(): array
    {
        return ProductRecord::query()->where('is_active', false)->get()
            ->map(fn (ProductRecord $r): array => [
                'khoa' => (string) $r->key, 'ten' => (string) $r->name, 'dang_ban' => false, 'chu' => self::chuGon((string) $r->name),
            ])
            ->all();
    }

    private static function timDaNgungTheoTen(array $daNgung, string $ten): ?array
    {
        $chu = self::chuGon($ten);

        foreach ($daNgung as $sp) {
            if (mb_strlen($sp['chu']) >= 6 && (str_contains($chu, $sp['chu']) || str_contains($sp['chu'], $chu))) {
                return $sp;
            }
        }

        return null;
    }

    private static function chuGon(string $chu): string
    {
        return trim((string) preg_replace('/\s+/', ' ', Str::lower(Str::ascii($chu))));
    }

    /** Thêm một sản phẩm có trên Master vào danh mục. Mã Salework chỉ gán khi chưa sản phẩm nào dùng. */
    private static function themSanPham(array $sp): string
    {
        $ten = mb_substr(trim($sp['ten']), 0, 120);
        $goc = Str::limit(Str::lower(Str::slug($ten, '')) ?: 'sp', 18, '');
        $khoa = $goc;
        $so = 1;

        while (ProductRecord::query()->whereKey($khoa)->exists()) {
            $khoa = Str::limit($goc, 16, '').$so++;
        }

        $ngan = mb_substr($ten, 0, 24);
        $so = 1;

        while (ProductRecord::query()->whereRaw('LOWER(short_name) = ?', [mb_strtolower($ngan)])->exists()) {
            $ngan = mb_substr($ten, 0, 21).' '.$so++;
        }

        $maSalework = $sp['ma_salework'];

        if ($maSalework !== null && ProductRecord::query()->whereRaw('LOWER(salework_code) = ?', [mb_strtolower($maSalework)])->exists()) {
            $maSalework = null;
        }

        ProductRecord::query()->create([
            'key' => $khoa,
            'name' => $ten,
            'short_name' => $ngan,
            'barcode' => $sp['barcode'],
            'salework_code' => $maSalework,
            'in_statistics' => true,
            'deduct_stock' => true,
            'is_active' => true,
        ]);

        return $khoa;
    }

    // ---------------------------------------------------------------- tra cứu

    /** Dòng sheet cũ của một ngày theo chiều nhập / xuất, theo thứ tự trên sheet. */
    public static function lichSu(string $chieu, string $ngay): Collection
    {
        return OpsStockSheetRow::query()
            ->where('direction', $chieu)
            ->where('business_date', $ngay)
            ->orderBy('occurred_at')
            ->orderBy('sheet_row')
            ->get()
            ->map(fn (OpsStockSheetRow $r): array => [
                'gio' => substr((string) $r->occurred_at, 11, 5),
                'ten' => $r->product_name,
                'barcode' => $r->barcode,
                'so' => $r->quantity,
                'ghi_chu' => $r->note,
                'dong' => $r->sheet_row,
            ]);
    }
}
