# ADR-0004: Sổ kho chỉ-thêm, tồn là giá trị dẫn xuất, không bảng số dư

- Trạng thái: Chấp nhận (30/11/2026); liên quan D-04, D-14, D-15, D-16; `INV-LED-1..18`

## Bối cảnh
SPEC: sổ chỉ-thêm (sửa sai bằng dòng đảo hoặc điều chỉnh), tồn dẫn xuất (`ton(sp, at) = mốc ± dòng`), giá trị suy diễn không lưu, tồn âm chỉ cảnh báo, không tồn theo khu. Ba đề xuất khác nhau: bảng `stock_balances` cập nhật cùng giao dịch (pragmatist), mốc + `effective_at` (ddd), mốc + `watermark` id (security). Khách đòi bảo mật mạnh nên sổ là tài sản cần bảo vệ nhất.

## Quyết định
1. **Không bảng số dư.** `stockOf = baseline.qty + Σ quantity` của dòng `is_history=false` và `type ≠ area_transfer`. Dòng lịch sử (`business_date ≤ ngày mốc`, chỉ nhập bằng lệnh hệ thống) dùng để tính ngược quá khứ. Chuyển khu không vào tổng; lượt chuyển một đầu bị `oneEndedTransfers()` bắt.
2. **Hai hàm theo hai hệ quy chiếu**: `stockAt(Instant)` theo `recorded_at` (ảnh chụp đợt kiểm), `stockAtEndOfDay(BusinessDate)` theo `business_date` (báo cáo); báo cáo tháng bắt buộc `closing = stockAtEndOfDay`.
3. **Sửa sai chỉ bằng thêm**: dòng đảo (`reverses_seq UNIQUE`, tối đa một lần) hoặc đề xuất điều chỉnh đã duyệt. Mỗi nguồn ghi sổ đúng một lần (`UNIQUE(source_type, source_id, source_line)`); xác nhận lại sau huỷ dùng nguồn `<mã>~<revision>`.
4. **Bảy lớp bảo vệ**: kiểu bất biến, repository chỉ `append`, `AppendOnlyRecord`, trigger `BEFORE UPDATE/DELETE` (SQLite và PG), `REVOKE UPDATE/DELETE/TRUNCATE` cho role runtime, đối soát với audit, và (P2) chuỗi băm + neo ngoài.
5. `LedgerWriter` là **đường ghi duy nhất** và tự kiểm khoá ngày (D-03).
6. Huỷ xác nhận đảo cả hàng bổ sung đã ghi của phiên (đúng nháp cũ).

## Hệ quả
- Tốt: không thể có "số dư lệch sổ"; kiểm toán đơn giản; bất biến test được ở tầng dữ liệu.
- Chi phí: mỗi lần đọc tồn là truy vấn tổng hợp; chấp nhận vì cỡ dữ liệu nhỏ (≈ 14 sản phẩm, vài trăm dòng/ngày) với chỉ mục `(product_key, recorded_at)` và `(product_key, business_date)`. Nếu về sau chậm: thêm bảng chụp số dư tháng **dựng lại được** (không phải nguồn sự thật), không đổi hợp đồng.
- Chuỗi băm sổ kho hoãn đến P2 vì tuần tự hoá ghi và độ phức tạp; rủi ro còn lại (DBA có đặc quyền sửa) được giảm bằng grant + trigger + đối soát với audit có chuỗi băm.

## Phương án đã loại
- Bảng số dư (pragmatist): trái SPEC "derived values never stored", thêm điểm lệch.
- Watermark id (security): đúng nhưng tính ngược/theo ngày khó giải thích; mốc + `is_history` + ngày mốc cho kết quả tương đương và khớp từ vựng của SPEC.
