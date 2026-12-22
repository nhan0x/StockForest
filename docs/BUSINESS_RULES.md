# Business Rules — Toàn bộ hệ thống Quản lý Kho StockForest

Tài liệu quy định đầy đủ nghiệp vụ, phân quyền và ràng buộc dữ liệu (validation) của toàn bộ các trang chức năng trên web **StockForest** (`/admin`). Mọi quy tắc được diễn đạt ngắn gọn, dễ đối chiếu khi vận hành kho hằng ngày.

---

## 1. Đăng nhập, Tài khoản & Phân quyền (`/admin/login`, `/admin/tai-khoan`)

### 1.1. Hai vai trò người dùng
- **Admin**: Toàn quyền trên mọi trang nghiệp vụ và nhóm trang **Báo cáo & Quản trị** (*Sản phẩm và combo*, *Tài khoản và quyền*, *Lịch sử sửa*).
- **Nhân viên**: Làm việc trên các trang hằng ngày (*Hôm nay*, *Phiên in đơn*, *Vận đơn*, *Hàng hoàn*, *Đối chiếu Salework*, *Nhập · Xuất · Tồn*), bị chặn (`403`) khi mở các trang quản trị của Admin.

### 1.2. Quản lý tài khoản
- **Thêm tài khoản** (chỉ Admin): Bắt buộc Tên hiển thị (tối đa 80 ký tự), Email hợp lệ và không trùng, Mật khẩu từ 8–64 ký tự, chọn vai trò `Admin` hoặc `Nhân viên`.
- **Tạm khoá / Mở khoá & Đổi vai trò** (chỉ Admin):
  - Không ai được tự khoá hoặc tự hạ vai trò tài khoản của chính mình.
  - Hệ thống luôn giữ **ít nhất 1 Admin đang hoạt động** (chặn khoá hoặc hạ quyền nếu đó là Admin cuối cùng).
  - Tài khoản vừa bị tạm khoá đang đăng nhập ở máy khác sẽ lập tức bị đăng xuất ở thao tác kế tiếp.

---

## 2. Trang chủ — Hôm nay & Xuất Excel tuần (`/admin`)

### 2.1. Bảng theo dõi nhanh trong ngày
- **Thanh hành trình 3 bước**: *Nhận đơn từ bot in đơn* → *Đối chiếu Salework* → *Chốt ngày*, tự động đánh dấu bước đang cần làm dựa trên số liệu thực tế của ngày hôm nay.
- **3 ô số liệu**: Tổng đơn hôm nay (tách Shopee / TikTok), Tổng sản phẩm xuất trong ngày (số phiên đã nộp & số phiếu), và Trạng thái đối chiếu Salework (*Chờ file* / *Số sản phẩm lệch cần ghi lý do* / *Đã chốt*).

### 2.2. Xuất Excel tổng hợp (`Xuất Excel 7 ngày`)
- Chọn khoảng **Từ ngày** – **Đến ngày** (mặc định 7 ngày gần nhất; nếu chọn ngược ngày đầu lớn hơn ngày cuối hệ thống tự đảo lại cho đúng).
- Xuất ra file `.xlsx` gồm đủ **4 sheet**: *Tổng hợp theo ngày*, *Thống kê sản phẩm*, *Mã vận đơn*, *Hàng hoàn & Hồ sơ*.

---

## 3. Phiên in đơn & Note thiếu quà (`/admin/phien-in-don`)

### 3.1. Bảng Thống kê ngày
- Bố cục giống bảng thống kê trên sheet: mỗi phiên in là 1 cặp cột **Shopee | TikTok** (tối thiểu 6 cặp phiên), tiếp theo là 4 cột cả ngày (**Thiếu**, **Tiktok**, **NS**, **HT**) và cột **TỔNG** (cộng ngang tất cả các cột).
- **Nhận đơn tự động từ Bot Telegram**:
  - Khi bot gửi phiên mới, hệ thống tự động gộp phần số lượng nhân viên đang gõ tay ở phiên hiện tại (nếu có) vào phiên đó, lưu mã vận đơn kèm theo, rồi tự mở sang phiên kế tiếp (`Phiên N+1`).
  - Khi bot gửi riêng mã đơn hoả tốc kèm sản phẩm, số lượng sản phẩm tự cộng vào cột **HT** (chỉ cộng cho mã vận đơn mới, gửi trùng mã không cộng lặp).
