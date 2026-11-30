# ADR-0003: Định danh mã bằng tiếng Anh, giao diện và tài liệu bằng tiếng Việt

- Trạng thái: Chấp nhận (30/11/2026); liên quan L18

## Bối cảnh
Bản nháp dùng định danh tiếng Việt không dấu (`SoCai`, `PhienIn`, `DotKiem`...). Luật dự án: UI tiếng Việt, tài liệu tiếng Việt, **mã nguồn tiếng Anh**. Nhiều agent làm song song cần một từ vựng thống nhất, nếu không sẽ có `Ledger` lẫn `SoCai` lẫn `Inventory`.

## Quyết định
- Mọi class, method, biến, bảng, cột, khoá cấu hình, tên test, khoá dịch dùng tiếng Anh ASCII theo **bảng thuật ngữ ở CONTRACT mục 17** (SoCai = Ledger, PhienIn = PrintSession, VanDon = Shipment/TrackingCode, DotKiem = StockTakeRound, HoanHang = ReturnParcel, DoiChieu = Reconciliation, ChotNgay = DayClose...).
- Chuỗi hiển thị chỉ ở `lang/vi` (theo module `<module>::ui|errors|enums|permissions`), không có chuỗi tiếng Việt trong `Domain`/`Application`. Domain ném `DomainException(ErrorCode, params)`; Presentation dịch.
- Slug URL trang giữ tiếng Việt như bản nháp (`so-kho`, `phien-in-don`) để không đổi thói quen và tài liệu hướng dẫn; đây là chuỗi hiển thị, không phải định danh mã.
- Giá trị lưu trong DB là khoá tiếng Anh (`order_export`), nhãn tiếng Việt ("Xuất đơn") ở `enums.php`.
- Test kiến trúc A20 cấm các từ nháp cũ trong `app/Modules`.

## Hệ quả
- Tốt: mã nhất quán, dễ tìm kiếm, dễ onboard; tách dữ liệu khỏi trình bày; dịch thêm ngôn ngữ về sau không đụng mã.
- Chi phí: người đọc nháp cũ phải tra bảng thuật ngữ; mỗi lỗi/quyền/enum cần một khoá dịch (A13 kiểm đủ).
- Mã vận đơn, mã phiếu, tên đơn vị vận chuyển của skill (`SHOPEE EX`, `FOREST_HAIR_50ML`) là **dữ liệu**, giữ nguyên.
