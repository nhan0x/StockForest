<?php

/** Hướng dẫn rất ngắn của từng màn hình, khoá theo đường dẫn sau /admin/. Mặc định ẩn, bấm "Hướng dẫn" để mở. */
return [
    'phien-in-don' => [
        'muc_dich' => 'Bảng THỐNG KÊ NGÀY giống tab THỐNG KÊ MỚI của sheet ĐƠN HÀNG. Bot in đơn gửi phiên thì số tự vào bảng.',
        'cac_buoc' => ['Xem số từng phiên trong bảng', 'Gõ số vào ô cặp cột đang mở, hoặc cột Thiếu, Tiktok, NS, HT', 'Số phiên trước bị sai: sửa thẳng vào ô đó, tồn kho tự tính lại', 'Ghi đơn thiếu quà vào bảng Note thiếu quà', 'Sang ngày mới bảng tự trống, bắt đầu từ Phiên 1'],
    ],
    'van-don' => [
        'muc_dich' => 'Mã vận đơn theo hãng.',
        'cac_buoc' => ['Mã bot in đơn gửi tự có', 'Dán thêm mã nếu cần', 'Mã trùng hoặc sai sẽ bị báo'],
    ],
    'doi-chieu-salework' => [
        'muc_dich' => 'So số bot in đơn ghi với file Excel Salework.',
        'cac_buoc' => ['Tải file Excel', 'So sánh', 'Ghi lý do phiếu lệch', 'Admin chốt ngày', 'Nạp sai file: bấm "Xoá file đối chiếu" rồi tải lại'],
    ],
    'hang-hoan' => [
        'muc_dich' => 'Bắn đơn bom, đơn huỷ khi hàng về kho. Bắn ở đây thay cho tab **Bom-Hủy** của sheet ĐƠN HÀNG.',
        'cac_buoc' => [
            'Bắn mã vận đơn vào ô, mỗi mã một lần. Máy tự lưu giờ bắn',
            'Mã trùng kêu bíp và tô đỏ, mã sai không lưu',
            'Bắn nhầm thì rê chuột vào số dòng rồi bấm **×** để xoá dòng',
        ],
        'meo' => 'Không cần chọn loại: mã chưa bàn giao là đơn huỷ, đã bàn giao là bom hàng. Mã còn bắn trên sheet thì tải tab Bom-Hủy dạng .csv rồi bấm **Nhập từ sheet Bom-Hủy**.',
    ],
    'nhap-xuat-ton' => [
        'muc_dich' => 'Thay các tab **Nhập**, **XUẤT**, **Master** của sheet QUẢN KHO.',
        'cac_buoc' => [
            '**Nhập**: ghi hàng mới về và hàng bom · huỷ · hoàn',
            '**Xuất**: tự lấy từ tab Thống kê của Phiên in đơn, chỉ ghi tay hàng gửi kho Shopee, mẫu, hỏng',
            '**Tồn kho**: Số ban đầu − Xuất + Nhập',
        ],
        'meo' => 'Lần đầu: Admin bấm **Nhập từ sheet QUẢN KHO** ở tab Tồn kho (tải sheet dạng .xlsx) để lấy số ban đầu và lịch sử Nhập / XUẤT. Sau đó tồn tự cộng trừ.',
    ],
    'san-pham' => [
        'muc_dich' => 'Sản phẩm, combo, quà tặng.',
        'cac_buoc' => ['Sửa là đổi mọi nơi', 'Tắt thay vì xoá'],
    ],
    'tai-khoan' => [
        'muc_dich' => 'Tài khoản và quyền.',
        'cac_buoc' => ['Chọn vai trò', 'Khoá thay vì xoá'],
    ],
    'lich-su' => [
        'muc_dich' => 'Ai làm gì, lúc nào, vì sao.',
        'cac_buoc' => ['Không sửa, không xoá được'],
    ],
];