- **Nhập / Sửa số trực tiếp trên bảng**:
  - Cho phép sửa cả phiên đang mở lẫn phiên bot đã gửi trong ngày hôm nay (sửa xong tự cập nhật sang cả **Tồn kho** và **Đối chiếu Salework**).
  - Chỉ nhận số nguyên không âm từ **`0` đến `100.000`**. Nếu gõ hoặc lỡ quét nhầm mã vạch dài vào ô số lượng (vượt `100.000`), hệ thống **từ chối lưu, giữ lại số cũ và báo cảnh báo** thay vì tự ép số.
  - Có thể kéo chuột chọn vùng ô và nhấn `Ctrl+C` để chép sang Excel/Google Sheets (chép riêng cột `TỔNG` được).
- **Xem ngày cũ**: Chọn ngày trong 60 ngày gần nhất ở góc trên; ngày cũ **chỉ xem, không sửa được**. Sang ngày mới hệ thống tự mở bảng trống từ `Phiên 1`.
- **Khi ngày đã chốt**: Khoá toàn bộ ô thống kê, không cho sửa số lượng.

### 3.2. Bảng Note thiếu quà
- Dùng để nhân viên ghi lại đơn bị thiếu quà khi kiểm hàng đóng gói:
  - Bắt buộc **chọn ít nhất 1 quà thiếu** (bấm nút nhanh `Xả 100ml`, `Gội 100ml`, `Cặp gội xả 100ml` hoặc chọn sản phẩm bất kỳ, tối đa 100 cái/sản phẩm/note) **hoặc** nhập nội dung chữ (tối đa 300 ký tự).
  - Nếu nhập/quét mã vận đơn hoặc mã đơn bot đã gửi hôm nay, hệ thống **tự động chọn đúng Phiên** của đơn đó.
- **Liên kết tự động với cột `Thiếu` và Tồn kho**:
  - Note có chọn quà sẽ tự cộng số lượng quà vào cột **Thiếu** trên bảng thống kê (từ đó cộng vào `TỔNG` và trừ tồn kho). Note chỉ ghi chữ thì không trừ tồn.
  - Ô cột **Thiếu** không cho gõ số nhỏ hơn tổng quà đang có trong các note; muốn giảm phải bỏ quà hoặc xoá note ở bên dưới.
  - Khi ngày đã chốt: không cho thêm/sửa/xoá quà trong note (chỉ ghi được note chữ thuần).

---

## 4. Vận đơn (`/admin/van-don`)

### 4.1. Phân tab & Tra cứu theo ngày
- Chia theo các tab: **Tất cả**, **SHOPEE EX**, **J&T**, **BEST**, **GHN**, **Hoả tốc**, **Đơn ngoài sàn** (số lượng trên từng tab tự nhảy ngay khi đổi ngày hoặc dán thêm mã).
- Bộ lọc ngày: *Hôm nay*, *Hôm qua*, *7 ngày gần nhất*, từng ngày lẻ, hoặc *Toàn bộ lịch sử*.

### 4.2. Dán mã hàng loạt
- Dành cho tài khoản có quyền dán mã; mỗi lần dán tối đa 20.000 ký tự.
- Chọn 1 trong 3 loại đơn:
  1. **Đơn sàn (tự nhận hãng)**: Mã phải khớp đúng định dạng hãng (`SPXVN...` → SHOPEE EX, `85.../86...` → J&T, `TTVN...` → BEST, `GHNVN.../GY...` → GHN).
  2. **Đơn hoả tốc**: Đưa thẳng vào tab **Hoả tốc** (chấp nhận mọi mã chữ-số-gạch ngang dài 4–30 ký tự).
  3. **Đơn ngoài sàn**: Đưa thẳng vào tab **Đơn ngoài sàn** (dài 4–30 ký tự).
- Hệ thống tự phân loại từng mã thành 4 nhóm rõ ràng: **Mới hợp lệ (được lưu)**, **Trùng với kho mã đã có của mọi ngày** (bỏ qua, không ghi đè mất lịch sử mã cũ), **Lặp trong nội dung vừa dán**, và **Sai định dạng**.

---

## 5. Hàng hoàn & Huỷ (`/admin/hang-hoan`)

