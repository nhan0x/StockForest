<?php

namespace App\Support\Kho;

use App\Support\VaiTro;
use InvalidArgumentException;

/** Một bảng quyền duy nhất: kho kiểm theo bảng này và ma trận quyền trên màn hình cũng dựng từ đây. */
class Quyen
{
    /** khóa => [nhóm, chức năng, Admin được, Nhân viên được, nhãn riêng Admin, nhãn riêng Nhân viên] */
    public const BANG = [
        'xem_don' => ['Đơn hàng', 'Xem phiên in, vận đơn, thống kê ngày', true, true],
        'nhan_phien' => ['Đơn hàng', 'Nhận phiên từ bot in đơn, lập từ file', true, true],
        'xac_nhan_xuat' => ['Đơn hàng', 'Xác nhận phiếu xuất, thêm hàng bổ sung', true, true],
        'huy_xac_nhan' => ['Đơn hàng', 'Huỷ xác nhận phiếu xuất', true, false],
        'dan_ma' => ['Đơn hàng', 'Dán mã, đánh dấu mã huỷ hoặc in lỗi', true, true],
        'doi_chieu' => ['Đơn hàng', 'Nạp Excel, ghi lý do đối chiếu', true, true],
        'sua_theo_excel' => ['Đơn hàng', 'Sửa phiếu theo file Excel', true, false],
        'chot_ngay' => ['Đơn hàng', 'Chốt ngày', true, false],
        'mo_khoa_ngay' => ['Đơn hàng', 'Mở khoá ngày', true, false],
        'hang_hoan' => ['Hàng hoàn', 'Quét bàn giao, nhận kiện, kiểm hàng', true, true],
        'sua_ho_so' => ['Hàng hoàn', 'Tạo và sửa hồ sơ trả hàng', true, false],
        'ghi_so' => ['Kho', 'Ghi dòng sổ kho, chuyển khu', true, true],
        'ghi_sau_chot' => ['Kho', 'Ghi sổ vào ngày đã chốt', true, false, 'Kèm lý do'],
        'sua_de_so' => ['Kho', 'Sửa đè hoặc xoá dòng sổ kho', false, false],
        'xem_ton' => ['Kho', 'Xem tồn kho', true, false],
        'de_xuat' => ['Kho', 'Đề xuất điều chỉnh tồn', true, true],
        'duyet_de_xuat' => ['Kho', 'Duyệt đề xuất điều chỉnh', true, false],
        'tu_duyet' => ['Kho', 'Duyệt đề xuất của chính mình', false, false],
        'xem_bao_cao' => ['Quản trị', 'Xem báo cáo tháng', true, false],
        'san_pham' => ['Quản trị', 'Sửa sản phẩm và combo', true, false],
        'tai_khoan' => ['Quản trị', 'Quản lý tài khoản', true, false],
        'xem_lich_su' => ['Quản trị', 'Xem lịch sử sửa', true, false],
    ];

    /** Người dùng (mặc định: đang đăng nhập) có được làm việc này không. Tài khoản bị khoá thì không. */
    public static function co(string $hanhDong, ?string $nguoi = null): bool
    {
        $dong = self::BANG[$hanhDong] ?? throw new InvalidArgumentException("Không có quyền tên {$hanhDong}.");

        if ($nguoi === null && session('nguoi_dung') === null && session('vai_tro') === null) {
            $authUser = VaiTro::nguoiDung();
            if ($authUser !== null && (! $authUser->is_active || $authUser->locked_at !== null)) {
                return false;
            }
        }

        $taiKhoan = NguoiDung::tim($nguoi ?? NguoiDung::hienTaiId());

        if ($taiKhoan === null || $taiKhoan['trang_thai'] !== NguoiDung::DANG_DUNG) {
            return false;
        }

        return $taiKhoan['vai_tro'] === NguoiDung::ADMIN ? $dong[2] : $dong[3];
    }

    public static function yeuCau(string $hanhDong): void
    {
        if (self::co($hanhDong)) {
            return;
        }

        $taiKhoan = NguoiDung::hienTai();

        if ($taiKhoan['trang_thai'] !== NguoiDung::DANG_DUNG) {
            throw new LoiNghiepVu('Tài khoản đang bị khoá.');
        }

        throw new LoiNghiepVu("{$taiKhoan['ten']} không có quyền: ".mb_strtolower(self::BANG[$hanhDong][1]).'.');
    }

    /** @return array<int, array{khoa: string, nhom: string, chuc_nang: string, admin: string, nhan_vien: string}> */
    public static function maTran(): array
    {
        $ra = [];
        $i = 0;

        foreach (self::BANG as $khoa => $d) {
            $ra[++$i] = [
                'khoa' => $khoa,
                'nhom' => $d[0],
                'chuc_nang' => $d[1],
                'admin' => $d[4] ?? ($d[2] ? 'Được' : 'Không'),
                'nhan_vien' => $d[5] ?? ($d[3] ? 'Được' : 'Không'),
            ];
        }

        return $ra;
    }
}
