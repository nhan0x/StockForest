# ADR-0009: Đếm mù bằng kiểu dữ liệu và các cổng kiểm tự động

- Trạng thái: Chấp nhận (30/11/2026); `INV-STK-5`, `INV-LED-15`, `INV-AUD-6`; L17, F-17, A17 đến A19

## Bối cảnh
SPEC 13: nhân viên chỉ thấy đề xuất của mình (mọi trạng thái) cùng dòng điều chỉnh đã duyệt của đợt đã chốt; **trang Đếm kho không bao giờ chứa tồn sổ hay chênh**. Rủi ro lớn: Livewire serialise mọi thuộc tính `public` ra trình duyệt; một DTO có trường tồn sổ là đủ để rò. Ba đề xuất đồng ý ở nguyên tắc.

## Quyết định
1. **Kiểu không có trường nhạy cảm**: `CountSheetView` và mọi DTO/thuộc tính Livewire của màn đếm không có tên khớp `/book|ton_so|variance|chenh|expected|snapshot/i` (L17, A17).
2. **Không thể import**: trang Đếm kho cấm import `Ledger\*`, `BookSnapshot*`, `Variance*` (F-17, A18). Ảnh chụp tồn sổ nằm bảng riêng chỉ-thêm (`stocktake_book_snapshot_lines`), chỉ `GetVarianceTable`/`GetVarianceDetail`/`OpenStockTakeRound` đọc.
3. **Lọc ở SQL**: `visibleTo(Actor)` và `LedgerVisibilityPolicy` (StockTake cài vào Ledger bằng đảo phụ thuộc) lọc đề xuất/dòng điều chỉnh trước khi trả về; `find(id)` cũng lọc (chống IDOR).
4. **Test hành vi**: dựng tồn nhận dạng được (4326), render trang đếm, khẳng định HTML **và** `wire:snapshot` không chứa chuỗi đó (`CountPageNeverContainsBookStockTest`).
5. **Audit không rò**: `submit_area_count` chỉ ghi số sản phẩm và tổng đơn vị, không số đếm theo khu.
6. Bản nháp đếm riêng tư từng người, **không nạp sẵn số cũ**; yêu cầu đếm lại chỉ hiện sản phẩm + khu.
7. Thuộc tính Livewire public chỉ scalar/mảng; id/phiên bản/khoá idempotency `#[Locked]` (F-04, A19).

## Hệ quả
- Tốt: đếm mù là tính chất của hệ thống kiểu và cây import, không phụ thuộc kỷ luật giao diện.
- Rủi ro còn lại (chấp nhận): yêu cầu đếm lại tự nó gợi ý có chênh (R10 của security); tuỳ chọn nhiễu sau demo.