### 5.1. Bắn mã đơn hoàn / đơn huỷ
- Giao diện giống tab `Bom-Hủy` trên Google Sheets: quét 1 mã hoặc dán tối đa 200 mã/lượt.
- **Định dạng mã hợp lệ**: Khớp định dạng hãng vận chuyển hoặc dài 6–30 ký tự (chữ, số, gạch nối) có ít nhất 1 chữ số. Mã sai định dạng sẽ kêu **bíp**, báo lỗi và **không lưu**.
- **Tự động phân loại & nhận diện hãng**:
  - Lấy 2 ký tự đầu (`MÃ2`) tra tự động ra tên đơn vị vận chuyển (`SP` → SHOPEE EXPRESS, `85/86` → Tiktok J&T, `G8/GY` → GHN, `TT` → Tiktok_BestExpress, `25` → HỎA TỐC, …; không khớp hiện `#N/A`).
  - Mã vận đơn chưa bàn giao mà quay về → tự hiểu là **Đơn huỷ**; đã bàn giao mà quay về → tự hiểu là **Bom hàng**.
- **Cảnh báo bắn trùng**: Nếu mã đã từng bắn trước đó, hệ thống vẫn ghi dòng theo đúng quy tắc sheet nhưng **tô đỏ toàn bộ các dòng trùng**, kêu **bíp** và báo rõ đã bắn lần đầu ở dòng nào, lúc mấy giờ (không tạo trùng kiện hoàn).

### 5.2. Xoá dòng bắn nhầm & Nhập từ sheet `Bom-Hủy`
- Bấm **×** để xoá dòng bắn nhầm; nếu mã đó không còn dòng nào trên bảng thì hệ thống tự động huỷ luôn kiện hoàn chờ kiểm và trả mã vận đơn về trạng thái trước đó.
- Cho phép tải file `.xlsx` để nhập bổ sung các dòng từ tab `Bom-Hủy` của sheet (dòng cùng mã + cùng giờ đã nhập lần trước sẽ tự bỏ qua không nhập trùng).

---

## 6. Đối chiếu Salework & Chốt ngày (`/admin/doi-chieu-salework`)

### 6.1. Nạp file Excel Salework & So sánh
- Hỗ trợ đối chiếu cho **7 ngày gần nhất** (chỉ đối chiếu những ngày đã có dữ liệu phiên in đơn hoặc nhập tay).
- File tải lên phải là `.xlsx` xuất từ Salework (tối đa **5 MB**), chỉ đọc các phiếu **Xuất bán hàng** ở trạng thái **Hoàn thành**.
- **Cách tính so sánh theo từng sản phẩm**:
  - **Số Bot / Nhập tay** = Tổng sản phẩm các phiên Shopee & TikTok trong ngày + cột **HT (Hoả tốc)**.
  - **Ngoài file** = Tổng các cột **Thiếu + Tiktok + NS** (không đưa vào độ lệch với Excel, chỉ cộng vào **Tổng xuất**).
  - **Mã Salework chưa ghép**: Không làm lỗi cả file; hệ thống tách riêng lên khung cảnh báo vàng kèm nút dẫn sang trang *Sản phẩm và combo* để Admin ghép mã.

### 6.2. Ghi lý do lệch, Xoá file & Chốt ngày
- Mọi sản phẩm có `Chênh ≠ 0` bắt buộc được chọn **Lý do chênh lệch** (kèm ghi chú tối đa 200 ký tự) khi ngày chưa chốt.
- **Duyệt đối chiếu và Chốt ngày** (chỉ **Admin**):
  - Chỉ chốt được khi đã nạp file Excel và **không còn sản phẩm lệch nào thiếu lý do**.
  - Sau khi chốt, bảng thống kê Phiên in đơn của ngày đó bị khoá chỉnh sửa.
- **Xoá file đối chiếu**:
  - Khi ngày **chưa chốt**: Nhân viên hoặc Admin đều có thể xoá file để nạp lại file mới.
  - Khi ngày **đã chốt**: **Chỉ Admin** mới được phép xoá file đối chiếu (việc xoá file của ngày đã chốt sẽ đồng thời mở lại khoá chốt ngày và được ghi vào *Lịch sử sửa*).

---

## 7. Nhập · Xuất · Tồn kho (`/admin/nhap-xuat-ton`)

Trang gồm **3 phần chính** tương ứng 3 tab ở đáy màn hình (**XUẤT**, **Nhập**, **Master**) và nút **Nhập từ sheet QUẢN KHO**.

### 7.1. Phần 1 — Tab XUẤT
- **Dòng xuất tự động từ Phiên in đơn**:
  - Mỗi ngày **sau ngày chốt sheet** (tới hết hôm nay), mỗi sản phẩm có `TỔNG > 0` ở trang *Phiên in đơn* sẽ tự hiện 1 dòng xuất ở tab XUẤT (tra barcode theo danh mục sản phẩm hiện hành). Sửa số ở *Phiên in đơn* thì dòng này tự đổi theo.
