# ADR-0005: Không khoá ngoại giữa các module; tham chiếu mềm có kiểm tra

- Trạng thái: Chấp nhận (30/11/2026); liên quan D-08, D-13; mục 8.1 `CONTRACT.md`

## Bối cảnh
Cả ba đề xuất đều cấm FK chéo module. Lý do: tách module về sau, độc lập thứ tự migration cho agent song song, SQLite và PostgreSQL xử FK khác nhau, tránh khoá chéo bảng khi sửa danh mục. Security đề xuất thêm trigger khoá ngày đọc bảng module khác; DDD cấm.

## Quyết định
1. **CẤM** `foreign()/constrained()/references()` trỏ sang bảng module khác; **CẤM** trigger/ràng buộc DB đọc bảng module khác (khoá ngày kiểm ở bus và `LedgerWriter`, không ở trigger; D-03).
2. FK thật chỉ trong cùng module, `ON DELETE RESTRICT ON UPDATE RESTRICT`.
3. Tham chiếu chéo là khoá mềm chuỗi: `product_key`, `area_code`, `carrier_key`, `user_id`/`*_by`, `session_code`, `tracking_code`.
4. Bảo vệ ba lớp: (a) kiểm lúc ghi qua Contracts của module chủ; (b) **không bao giờ xoá** thực thể được tham chiếu (không use case xoá, role runtime không có `DELETE` trừ danh sách trắng); (c) mỗi module đăng ký `IntegrityCheck` quét mồ côi, chạy `sf:integrity:check` (nightly, CI, trang sức khoẻ).
5. Ngoại lệ khai báo: `returns_parcels.tracking_code` có thể không có trong `fulfillment_shipments` (cờ `shipment_matched=false`).
6. Test A14 quét migration; A02 quét import.

## Hệ quả
- Tốt: module độc lập về migration, seeder, thứ tự xoá/reset; có thể di sang CSDL riêng.
- Chi phí: có thể phát sinh mồ côi nếu lập trình viên bỏ qua kiểm tra; giảm bằng quy ước "không xoá", `IntegrityCheck` và test.
- Khoá ngày không có phòng thủ trigger lớp hai; đổi lại, `LedgerWriter` và bus cùng gọi `admit` (hai lớp ở ứng dụng).
