# ADR-0001: Modular monolith, chín module, một CSDL, một panel Filament

- Trạng thái: Chấp nhận (30/11/2026)
- Người quyết định: kiến trúc sư trưởng; liên quan D-01, D-02 trong `CONTRACT.md`

## Bối cảnh
Bản nháp là 10 nghìn dòng lớp tĩnh trên session (`App\Support\Kho`), không CSDL, không đăng nhập. Cần biến thành ứng dụng thật, an toàn, do **nhiều agent làm song song** trong 4 ngày, cho một cửa hàng nhỏ (vài chục nghìn dòng sổ mỗi năm, vài người dùng đồng thời). Ba đề xuất đều chọn modular monolith 9 module.

## Quyết định
Một ứng dụng Laravel, một CSDL, một panel Filament, chia thành chín module (`SharedKernel`, `Identity`, `Audit`, `Catalog`, `Ledger`, `Fulfillment`, `Returns`, `StockTake`, `Reporting`) dưới `App\Modules\*`, phân tầng L0 đến L5, đồ thị phụ thuộc không chu trình (CONTRACT 2.2). Tên: `Ledger` (glossary SoCai = Ledger), `Fulfillment` (chính tả Mỹ). Chốt ngày thuộc `Fulfillment`, không tách module riêng.

## Hệ quả
- Tốt: ranh giới rõ cho phân việc song song; triển khai đơn giản (một image Docker); giao dịch ACID xuyên module khi cần nhất quán mạnh; có thể tách module thành dịch vụ sau này vì không FK chéo (ADR-0005).
- Chi phí: kỷ luật ranh giới phải được **máy kiểm** (test kiến trúc A02, A03, A05); Fulfillment lớn nhất nên chia lát cắt (`PrintSession`, `Supplement`, `Shipment`, `Day`, `Reconciliation`, `Skill`) cho các gói riêng.
- `Reporting` không có bảng: chỉ đọc qua Contracts.

## Phương án đã loại
- Microservice: quá nặng, không cần cho quy mô này.
- Một lớp `Services` phẳng kiểu Laravel thông thường: nhanh hơn nhưng không giữ được ranh giới cho nhiều agent, không cưỡng chế được "màn hình chỉ gọi use case".
- Tách `Reconciliation` thành module thứ mười: để dành nếu Fulfillment quá tải; ranh giới thư mục và Contracts đã đúng nên chi phí tách thấp.