- **Sửa tay dòng tự động & Hoàn tác**:
  - Chỉ sửa được cột **Số lượng**. Khi sửa tay, con số đó cố định thay cho `TỔNG` của ngày đó. Bấm **×** trên dòng sửa tay sẽ xoá số sửa tay và lấy lại `TỔNG` tự động từ *Phiên in đơn*.
- **Thêm dòng xuất thủ công (dòng cuối)**:
  - **Barcode**: bắt buộc, tối đa 64 ký tự (tự viết HOA). Nếu barcode chưa có trong Master, hệ thống vẫn lưu dòng nhưng hiện cảnh báo vì dòng chưa có tên hàng sẽ chưa trừ vào Tồn Master.
  - **Số lượng**: **bắt buộc nhập** (không tự điền 1), số nguyên từ `-1.000.000` đến `1.000.000` (cho phép số âm để trừ bớt).
  - **Ngày giờ**: tự lấy giờ hiện tại. **Ghi chú**: tối đa 1.000 ký tự.
- **Quyền sửa/xoá dòng**: Dòng từ `sheet` chỉ **Admin** sửa/xoá; dòng gõ trên `web` chỉ **Admin** hoặc **chính người ghi** sửa/xoá; dòng *Phiên in đơn* ai có quyền ghi sổ đều sửa số lượng được.

### 7.2. Phần 2 — Tab Nhập
- **Bắn barcode nhập hàng (dòng cuối)**:
  - **Barcode**: bắt buộc, tối đa 64 ký tự (cảnh báo nếu mã chưa có trong Master).
  - **Số lượng**: nếu **để trống rồi nhấn Enter** thì tự động lưu là **`1`** (phù hợp súng bắn mã vạch từng sản phẩm); nhận số nguyên từ `-1.000.000` đến `1.000.000`.
- **Nhãn phân biệt dòng điều chỉnh**: Các dòng sinh ra từ việc sửa tồn / chốt kiểm kê / reset ở Master được tô nền vàng nhạt kèm nhãn **`Điều chỉnh tồn`** để không nhầm với hàng nhập kho thực tế.
- **Quyền sửa/xoá dòng**: Giống tab XUẤT (tab Nhập không có dòng tự động).

### 7.3. Phần 3 — Tab Master (Tồn kho, Truy vết & Chốt kiểm kê)
- **Công thức tính Tồn**:
  - Tên hàng ở XUẤT / Nhập tự tra theo **dòng Master đầu tiên** có cùng barcode.
  - Cộng gộp theo **Tên hàng** (không phân biệt hoa/thường):
    $$\text{Tồn hiện tại} = \text{Nhập tay} + \text{Nhập tự động (Gui VN đã tick)} - \text{Xuất}$$
    *(4 cột trung gian `Chưa nhận`, `Nhập tay`, `Nhập tự động`, `Xuất` mặc định ẩn cho gọn, bấm nút "Hiện cột C–F" để mở).*
- **Nút 🔍 Truy vết công thức tồn (trên từng dòng Master)**:
  - Bấm `🔍` cạnh số Tồn sẽ mở bảng giải trình rõ phép tính trong ngày mà không cần bấm máy tính tay:
    $$\text{Tồn cuối hôm qua (23:59)} + \text{Các dòng Nhập hôm nay} - \text{Các dòng Xuất hôm nay} = \text{Tồn hiện tại}$$
  - Liệt kê chi tiết từng dòng Nhập / Xuất phát sinh trong hôm nay (giờ, số lượng, ghi chú, nhãn *Điều chỉnh tồn*).
- **Chốt kiểm kê / Reset số tồn chuẩn (ngay trong hộp thoại 🔍)**:
  - Cho phép chọn rõ **1 trong 2 mốc thời điểm** trước khi nhập số đếm thực tế:
    1. **Tồn cuối ngày hôm qua (`23:59`)** *(mặc định)*: Ghi dòng điều chỉnh vào `23:59:59` hôm qua để nhập/xuất của hôm nay vẫn tiếp tục được cộng/trừ chính xác.
    2. **Tồn thực tế ngay lúc này**: Ghi dòng điều chỉnh vào thời điểm hiện tại (khi vừa đếm kệ xong ngay lúc đó).
  - Hiển thị **xem trước kết quả** ngay khi gõ số và **tự động đồng bộ cột `Phong reset`** (ví dụ `21/12 2563`) để con số ghi chú và số tồn sổ luôn khớp 100%.
  - Ngoài ra vẫn hỗ trợ gõ nhanh trực tiếp trên ô lưới `Nhập tay` / `Xuất` / `Tồn` (tự sinh dòng chênh lệch ở giờ hiện tại).
  - **Điều kiện**: Dòng Master phải có barcode, và nếu trùng barcode với dòng trên thì chỉ chỉnh số ở dòng đầu tiên.
