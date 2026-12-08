<?php

namespace App\Console\Commands;

use App\Support\Kho\LoiNghiepVu;
use App\Support\Kho\NhapXuatTon;
use App\Support\Kho\SheetQuanKho;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Đưa sheet QUẢN KHO vào web từ dòng lệnh: giống nút "Nhập từ sheet QUẢN KHO" ở tab Tồn kho. */
final class NhapSheetQuanKho extends Command
{
    protected $signature = 'sf:kho:nhap-sheet
        {nguon : Đường dẫn file .xlsx, hoặc link Google Sheet QUẢN KHO (sheet phải mở cho người có link xem)}
        {--tu-ngay= : Số ban đầu tính từ đầu ngày này (Y-m-d), mặc định hôm nay}
        {--khong-them-san-pham : Không thêm vào danh mục sản phẩm có trên Master mà web chưa có}
        {--ghi : Ghi vào web. Thiếu cờ này thì chỉ xem trước}';

    protected $description = 'Nhập sheet QUẢN KHO: số ban đầu từ tab Master, lịch sử tab Nhập / XUẤT';

    public function handle(): int
    {
        $nguon = (string) $this->argument('nguon');
        $tuNgay = (string) ($this->option('tu-ngay') ?: NhapXuatTon::homNay());
        $themSanPham = ! $this->option('khong-them-san-pham');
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
            $kh = SheetQuanKho::xemTruoc($duLieu, $tuNgay, $themSanPham);
        } catch (LoiNghiepVu $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        } catch (Throwable $e) {
            $this->error('Lỗi: '.$e->getMessage());

            return self::FAILURE;
        } finally {
            if ($tepTam !== null && ! isset($duLieu)) {
                @unlink($tepTam);
            }
        }

        $this->table(
            ['Tên hàng trên sheet', 'Barcode', 'Tồn Master', 'Từ '.NhapXuatTon::ngayNgan($kh['tu_ngay']), 'Số ban đầu', 'Trên web'],
            array_map(fn (array $d): array => [
                $d['ten'], $d['barcode'], $d['ton_sheet'], $d['sau_ngay'] === 0 ? '' : -$d['sau_ngay'], $d['so_ban_dau'],
                match ($d['trang_thai']) {
                    'khop' => $d['ten_web'],
                    'them_moi' => 'Sẽ thêm vào danh mục',
                    'da_ngung' => 'Đã ngưng bán, bỏ qua',
                    default => 'Chưa có, bỏ qua',
                },
            ], $kh['san_pham']),
        );

        $this->line("Số ban đầu tính từ đầu ngày {$kh['tu_ngay']}. Lịch sử: {$kh['dong_nhap']} dòng Nhập, {$kh['dong_xuat']} dòng XUẤT"
            .($kh['bo_qua'] > 0 ? ", bỏ {$kh['bo_qua']} dòng thiếu dữ liệu." : '.'));

        if ($kh['web_truoc_ngay'] > 0) {
            $this->warn("Web đang có {$kh['web_truoc_ngay']} dòng nhập / xuất trước ngày {$kh['tu_ngay']}: sẽ không còn tính vào tồn.");
        }

        if (! $this->option('ghi')) {
            $this->info('Mới xem trước, chưa ghi gì. Thêm --ghi để nhập vào web.');
            $tepTam !== null && @unlink($tepTam);

            return self::SUCCESS;
        }

        try {
            $kq = SheetQuanKho::nhap($duLieu, $tuNgay, $themSanPham, 'dòng lệnh');
        } finally {
            $tepTam !== null && @unlink($tepTam);
        }

        $this->info("Đã nhập: số ban đầu cho {$kq['da_dat']} sản phẩm, thêm {$kq['da_them']} sản phẩm vào danh mục, chép {$kq['dong_nhap']} dòng Nhập và {$kq['dong_xuat']} dòng XUẤT.");

        return self::SUCCESS;
    }
}
