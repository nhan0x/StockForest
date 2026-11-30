# ADR-0007: SQLite khi dev/test, PostgreSQL 16 khi production, luật di động

- Trạng thái: Chấp nhận (30/11/2026); mục 8 `CONTRACT.md`

## Bối cảnh
Máy dev có `pdo_sqlite` nhưng **không có `pdo_pgsql`** và không có Node; luật dự án cấm cài đặt/mạng. Production cần CSDL mạnh, có vai trò và quyền (PostgreSQL 16). Mã phải chạy đúng trên cả hai, và lỗi dị biệt chỉ lộ ở CI/Docker.

## Quyết định
1. Dev, test, demo cục bộ: SQLite (WAL, `busy_timeout=5000`, `transaction_mode=IMMEDIATE`). Production: PostgreSQL 16 (`READ COMMITTED` + khoá dòng tường minh ở dòng ngày, chuỗi mã, đầu chuỗi audit, các Admin hoạt động).
2. **Chỉ Query Builder/Schema Builder**; SQL thô chỉ trong `Infrastructure\Persistence\Raw` có chú thích (trigger, migration); cấm `ILIKE`, `citext`, `unaccent`, `strftime`, `date_trunc`, `to_char`, toán tử JSON, `enum` của DB.
3. Duy nhất có điều kiện bằng **cột đánh dấu nullable + UNIQUE** (`open_marker`, `active_marker`), không chỉ mục từng phần.
4. Thời gian lưu UTC (`timestamp`), ngày nghiệp vụ cột `date` riêng; không suy ngày từ UTC khi truy vấn; sắp xếp tiếng Việt trong PHP.
5. Trigger chỉ-thêm có hai bản (SQLite `RAISE(ABORT)`, PG `plpgsql`) qua `AppendOnlyGuard`; `sf:db:verify-guards` so với `DbGuardRegistry`. Vai trò DB (`owner`, `app`, `readonly`, `backup`) và `DELETE_ALLOWLIST` ở `scripts/db/grants.sql`.
6. CI chạy suite trên **cả hai** CSDL; nhóm `#[Group('pgsql')]` cho trigger, khoá dòng, `UNIQUE` có marker, đồng thời. Cục bộ chỉ SQLite.
7. Reset demo bằng `migrate:fresh` dưới kết nối migrator, không bằng `DELETE`; từ chối ở production.

## Hệ quả
- Tốt: chạy test nhanh ở máy dev; giữ chỗ cho PG mà không cần cài thêm.
- Chi phí: lỗi dị biệt PG chỉ phát hiện ở CI (R6); giảm bằng luật di động, CI cả hai driver ngay từ ngày 1 (WP-OPS), test kiến trúc quét SQL thô.
- Trigger khoá ngày liên module bị loại (ADR-0005); khoá ngày kiểm ở ứng dụng.