- **Quyền trên Master**:
  - *Phong reset*, *Kiểm kê*, *Mã hàng Salework* và chốt/sửa số tồn: mọi tài khoản có quyền ghi sổ.
  - *Barcode*, *Tên hàng* và *Thêm / Xoá dòng Master*: chỉ **Admin**.

### 7.4. Đồng bộ từ file Google Sheets (`Nhập từ sheet QUẢN KHO`)
- Chỉ **Admin** thực hiện; yêu cầu file `.xlsx` tối đa **20 MB**, đủ 3 tab `XUẤT`, `Nhập`, `Master` đúng tiêu đề cột (tab `Gui VN` không bắt buộc).
- **Ngày chốt**: không được ở tương lai; mặc định là ngày xuất cuối cùng trong sheet. Trước khi lưu luôn có bảng **Xem trước** đối chiếu tồn trên sheet và tồn web tính lại.
- Khi nhập sẽ thay thế toàn bộ dòng nguồn `sheet`, giữ nguyên dòng gõ trên `web` (trừ khi bật tuỳ chọn xoá dòng web tới hết ngày chốt để tránh trùng).

---

## 8. Sản phẩm, Combo & Quy tắc quà tặng (`/admin/san-pham`)

*(Trang chỉ dành cho **Admin**)*

### 8.1. Danh mục Sản phẩm
- **Thêm / Sửa sản phẩm**:
  - *Tên* (tối đa 120 ký tự), *Tên ngắn* (tối đa 24 ký tự, không trùng), *Barcode* (chỉ gồm chữ số, tối đa 40 ký tự, không trùng), *Mã Salework* (tối đa 80 ký tự, không trùng, để trống nếu chưa xác nhận), cùng 2 cờ *Vào thống kê đơn* và *Trừ tồn*.
  - Khi sửa sản phẩm bắt buộc nhập **Lý do sửa** (tối đa 150 ký tự). Thay đổi barcode/sản phẩm sẽ áp dụng ngay cho luồng tự động đẩy từ *Phiên in đơn* sang *Nhập · Xuất · Tồn*.
- **Xoá (ẩn) sản phẩm**:
  - Bắt buộc nhập lý do; **chặn xoá** nếu sản phẩm đang nằm trong bất kỳ *Combo* hoặc *Quy tắc quà tặng* nào đang hoạt động.
  - Khi xoá, sản phẩm ẩn khỏi danh mục làm việc nhưng dữ liệu lịch sử cũ vẫn giữ nguyên, đồng thời tự nhả *Mã Salework* để có thể gán lại cho sản phẩm khác.

### 8.2. Thành phần Combo
- Quản lý tên combo (tối đa 160 ký tự), trạng thái (*Đã xác nhận*, *Cần xác nhận*, *Chưa xác nhận thành phần*), danh sách sản phẩm thành phần (mỗi thành phần số lượng `1–100`) và ghi chú.

### 8.3. Quy tắc quà tặng theo chiến dịch
- Cấu hình theo từng **Giai đoạn** (tối đa 40 ký tự): mua **Sản phẩm chính** với **SL mua** (`1–100`) → tặng **1 hoặc nhiều sản phẩm quà** (mỗi quà số lượng `1–100`). Có nút **Về mặc định** để khôi phục bộ quy tắc gốc.

---

## 9. Lịch sử sửa (`/admin/lich-su`)

- **Quyền truy cập**: Chỉ **Admin**.
- **Nguyên tắc bất biến (Append-only)**: Lưu tự động mọi thao tác thêm/sửa/xoá/chốt trên toàn web kèm chuỗi băm bảo toàn dữ liệu; **không ai sửa hoặc xoá được dòng lịch sử** (kể cả Admin).
- **Tra cứu**: Hỗ trợ tìm kiếm tự do và lọc theo **Người sửa** hoặc **Loại đối tượng** (*Kho*, *Sản phẩm*, *Combo*, *Quy tắc quà tặng*, *Thống kê ngày*, *Tài khoản*), hiển thị tối đa 250 bản ghi mới nhất.
