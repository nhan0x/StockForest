<?php

namespace App\Console\Commands;

use App\Support\Kho\LoiNghiepVu;
use App\Support\Kho\SheetQuanKho;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Đưa sheet QUẢN KHO vào web từ dòng lệnh: giống nút "Nhập từ sheet QUẢN KHO" ở trang Nhập · Xuất · Tồn. */
final class NhapSheetQuanKho extends Command
{
    protected $signature = 'sf:kho:nhap-sheet
        {nguon : Đường dẫn file .xlsx, hoặc link Google Sheet QUẢN KHO (sheet phải mở cho người có link xem)}
        {--ngay-chot= : Ngày cuối lấy XUẤT từ sheet (Y-m-d); từ ngày sau đó XUẤT tự lấy từ Phiên in đơn. Mặc định: ngày cuối sheet còn ghi XUẤT}
        {--xoa-web-truoc-chot : Xoá dòng XUẤT / Nhập gõ trên web có ngày tới hết ngày chốt (sheet mới đã có)}
        {--ghi : Ghi vào web. Thiếu cờ này thì chỉ xem trước}';

    protected $description = 'Nhập sheet QUẢN KHO: tab XUẤT, Nhập, Master (thay bản đã nhập lần trước)';

    public function handle(): int
    {
        $nguon = (string) $this->argument('nguon');
        $tepTam = null;

        try {
            if (preg_match('#docs\.google\.com/spreadsheets/d/([A-Za-z0-9_-]+)#', $nguon, $m) === 1) {
                $tepTam = tempnam(sys_get_temp_dir(), 'quan_kho_').'.xlsx';
                $this->line('Đang tải sheet từ Google...');
                $tl = Http::timeout(120)->withOptions(['sink' => $tepTam])
                    ->get("https://docs.google.com/spreadsheets/d/{$m[1]}/export?format=xlsx");

                if (! $tl->successful() || ! str_contains((string) $tl->header('Content-Type'), 'spreadsheetml')) {
                    $this->error('Không tải được sheet. Hãy mở quyền "Người có link được xem", hoặc tải file .xlsx rồi đưa đường dẫn file.');

                    return self::FAILURE;
                }

                $nguon = $tepTam;
            }

            $duLieu = SheetQuanKho::doc($nguon);
            $ngayChot = (string) ($this->option('ngay-chot') ?: SheetQuanKho::ngayChotMacDinh($duLieu));
            $kh = SheetQuanKho::xemTruoc($duLieu, $ngayChot);

            $this->table(
                ['Tên hàng', 'Barcode', 'Tồn trên sheet', 'Web tính lại', ''],
                array_map(fn (array $d): array => [
                    trim($d['ten']), $d['barcode'], $d['ton_sheet'] ?? '', $d['ton_tinh'], $d['khop'] ? 'khớp' : 'LỆCH',
                ], $kh['san_pham']),
            );
            $this->line("XUẤT {$kh['xuat']} dòng, Nhập {$kh['nhap']} dòng, Master {$kh['master']} dòng. Ngày chốt {$kh['ngay_chot']}."
                .($kh['gui_vn'] > 0 ? " Tồn Master tính cả {$kh['gui_vn']} dòng tab Gui VN như sheet (web không hiện tab này)." : ''));

            if ($kh['ngay_tu_dong'] !== []) {
                $this->line('XUẤT tự lấy từ Phiên in đơn các ngày: '.implode(', ', $kh['ngay_tu_dong']).'.');
            }

            if ($kh['web_truoc_chot'] > 0) {
                $this->warn("Web có {$kh['web_truoc_chot']} dòng XUẤT / Nhập gõ trên web tới hết ngày chốt: "
                    .($this->option('xoa-web-truoc-chot') ? 'sẽ xoá.' : 'giữ lại (có thể trùng với sheet, thêm --xoa-web-truoc-chot để xoá).'));
            }

            if (! $this->option('ghi')) {
                $this->info('Mới xem trước, chưa ghi gì. Thêm --ghi để nhập vào web.');

                return self::SUCCESS;
            }

            $kq = SheetQuanKho::nhap($duLieu, $ngayChot, basename($nguon), 'dòng lệnh', (bool) $this->option('xoa-web-truoc-chot'));
            $this->info("Đã nhập: XUẤT {$kq['xuat']} dòng, Nhập {$kq['nhap']} dòng, Master {$kq['master']} dòng"
                .($kq['da_xoa_web'] > 0 ? ", xoá {$kq['da_xoa_web']} dòng gõ trên web." : '.'));

            return self::SUCCESS;
        } catch (LoiNghiepVu $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        } catch (Throwable $e) {
            $this->error('Lỗi: '.$e->getMessage());

            return self::FAILURE;
        } finally {
            if ($tepTam !== null) {
                @unlink($tepTam);
            }
        }
    }
}
