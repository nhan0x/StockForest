<?php

/** Hướng dẫn rất ngắn của từng màn hình, khoá theo đường dẫn sau /admin/. Mặc định ẩn, bấm "Hướng dẫn" để mở. */
return [
    'phien-in-don' => [
        'muc_dich' => 'Bảng THỐNG KÊ NGÀY giống tab THỐNG KÊ MỚI của sheet ĐƠN HÀNG. Bot in đơn gửi phiên thì số tự vào bảng.',
        'cac_buoc' => ['Xem số từng phiên trong bảng', 'Gõ số vào ô cặp cột đang mở, hoặc cột Thiếu, Tiktok, NS, HT', 'Đơn hoả tốc bot in: số SP tự cộng vào cột HT, không gõ lại', 'Số phiên trước bị sai: sửa thẳng vào ô đó, tồn kho tự tính lại', 'Đơn thiếu quà: bấm nút quà thiếu ở bảng Note thiếu quà, số tự cộng vào cột Thiếu', 'Sang ngày mới bảng tự trống, bắt đầu từ Phiên 1'],
    ],
    'van-don' => [
        'muc_dich' => 'Mã vận đơn theo hãng.',
        'cac_buoc' => ['Mã bot in đơn gửi tự có', 'Dán thêm mã nếu cần', 'Mã trùng hoặc sai sẽ bị báo'],
    ],
    'doi-chieu-salework' => [
        'muc_dich' => 'So số bot in đơn ghi với file Excel Salework.',
        'cac_buoc' => ['Tải file Excel', 'So sánh', 'Ghi lý do phiếu lệch', 'Admin chốt ngày', 'Nạp sai file: bấm "Xoá file đối chiếu" rồi tải lại'],
        'meo' => 'Cột **Bot in đơn / nhập tay** gồm cả cột HT (đơn hoả tốc cũng có phiếu trong Excel). **Ngoài file** là cột Thiếu, Tiktok, NS.',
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
        'muc_dich' => 'Sheet **QUẢN KHO** trên web: tab XUẤT, Nhập, Master ở đáy trang như Google Sheets.',
        'cac_buoc' => [
            '**XUẤT**: mỗi ngày tự có dòng xuất bằng TỔNG của Phiên in đơn (gõ số khác vào ô thì số đó thay cho TỔNG); xuất khác thì bắn barcode vào dòng cuối, gõ số lượng rồi Enter',
            '**Nhập**: bắn barcode vào dòng cuối, số lượng để trống là 1; sửa số, ghi chú thẳng trên ô',
            '**Master**: tồn = Nhập tay + Nhập tự động − Xuất; gõ thẳng số tồn (hoặc Nhập tay, Xuất) mới thì web tự ghi dòng chênh lệch vào tab Nhập / XUẤT; ghi Phong reset, Kiểm kê thẳng trên ô (Alt+Enter để xuống dòng)',
        ],
        'meo' => 'Admin bấm **Nhập từ sheet QUẢN KHO** (tải sheet dạng .xlsx) để chép y sheet vào web; nhập lại bản mới thì thay bản cũ, dòng gõ trên web giữ nguyên.',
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
