# ADR-0010: Bóc dần bản nháp cũ và hai thế giới dữ liệu mẫu

- Trạng thái: Chấp nhận (30/11/2026); D-17, D-18, D-23, D-26; mục 14

## Bối cảnh
Bản nháp session (10 nghìn dòng, 43 test) chứa nhiều luật đã kiểm chứng; không thể thay trong một lần. Demo thứ Sáu cần hoạt động ngay cả khi vài module trễ. SPEC mô tả thế giới 27/11/2026; `E2E-SCENARIO.md` mô tả ngày 30/11/2026 (08:30) và đòi `demo:seed`/mốc giờ. SPEC và DANG_DO khác nhau ở đợt 25/11 (6 khu đã nộp hay A đến D).

## Quyết định
1. **Strangler**: màn mới đăng ký qua plugin module; màn cũ cùng slug bị xoá **trong cùng gói**; `sf.legacy_ui=true` đến khi WP-X xoá `app/Support/**`, `app/Filament/**`. **Hai kho dữ liệu (session cũ, DB mới) không bao giờ trộn trong một kịch bản demo.** Mỗi test cũ có test tương đương **trước khi** xoá lớp cũ (WORK-PACKAGES mục 6).
2. **Dữ liệu mẫu đi qua use case thật** với `DemoClock::travelTo`; chỉ lịch sử lớn nhập khối (`ImportHistoricalEntries`, `is_history`); `DemoWorldConsistencyTest` bù bất biến. Hoàn toàn xác định (`DeterministicIds`), không dữ liệu khách.
3. **Hai thế giới**: `spec27` (mặc định, ngày 27/11/2026, SPEC + DANG_DO) và `e2e30` (30/11/2026 08:30, `docs/requirements/E2E-SCENARIO.md`, `e2e/fixtures`); `sf:demo:advance --to=HH:MM` chạy tiếp mốc giờ bằng use case, idempotent.
4. **Hai profile đợt 25/11**: `friday` (mặc định, theo DANG_DO bước 3: A đến D đã nộp, E và F trống để sếp thử đếm; nộp nốt thì trùng phiếu giấy) và `spec` (6 khu, đúng SPEC 14). Lý do chọn mặc định `friday`: DANG_DO ghi yêu cầu **sau** của người dùng về màn Đếm kho; SPEC vẫn thắng ở mọi điểm khác; cả hai đều có test. Cần lead xác nhận (CONTRACT 20.2).
5. **Reset**: một công cụ toàn cục trên thanh trên (SPEC 2) gọi `sf:demo:reset` = `migrate:fresh` dưới kết nối migrator + seed; từ chối ở production; sau reset có dòng audit `demo_reset`.
6. Đồng hồ: `now() = max(giờ thật VN trên ngày thế giới, sự kiện muộn nhất + 1 phút)`; cấm `DemoClock` ở production.

## Hệ quả
- Tốt: demo có phương án lui rõ; audit, sự kiện, khoá duy nhất của dữ liệu mẫu **thật**; kịch bản E2E dùng lại được.
- Chi phí: seed chậm hơn INSERT trực tiếp (mục tiêu < 10 giây); phải duy trì hai thế giới và hai profile (có test cho cả hai).
- Số cứng của nháp cũ (oil 964, u50 1941, u30 4295) **không** gán cứng vì phiên 26/11 cũng trừ kho; test khẳng định nhất quán thay vì hằng số.
