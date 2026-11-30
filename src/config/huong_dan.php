<?php

/**
 * Hướng dẫn ngắn của từng màn hình, khoá theo đường dẫn sau /admin/.
 * 'muc_dich': một câu cho biết màn này dùng để làm gì. 'cac_buoc': việc cần làm theo thứ tự. 'meo': một lưu ý.
 */
return [
    'phien-in-don' => [
        'muc_dich' => 'Nhận các phiên in đơn do skill gửi, kiểm tra số lượng rồi **xác nhận phiếu xuất** để trừ tồn kho.',
        'cac_buoc' => [
            'Xem từng phiếu: số đơn và số sản phẩm có hợp lý không.',
            'Có hàng ngoài file (quà không hiện, bù hàng, đơn hỏa tốc) thì bấm "Thêm quà · hàng ngoài file".',
            'Bấm "Xác nhận phiếu xuất". Kho chỉ bị trừ sau bước này.',
        ],
        'meo' => 'Xác nhận nhầm? Admin có thể huỷ xác nhận (bắt buộc ghi lý do, hệ thống đảo lại số liệu, không xoá gì).',
    ],
    'van-don' => [
        'muc_dich' => 'Danh sách **mã vận đơn** của ngày, chia theo hãng vận chuyển. Dùng để biết đã in bao nhiêu mã và đã bàn giao chưa.',
        'cac_buoc' => [
            'Mã do skill gửi tự có sẵn, không cần gõ lại.',
            'Cần thêm mã: bấm "Dán mã hàng loạt", dán nhiều mã cùng lúc (mỗi mã một dòng).',
            'Hệ thống báo rõ mã mới, mã trùng, mã sai định dạng. Chỉ mã hợp lệ mới được lưu.',
            'Dùng các thẻ SHOPEE EX, J&T, BEST... để lọc theo hãng.',
        ],
    ],
    'doi-chieu-salework' => [
        'muc_dich' => 'Cuối ngày, **so số liệu skill đã ghi với file Excel của Salework** để biết thống kê có đúng không.',
        'cac_buoc' => [
            'Chọn ngày cần đối chiếu.',
            'Xuất file Excel từ Salework rồi tải lên ô "File Excel Salework".',
            'Bấm "So sánh". Dòng nào lệch sẽ hiện màu đỏ.',
            'Với mỗi phiếu lệch, bấm biểu tượng con mắt và chọn lý do.',
            'Khi mọi phiếu đã có lý do, Admin bấm "Duyệt đối chiếu và chốt ngày".',
        ],
        'meo' => 'Sau khi chốt ngày, sửa số liệu vẫn được nhưng phải ghi ai sửa, lúc nào, vì sao.',
    ],
    'hang-hoan' => [
        'muc_dich' => 'Theo dõi **đơn bom, huỷ, khách trả**: quét kiện về, kiểm hàng, và cộng lại kho những chai còn tốt.',
        'cac_buoc' => [
            'Thẻ "Quét bàn giao": quét hoặc dán mã khi giao kiện cho hãng vận chuyển.',
            'Thẻ "Kiện về": quét kiện hoàn về, rồi bấm "Kiểm hàng".',
            'Nhập số chai đạt, bể, đã dùng, thiếu. Chỉ chai đạt mới được cộng lại kho.',
            'Thẻ "Hồ sơ trả hàng": theo dõi khiếu nại với sàn (chỉ Admin sửa).',
        ],
    ],
    'so-kho' => [
        'muc_dich' => '**Nhật ký nhập xuất tồn.** Mỗi biến động của kho là một dòng. Không sửa đè, sai thì thêm dòng điều chỉnh.',
        'cac_buoc' => [
            'Xem lịch sử: lọc theo sản phẩm, loại, ngày.',
            'Nhập hàng, chuyển khu, quà tặng, hàng hỏng: bấm "Ghi dòng sổ".',
            'Thấy tồn lệch so với thực tế: bấm "Đề xuất điều chỉnh", Admin sẽ duyệt.',
        ],
    ],
    'dem-kho' => [
        'muc_dich' => 'Đếm hàng theo khu bằng điện thoại hoặc máy tính. Bạn **không nhìn thấy tồn sổ** để số đếm được khách quan.',
        'cac_buoc' => [
            'Chọn khu của bạn ở hàng nút phía trên.',
            'Mỗi sản phẩm một dòng: nhập số thùng × số chai mỗi thùng (VD 3x48) và số chai lẻ. Tổng tự tính.',
            'Kiểm tra giờ đếm, rồi bấm "Nộp khu".',
        ],
        'meo' => 'Hàng được lấy ra hoặc mang vào sau lúc đếm thì ghi ở mục "Di chuyển hàng" để không bị tính trùng.',
    ],
    'bang-chenh' => [
        'muc_dich' => 'So **tồn sổ với số thực đếm** của đợt kiểm, tìm ra sản phẩm bị dư hoặc thiếu.',
        'cac_buoc' => [
            'Xem các dòng tô đỏ: đó là sản phẩm lệch.',
            'Bấm vào dòng để xem chi tiết từng khu và từng giao dịch.',
            'Nghi đếm sai: "Yêu cầu đếm lại". Biết nguyên nhân: ghi lý do. Muốn sửa tồn: "Đề xuất điều chỉnh".',
            'Hết việc thì bấm "Chốt đợt kiểm".',
        ],
    ],
    'duyet-dieu-chinh' => [
        'muc_dich' => 'Admin duyệt các **đề xuất điều chỉnh tồn**. Tồn kho chỉ thay đổi sau khi được duyệt.',
        'cac_buoc' => [
            'Đọc lý do và số lượng của từng đề xuất.',
            'Bấm "Duyệt" (kho được cộng hoặc trừ) hoặc "Từ chối" (kèm ghi chú).',
        ],
        'meo' => 'Bạn không thể tự duyệt đề xuất của chính mình.',
    ],
    'bao-cao-thang' => [
        'muc_dich' => 'Báo cáo tháng: xuất theo ngày, nhập xuất tồn, giao theo hãng, hàng hoàn. Mọi số đều **tự tính**, không gõ tay.',
        'cac_buoc' => [
            'Chọn tháng cần xem.',
            'Chuyển giữa các thẻ để xem từng báo cáo.',
        ],
    ],
    'san-pham' => [
        'muc_dich' => 'Quản lý **danh mục sản phẩm, combo và chương trình quà tặng**. Đổi tên ở đây thì mọi màn hình đổi theo.',
        'cac_buoc' => [
            'Sửa tên, barcode, mã Salework của sản phẩm.',
            'Thêm combo và khai báo thành phần (để đếm kho tách đúng).',
            'Sản phẩm không dùng nữa thì tắt, không xoá.',
        ],
    ],
    'tai-khoan' => [
        'muc_dich' => 'Quản lý **tài khoản và quyền**. Bảng quyền bên dưới là quy tắc hệ thống thật sự áp dụng.',
        'cac_buoc' => [
            'Thêm tài khoản và chọn vai trò Admin hoặc Nhân viên.',
            'Khoá tài khoản khi người đó nghỉ việc (không xoá để giữ lịch sử).',
        ],
    ],
    'lich-su' => [
        'muc_dich' => '**Nhật ký mọi thay đổi**: ai làm gì, lúc nào, giá trị cũ và mới, vì sao. Không ai sửa hay xoá được.',
        'cac_buoc' => [
            'Lọc theo người, loại thao tác hoặc ngày để tìm điều cần xem.',
        ],
    ],
];
