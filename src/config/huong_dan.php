<?php

/** Hướng dẫn rất ngắn của từng màn hình, khoá theo đường dẫn sau /admin/. Mặc định ẩn, bấm "Hướng dẫn" để mở. */
return [
    'phien-in-don' => [
        'muc_dich' => 'Kiểm phiếu bot in đơn gửi, thêm hàng ngoài file rồi xác nhận.',
        'cac_buoc' => ['Xem số đơn, số hàng', 'Thêm hàng ngoài file nếu có', 'Xác nhận phiếu xuất'],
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
        'muc_dich' => 'Kiện bom, huỷ, khách trả. Bắn ở đây thay cho tab **Bom-Hủy** của sheet ĐƠN HÀNG.',
        'cac_buoc' => [
            '**Bắn đơn hoàn**: bắn mã vận đơn vào ô, mỗi mã một lần. Mã trùng kêu bíp và tô đỏ',
            '**Kiện về**: kiểm hàng, chỉ hàng đạt mới cộng lại kho',
            'Tạo và xử lý hồ sơ trả hàng',
        ],
        'meo' => 'Loại "Tự nhận biết": mã chưa bàn giao là đơn huỷ, đã bàn giao là bom hàng. Bắn nhầm thì bấm **Huỷ dòng**.',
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
