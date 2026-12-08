<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\DoiChieuSalework;
use App\Filament\Pages\PhienInDon;
use App\Support\DuLieuMau;
use App\Support\VaiTro;
use Filament\Widgets\Widget;

/** Thanh "hành trình trong ngày": cho người dùng mới biết đã làm đến đâu và việc tiếp theo là gì. */
class HomNayHanhTrinh extends Widget
{
    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected string $view = 'filament.widgets.hom-nay-hanh-trinh';

    protected int|string|array $columnSpan = 'full';

    /** @return array{buoc: list<array<string, mixed>>, hienTai: ?array<string, mixed>, laAdmin: bool} */
    protected function getViewData(): array
    {
        $laAdmin = VaiTro::laAdmin();
        $phieu = collect(DuLieuMau::phieuSalework());
        $daNhan = $phieu->isNotEmpty();
        $daXacNhan = PhienInDon::phieuXuat() !== null;
        $daNap = DoiChieuSalework::daNap() !== null;
        $chuaXuLy = $daNap ? DoiChieuSalework::soPhieuChuaXuLy() : 0;
        $daDoiChieu = $daNap && $chuaXuLy === 0;
        $daChotNgay = DoiChieuSalework::daChot();

        $buoc = [
            [
                'khoa' => 'nhan', 'ten' => 'Nhận đơn từ bot in đơn', 'xong' => $daNhan,
                'ghi_chu' => $daNhan ? $phieu->count().' phiếu · '.$phieu->sum('so_don').' đơn' : 'Chưa có phiên nào',
                'tieu_de' => 'Chờ bot in đơn gửi phiên mới', 'mo_ta' => 'Bot in đơn sẽ gửi phiếu và mã vận đơn vào đây.',
                'nut' => 'Mở Phiên in đơn', 'url' => url('/admin/phien-in-don'),
            ],
            [
                'khoa' => 'xuat', 'ten' => 'Xác nhận phiếu xuất', 'xong' => $daXacNhan,
                'ghi_chu' => $daXacNhan ? 'Đã xác nhận' : 'Chờ xác nhận',
                'tieu_de' => 'Xác nhận phiếu xuất phiên in', 'mo_ta' => 'Kiểm số lượng, thêm quà hoặc hàng ngoài file nếu có, rồi bấm xác nhận.',
                'nut' => 'Xác nhận phiếu xuất', 'url' => url('/admin/phien-in-don'),
            ],
            [
                'khoa' => 'doi_chieu', 'ten' => 'Đối chiếu Salework', 'xong' => $daDoiChieu || $daChotNgay,
                'ghi_chu' => match (true) {
                    $daChotNgay || $daDoiChieu => 'Đã đủ lý do',
                    ! $daNap => 'Chờ file Excel',
                    default => "Còn {$chuaXuLy} sản phẩm lệch",
                },
                'tieu_de' => $daNap ? "Còn {$chuaXuLy} sản phẩm lệch cần ghi lý do" : 'Đối chiếu với file Excel của Salework',
                'mo_ta' => $daNap ? 'Mở từng phiếu lệch và chọn lý do.' : 'Cuối ngày, xuất file từ Salework rồi tải lên để so với số liệu bot in đơn đã ghi.',
                'nut' => $daNap ? 'Ghi lý do phiếu lệch' : 'Tải file Excel',
                'url' => url('/admin/doi-chieu-salework'),
            ],
            [
                'khoa' => 'chot', 'ten' => 'Chốt ngày', 'xong' => $daChotNgay,
                'ghi_chu' => $daChotNgay ? 'Đã chốt' : ($laAdmin ? 'Admin chốt' : 'Chờ Admin chốt'),
                'tieu_de' => $laAdmin ? 'Chốt ngày' : 'Chờ Admin chốt ngày',
                'mo_ta' => $laAdmin ? 'Mọi phiếu đã có lý do. Chốt để khoá số liệu của ngày.' : 'Admin sẽ chốt sau khi xem đối chiếu.',
                'nut' => $laAdmin ? 'Duyệt và chốt ngày' : 'Xem đối chiếu', 'url' => url('/admin/doi-chieu-salework'),
            ],
        ];

        $hienTai = null;

        foreach ($buoc as $i => $b) {
            $buoc[$i]['so'] = $i + 1;
            $buoc[$i]['trang_thai'] = $b['xong'] ? 'is-done' : 'is-pending';

            if (! $b['xong'] && $hienTai === null) {
                $hienTai = $b;
                $buoc[$i]['trang_thai'] = 'is-now';
            }
        }

        return ['buoc' => $buoc, 'hienTai' => $hienTai, 'laAdmin' => $laAdmin];
    }
}
