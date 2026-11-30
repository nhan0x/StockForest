# Đề xuất kiến trúc StockForest: góc nhìn Bảo mật và Toàn vẹn dữ liệu

| | |
|---|---|
| Vai trò | Architect, góc nhìn `security-integrity` |
| Ngày | 30/11/2026 (demo cho sếp: thứ Sáu 04/12/2026) |
| Trạng thái | Đề xuất thiết kế, **chưa có dòng mã ứng dụng nào được viết** |
| Nguồn nghiệp vụ | `_sao_luu/ke_hoach_chot_chuc_nang/SPEC.md` (thắng khi mâu thuẫn), `gaps.json`, `sheets.json`, `DANG_DO.md`, `Resources/Phan_tich_chuc_nang_app.md`, và mã nháp trong `src/app/Support/Kho` |
| Quy ước | Văn xuôi tiếng Việt, định danh mã tiếng Anh, bảng thuật ngữ ở Phụ lục B. Mọi dữ liệu mẫu là bịa, không có trường thông tin khách hàng ở bất kỳ đâu |

---

## 0. Tóm tắt điều hành

Bản nháp hiện tại là một lớp thao tác tĩnh trên session (`KhoTam`) cộng 10 nghìn dòng quy tắc nghiệp vụ đã được kiểm chứng bằng test. Quy tắc nghiệp vụ **giữ nguyên**, còn nền tảng bị thay hoàn toàn: dữ liệu thật trong database, phân quyền ở tầng ứng dụng, sổ kho chỉ-thêm được cưỡng chế ở cấp database, nhật ký kiểm toán cho mọi thao tác ghi.

Mười quyết định lớn nhất (mỗi quyết định có lý do ở phần tương ứng):

1. **Modular Monolith, 9 module** gồm `SharedKernel`, `Identity`, `Catalog`, `Inventory`, `Orders`, `Returns`, `StockTake`, `Reporting`, `Audit`. Đồ thị phụ thuộc có tầng (L0 đến L5), không chu trình, được cưỡng chế bằng test kiến trúc đọc token PHP (mục 10).
2. **Mọi thao tác ghi đi qua một `UseCaseBus`** với pipeline cố định: xác thực, phân quyền, xác thực lại (step-up), khoá ngày, transaction, handler, kiểm tra "đã có audit", commit, phát sự kiện sau commit. Màn hình Filament chỉ được gọi bus, không được chạm repository hay model. Do đó phân quyền không phụ thuộc UI.
3. **Sổ kho chỉ-thêm bảy lớp**: kiểu PHP bất biến, repository chỉ có `append`, guard trên Eloquent, trigger `BEFORE UPDATE/DELETE` (SQLite và PostgreSQL), `REVOKE` quyền UPDATE/DELETE/TRUNCATE cho role runtime, chuỗi băm `prev_hash/row_hash`, neo băm ra ngoài hằng ngày.
4. **Không lưu tồn kho**: tồn là hàm của `mốc kiểm kê + dòng sổ sau mốc` (tính theo `watermark` id, không theo ngày). Sửa sai = dòng đảo/dòng điều chỉnh mới có `reverses_entry_id`.
5. **Khoá ngày là một cổng chung** (`DayLockGuard` ở SharedKernel, cài đặt trong `Orders`), được gắn vào pipeline bằng interface `ConcernsBusinessDate`, nên handler không thể "quên" kiểm tra. Có thêm trigger phòng thủ lớp thứ hai trên bảng sổ.
6. **Idempotency ở mọi cổng vào**: khoá `Idempotency-Key` + băm payload cho skill, `UNIQUE(slip_code)`, `UNIQUE(tracking_code)`, `UNIQUE(idempotency_key)` trên dòng sổ, `client_submission_id` cho phiếu đếm. Xác nhận phiếu xuất hai lần là không thể (máy trạng thái + `version` + khoá duy nhất).
7. **Đếm mù là thuộc tính của kiểu dữ liệu, không phải của giao diện**: ảnh chụp tồn sổ nằm ở bảng riêng, DTO màn hình đếm không có trường tồn sổ, trang đếm bị cấm import contract tồn kho (test kiến trúc), đề xuất của người khác bị lọc ở truy vấn SQL.
8. **2FA dùng sẵn của Filament 5.12** (`AppAuthentication`, TOTP + mã khôi phục băm, `pragmarx/google2fa` đã nằm trong `vendor`), bọc thêm khoá tài khoản, throttle, step-up cho thao tác nhạy cảm. Bắt buộc 2FA cho vai Admin.
9. **Nhập xlsx an toàn**: lớp `SafeSpreadsheetReader` bọc `openspout/openspout` (đã có trong `vendor` qua Filament) với kiểm tra zip bomb, cấm DOCTYPE/ENTITY, danh sách cột cho phép (các cột khác bị bỏ ngay khi đọc, không bao giờ vào đối tượng), chống CSV injection khi xuất.
10. **Dữ liệu demo đi cửa chính**: seeder xác định gọi chính các use case (qua `DemoClock` du hành thời gian) nên nhật ký kiểm toán, dòng sổ, chuỗi băm của thế giới 26/11 và 27/11 đều sinh tự nhiên và nhất quán. Nút "Làm lại dữ liệu mẫu" chạy lệnh `sf:demo:reset` bằng tài khoản migrator (không phải role runtime), nên tính chỉ-thêm không bị khoét lỗ.

### Cách đọc tài liệu

| Mục | Nội dung | Ai cần đọc |
|---|---|---|
| 1 | Mô hình đe dọa và nguyên tắc | Tất cả |
| 2 | Bounded context, đồ thị phụ thuộc | Tất cả |
| 3 | Chi tiết từng module và Public Contracts | Người cài đặt module |
| 4 | Tương tác đồng bộ hay sự kiện | Người cài đặt module |
| 5 | Thiết kế database | Backend |
| 6 | Vai trò, quyền, quy tắc không tự duyệt | Tất cả |
| 7 | Kiểm toán, sổ chỉ-thêm, khoá ngày, idempotency, đồng thời, transaction | Backend |
| 8 | Nhập file an toàn, bí mật, PII, đếm mù | Backend, DevOps |
| 9 | Thư mục, namespace, provider, Filament | Tất cả |
| 10 | Quy tắc phân tầng và test kiến trúc | Tất cả, CI |
| 11 | Bảng truy vết 20 quyết định và mọi bất biến SPEC | QA, trưởng nhóm |
| 12 | Chiến lược dữ liệu demo | Seeder, QA |
| 13 | Kế hoạch build theo work-package | Điều phối |
| 14 | Rủi ro và câu hỏi mở | Trưởng nhóm |

---

## 1. Nguyên tắc và mô hình đe dọa

### 1.1 Mười hai nguyên tắc bất khả xâm phạm

| # | Nguyên tắc | Cưỡng chế bằng |
|---|---|---|
| P1 | Không có đường ghi nào đi vòng qua `UseCaseBus` | Test kiến trúc A8, A9 (mục 10) |
| P2 | Phân quyền ở tầng ứng dụng; UI chỉ ẩn/hiện theo cùng một vị từ | Attribute `#[RequiresPermission]` kiểm bằng reflection |
| P3 | Mọi thao tác ghi để lại bản ghi audit trong **cùng transaction** hoặc bị rollback | Bước "AuditCompleteness" của pipeline |
| P4 | Sổ kho chỉ thêm, sai thì đảo | Trigger, grant, test tích hợp trên cả hai driver |
| P5 | Giá trị suy diễn không bao giờ được lưu (tồn, chênh, thống kê, trạng thái đối chiếu, huy hiệu, báo cáo) | Review + test "tồn báo cáo = tồn sổ" |
| P6 | Bản ghi tham chiếu sản phẩm bằng **khoá** (`u30`), không bằng tên | Khoá ngoại mềm, `ProductKey` VO |
| P7 | Thời gian chỉ từ `Clock`; DB lưu UTC; ngày nghiệp vụ (`business_date`) là cột riêng theo giờ Việt Nam | Test A5 cấm `now()`, `time()`, `Carbon::now` ngoài Clock |
| P8 | Không PII khách hàng, không trường tên/điện thoại/địa chỉ khách ở bất kỳ bảng nào | Test quét migration + heuristic ở trường văn bản tự do |
| P9 | Không xoá: không có use case `Delete*`, role runtime không có quyền `DELETE` trừ danh sách trắng | `DeleteAllowlist` + `sf:db:verify-guards` |
| P10 | Bí mật chỉ ở biến môi trường/Docker secret; `env()` chỉ trong `config/` | Test A4 + quét bí mật trong CI |
| P11 | Mặc định từ chối (fail-closed): thiếu binding quyền/khoá ngày/audit thì từ chối thao tác | `DenyAllAuthorizer`, `FailClosedDayLockGuard`, `ThrowingAuditTrail` |
| P12 | Cấu hình demo không thể bật ở production | `ProductionSafetyGuard` chặn khởi động |

### 1.2 Mô hình đe dọa (tóm tắt)

**Tài sản**: sổ kho và tồn (giá trị kinh doanh, bằng chứng đối soát với sàn), số đếm kiểm kho (tính trung thực của phép kiểm), nhật ký kiểm toán, tài khoản và mã 2FA, token API của skill, mã vận đơn (liên kết với hồ sơ khiếu nại/hoàn tiền), file Salework.

**Tác nhân**: nhân viên kho tò mò hoặc gian lận (muốn che số thiếu), Admin lạm quyền hoặc bị chiếm tài khoản, kẻ tấn công từ mạng (brute force, XSS, CSRF, SQLi, upload độc hại), máy chủ skill bị chiếm (đẩy dữ liệu giả), người vận hành DB/backup, lỗi vận hành (nhấn hai lần, hai người cùng thao tác, đồng hồ lệch).

| ID | Đe dọa | Biện pháp chính | Rủi ro còn lại |
|---|---|---|---|
| T1 | NV sửa/xoá dòng sổ để che thiếu hụt | Chỉ-thêm bảy lớp (mục 7.2), dòng đảo có `reverses_entry_id`, audit | DBA có đặc quyền tính lại chuỗi băm: giảm bằng neo băm ra ngoài (`aud_anchors`) |
| T2 | NV đoán chênh tồn trong lúc đếm để "đếm cho khớp" | Đếm mù ở kiểu dữ liệu (mục 8.4), bảng ảnh chụp tồn tách biệt, lọc đề xuất theo người | Yêu cầu đếm lại tự nó gợi ý có chênh (chấp nhận, mục 14 R10) |
| T3 | Tự duyệt điều chỉnh tồn | Quy tắc miền `SelfApprovalForbidden` + `CHECK (decided_by <> proposer_id)` ở DB | Hai Admin thông đồng (tuỳ chọn bật "four-eyes" cho mở khoá ngày, R9) |
| T4 | Ghi dòng vào ngày đã chốt | `DayLockGuard` trong pipeline + trigger `DAY_LOCKED` + cờ `after_close` có lý do | Admin có lý do giả: lý do bị lưu và hiện ở nhật ký, cờ "ghi sau chốt" hiện ở sổ |
| T5 | Xác nhận phiếu xuất hai lần/hai người cùng lúc | Máy trạng thái + `version` + `UNIQUE(idempotency_key)` | Không |
| T6 | Gửi lại payload skill, hoặc skill bị chiếm gửi số giả | `Idempotency-Key`, băm payload, token có phạm vi và hạn, mỗi phiếu so khớp theo mã (không ghi đè phiếu đã có), đối chiếu Salework bắt lệch | Skill giả gửi phiếu mới hợp lệ: bắt ở bước đối chiếu Excel |
| T7 | Upload xlsx độc hại (zip bomb, XXE, macro, công thức) | `SafeSpreadsheetReader` (mục 8.1) | Lỗi thư viện OpenSpout: giới hạn tài nguyên + chạy trong request có timeout |
| T8 | Brute force, lấy cắp tài khoản | Throttle theo (username, IP), khoá tạm lũy tiến, 2FA, mật khẩu argon2id ≥ 12 ký tự, session cố định lại khi đăng nhập | Phishing mã TOTP thời gian thực |
| T9 | XSS qua trường văn bản tự do (lý do, ghi chú) | Blade `{{ }}`, cấm `{!! !!}`/`->html()` bằng test A11, CSP có nonce | Lỗi Alpine/Livewire: R2 |
| T10 | CSRF | `PreventRequestForgery` của panel; API dùng token Bearer, không cookie | Không |
| T11 | IDOR (đổi id trên URL/Livewire) | Mọi truy vấn theo id đều đi qua `visibleTo(Actor)`; thuộc tính Livewire nhạy cảm `#[Locked]`; handler kiểm tra lại quyền sở hữu (`SubmitRecount` kiểm assignee) | Không |
| T12 | SQL injection | Chỉ query builder/binding; SQL thô chỉ trong danh sách trắng `#[AllowRawSql]` | Không |
| T13 | Rò rỉ PII khách qua file nhập/ghi chú | Danh sách cột cho phép khi đọc xlsx; heuristic chặn số điện thoại/email trong văn bản tự do; quét schema | Nhân viên gõ tên khách vào ghi chú dạng khó nhận biết |
| T14 | Công thức nhiễm CSV khi xuất báo cáo | Tiền tố `'` cho ô bắt đầu bằng `= + - @ \t \r`; UTF-8 BOM | Không |
| T15 | Chiếm session, session fixation | Session DB, `secure`, `http_only`, `same_site=lax`, `regenerate` khi đăng nhập, hết hạn nhàn rỗi 120 phút và tuyệt đối 12 giờ, nút thu hồi phiên | Không |
| T16 | Lộ bí mật qua repo/log/backup | `.env` ngoài git, Docker secret, bộ lọc log (`password`, `token`, `otp`, `secret`), backup mã hoá, quét bí mật kiểu `gitleaks` | Máy chủ bị chiếm hoàn toàn |
| T17 | Cấu hình demo lọt lên production | `ProductionSafetyGuard`: `APP_ENV=production` mà `APP_DEBUG=true` hoặc `demo.*` bật hoặc seeder demo đã chạy thì **từ chối khởi động** | Không |
| T18 | Lệch đồng hồ, giờ đếm gian lận | Giờ ghi (`recorded_at`, `submitted_at`) luôn do server; giờ đếm do người dùng khai (`counted_at`) bị chặn nếu ở tương lai hoặc trước giờ mở đợt | Khai giờ sai trong khoảng hợp lệ (đã lưu cả hai mốc) |
| T19 | Nâng quyền bằng sửa ma trận quyền | Ma trận chỉ do Admin có `identity.roles.manage`, yêu cầu xác thực lại, audit, không gỡ được quyền lõi của role `admin`, không khoá/hạ vai Admin cuối cùng | Admin hợp pháp lạm dụng (có vết) |
| T20 | Từ chối dịch vụ bằng upload/phân trang | Giới hạn kích thước (5 MB), số dòng (5000), phân trang tối đa 100, rate limit theo token/người dùng | DoS tầng mạng: ngoài phạm vi ứng dụng |

---

## 2. Bounded context

### 2.1 Chín module

| # | Module | Trách nhiệm (một câu) | Màn hình sở hữu (trong Filament) |
|---|---|---|---|
| 0 | **SharedKernel** | Kiểu giá trị dùng chung, cổng (port) hạ tầng, bus use case, pipeline an toàn, danh mục quyền, trình đọc xlsx an toàn, loader module | Thanh trên cùng: nhãn "Dữ liệu mẫu", chuyển người dùng (chỉ demo), nút "Làm lại dữ liệu mẫu" (chỉ demo) |
| 1 | **Identity** | Tài khoản, vai trò, quyền, đăng nhập, 2FA, phiên, token API | Đăng nhập, Xác thực 2 bước, Hồ sơ cá nhân, **Tài khoản và quyền** (kèm widget ma trận quyền), Token API |
| 2 | **Catalog** | Sản phẩm, combo, khu kho, đơn vị vận chuyển, quy cách thùng, chương trình quà | **Sản phẩm và combo** (kèm `BangCombo`, `BangCampaign`) |
| 3 | **Inventory** | Sổ kho chỉ-thêm, mốc tồn, chuyển khu, đề xuất và duyệt điều chỉnh, tồn hiện tại | **Sổ kho** (tab Sổ, tab Tồn kho dành cho Admin), **Duyệt điều chỉnh** |
| 4 | **Orders** | Phiên in, phiếu Salework, hàng bổ sung, vận đơn, đối chiếu Salework, chốt/mở khoá ngày | **Phiên in đơn** (kèm `PhienInDonThongKeNgay`), **Vận đơn**, **Đối chiếu Salework** |
| 5 | **Returns** | Quét bàn giao, kiện về, kiểm hàng hoàn, hồ sơ trả hàng | **Hàng bom, huỷ, hoàn** (kèm `HangHoanSoLieu`) |
| 6 | **StockTake** | Đợt kiểm, phiếu đếm theo khu (mù), đếm lại, ra/vào khi đếm, bảng chênh, chốt đợt | **Đếm kho**, **Bảng chênh tồn** (kèm `TomTatBangChenh`) |
| 7 | **Reporting** | Chỉ-đọc: tổng hợp "Hôm nay" và báo cáo tháng, xuất CSV an toàn | **Hôm nay** (kèm `HomNaySoLieu`, `HomNayViecCanLam`), **Báo cáo tháng** |
| 8 | **Audit** | Nhật ký kiểm toán chỉ-thêm có chuỗi băm, nhật ký bảo mật, kiểm tra toàn vẹn, sức khoẻ hệ thống | **Lịch sử sửa**, **Nhật ký bảo mật**, **Sức khoẻ hệ thống** |

Màn hình mới so với bản nháp: Đăng nhập, Xác thực 2 bước, Hồ sơ cá nhân, Token API, Nhật ký bảo mật, Sức khoẻ hệ thống. Nhóm điều hướng giữ `Đơn hàng`, `Kho và kiểm kho`, `Quản trị`, thêm nhóm `Hệ thống` (Audit).

**Vì sao `Reconciliation` và `DayClose` nằm trong `Orders` mà không tách module riêng**: mục tiêu 7 đến 9 module, và cả ba (phiên in, vận đơn, đối chiếu) cùng xoay quanh "phiếu Salework của một ngày". Để giữ được tính cô lập của khoá ngày (phần nhạy cảm nhất), nó là một **sub-package riêng** `Orders\Domain\DayClose` với bảng và sub-provider riêng, work-package riêng (mục 13), và chỉ lộ ra ngoài qua cổng `DayLockGuard` của SharedKernel.

### 2.2 Đồ thị phụ thuộc (không chu trình)

Quy tắc: module chỉ được phụ thuộc module ở tầng **thấp hơn hẳn**, và chỉ vào namespace `Contracts` của module đó.

```
Tầng 5                      Reporting
                               | (đọc)
Tầng 4              Returns          StockTake
                       |  \            /  |  \
Tầng 3                 |   +-- Orders --+   |       (Returns -> Orders, StockTake -> Orders)
                       |         |         |
Tầng 2                 +----- Inventory ---+       (Orders, Returns, StockTake -> Inventory)
                                |  \
Tầng 1                  Catalog   Identity     Audit
                                |
Tầng 0                     SharedKernel
```

```mermaid
graph TD
  SK[SharedKernel]
  ID[Identity] --> SK
  AU[Audit] --> SK
  CA[Catalog] --> SK
  IV[Inventory] --> SK
  IV --> CA
  IV --> ID
  OR[Orders] --> SK
  OR --> CA
  OR --> IV
  RT[Returns] --> SK
  RT --> CA
  RT --> IV
  RT --> OR
  ST[StockTake] --> SK
  ST --> CA
  ST --> IV
  ST --> OR
  ST --> ID
  RP[Reporting] --> SK
  RP --> CA
  RP --> ID
  RP --> IV
  RP --> OR
  RP --> RT
  RP --> ST
```

Danh sách cạnh chuẩn (nguồn duy nhất, sao chép vào `SharedKernel\ModuleGraph::EDGES`, test A2 so khớp với mã thật):

| Module | Được phụ thuộc |
|---|---|
| SharedKernel | (không) |
| Identity | SharedKernel |
| Audit | SharedKernel |
| Catalog | SharedKernel |
| Inventory | SharedKernel, Catalog, Identity |
| Orders | SharedKernel, Catalog, Inventory |
| Returns | SharedKernel, Catalog, Inventory, Orders |
| StockTake | SharedKernel, Catalog, Inventory, Orders, Identity |
| Reporting | SharedKernel, Catalog, Identity, Inventory, Orders, Returns, StockTake |

Các "phụ thuộc ngược" được xử lý bằng **cổng ở SharedKernel + binding lúc chạy** (đảo ngược phụ thuộc), không tạo cạnh:

| Cổng (SharedKernel) | Ai dùng | Ai cài đặt |
|---|---|---|
| `DayLockGuard` | Inventory, Orders, Returns, StockTake | Orders (`DatabaseDayLockGuard`) |
| `AuditTrail` | mọi module | Audit |
| `Authorizer`, `CurrentActor` | mọi module | Identity |
| `IntegrityCheck` (gắn thẻ) | Audit (trang sức khoẻ) | từng module tự đăng ký |
| `SpreadsheetReader` | Orders | SharedKernel (`SafeSpreadsheetReader`) |
| `Clock`, `IdGenerator`, `UnitOfWork` | mọi module | SharedKernel |

Một cạnh bị loại bỏ có chủ ý: Inventory **không** biết StockTake. "Đề xuất của đợt đang mở bị niêm phong với nhân viên đến khi đợt chốt" được mô hình hoá bằng `seal_key` mờ (`stocktake-round:{id}`) trên `AdjustmentRequest`; khi chốt đợt, StockTake gọi `AdjustmentProposals::releaseSeal($sealKey)` (đồng bộ, cùng transaction). Không cần sự kiện ngược chiều, không chu trình.

### 2.3 Ánh xạ mã nháp sang module (để bảo toàn quy tắc đã chứng minh)

| Lớp nháp (`App\Support\Kho`) | Module mới | Ghi chú |
|---|---|---|
| `KhoTam`, `Mau/*` | (xoá) | Thay bằng database; `Mau/*` thành seeder xác định |
| `DongHo` | SharedKernel `Clock`, `DemoClock` | `DongHo::bayGio` = `DemoClock` |
| `NguoiDung`, `Quyen`, `VaiTro` | Identity + `Permission` enum ở SharedKernel | Bảng `Quyen::BANG` là bản nháp của danh mục quyền (mục 6) |
| `DanhMuc` | Catalog | `tachCombo` thành `ComboCatalog::split` |
| `SoCai`, `DeXuat` | Inventory | |
| `PhienIn`, `VanDonKho`, `DoiChieuNgay` | Orders | |
| `HoanHang` | Returns | |
| `DotKiem` | StockTake | `tinhThung`, `tinhSoLe` thành `CountArithmetic` (miền, không `eval`) |
| `NhatKy` | Audit | |
| `Filament/Pages/*`, `Filament/Widgets/*` | `Presentation/Filament` của module sở hữu màn hình | Bảng 2.1 |

---

## 3. Chi tiết từng module

Quy ước bảng use case: **C** = command (ghi, `#[Mutating]`), **Q** = query (chỉ đọc). Mọi command/query là lớp `final readonly` trong `Application/Commands` hoặc `Application/Queries`, có `…Handler` cùng thư mục. Cột "Quyền" là giá trị `#[RequiresPermission]`; `(*)` nghĩa là thêm `#[RequiresRecentAuth]` (xác thực lại trong 15 phút). `[DL]` nghĩa là command implement `ConcernsBusinessDate` nên pipeline tự kiểm tra khoá ngày.

### 3.0 SharedKernel

**Trách nhiệm**: nền tảng dùng chung. Không chứa quy tắc nghiệp vụ của miền nào. Mọi thứ ở đây là "công khai" (không có `Contracts` riêng, ngoại trừ `Infrastructure`).

**Value Object** (`Domain/`, tất cả `final readonly`, tự kiểm tra khi dựng, ném `InvalidValue`):

| VO | Quy tắc |
|---|---|
| `BusinessDate` | `Y-m-d`, múi giờ `Asia/Ho_Chi_Minh`; so sánh được; `fromInstant()`, `isFuture(Clock)` |
| `Instant` | thời điểm UTC (bọc `DateTimeImmutable`), `toLocal()`; định dạng lưu `Y-m-d H:i:s.u` UTC |
| `ProductKey` | `^[a-z][a-z0-9_]{0,39}$`, bất biến khi đã tạo |
| `AreaCode` | một ký tự `A-Z` |
| `Quantity` | số nguyên > 0, tối đa 1.000.000 |
| `TrackingCode` | chuẩn hoá `trim`, in hoa, ký tự `[A-Z0-9]`, 8 đến 40 ký tự |
| `Channel` | enum `Shopee`, `TikTok`, `OffPlatform` |
| `UserId`, `Ulid` | ULID 26 ký tự |
| `Reason` | văn bản tự do ≤ 500, `trim`, chặn PII bằng heuristic (điện thoại VN, email) |
| `Actor` | `{UserId id, string displayName, string roleKey, ActorType type}`; `ActorType` = `User`, `System`, `ApiToken` |
| `Version` | số nguyên ≥ 1 |
| `RequestId` | ULID gán cho mỗi request/lệnh console, đi vào mọi bản ghi audit |

**Cổng (`Contracts/`)**:

```php
namespace App\Modules\SharedKernel\Contracts;

interface Clock { public function now(): Instant; public function today(): BusinessDate; }

interface IdGenerator { public function ulid(): string; }

interface CurrentActor {
    public function find(): ?Actor;          // null nếu chưa đăng nhập
    public function require(): Actor;        // ném Unauthenticated
}

interface Authorizer {
    public function can(Actor $actor, Permission $permission): bool;
    /** Ném AuthorizationDenied và ghi sự kiện bảo mật "denied" (ngoài transaction). */
    public function authorize(Actor $actor, Permission $permission): void;
}

interface UnitOfWork {
    /** @template T @param callable(): T $work @return T  Thử lại tối đa $attempts lần khi deadlock/lock timeout. */
    public function run(callable $work, int $attempts = 3): mixed;
    public function afterCommit(callable $callback): void;
}

enum DayLockMode { case Strict; case AllowAfterClose; }

final readonly class WritePermit {
    public function __construct(public bool $afterClose, public ?string $afterCloseReason) {}
}

interface DayLockGuard {
    public function isLocked(BusinessDate $date): bool;
    /** Strict: ngày đã khoá thì ném DayLocked, kể cả Admin.
     *  AllowAfterClose: cần quyền inventory.ledger.write_after_close và lý do, trả WritePermit(afterClose: true). */
    public function assertWritable(BusinessDate $date, DayLockMode $mode, ?string $afterCloseReason = null): WritePermit;
}

interface AuditTrail {
    public function record(AuditRecord $record): void;
    /** @param list<FieldChange> $changes một dòng audit cho mỗi trường đổi */
    public function recordChanges(AuditSubject $subject, string $action, array $changes, ?string $reason = null): void;
    /** Sự kiện bảo mật: được phép gọi ngoài transaction (đăng nhập sai, bị từ chối quyền, khoá tài khoản). */
    public function recordSecurityEvent(SecurityEvent $event): void;
    public function entriesInCurrentTransaction(): int;
}

interface IntegrityCheck {
    public function id(): string;            // vd. "inventory.ledger_chain"
    public function module(): string;
    public function run(): IntegrityResult;  // {ok: bool, findings: list<string>}
}

interface SpreadsheetReader {
    /** @param list<string> $allowedColumns tên cột (đã chuẩn hoá) được phép đưa vào kết quả; cột khác bị bỏ ngay */
    public function read(UploadedPayload $file, SpreadsheetLimits $limits, array $allowedColumns): SpreadsheetRows;
}
```

**Thuộc tính điều khiển pipeline (`Application/Attributes`)**: `#[RequiresPermission(Permission $p)]`, `#[RequiresRecentAuth(int $maxAgeMinutes = 15)]`, `#[Authenticated]`, `#[AllowGuest]`, `#[Mutating(?string $auditExemption = null)]`, `#[DemoOnly]`, `#[AllowRawSql(string $reason)]`, `#[SensitiveRead(Permission $p)]`. Interface đánh dấu: `ConcernsBusinessDate { businessDate(): BusinessDate; dayLockMode(): DayLockMode; afterCloseReason(): ?string }`, `SensitiveData` (DTO mang tồn sổ hoặc chênh).

**Ngoại lệ miền (`Domain/Exceptions`)**: lớp gốc `BusinessRuleViolation(string $messageKey, array $params = [])` (thông báo dịch ở trình bày từ `lang/vi`), con: `AuthorizationDenied`, `Unauthenticated`, `DayLocked`, `ConcurrencyConflict`, `NotFound`, `ValidationFailed`, `SelfApprovalForbidden`, `IdempotencyKeyReuse`, `AuditMissing`, `InvalidValue`. Trang Filament bắt `BusinessRuleViolation`, hiện thông báo `danger` bằng chuỗi tiếng Việt và dừng (đúng yêu cầu SPEC mục Architecture).

**Danh mục quyền**: enum `Authorization\Permission` (37 phần tử, mục 6.3). Đặt ở SharedKernel có chủ ý: **một tệp duy nhất để rà soát bảo mật**, và mọi module cùng dùng mà không tạo cạnh phụ thuộc. Ánh xạ vai trò → quyền nằm ở Identity (DB), mặc định sinh từ `DefaultRoleMatrix`.

**Hạ tầng**: `SystemClock`, `DemoClock` (bọc SystemClock; ngày cố định 2026-11-27, giờ = max(giờ thật VN, sự kiện cuối trong ngày + 1 phút), đọc `sys_clock_state`; có `travelTo()` chỉ dùng trong seeder), `UlidGenerator`, `SequentialUlidGenerator` (cho seeder/test xác định), `TransactionalUnitOfWork`, `UseCaseBus` + `Pipeline` (mục 7.7), `HashChain` (chuẩn hoá JSON, `sha256`), `DbGuards` (`Portable::appendOnly()`, `::partialUnique()`, `::check()`, `::rowLock()`), `SafeSpreadsheetReader`, `ModuleManifest`, `ModuleGraph`, `ModuleRegistry`, middleware `SecurityHeaders`, `ProductionSafetyGuard`, bộ lọc log, bảng `sys_clock_state`.

**Bất biến**: SharedKernel không import bất kỳ module nào; mọi VO bất biến (`readonly`); `Clock` là nơi duy nhất của thời gian.

---

### 3.1 Identity

**Trách nhiệm**: ai là ai, được làm gì, đăng nhập an toàn thế nào.

**Aggregate và thực thể**

| Aggregate | Trường chính | Bất biến |
|---|---|---|
| `UserAccount` (root) | `UserId`, `Username`, `displayName`, `roleKey`, `status` (`Active`/`Locked`), `PasswordHash`, `TwoFactorState`, `LoginLockout`, `mustChangePassword`, `Version` | Username duy nhất (chuẩn hoá chữ thường); không tự khoá/tự đổi vai trò của mình; **không bao giờ để hệ thống không còn Admin đang hoạt động** (kiểm trong transaction có khoá hàng, miền dịch vụ `LastAdminGuard`); khoá tài khoản thì mọi phiên bị thu hồi; đổi mật khẩu thu hồi phiên khác; sau 5 lần sai khoá tạm 15 phút, lũy tiến gấp đôi tới 24 giờ |
| `Role` (root) | `RoleKey`, `name`, `isSystem`, `requireTwoFactor`, `permissions: set<Permission>`, `Version` | Vai trò hệ thống (`admin`, `staff`) không xoá được; `admin` luôn giữ nhóm quyền lõi (`identity.users.manage`, `identity.roles.manage`, `audit.history.view`) |
| `ApiToken` (root) | `ApiTokenId`, `name`, `tokenPrefix`, `tokenHash`, `abilities`, `expiresAt`, `revokedAt` | Bí mật chỉ hiện một lần; chỉ lưu `sha256`; khả năng (ability) là tập con danh mục quyền; luôn có hạn (tối đa 365 ngày) |

**VO**: `Username`, `PasswordHash`, `PlainPassword` (chính sách ≥ 12 ký tự, không chứa username, không nằm trong danh sách 1000 mật khẩu phổ biến nhúng sẵn), `RoleKey`, `TokenSecret`.

**Dịch vụ miền**: `LastAdminGuard`, `PasswordPolicy`, `LockoutPolicy`, `PermissionResolver` (vai trò → tập quyền, có bộ nhớ đệm khoá theo `roles.version`).

**Repository (interface ở `Domain`)**: `UserRepository { find(UserId), findByUsername(Username), save(UserAccount, Version $expected), countActiveAdmins(): int (khoá hàng) }`, `RoleRepository { find(RoleKey), save(Role, Version $expected), all() }`, `ApiTokenRepository { findByHash(string), save(ApiToken) }`.

**Tích hợp Filament**: panel dùng `->login(Login::class)` (lớp riêng gọi `AuthenticateUser`), `->multiFactorAuthentication([AppAuthentication::make()->recoverable()->recoveryCodeCount(8)], isRequired: <vai trò>)`, `->profile(Profile::class)`, `->strictAuthorization()`. `UserRecord` implement `HasAppAuthentication` và `HasAppAuthenticationRecovery` (cột `app_authentication_secret` mã hoá, `app_authentication_recovery_codes` là mảng đã băm). *Lưu ý xác minh khi cài đặt: tên tham số `isRequired` và cách bắt buộc theo vai trò thuộc API Filament 5.12, cần đọc `vendor/filament/filament/src/Panel/Concerns/HasAuth.php` trước khi viết (R3).*

**Use case**

| Use case | Loại | Quyền | Input | Output | Quy tắc |
|---|---|---|---|---|---|
| `AuthenticateUser` | C | `#[AllowGuest]` | `username, password, ip, userAgent` | `AuthenticationOutcome {status: Success\|TwoFactorRequired\|Locked\|Invalid\|MustChangePassword, userId?}` | Throttle 5/phút theo (username, IP); trả cùng thông báo cho "sai tên" và "sai mật khẩu"; audit `login_succeeded/login_failed/lockout` (category `security`) |
| `ConfirmRecentAuthentication` | C | `#[Authenticated]` | `password` hoặc `otp` | `{validUntil}` | Cập nhật mốc xác thực lại trong session; sai 3 lần thì buộc đăng nhập lại |
| `ChangeOwnPassword` | C | `#[Authenticated]` | `currentPassword, newPassword` | `void` | Kiểm tra chính sách; không trùng 5 mật khẩu gần nhất (P2); thu hồi phiên khác |
| `Logout` | C | `#[Authenticated]` | `-` | `void` | Huỷ session |
| `RevokeOwnSession` | C | `#[Authenticated]` | `sessionId` | `void` | Chỉ phiên của mình |
| `CreateUser` | C(*) | `identity.users.manage` | `username, displayName, roleKey, email?` | `{userId, temporaryPassword}` | Mật khẩu tạm hiện một lần, `mustChangePassword=true`; vai Admin buộc bật 2FA ở lần đăng nhập đầu |
| `UpdateUser` | C | `identity.users.manage` | `userId, displayName?, email?, expectedVersion` | `Version` | Đổi tên hiển thị cập nhật ảnh chụp tên ở bản ghi mới, không sửa bản ghi cũ |
| `AssignRole` | C(*) | `identity.users.manage` | `userId, roleKey, reason, expectedVersion` | `Version` | Không đổi vai của chính mình; `LastAdminGuard` |
| `LockUser` / `UnlockUser` | C(*) | `identity.users.manage` | `userId, reason` | `void` | Không khoá chính mình, không khoá Admin cuối |
| `ResetUserPassword` | C(*) | `identity.users.manage` | `userId` | `{temporaryPassword}` | Thu hồi mọi phiên của người đó |
| `ResetUserTwoFactor` | C(*) | `identity.users.reset_two_factor` | `userId, reason` | `void` | Người đó phải đăng ký lại 2FA; audit `security` |
| `CreateRole` | C(*) | `identity.roles.manage` | `roleKey, name, permissions[]` | `RoleKey` | Không tạo vai có `identity.*` nếu không phải Admin-clone (kiểm trong miền) |
| `UpdateRolePermissions` | C(*) | `identity.roles.manage` | `roleKey, permissions[], reason, expectedVersion` | `Version` | Không gỡ quyền lõi của `admin`; tăng `version` để vô hiệu bộ nhớ đệm quyền; audit từng quyền thêm/bớt |
| `IssueApiToken` | C(*) | `identity.api_tokens.manage` | `name, abilities[], expiresAt` | `{tokenId, plainToken}` | Token dạng `sf_<40 ký tự base62>`; chỉ băm được lưu |
| `RevokeApiToken` | C(*) | `identity.api_tokens.manage` | `tokenId, reason` | `void` | |
| `ListUsers` | Q | `identity.users.manage` | `filter` | `UserRow[]` | |
| `GetPermissionMatrix` | Q | `identity.users.manage` | `-` | `PermissionMatrixView` | Sinh từ `Permission::cases()` + `idn_role_permissions`; một bảng duy nhất cho cả màn hình và cưỡng chế |
| `GetOwnProfile`, `ListOwnSessions` | Q | `#[Authenticated]` | `-` | `ProfileView`, `SessionRow[]` | |
| `ListApiTokens` | Q | `identity.api_tokens.manage` | `-` | `ApiTokenRow[]` | Không bao giờ trả `plainToken` |

**Sự kiện miền (công khai)**: `UserLocked(UserId)`, `UserRoleChanged(UserId, from, to)`, `RolePermissionsChanged(RoleKey)`. Nội bộ: `PasswordChanged`, `TwoFactorReset`, `ApiTokenIssued`. Người nghe trong Identity: `RevokeSessionsOnLock` (đồng bộ, cùng transaction).

**Public Contracts**

```php
namespace App\Modules\Identity\Contracts;

interface UserDirectory {
    public function find(UserId $id): ?UserSummary;
    public function displayName(UserId $id): string;
    /** @return list<UserSummary> chỉ tài khoản Active, sắp xếp theo tên hiển thị */
    public function active(): array;
    /** @return list<UserSummary> tài khoản Active có quyền đó (dùng cho "người duyệt", "người đếm") */
    public function activeWith(Permission $permission): array;
}

final readonly class UserSummary {
    public function __construct(public UserId $id, public string $username, public string $displayName, public string $roleKey) {}
}
```

Identity cũng cài đặt cổng `Authorizer` và `CurrentActor` của SharedKernel (không thuộc `Contracts` của Identity).

---

### 3.2 Catalog

**Trách nhiệm**: nguồn sự thật cho sản phẩm, combo, khu, đơn vị vận chuyển, quy cách thùng, chương trình quà. Mọi bản ghi khác lưu `ProductKey`, nên đổi tên sản phẩm hiện ra ở mọi màn hình ngay lập tức.

| Aggregate | Trường chính | Bất biến |
|---|---|---|
| `Product` | `ProductKey` (bất biến), `name`, `shortName`, `barcode?`, `saleworkCode?`, `countsInStats`, `deductsStock`, `active`, `sortOrder`, `Version` | Không xoá; chỉ ngừng dùng/dùng lại; `barcode` và `saleworkCode` duy nhất khi có; khoá không đổi; ngừng dùng sản phẩm còn tồn khác 0 phải có lý do (cảnh báo, không chặn); `coc` mặc định `deductsStock=true`, `countsInStats=false` (giả định SPEC 16) |
| `Combo` | `ComboKey`, `name`, `components: map<ProductKey, int>`, `compositionConfirmed`, `active`, `Version` | Thành phần phải là sản phẩm đang dùng; không combo lồng combo; `compositionConfirmed=false` hoặc thành phần rỗng (Combo 3 Yoneya) thì `split` **giữ nguyên chưa tách** kèm cảnh báo (SPEC 15) |
| `StorageArea` | `AreaCode`, `name`, `description`, `products: ordered list<ProductKey>` | Một sản phẩm có thể nằm ở nhiều khu; thứ tự là thứ tự phiếu giấy; Mineoki thêm vào khu A |
| `Carrier` | `carrierKey`, `name`, `channel?`, `CodeRule {prefixes[], digits, suffix}`, `active` | **Quy tắc mã là cấu trúc, không phải regex tự do** (chống ReDoS và thực thi biểu thức do Admin nhập); `ghn` thêm vào (SPEC 9); `hoa-toc`, `ngoai-san` không có quy tắc (khai tay) |
| `GiftRule` | `mainProduct`, `giftProduct`, `quantity`, `validFrom`, `validTo`, `active` | Chương trình quà đang hiển thị ở `BangCampaign`; chỉ là cấu hình tham chiếu cho nhân viên khi chọn "quà bổ sung" |
| `CartonSpec` | `ProductKey`, `unitsPerCarton` | Phục vụ phiếu đếm (thùng × lẻ) |

**Dịch vụ miền**: `ComboSplitter` (thuần, nhận số bộ → trả `{perProduct, unsplit}`), `ProductNameIndexer` (sinh `search_text` bỏ dấu để tìm kiếm tiếng Việt di động giữa SQLite/PostgreSQL), `CodeRuleMatcher` (so khớp tiền tố + số chữ số + hậu tố, không dùng regex).

**Repository**: `ProductRepository`, `ComboRepository`, `AreaRepository`, `CarrierRepository`, `GiftRuleRepository`, `CartonSpecRepository` (mỗi cái `find`, `all`, `save(aggregate, Version $expected)`).

**Use case**

| Use case | Loại | Quyền | Input | Output | Ghi chú |
|---|---|---|---|---|---|
| `CreateProduct` | C | `catalog.products.manage` | `key, name, shortName, barcode?, saleworkCode?, countsInStats, deductsStock, areas[]` | `ProductKey` | |
| `UpdateProduct` | C | `catalog.products.manage` | `key, changes{name?,shortName?,barcode?,saleworkCode?,countsInStats?,deductsStock?}, reason, expectedVersion` | `Version` | Audit từng trường đổi (cũ → mới) |
| `DeactivateProduct` / `ReactivateProduct` | C | `catalog.products.manage` | `key, reason, expectedVersion` | `Version` | |
| `DefineCombo` / `UpdateCombo` | C | `catalog.combos.manage` | `key, name, components{key:qty}, confirmed, reason, expectedVersion?` | `ComboKey` | |
| `AssignProductsToArea` | C | `catalog.settings.manage` | `areaCode, productKeys[], reason` | `void` | |
| `UpsertCarrier` | C | `catalog.settings.manage` | `carrierKey, name, channel?, rule?, active` | `void` | Từ chối quy tắc quá lỏng (không tiền tố và hậu tố) |
| `UpsertGiftRule`, `SetCartonSpec` | C | `catalog.settings.manage` | … | `void` | |
| `ListProducts`, `GetProduct`, `ListCombos`, `ListAreas`, `ListCarriers`, `ListGiftRules` | Q | `catalog.products.manage` | `filter?` | các `View` | Trang Admin; truy vấn nội bộ của module khác đi qua `Contracts`, không qua đây |

**Sự kiện công khai**: `ProductChanged(ProductKey, changedFields[])`, `ComboChanged(ComboKey)`. Người nghe: Reporting (xoá bộ nhớ đệm tên).

**Public Contracts**

```php
namespace App\Modules\Catalog\Contracts;

interface ProductCatalog {
    public function find(ProductKey $key): ?ProductView;
    public function require(ProductKey $key): ProductView;           // ném UnknownProduct
    /** @return list<ProductView> theo sortOrder */
    public function all(bool $activeOnly = true): array;
    public function findBySaleworkCode(string $code): ?ProductView;  // so khớp đã chuẩn hoá
    public function nameOf(ProductKey $key): string;
}

final readonly class ProductView {
    public function __construct(
        public ProductKey $key, public string $name, public string $shortName,
        public ?string $barcode, public ?string $saleworkCode,
        public bool $countsInStats, public bool $deductsStock, public bool $active, public int $sortOrder,
    ) {}
}

interface ComboCatalog {
    /** @param array<string,int> $comboCounts comboKey => số bộ */
    public function split(array $comboCounts): ComboSplit;
    /** @return list<ComboView> */
    public function all(bool $activeOnly = true): array;
}

final readonly class ComboSplit {
    /** @param array<string,int> $perProduct productKey => số đơn vị @param array<string,int> $unsplit comboKey => số bộ chưa tách được */
    public function __construct(public array $perProduct, public array $unsplit) {}
}

interface AreaCatalog {
    /** @return list<AreaView> */
    public function areas(): array;
    /** @return list<ProductKey> theo thứ tự phiếu giấy */
    public function productsOf(AreaCode $area): array;
}

interface CarrierCatalog {
    public function resolve(TrackingCode $code): ?CarrierView;       // so khớp quy tắc cấu trúc
    public function find(string $carrierKey): ?CarrierView;
    /** @return list<CarrierView> */
    public function all(bool $activeOnly = true): array;
}

interface CartonSpecs { public function unitsPerCarton(ProductKey $key): ?int; }
```

---

### 3.3 Inventory

**Trách nhiệm**: sổ kho, mốc tồn, chuyển khu, đề xuất/duyệt điều chỉnh, tồn hiện tại. **Đây là module có yêu cầu toàn vẹn cao nhất.**

**Aggregate, thực thể, VO**

| Phần tử | Mô tả | Bất biến |
|---|---|---|
| `LedgerEntry` (thực thể bất biến; chỉ tạo qua `LedgerPostingService`) | `entryId` (bigint tăng), `uuid`, `businessDate`, `recordedAt`, `type: LedgerEntryType`, `ProductKey`, `delta` (có dấu), `fromArea?`, `toArea?`, `reason`, `actorId`, `actorName`, `origin?: OriginRef`, `transferGroup?`, `reversesEntryId?`, `afterClose`, `afterCloseReason?`, `idempotencyKey?`, `prevHash`, `rowHash` | Không có phương thức đổi trạng thái; `delta ≠ 0`; dấu do loại quyết định (nhập/hoàn dương; quà, bù, mẫu, gửi sàn, hỏng, xuất đơn âm; điều chỉnh/chuyển khu có dấu); loại bắt buộc lý do: `SupplementGift`, `MakeUp`, `Sample`, `Damage`, `Adjustment`; `afterClose=true` thì phải có lý do; dòng đảo phải trỏ tới dòng gốc chưa bị đảo |
| `LedgerEntryType` (enum) | `OrderExport` (Xuất đơn), `Receipt` (Nhập hàng), `ReturnRestock` (Hàng hoàn), `Transfer` (Chuyển khu), `SupplementGift` (Quà bổ sung), `MakeUp` (Bù hàng), `Sample` (Mẫu/KOC/live), `MarketplaceInbound` (Gửi kho Shopee), `Damage` (Hỏng/bể), `Adjustment` (Điều chỉnh) | `OrderExport`, `Adjustment` không ghi tay được (chỉ sinh từ phiên in/duyệt đề xuất) |
| `StockBaseline` (bất biến) | Tập `{asOf, businessDate, ledgerWatermark, source, lines: map<ProductKey,int>}` | Số lượng ≥ 0; `ledgerWatermark` = `max(entryId)` tại lúc tạo |
| `AdjustmentRequest` (aggregate) | `requestId`, `ProductKey`, `area`, `delta`, `reason`, `correctsEntryId?`, `originRef?`, `sealKey?`, `proposerId`, `status` (`Pending`/`Approved`/`Rejected`/`Withdrawn`), `decidedBy?`, `decidedAt?`, `decisionNote?`, `ledgerEntryId?`, `Version` | **Không tự duyệt** (`approve()` ném `SelfApprovalForbidden` nếu cùng người; cộng `CHECK` DB); chỉ `Pending` mới chuyển trạng thái; chỉ người đề xuất rút; duyệt sinh đúng một dòng `Adjustment` (khoá duy nhất `adj:{requestId}`); duyệt tại ngày đã chốt cần lý do sau chốt |

**Dịch vụ miền**

| Dịch vụ | Việc |
|---|---|
| `LedgerPostingService` | Áp quy tắc dấu, lý do, loại ghi tay; sinh khoá idempotency; gọi `HashChainSealer`; trả cảnh báo tồn âm (**cảnh báo, không chặn**, SPEC 12) |
| `StockBalanceCalculator` | Hàm duy nhất tính tồn (công thức 7.2.4); mọi báo cáo và màn tồn kho gọi hàm này |
| `ReversalPlanner` | Từ `OriginRef` tìm các dòng còn hiệu lực chưa bị đảo, tạo dòng đảo (dấu ngược, `reversesEntryId`, khoá `rev:{origin}:{revision}:{entryId}`) |
| `TransferPairing` | `RecordTransfer` luôn sinh **hai chân** cùng `transferGroup`; phát hiện nhóm thiếu một đầu |
| `HashChainSealer` | `rowHash = sha256(prevHash || canonicalJson(row))`, cập nhật `inv_chain_head` theo compare-and-swap trong transaction |
| `AdjustmentVisibilityPolicy` | Nhân viên chỉ thấy đề xuất **của mình** (mọi trạng thái) và dòng `Adjustment` đã được nhả niêm phong; Admin thấy tất cả |

**Repository**: `LedgerEntryRepository { append(NewLedgerEntry): LedgerEntry; findByIdempotencyKey(string); effectiveEntriesOf(OriginRef); sumDelta(ProductKey, …) }` (chỉ **append và đọc**; không có `save/update/delete`), `BaselineRepository { latestAtOrBefore(Instant); record(StockBaseline) }`, `AdjustmentRequestRepository { find; save(AdjustmentRequest, Version $expected); visibleTo(Actor, filter) }`, `LedgerReader { page(filter, Actor): LedgerPage; detail(id, Actor) }` (đọc có lọc theo người xem).

**Use case**

| Use case | Loại | Quyền | Input | Output | Quy tắc chính |
|---|---|---|---|---|---|
| `RecordLedgerEntry` [DL] | C | `inventory.ledger.write` | `type, productKey, quantity>0, area, businessDate?, reason, clientRequestId, afterCloseReason?` | `{entryIds, warnings[]}` | Loại ghi tay được; ngày phải sau ngày của mốc tồn gần nhất (bản nháp: 26/11, `NGAY_GHI_SOM_NHAT`) và không ở tương lai; ngày đã chốt: chỉ Admin có `write_after_close` + lý do; idempotent theo `clientRequestId` |
| `RecordTransfer` [DL] | C | `inventory.ledger.write` | `productKey, quantity, fromArea, toArea, businessDate?, reason, clientRequestId` | `{entryIds[2]}` | Hai chân nguyên tử; `fromArea ≠ toArea` |
| `CompleteTransfer` [DL] | C | `inventory.ledger.write` | `transferGroup, missingArea, reason` | `{entryId}` | Bù chân còn thiếu của lượt chuyển một đầu (giải điều kiện chốt đợt) |
| `RecordOpeningBaseline` | C(*) | `inventory.ledger.write_after_close` | `asOf, lines{key:qty}, reason` | `baselineId` | Dùng lúc go-live hoặc chốt đợt kiểm; ghi kèm `ledgerWatermark` |
| `ProposeAdjustment` | C | `inventory.adjustment.propose` | `productKey, area, delta≠0, reason, correctsEntryId?, origin?, sealKey?` | `requestId` | Không có quyền xem tồn vẫn đề xuất được; phát `AdjustmentProposed` |
| `WithdrawAdjustment` | C | `inventory.adjustment.propose` | `requestId, expectedVersion` | `void` | Chỉ người đề xuất, chỉ khi `Pending` |
| `ApproveAdjustment` [DL, AllowAfterClose] | C(*) | `inventory.adjustment.approve` | `requestId, expectedVersion, afterCloseReason?` | `{ledgerEntryId}` | Không tự duyệt; một dòng `Adjustment` mang `origin=adjustment_request:{id}`; giờ duyệt là giờ server |
| `RejectAdjustment` | C | `inventory.adjustment.approve` | `requestId, expectedVersion, note` | `void` | Lý do bắt buộc |
| `ListLedger` | Q | `inventory.ledger.view` | `filter{date?,from?,to?,type?,productKey?,area?,actorId?,origin?,q?}, page` | `LedgerPage` | **Lọc theo người xem** (mục 7.2.6); tối đa 100 dòng/trang |
| `GetLedgerEntry` | Q | `inventory.ledger.view` | `entryId` | `LedgerEntryDetail` | Cùng bộ lọc hiển thị |
| `GetStockOnHand` | Q | `inventory.stock.view` | `asOf?` | `StockRow[]` (`SensitiveData`) | Tab "Tồn kho", chỉ Admin; tồn âm hiện cảnh báo |
| `ListAdjustmentRequests` | Q | `inventory.ledger.view` | `filter` | `AdjustmentRow[]` | Nhân viên: chỉ của mình; Admin: tất cả |
| `PreviewAdjustment` | Q | `inventory.adjustment.approve` | `requestId` | `{liveStockBefore, liveStockAfter}` | Dùng tồn **hiện tại** (không dùng ảnh chụp đóng băng của đợt kiểm) |
| `ListIncompleteTransfers` | Q | `inventory.ledger.write` | `-` | `IncompleteTransferRow[]` | |

**Sự kiện**: nội bộ `LedgerEntryAppended`, `BaselineRecorded`; công khai (mục 4) `AdjustmentProposed(requestId, proposerId, productKey)`, `AdjustmentDecided(requestId, approved: bool)`, `NegativeStockDetected(productKey, balance)`. Người nghe trong Inventory: `NotifyApprovers` (sau commit, qua `UserDirectory::activeWith(inventory.adjustment.approve)`, thông báo database của Filament).

**Public Contracts**

```php
namespace App\Modules\Inventory\Contracts;

enum LedgerEntryType: string {
    case OrderExport = 'order_export';
    case Receipt = 'receipt';
    case ReturnRestock = 'return_restock';
    case Transfer = 'transfer';
    case SupplementGift = 'supplement_gift';
    case MakeUp = 'make_up';
    case Sample = 'sample';
    case MarketplaceInbound = 'marketplace_inbound';
    case Damage = 'damage';
    case Adjustment = 'adjustment';
}

final readonly class OriginRef {
    public function __construct(public string $type, public string $id, public int $revision = 1) {} // "print_session","2711-P1",2
}

final readonly class NewLedgerLine {
    public function __construct(
        public LedgerEntryType $type, public ProductKey $product, public int $delta,
        public BusinessDate $businessDate, public ?AreaCode $fromArea, public ?AreaCode $toArea,
        public string $reason, public string $idempotencyKey,
    ) {}
}

final readonly class LedgerBatch {
    /** @param non-empty-list<NewLedgerLine> $lines */
    public function __construct(public array $lines, public OriginRef $origin, public ?string $afterCloseReason = null) {}
}

final readonly class LedgerPostingResult {
    /** @param list<int> $entryIds @param list<StockWarning> $warnings */
    public function __construct(public array $entryIds, public array $warnings, public bool $replayed) {}
}

interface LedgerWriter {
    /** Ghi nguyên tử trong transaction của người gọi. Gọi lại với cùng idempotencyKey: trả replayed=true, không ghi thêm. */
    public function append(LedgerBatch $batch): LedgerPostingResult;
    /** Đảo mọi dòng còn hiệu lực của một nguồn (hủy xác nhận, hủy phiếu bổ sung). Không xoá gì. */
    public function reverseOrigin(OriginRef $origin, string $reason, ?string $afterCloseReason = null): LedgerPostingResult;
}

interface StockQuery {
    #[SensitiveRead(Permission::InventoryStockView)]
    public function balanceOf(ProductKey $product, ?Instant $asOf = null): int;

    /** @return array<string,int> productKey => tồn */
    #[SensitiveRead(Permission::InventoryStockView)]
    public function balances(?Instant $asOf = null): array;

    /** @return list<MovementView> */
    public function movements(Instant $from, Instant $to, ?ProductKey $product = null): array;

    /** Nhập, xuất theo loại, điều chỉnh, tồn đầu và tồn cuối của kỳ (tồn cuối = balances cuối kỳ). */
    public function periodReport(BusinessDate $from, BusinessDate $to): PeriodReport;

    /** @return array<string,int> productKey => số đơn vị đã xuất theo ngày nghiệp vụ (loại OrderExport, đã trừ dòng đảo) */
    public function exportedUnitsOn(BusinessDate $date): array;

    /** @return list<IncompleteTransferView> chuyển khu thiếu một đầu */
    public function incompleteTransfers(): array;
}

interface AdjustmentProposals {
    public function propose(ProposeAdjustmentRequest $request): string;   // trả requestId
    /** Nhả niêm phong các đề xuất mang sealKey; trả số đề xuất được nhả. */
    public function releaseSeal(string $sealKey): int;
    public function pendingCountForApprover(): int;
}
```

---

### 3.4 Orders

**Trách nhiệm**: phiên in và phiếu Salework, phiếu xuất (xác nhận, hủy xác nhận, hàng bổ sung), vận đơn và chuỗi trạng thái, thống kê ngày, đối chiếu với file Excel Salework, chốt và mở khoá ngày. Gồm ba sub-package: `PrintSession` (phiên, phiếu, xuất bổ sung), `Shipment` (vận đơn), `DayClose` (đối chiếu và khoá ngày).

**Aggregate, thực thể, VO**

| Aggregate | Trường chính | Bất biến |
|---|---|---|
| `PrintSession` (root, gồm `Slip` + `SlipLine`) | `SessionCode` (`ddMM-P#`, ví dụ `2711-P1`), `businessDate`, `sequenceNo`, `source` (`Skill`/`File`), `status` (`AwaitingConfirmation`/`Confirmed`), `confirmationRevision`, `confirmedBy`, `confirmedAt`, `Version` | **I1**: chỉ `AwaitingConfirmation → Confirmed`; xác nhận đúng một lần cho mỗi revision. **I2**: mã phiếu duy nhất toàn hệ thống; nạp trùng cùng nội dung thì bỏ qua, khác nội dung thì từ chối (không ghi đè). **I3**: số lượng nguyên dương, kênh ∈ {Shopee, TikTok}. **I4**: phiên đã xác nhận không nhận phiếu mới từ skill; sửa số liệu phiếu chỉ qua `CorrectSlipFromExcel` (sinh dòng chênh trong sổ + bản ghi sửa). **I5**: dòng sổ khi xác nhận = tổng số lượng theo sản phẩm có `deductsStock`, khu A, bỏ qua số 0 |
| `SupplementaryExport` (root) | `exportId`, `businessDate`, `sessionCode?`, `lines{productKey, qty, reason: Gift\|MakeUp\|Express\|OffPlatform, trackingCode?}`, `status` (`Draft`/`Posted`/`Cancelled`), `Version` | `Draft` (ví dụ phiếu nháp 25/11 18:41) không đụng sổ; `Post` sinh dòng sổ theo ánh xạ lý do → loại (Gift→`SupplementGift`, MakeUp→`MakeUp`, Express/OffPlatform→`OrderExport`); sản phẩm `deductsStock=false` bị bỏ qua; thêm mới được **bất cứ lúc nào** khi ngày chưa khoá (SPEC 5); huỷ phải có lý do và sinh dòng đảo |
| `Shipment` (root, theo mã vận đơn) | `TrackingCode`, `businessDate`, `sessionCode?`, `carrierKey`, `channel`, `source` (`Skill`/`Paste`/`Manual`), `status`, `Version` + `ShipmentEvent[]` | Mã duy nhất toàn hệ thống; máy trạng thái ở dưới; mỗi chuyển trạng thái sinh một `ShipmentEvent` bất biến |
| `DailyReconciliation` (root theo ngày) | `businessDate`, `uploads[]`, `fileRows[]`, `explanations[]` | Chỉ nhận cột trong danh sách cho phép; kết quả so sánh **suy diễn**, không lưu; lý do giải thích chỉ thêm (bản mới nhất thắng) |
| `DayLock` (root theo ngày) | `businessDate`, `state` (`Open`/`Closed`), `events[]` | **Chốt** chỉ khi: mọi phiên của ngày đã xác nhận, không còn phiếu xuất nháp, mọi dòng lệch đã có lý do; **mở khoá** chỉ Admin, lý do bắt buộc, xác thực lại; nhân viên không bao giờ gỡ được khoá; mỗi lần chốt/mở sinh một `DayLockEvent` chỉ-thêm |

Máy trạng thái vận đơn (SPEC 9): `Printed → HandedOver → Returning → ReturnReceived → Inspected`; nhánh phụ `Cancelled`, `PrintFailed` (chỉ từ `Printed`, có thể hoàn tác về `Printed` khi cùng ngày). Không có đường nhảy cóc: bảng chuyển hợp lệ nằm trong `ShipmentStatus::canTransitionTo()`.

**Dịch vụ miền**

| Dịch vụ | Việc |
|---|---|
| `ExportPlanner` | Từ phiên → danh sách `(product, qty)` sẽ trừ kho; áp `deductsStock`; trả bản xem trước dùng cho `PreviewConfirmExport` |
| `SupplementLedgerMapper` | Ánh xạ lý do bổ sung → `LedgerEntryType` |
| `SessionMergePolicy` | Gộp gói của skill theo mã phiên, quyết định bỏ qua/xung đột từng phiếu |
| `TrackingCodeClassifier` | Dùng `CarrierCatalog::resolve` để gán đơn vị; báo mã sai định dạng, mã trùng, mã thuộc ngày/phiên khác |
| `DailyStatisticsBuilder` | Sản phẩm × (kênh theo phiên) + hỏa tốc + ngoài sàn + bổ sung + tổng; **tôn trọng `countsInStats`**; Mineoki hiện khi bật "hiện cả sản phẩm bằng 0" |
| `ReconciliationComparer` | Phiếu của phiên so với dòng file Excel: `Match`, `QuantityMismatch`, `SkillMissing`, `NotInExcel`, `AwaitingFile` |
| `OrderCountMatcher` | Số đơn Salework theo kênh so với số mã vận đơn theo kênh (Shopee 18/18, TikTok 76/76); đỏ khi lệch kèm chênh |
| `DayCloseChecklist` | Danh sách điều kiện chốt, mỗi mục có đường dẫn tới chỗ sửa |

**Repository**: `PrintSessionRepository { find(SessionCode); onDate(BusinessDate); save(PrintSession, Version $expected) }`, `SlipIndex { exists(SlipCode); find }`, `SupplementaryExportRepository`, `ShipmentRepository { findByCode; saveNew; save(Shipment, Version $expected) }`, `ImportReceiptRepository { find(source, key); record(...) }`, `ReconciliationRepository`, `DayLockRepository { stateOf(BusinessDate) (khoá hàng chia sẻ); apply(DayLockEvent) }`.

**Use case**

| Use case | Loại | Quyền | Input | Output | Quy tắc chính |
|---|---|---|---|---|---|
| `ReceiveSessionFromSkill` [DL] | C | `orders.ingest_session` (hoặc ability token) | `idempotencyKey, payload{sessionCode, businessDate, channel, slips[{code, time, orderCount, lines{saleworkCode:qty}}], trackingCodes[{code, carrierHint?}]}` | `ReceiveResult{slipsAdded, slipsDuplicate, slipConflicts[], codesAdded, codesDuplicate, codesInvalid[], replayed}` | Idempotent (mục 7.5); từ chối nếu ngày khoá; lệch quy ước thì báo chứ không ghi đè |
| `CreateSessionFromFile` [DL] | C | `orders.ingest_session` | `businessDate, file` | `{sessionCode, slipCount}` | Đọc xlsx an toàn; chặn mã phiếu đã có |
| `SimulateSkillSend` | C | `system.demo.tools` `#[DemoOnly]` | `-` | `{payloadJson}` | Sinh phiên P2 bịa **qua `ReceiveSessionFromSkill`**, nên đi đúng đường dữ liệu thật |
| `PreviewConfirmExport` | Q | `orders.view` | `sessionCode` | `ExportPreview` | |
| `ConfirmExport` [DL] | C | `orders.confirm_export` | `sessionCode, expectedVersion, supplements[{productKey, qty, reason, trackingCode?}]` | `{units, ledgerEntryIds, supplementExportIds, warnings}` | Luồng vàng ở 7.8 |
| `CancelConfirmation` [DL] | C(*) | `orders.cancel_confirmation` | `sessionCode, expectedVersion, reason` | `{reversalCount}` | Đảo mọi dòng sổ của phiên và của phiếu bổ sung đã ghi; vận đơn khai tay `Printed` → `Cancelled`; phiên về `AwaitingConfirmation`, `confirmationRevision+1` |
| `DraftSupplementaryExport` / `PostSupplementaryExport` / `CancelSupplementaryExport` [DL] | C | `orders.supplement.add` | `businessDate, sessionCode?, lines[]` / `exportId, expectedVersion` / `exportId, reason` | `exportId` | |
| `AddSupplementaryItems` [DL] | C | `orders.supplement.add` | `sessionCode, items[]` | `{exportId, ledgerEntryIds}` | Lối tắt sau xác nhận: tạo và ghi ngay một `SupplementaryExport` |
| `PasteTrackingCodes` [DL] | C | `orders.tracking.manage` | `sessionCode, rawText, mode: check\|save` | `PasteResult{valid[], duplicates[], invalid[], saved}` | Mã dán được lưu thật; lưu theo lô nguyên tử |
| `MarkShipment` [DL] | C | `orders.tracking.manage` | `code, status: Cancelled\|PrintFailed, reason` / `Unmark` | `void` | |
| `UploadSaleworkExcel` [DL] | C | `orders.reconcile` | `businessDate, file` | `{uploadId, acceptedRows, rejectedRows[]}` | Danh sách cột cho phép; băm file lưu lại; nạp lại cùng file là no-op |
| `AnnotateMismatch` [DL] | C | `orders.reconcile` | `businessDate, slipCode, reasonKey, note?` | `void` | |
| `CorrectSlipFromExcel` [DL] | C(*) | `orders.correct_from_excel` | `businessDate, slipCode, reason` | `{ledgerEntryIds, oldLines, newLines}` | Chỉ cho lý do `doc_sai`, `bo_sot`; giữ giá trị cũ trong `ord_slip_corrections`; nếu đã xác nhận thì ghi dòng chênh |
| `CloseDay` | C | `orders.day.close` | `businessDate` | `{lockedAt}` | Kiểm tra checklist; khoá hàng ngày trong transaction |
| `ReopenDay` | C(*) | `orders.day.reopen` | `businessDate, reason` | `void` | Lý do bắt buộc; ghi `DayLockEvent`; tuỳ chọn four-eyes (R9) |
| `ListPrintSessions`, `GetPrintSession`, `GetSlip` | Q | `orders.view` | `date` / `code` | `View` | |
| `GetDailyStatistics` | Q | `orders.view` | `date, showZero?` | `DailyStatsView` | |
| `ListShipments`, `GetShipmentHistory`, `GetHandoverProgress` | Q | `orders.view` | `filter` / `code` / `date` | `View` | |
| `GetReconciliation`, `GetReconciliationByProduct`, `GetOrderCountMatch` | Q | `orders.view` | `date` | `View` | Cột "sổ kho" lấy từ `StockQuery::exportedUnitsOn` (đọc sổ thật) |
| `GetDayLockStatus`, `ListDayLockHistory`, `GetCloseDayChecklist` | Q | `orders.view` | `date` | `View` | |

**Sự kiện công khai**: `PrintSessionReceived(sessionCode)`, `PrintSessionConfirmed(sessionCode, revision)`, `ConfirmationCancelled(sessionCode, revision)`, `DayClosed(date)`, `DayReopened(date)`, `ShipmentStatusChanged(code, from, to)`.

**Public Contracts**

```php
namespace App\Modules\Orders\Contracts;

enum ShipmentStatus: string {
    case Printed = 'printed'; case HandedOver = 'handed_over'; case Returning = 'returning';
    case ReturnReceived = 'return_received'; case Inspected = 'inspected';
    case Cancelled = 'cancelled'; case PrintFailed = 'print_failed';
}

interface SessionReadModel {
    /** @return list<SessionView> */           public function sessionsOn(BusinessDate $date): array;
    public function unconfirmedSessionCount(BusinessDate $date): int;
    /** @return array<string,int> kênh => số đơn Salework */   public function orderCountsByChannel(BusinessDate $date): array;
    /** @return array<string,int> kênh => số mã vận đơn */     public function trackingCountsByChannel(BusinessDate $date): array;
    public function dailyStatistics(BusinessDate $date): DailyStatsView;
    /** @return list<DraftSupplementView> phiếu xuất bổ sung nháp còn treo (chặn chốt đợt kiểm) */
    public function draftSupplementaryExports(): array;
    public function lockStateOn(BusinessDate $date): DayLockState;        // Open | Closed(by, at)
    public function reconciliationStatusOn(BusinessDate $date): ReconciliationStatus;
}

interface ShipmentRegistry {
    public function find(TrackingCode $code): ?ShipmentView;
    /** Ghi một chuyển trạng thái (ngày của sự kiện là "hôm nay", nên không bị khoá ngày cũ chặn).
     *  Ném IllegalShipmentTransition nếu không hợp lệ. Chạy trong transaction của người gọi. */
    public function transition(TrackingCode $code, ShipmentStatus $to, string $note): ShipmentView;
    public function handoverProgress(BusinessDate $date): HandoverProgress; // đã in / đã bàn giao / chưa bàn giao
    /** @return list<ShipmentView> các mã chưa bàn giao của ngày */
    public function notHandedOver(BusinessDate $date): array;
}
```

Orders cài đặt cổng `DayLockGuard` của SharedKernel (`Infrastructure/DayClose/DatabaseDayLockGuard`).

---

### 3.5 Returns

**Trách nhiệm**: hàng bom, huỷ, khách trả: quét bàn giao, nhận kiện về, kiểm hàng, hồ sơ trả hàng. **Không có trường thông tin khách.**

| Aggregate | Trường chính | Bất biến |
|---|---|---|
| `ReturnParcel` (root) + `Inspection` (thực thể bất biến, chỉ thêm) | `parcelId`, `TrackingCode`, `kind` (`Bomb`/`Cancelled`/`CustomerReturn`/`Unclassified`), `state` (`AwaitingArrival`/`AwaitingInspection`/`Inspected`/`Voided`), `expectedLines`, `Version`; `Inspection{inspectedBy, at, lines{productKey, good, broken, used, swapped, missing}}` | Mỗi dòng kiểm: `good+broken+used+swapped+missing ≥ 0` và không vượt dự kiến khi có dự kiến; **chỉ đơn vị đạt** (`good`) sinh dòng sổ `ReturnRestock` vào khu A; kiểm lại tạo `Inspection` mới kèm dòng chênh, không sửa bản cũ; trạng thái vận đơn sang `Inspected` cùng transaction |
| `ReturnCase` (root) + `CaseTransition` (bất biến) | `caseId`, `platform`, `shop`, `orderCode`, `items`, `condition`, `state` (`AwaitingVideo`/`Disputing`/`Succeeded`/`Failed`/`Done`), `deadline`, `parcelId?`, `Version` | Bước chuyển hợp lệ theo bảng `BUOC_TIEP` của bản nháp; chỉ Admin sửa; hạn mặc định 3 ngày, "sắp hết hạn" ≤ 48 giờ; hồ sơ mở tự động khi kiểm thấy hàng không đạt; **cấm** mọi trường tên/điện thoại/địa chỉ (test A14) |

**Dịch vụ miền**: `InspectionLedgerPlanner` (chỉ `good`), `BatchInspectionAllocator` (kiểm nhiều kiện một lần: chia số lượng theo dự kiến), `CaseDeadlinePolicy`, `ParcelClassifier`.

**Repository**: `ReturnParcelRepository`, `ReturnCaseRepository`.

| Use case | Loại | Quyền | Input | Output | Ghi chú |
|---|---|---|---|---|---|
| `ScanHandover` | C | `returns.handle` | `rawCodes` | `{handedOver[], duplicates[], unknown[], progress}` | Gọi `ShipmentRegistry::transition(HandedOver)`; mã trùng/lạ chỉ cảnh báo |
| `ReportReturning` | C | `returns.handle` | `code, kind, expectedLines?, note?` | `parcelId` | Vận đơn → `Returning`; tạo kiện chờ về |
| `ScanParcelArrival` | C | `returns.handle` | `rawCodes, kind?` | `ArrivalResult` | Vận đơn → `ReturnReceived`; kiện → chờ kiểm |
| `ChangeParcelKind`, `VoidParcelRow` | C | `returns.handle` | `parcelId, kind` / `parcelId, reason` | `void` | |
| `InspectParcels` | C | `returns.handle` | `parcelIds[], lines[], note?` | `{inspectionIds, ledgerEntryIds, restockedUnits, casesCreated[]}` | Một transaction: kiểm → dòng sổ (khoá `ret:{parcel}:{n}:{product}`) → vận đơn `Inspected` → mở hồ sơ nếu có hàng lỗi |
| `OpenReturnCase`, `UpdateReturnCase`, `TransitionReturnCase` | C | `returns.cases.manage` | `…, expectedVersion` | `caseId` / `Version` | |
| `ListParcels`, `GetReturnTiles`, `GetInspectionForm`, `ListReturnCases` | Q | `returns.handle` hoặc `returns.cases.manage` | `filter` | `View` | |

**Sự kiện công khai**: `ReturnParcelInspected(parcelId, restockedUnits)`, `ReturnCaseOpened(caseId)`.

```php
namespace App\Modules\Returns\Contracts;

interface ReturnsReadModel {
    public function parcelsAwaitingInspectionCount(): int;
    public function parcelsAwaitingArrivalCount(): int;
    /** @return list<CaseDeadlineView> hồ sơ còn mở có hạn trong $withinHours giờ hoặc đã quá hạn */
    public function casesNearDeadline(Instant $now, int $withinHours = 48): array;
    public function statsForMonth(string $yearMonth): ReturnStats; // theo loại, đơn vị, tình trạng hàng, kết quả hồ sơ
}
```

---

### 3.6 StockTake

**Trách nhiệm**: đợt kiểm, đếm theo khu, đếm lại, ra/vào khi đếm, bảng chênh, chốt đợt. **Đếm mù là bất biến số 1 của module.**

| Aggregate | Trường chính | Bất biến |
|---|---|---|
| `StockTakeRound` (root) | `roundId`, `name`, `businessDate`, `cutoffAt`, `areas`, `status` (`Open`/`Closed`), `openedBy`, `closedBy?`, `closedAt?`, `comboFreeze?`, `Version` | **Chỉ một đợt mở tại một thời điểm** (domain + chỉ mục duy nhất từng phần ở DB); ảnh chụp tồn sổ tạo lúc mở và **không bao giờ đổi** (duyệt điều chỉnh không chạm); chốt = đóng băng số đếm, ra/vào, đếm lại, lý do và định nghĩa combo (`comboFreeze`); đợt đã chốt từ chối mọi ghi |
| `AreaCountSubmission` (thực thể bất biến, chỉ thêm) | `submissionId`, `roundId`, `area`, `attemptNo`, `counterId`, `countedAt` (khai), `submittedAt` (server), `clientSubmissionId`, `lines{productKey:{cartons, loose, total}}`, `comboLines{comboKey:sets}` | `total = cartons × unitsPerCarton + loose` tính ở server (không tin số tổng của client); khu phải thuộc đợt; `clientSubmissionId` duy nhất (đồng bộ lại không tạo trùng); `countedAt` không ở tương lai, không trước giờ mở đợt |
| `RecountRequest` | `requestId`, `roundId`, `productKey`, `area`, `assigneeId`, `requestedBy`, `status` (`Pending`/`Done`/`Cancelled`), `resultSubmissionId?` | Chỉ người được giao thấy và nộp; kết quả đếm lại **ghi đè** theo (sản phẩm, khu) khi tính thực đếm |
| `CountMovement` | `movementId`, `roundId`, `area`, `productKey`, `quantity`, `at`, `counterpartArea?`, `reason?`, `voidedAt?` | Chuyển giữa hai khu tự ghi đầu đối diện cho khu kia nếu khu đó cùng đếm; bỏ một lượt là bỏ cả hai đầu; ra/vào ngoài kho bắt buộc lý do; **không ghi sổ kho** |
| `VarianceNote` | `roundId`, `productKey`, `reasonKey`, `note`, `actorId`, `at` | Chỉ thêm (bản mới nhất thắng) |
| `CountDraft` (aggregate riêng, riêng tư) | `(roundId, area, userId)`, `payload` | Chỉ chủ nhân đọc/ghi; tự lưu; xoá khi nộp |

**Dịch vụ miền**

| Dịch vụ | Việc |
|---|---|
| `VarianceCalculator` (thuần) | `thucDem(sp)` = với mỗi khu: lần nộp mới nhất, bị ghi đè bởi đếm lại (sản phẩm+khu), cộng ra/vào sau giờ đếm của khu đến mốc, cộng sản phẩm tách từ combo (`ComboCatalog::split` hoặc `comboFreeze` nếu đã chốt); `chenh = thucDem − tonSo` |
| `CloseConditionsEvaluator` | Ba điều kiện thật, mỗi mục kèm đường dẫn sửa: (1) mọi khu đã nộp và không còn đếm lại chờ, (2) không còn phiếu xuất nháp (`SessionReadModel::draftSupplementaryExports`), (3) không còn chuyển khu thiếu đầu (`StockQuery::incompleteTransfers`) |
| `CountArithmetic` | Phân tích `3x224+1x462` bằng bộ phân tích tay (không `eval`), nhận `x X × *` |
| `CountSheetAssembler` | Dựng `CountSheetView` **không có** trường tồn sổ |
| `CountTimeValidator` | Giờ đếm hợp lệ |

**Repository**: `StockTakeRoundRepository`, `CountSubmissionRepository { visibleTo(Actor) }`, `RecountRepository`, `MovementRepository`, `CountDraftRepository`, `BookSnapshotReader` (**chỉ** use case chênh được inject; test cấm bất kỳ lớp `CountSheet*` nào dùng).

| Use case | Loại | Quyền | Input | Output | Quy tắc |
|---|---|---|---|---|---|
| `OpenStockTakeRound` | C(*) | `stocktake.round.manage` | `name, cutoffAt, areas[]` | `roundId` | Từ chối nếu đã có đợt mở; chụp ảnh tồn từ `StockQuery::balances(cutoffAt)` vào bảng riêng |
| `SaveCountDraft` | C | `stocktake.count` `#[Mutating(auditExemption: 'private draft')]` | `roundId, area, payload` | `void` | Nháp riêng tư tự lưu |
| `SubmitAreaCount` | C | `stocktake.count` | `roundId, area, lines[], comboLines[], countedAt, clientSubmissionId` | `{attemptNo}` | Idempotent theo `clientSubmissionId`; lưu bản bất biến |
| `RecordCountMovement` / `VoidCountMovement` | C | `stocktake.count` | `roundId, area, productKey, qty, at, counterpartArea?, reason?` / `movementId` | `movementId` | |
| `RequestRecount` | C | `stocktake.round.manage` | `roundId, productKey, areas[], assigneeId` | `requestIds[]` | Người được giao phải có `stocktake.count` |
| `SubmitRecount` | C | `stocktake.count` | `requestId, cartons, loose, countedAt, clientSubmissionId` | `void` | Handler kiểm `request.assignee == actor` |
| `CancelRecount` | C | `stocktake.round.manage` | `requestId` | `void` | |
| `AnnotateVariance` | C | `stocktake.round.manage` | `roundId, productKey, reasonKey, note?` | `void` | |
| `ProposeAdjustmentFromVariance` | C | `stocktake.round.manage` | `roundId, productKey, area, delta, reason` | `requestId` | Gọi `AdjustmentProposals::propose` với `sealKey = "stocktake-round:{id}"` |
| `CloseStockTakeRound` | C(*) | `stocktake.round.manage` | `roundId, expectedVersion` | `void` | Kiểm điều kiện thật; chụp `comboFreeze`; gọi `releaseSeal` cùng transaction; phát `StockTakeRoundClosed` |
| `FillSampleCounts` | C | `system.demo.tools` `#[DemoOnly]` | `roundId` | `int` | Chỉ cho đợt demo mới mở |
| `GetCountSheet` | Q | `stocktake.count` | `roundId, area` | `CountSheetView` | **Không có tồn sổ, số của người khác, chênh**; chỉ nháp và lần nộp của chính người xem |
| `ListMyRecounts`, `GetRoundProgress` | Q | `stocktake.count` | `-` / `roundId` | `View` | Tiến độ chỉ có "khu đã nộp/tổng", không có số lượng |
| `GetVarianceTable`, `GetVarianceDetail` | Q | `stocktake.variance.view` | `roundId` / `roundId, productKey` | `VarianceRow[]` (`SensitiveData`) | Hàng: `tonSo, thucDem, chenh, lanTruoc, daDieuChinh, conLech, trangThai, deXuat[]` |
| `GetCloseConditions` | Q | `stocktake.variance.view` | `roundId` | `CloseConditionView[]` | |
| `ListRounds` | Q | `stocktake.count` | `-` | `RoundRow[]` | |

**Sự kiện công khai**: `StockTakeRoundOpened`, `AreaCountSubmitted(roundId, area)`, `RecountRequested(requestId, assigneeId)`, `StockTakeRoundClosed(roundId)`.

```php
namespace App\Modules\StockTake\Contracts;

interface StockTakeReadModel {
    /** Không chứa số lượng, chỉ tiến độ. */
    public function openRound(): ?RoundSummary;
    public function areaProgress(string $roundId): AreaProgress;           // khu đã nộp / tổng, số đếm lại chờ
    /** @return list<RecountTaskView> chỉ sản phẩm + khu, không số liệu */
    public function recountsFor(UserId $assignee): array;
    #[SensitiveRead(Permission::StocktakeVarianceView)]
    public function varianceSummary(string $roundId): VarianceSummary;     // số dòng lệch, tổng chênh (cho Hôm nay/báo cáo của Admin)
    /** @return list<RoundSummaryView> các đợt đã chốt gần đây */
    public function closedRounds(int $limit = 12): array;
}
```

---

### 3.7 Reporting

**Trách nhiệm**: chỉ đọc, không aggregate, không bảng riêng, không ghi nghiệp vụ. Mọi con số tính lúc đọc từ Contracts của module khác (nguyên tắc P5).

**Dịch vụ miền** (thuần, dễ test): `TodayTaskAssembler` (xếp công việc theo mức ưu tiên, mỗi việc có dòng chi tiết thứ hai nhìn thấy sẵn, SPEC 19), `MonthlyReportAssembler` (lắp bốn tab), `CsvSanitizer` (chống nhiễm công thức), `ReportConsistencyCheck` (đăng ký như `IntegrityCheck`: tồn cuối của báo cáo = `StockQuery::balances` cuối kỳ).

| Use case | Loại | Quyền | Input | Output |
|---|---|---|---|---|
| `GetTodayDashboard` | Q | `reporting.today.view` | `-` | `TodayDashboardView{tiles[], tasks[]}`; mỗi ô/việc chỉ hiện nếu người xem có quyền nguồn (nhân viên không thấy chênh tồn, đề xuất của người khác, việc "duyệt") |
| `GetMonthlyReport` | Q | `reporting.monthly.view` | `month` (ví dụ `2026-11`, có chế độ "tính đến 27/11") | `MonthlyReportView{tiles, exportByDay, ledgerSummary, carrierByDay, returns}` |
| `ExportMonthlyReport` | Q (có audit loại `export`) | `reporting.export` | `month, tab` | `CsvFile` (UTF-8 BOM, ô công thức được thoát) |
| `ListReportMonths` | Q | `reporting.monthly.view` | `-` | `string[]` |

Reporting lắng nghe sự kiện công khai của các module chỉ để **xoá bộ nhớ đệm** khoá theo thẻ (`today`, `report:{month}`); mất sự kiện không gây sai số liệu (cache có TTL 60 giây).

Reporting **không** có Public Contracts (không ai phụ thuộc vào nó).

---

### 3.8 Audit

**Trách nhiệm**: nhật ký chỉ-thêm có chuỗi băm của mọi lần ghi và mọi sự kiện bảo mật; kiểm tra toàn vẹn; sức khoẻ hệ thống.

| Phần tử | Mô tả | Bất biến |
|---|---|---|
| `AuditEntry` (bất biến) | `entryId`, `occurredAt`, `category` (`data`/`security`/`access`/`system`), `module`, `objectType`, `objectId`, `objectLabel`, `action`, `field?`, `oldValue?`, `newValue?`, `reason?`, `actorId?`, `actorName`, `actorRole?`, `actorType`, `requestId`, `businessDate?`, `context?`, `prevHash`, `rowHash` | Một dòng cho **một trường đổi** (khớp bảng "Lịch sử sửa": thời gian, người, đối tượng, trường, cũ, mới, lý do); không sửa, không xoá; chuỗi băm liên tục |
| `AuditChain` | Đầu chuỗi `(lastEntryId, lastHash)` | Cập nhật bằng compare-and-swap trong transaction của lần ghi |
| `AuditAnchor` | Ảnh chụp đầu chuỗi theo giờ để xuất ra ngoài (file, log tập trung, email cho chủ) | Chỉ thêm |
| `IntegrityRun` | Kết quả một lần kiểm | Chỉ thêm |

Audit cài đặt cổng `AuditTrail` (`DatabaseAuditTrail`) và lắng nghe `RequestId` từ `ExecutionContext`.

| Use case | Loại | Quyền | Input | Output |
|---|---|---|---|---|
| `SearchAuditTrail` | Q | `audit.history.view` | `filter{from,to,actorId,module,objectType,objectId,category,q}, page` | `AuditPage` (tối đa 100 dòng/trang) |
| `ListSecurityEvents` | Q | `audit.security.view` | `filter, page` | `AuditPage` |
| `VerifyAuditChain` | C (chạy nặng, chỉ ghi `IntegrityRun`) | `system.integrity.run` | `fromId?, toId?` | `ChainVerificationReport` |
| `RunIntegrityChecks` | C | `system.integrity.run` | `-` | `IntegrityReport` (gộp mọi `IntegrityCheck` đã gắn thẻ) |
| `AnchorAuditChain` | C (lập lịch hằng giờ) | `#[AllowGuest]` + chỉ `ActorType::System` | `-` | `AuditAnchor` |
| `GetSystemHealth` | Q | `system.health.view` | `-` | `SystemHealthView` |

`SystemHealthView` gồm: phiên bản migration, driver và phiên bản DB, **trigger chỉ-thêm đã cài đủ chưa** (`sf:db:verify-guards`), lần kiểm chuỗi băm gần nhất, tuổi neo băm, hàng đợi, quyền thư mục `storage`, `APP_DEBUG` tắt, HTTPS, tuổi bản sao lưu gần nhất, cờ demo.

Audit **không** có Public Contracts riêng: các module chỉ dùng cổng `AuditTrail` của SharedKernel. Các module đăng ký `IntegrityCheck` của mình qua thẻ container `sf.integrity_checks` để Audit tổng hợp mà không tạo cạnh phụ thuộc.

---

## 4. Tương tác giữa module: đồng bộ hay sự kiện

**Quy tắc chọn**: mọi thứ **đụng bất biến** (sổ kho, khoá ngày, trạng thái vận đơn, danh mục, quyền) đi **đồng bộ qua Contract, cùng transaction**, để thất bại thì cả thao tác rollback. Sự kiện chỉ dùng cho **phản ứng không ảnh hưởng tính đúng** (thông báo, xoá cache), phát **sau commit**, người nghe idempotent, mất sự kiện không làm sai dữ liệu.

| Tương tác | Từ → Đến | Cách | Lý do |
|---|---|---|---|
| Ghi dòng xuất khi xác nhận phiên | Orders → Inventory `LedgerWriter` | Đồng bộ | "Xác nhận = đúng −122 đơn vị, hoặc không gì cả" |
| Đảo dòng khi hủy xác nhận | Orders → Inventory `LedgerWriter::reverseOrigin` | Đồng bộ | Nguyên tử |
| Ghi dòng hàng hoàn | Returns → Inventory `LedgerWriter` | Đồng bộ | Kiểm hàng và dòng sổ cùng sống cùng chết |
| Chuyển trạng thái vận đơn | Returns → Orders `ShipmentRegistry::transition` | Đồng bộ | Chuỗi trạng thái là bất biến |
| Kiểm khoá ngày | Inventory/Orders/Returns/StockTake → `DayLockGuard` (SharedKernel) | Đồng bộ (pipeline hoặc handler) | |
| Kiểm danh mục, tách combo | mọi module → Catalog | Đồng bộ | |
| Chụp tồn khi mở đợt | StockTake → Inventory `StockQuery::balances` | Đồng bộ | |
| Điều kiện chốt đợt | StockTake → Orders `draftSupplementaryExports`, Inventory `incompleteTransfers` | Đồng bộ | Điều kiện thật, không cờ giả |
| Đề xuất điều chỉnh từ chênh | StockTake → Inventory `AdjustmentProposals::propose` | Đồng bộ | |
| Nhả niêm phong khi chốt đợt | StockTake → Inventory `AdjustmentProposals::releaseSeal` | Đồng bộ | Thay cho sự kiện ngược (tránh chu trình) |
| Ghi audit | mọi module → `AuditTrail` | Đồng bộ | Audit cùng transaction hoặc rollback |
| Đóng phiên khi khoá tài khoản | Identity nội bộ | Đồng bộ | |
| Thông báo người duyệt | Inventory `AdjustmentProposed` → Inventory `NotifyApprovers` | Sự kiện sau commit | Chỉ thông báo |
| Thông báo người được giao đếm lại | StockTake `RecountRequested` → `NotifyAssignee` | Sự kiện sau commit | Chỉ thông báo |
| Xoá cache "Hôm nay"/báo cáo | `PrintSessionConfirmed`, `ConfirmationCancelled`, `DayClosed`, `AdjustmentDecided`, `ReturnParcelInspected`, `AreaCountSubmitted`, `StockTakeRoundClosed`, `ProductChanged` → Reporting `InvalidateDashboardCache` | Sự kiện sau commit | Chỉ cache, TTL 60 giây làm lưới an toàn |
| Tổng hợp kiểm tra toàn vẹn | Audit ← mọi module | Thẻ container `sf.integrity_checks` | Không tạo cạnh phụ thuộc |

Sự kiện công khai nằm ở `Contracts/Events` của module phát, là `final readonly`, chỉ chứa id và giá trị đơn (không chứa thực thể, không chứa số lượng nhạy cảm của đếm kho).

---

## 5. Thiết kế database

### 5.1 Quy ước chung

| Chủ đề | Quy tắc |
|---|---|
| Tiền tố bảng | Mỗi module một tiền tố: `sys_` (SharedKernel), `idn_`, `cat_`, `inv_`, `ord_`, `ret_`, `stk_`, `aud_`. Reporting không có bảng. Bảng của Laravel (`sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `notifications`) thuộc SharedKernel và giữ tên chuẩn |
| Khoá chính | `char(26)` ULID (sinh ở ứng dụng qua `IdGenerator`, nên seeder xác định được) cho aggregate. Riêng `inv_ledger_entries` và `aud_entries` dùng `bigint` tăng dần làm thứ tự chuỗi băm. Khoá tự nhiên khi bất biến (`cat_products.key`, `ord_print_sessions.code`) |
| Thời gian | `timestampTz` lưu **UTC** (SQLite lưu chuỗi ISO UTC). `app.timezone = UTC`. Ngày nghiệp vụ là cột `business_date date` riêng (giờ Việt Nam). Không dùng `DEFAULT CURRENT_TIMESTAMP`: thời gian luôn từ `Clock` |
| Số lượng | `integer` có dấu, không có số thập phân (không có tiền trong v1) |
| Phiên bản | Aggregate sửa được có `version integer not null default 1`; ghi bằng `UPDATE … WHERE id=? AND version=?` |
| Người thao tác | `actor_id char(26)` (tham chiếu mềm tới `idn_users.id`) **cộng** `actor_name varchar(80)` (ảnh chụp tên) trên mọi bản ghi lịch sử, để nhật ký đọc được dù tài khoản đổi tên hoặc bị khoá |
| Văn bản có dấu | Cột `search_text` (bỏ dấu, chữ thường, do ứng dụng sinh) khi cần tìm kiếm; không dựa vào collation của DB |
| JSON | Chỉ lưu dữ liệu ghi một lần (payload, ngữ cảnh); **không bao giờ lọc/join theo nội dung JSON** (để di động SQLite/PG). PG dùng `jsonb` |
| Xoá | Không có `DELETE` trong ứng dụng, trừ danh sách trắng (5.6). Dùng cờ `active`/`status` |
| Ràng buộc | Dùng `CHECK` đơn giản và di động (so sánh, `IN (...)`, `IS NULL OR`). Giá trị enum lưu `varchar` + `CHECK` |

### 5.2 Bảng theo module

Ký hiệu: **AO** = append-only (có trigger và `REVOKE`). `FK` chỉ nghĩa là khoá ngoại **trong cùng module**.

#### SharedKernel (`sys_`)

| Bảng | Cột | Chỉ mục / ràng buộc |
|---|---|---|
| `sys_clock_state` | `id smallint PK CHECK(id=1)`, `last_event_at timestampTz` | Chỉ dùng khi `DemoClock` bật; cập nhật sau mỗi commit |
| `sessions` | `id varchar PK`, `user_id char(26) null`, `ip_address varchar(45)`, `user_agent text`, `payload text`, `last_activity integer`, `absolute_expires_at timestampTz` | Chỉ mục `user_id`, `last_activity`; session driver = database |
| `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `notifications` | Chuẩn Laravel | `notifications.notifiable_id char(26)` |

#### Identity (`idn_`)

| Bảng | Cột | Chỉ mục / ràng buộc |
|---|---|---|
| `idn_users` | `id char(26) PK`, `username varchar(40) UNIQUE` (đã chữ thường), `display_name varchar(80)`, `email varchar(190) null UNIQUE` (tuỳ chọn, chỉ của nhân viên), `password_hash varchar(255)`, `role_key varchar(40) FK→idn_roles.key`, `status varchar(8) CHECK IN('active','locked')`, `locked_reason varchar(255) null`, `must_change_password boolean`, `password_changed_at tz`, `failed_login_count smallint`, `locked_until tz null`, `last_login_at tz null`, `app_authentication_secret text null` (mã hoá), `app_authentication_recovery_codes text null` (mã hoá, mảng băm), `two_factor_confirmed_at tz null`, `version integer`, `created_at/updated_at` | `idx(status)`, `idx(role_key)`. **Không có `remember_token`** (tắt "ghi nhớ đăng nhập") |
| `idn_roles` | `key varchar(40) PK`, `name varchar(80)`, `is_system boolean`, `require_two_factor boolean`, `version integer`, `created_at/updated_at` | |
| `idn_role_permissions` | `role_key FK`, `permission varchar(80)` | `PK(role_key, permission)`; giá trị phải ∈ `Permission::cases()` (kiểm bằng test, không `CHECK`) |
| `idn_api_tokens` | `id char(26) PK`, `name varchar(80)`, `token_prefix char(8)`, `token_hash char(64) UNIQUE`, `abilities json`, `expires_at tz`, `last_used_at tz null`, `revoked_at tz null`, `revoked_by char(26) null`, `created_by char(26)`, `created_at` | `idx(expires_at)` |
| `idn_password_history` (P2) | `id bigint`, `user_id FK`, `password_hash`, `changed_at` | **AO** |

#### Catalog (`cat_`)

| Bảng | Cột | Chỉ mục / ràng buộc |
|---|---|---|
| `cat_products` | `key varchar(40) PK`, `name varchar(120)`, `short_name varchar(20)`, `barcode varchar(32) null UNIQUE`, `salework_code varchar(64) null UNIQUE`, `counts_in_stats boolean`, `deducts_stock boolean`, `active boolean`, `sort_order smallint`, `search_text varchar(200)`, `version`, `created_at/updated_at` | `idx(active, sort_order)` |
| `cat_areas` | `code char(1) PK`, `name varchar(40)`, `description varchar(200)`, `active boolean` | |
| `cat_area_products` | `area_code FK`, `product_key FK`, `position smallint` | `PK(area_code, product_key)`, `UNIQUE(area_code, position)` |
| `cat_combos` | `key varchar(40) PK`, `name varchar(80)`, `composition_confirmed boolean`, `active boolean`, `version` | |
| `cat_combo_components` | `combo_key FK`, `product_key FK`, `quantity smallint CHECK(>0)` | `PK(combo_key, product_key)` |
| `cat_carriers` | `key varchar(20) PK`, `name varchar(40)`, `channel varchar(12) null`, `rule_prefixes json null`, `rule_digits smallint null`, `rule_suffix varchar(4) null`, `active boolean`, `sort_order smallint` | `CHECK(rule_digits IS NULL OR rule_digits BETWEEN 4 AND 20)` |
| `cat_carton_specs` | `product_key PK FK`, `units_per_carton integer CHECK(>0)` | |
| `cat_gift_rules` | `id char(26) PK`, `main_product FK`, `gift_product FK`, `quantity smallint`, `valid_from date`, `valid_to date`, `active boolean` | |

#### Inventory (`inv_`)

**`inv_ledger_entries` (AO, trọng tâm của toàn hệ thống)**

| Cột | Kiểu | Ghi chú |
|---|---|---|
| `id` | `bigint` identity PK | thứ tự chuỗi băm |
| `uuid` | `char(26) UNIQUE` | id công khai |
| `business_date` | `date not null` | ngày nghiệp vụ |
| `recorded_at` | `timestampTz not null` | giờ ghi (server, UTC) |
| `type` | `varchar(20) not null` | `CHECK IN (order_export, receipt, return_restock, transfer, supplement_gift, make_up, sample, marketplace_inbound, damage, adjustment)` |
| `product_key` | `varchar(40) not null` | tham chiếu mềm tới `cat_products.key` |
| `delta` | `integer not null` | `CHECK (delta <> 0)` |
| `from_area`, `to_area` | `char(1) null` | |
| `reason` | `varchar(500) not null default ''` | `CHECK (type NOT IN ('supplement_gift','make_up','sample','damage','adjustment') OR length(reason) > 0)` |
| `actor_id`, `actor_name` | `char(26)`, `varchar(80)` | |
| `origin_type`, `origin_id`, `origin_revision` | `varchar(32) null`, `varchar(64) null`, `smallint null` | `print_session`, `supplementary_export`, `adjustment_request`, `return_inspection`, `baseline` |
| `transfer_group` | `char(26) null` | hai chân cùng nhóm |
| `reverses_entry_id` | `bigint null` | dòng đảo/sửa trỏ dòng gốc (FK **trong** bảng, `ON DELETE RESTRICT`) |
| `after_close` | `boolean not null default false` | |
| `after_close_reason` | `varchar(500) null` | `CHECK (after_close = false OR after_close_reason IS NOT NULL)` |
| `idempotency_key` | `varchar(120) null` | **`UNIQUE`** (nhiều NULL được phép ở cả hai DB) |
| `request_id` | `char(26)` | liên kết audit |
| `prev_hash`, `row_hash` | `char(64)` | `UNIQUE(row_hash)` |

Chỉ mục: `(product_key, id)`, `(business_date, type)`, `(origin_type, origin_id)`, `(transfer_group)`, `(recorded_at)`, `(reverses_entry_id)`.

| Bảng | Cột | Ràng buộc |
|---|---|---|
| `inv_chain_head` | `id smallint PK CHECK(id=1)`, `last_entry_id bigint`, `last_hash char(64)` | Cập nhật bằng compare-and-swap cùng transaction ghi sổ |
| `inv_baseline_sets` **AO** | `id char(26) PK`, `as_of tz`, `business_date date`, `ledger_watermark bigint`, `source varchar(30)` (`go_live`/`stock_take`/`demo`), `reason varchar(500)`, `created_by`, `created_at` | `UNIQUE(as_of)` |
| `inv_baseline_lines` **AO** | `set_id FK`, `product_key`, `quantity integer CHECK(>=0)` | `PK(set_id, product_key)` |
| `inv_adjustment_requests` | `id char(26) PK`, `product_key`, `area char(1)`, `delta integer CHECK(<>0)`, `reason varchar(500) not null`, `corrects_entry_id bigint null`, `origin_type/origin_id varchar null`, `seal_key varchar(80) null`, `seal_released_at tz null`, `proposer_id`, `proposer_name`, `status varchar(10) CHECK IN('pending','approved','rejected','withdrawn')`, `decided_by null`, `decided_name null`, `decided_at tz null`, `decision_note varchar(500) null`, `ledger_entry_id bigint null`, `version`, `created_at` | **`CHECK (decided_by IS NULL OR decided_by <> proposer_id)`** (không tự duyệt ở cấp DB); `CHECK (status <> 'approved' OR ledger_entry_id IS NOT NULL)`; `idx(status)`, `idx(proposer_id)`, `idx(seal_key)` |

#### Orders (`ord_`)

| Bảng | Cột | Chỉ mục / ràng buộc |
|---|---|---|
| `ord_print_sessions` | `code varchar(20) PK` (`2711-P1`), `business_date date`, `sequence_no smallint`, `source varchar(5) CHECK IN('skill','file')`, `status varchar(24) CHECK IN('awaiting_confirmation','confirmed')`, `confirmation_revision smallint default 0`, `confirmed_by null`, `confirmed_name null`, `confirmed_at tz null`, `version`, `created_at` | `UNIQUE(business_date, sequence_no)`; `CHECK (status <> 'confirmed' OR confirmed_by IS NOT NULL)` |
| `ord_slips` | `code varchar(40) PK`, `session_code FK`, `channel varchar(8) CHECK IN('shopee','tiktok')`, `slip_time tz`, `order_count integer CHECK(>=0)`, `created_at` | `idx(session_code)`; **không có cột mã đơn hàng hay tên khách** |
| `ord_slip_lines` | `slip_code FK`, `product_key`, `quantity integer CHECK(>0)` | `PK(slip_code, product_key)` |
| `ord_slip_corrections` **AO** | `id bigint`, `slip_code`, `product_key`, `old_qty`, `new_qty`, `reason`, `actor_id`, `actor_name`, `at` | |
| `ord_import_receipts` | `id char(26) PK`, `source varchar(12)` (`skill`/`file`), `idempotency_key varchar(120)`, `payload_sha256 char(64)`, `session_code null`, `result json`, `received_at`, `actor_id` | **`UNIQUE(source, idempotency_key)`** |
| `ord_supplementary_exports` | `id char(26) PK`, `business_date`, `session_code null`, `status CHECK IN('draft','posted','cancelled')`, `created_by/name`, `created_at`, `posted_at null`, `cancelled_reason null`, `version` | `idx(business_date, status)` |
| `ord_supplementary_export_lines` | `export_id FK`, `line_no smallint`, `product_key`, `quantity CHECK(>0)`, `reason varchar(10) CHECK IN('gift','make_up','express','off_platform')`, `tracking_code varchar(40) null` | `PK(export_id, line_no)` |
| `ord_shipments` | `tracking_code varchar(40) PK` (chuẩn hoá in hoa), `business_date`, `session_code null`, `carrier_key`, `channel varchar(12)`, `source varchar(8) CHECK IN('skill','paste','manual')`, `status varchar(16) CHECK IN(...)`, `created_by`, `created_at`, `version` | `idx(business_date, carrier_key)`, `idx(status)`, `idx(session_code)` |
| `ord_shipment_events` **AO** | `id bigint`, `tracking_code FK`, `at`, `actor_id`, `actor_name`, `from_status null`, `to_status`, `note varchar(255)` | `idx(tracking_code, id)` |
| `ord_reconciliation_uploads` **AO** | `id char(26) PK`, `business_date`, `file_name varchar(120)`, `file_sha256 char(64)`, `uploaded_by`, `uploaded_name`, `uploaded_at`, `accepted_rows integer`, `rejected_rows integer` | `idx(business_date)` |
| `ord_reconciliation_rows` | `upload_id FK`, `slip_code varchar(40)`, `product_key varchar(40)`, `quantity integer`, `channel varchar(8)`, `slip_time tz` | `PK(upload_id, slip_code, product_key)` (dữ liệu đã lọc cột) |
| `ord_mismatch_explanations` **AO** | `id bigint`, `business_date`, `slip_code`, `reason_key varchar(20)`, `note varchar(500) null`, `actor_id`, `actor_name`, `at` | `idx(business_date, slip_code, id)` (bản mới nhất thắng) |
| `ord_day_locks` | `business_date date PK`, `state varchar(6) CHECK IN('open','closed')`, `closed_by null`, `closed_at tz null`, `reopened_by null`, `reopened_at tz null`, `reopen_reason varchar(500) null`, `version` | Hàng có từ lần chốt đầu; không hàng = chưa từng chốt = mở |
| `ord_day_lock_events` **AO** | `id bigint`, `business_date`, `action varchar(8) CHECK IN('close','reopen')`, `reason null`, `actor_id`, `actor_name`, `at` | `idx(business_date, id)` |

#### Returns (`ret_`)

| Bảng | Cột | Chỉ mục / ràng buộc |
|---|---|---|
| `ret_parcels` | `id char(26) PK`, `tracking_code varchar(40)` (tham chiếu mềm), `kind varchar(14) CHECK IN('bomb','cancelled','customer_return','unclassified')`, `state varchar(20) CHECK IN('awaiting_arrival','awaiting_inspection','inspected','voided')`, `note varchar(255) null`, `created_by`, `created_at`, `arrived_at null`, `version` | `UNIQUE(tracking_code) WHERE state <> 'voided'` (chỉ mục duy nhất từng phần), `idx(state)` |
| `ret_parcel_expected_lines` | `parcel_id FK`, `product_key`, `quantity CHECK(>0)` | `PK(parcel_id, product_key)` |
| `ret_inspections` **AO** | `id char(26) PK`, `parcel_id FK`, `seq smallint`, `inspected_by`, `inspected_name`, `inspected_at`, `note varchar(255) null` | `UNIQUE(parcel_id, seq)` |
| `ret_inspection_lines` **AO** | `inspection_id FK`, `product_key`, `good integer`, `broken integer`, `used integer`, `swapped integer`, `missing integer` | `PK(inspection_id, product_key)`; `CHECK (good>=0 AND broken>=0 AND used>=0 AND swapped>=0 AND missing>=0)` |
| `ret_cases` | `id char(26) PK`, `case_no varchar(20) UNIQUE`, `platform varchar(10)`, `shop varchar(40)`, `order_code varchar(40)`, `condition varchar(12)`, `state varchar(20) CHECK IN('awaiting_video','disputing','succeeded','failed','done')`, `deadline_at tz`, `parcel_id null`, `opened_by`, `opened_at`, `version` | `idx(state, deadline_at)`. **Không có cột người mua** |
| `ret_case_items` | `case_id FK`, `product_key`, `quantity` | `PK(case_id, product_key)` |
| `ret_case_transitions` **AO** | `id bigint`, `case_id FK`, `from_state`, `to_state`, `note`, `actor_id`, `actor_name`, `at` | |

#### StockTake (`stk_`)

| Bảng | Cột | Chỉ mục / ràng buộc |
|---|---|---|
| `stk_rounds` | `id char(26) PK`, `name varchar(80)`, `business_date date`, `cutoff_at tz`, `status varchar(6) CHECK IN('open','closed')`, `opened_by`, `opened_at`, `closed_by null`, `closed_at null`, `combo_freeze json null`, `version` | **`CREATE UNIQUE INDEX stk_one_open_round ON stk_rounds(status) WHERE status = 'open'`** (một đợt mở) |
| `stk_round_areas` | `round_id FK`, `area char(1)` | `PK(round_id, area)` |
| `stk_round_book_snapshots` **AO** | `round_id FK`, `product_key`, `book_qty integer` | `PK(round_id, product_key)`. **Bảng riêng, chỉ `BookSnapshotReader` truy cập** |
| `stk_count_submissions` **AO** | `id char(26) PK`, `round_id FK`, `area char(1)`, `attempt_no smallint`, `counter_id`, `counter_name`, `counted_at tz`, `submitted_at tz`, `client_submission_id char(26)`, `recount_request_id null` | **`UNIQUE(client_submission_id)`**, `UNIQUE(round_id, area, attempt_no)` |
| `stk_count_lines` **AO** | `submission_id FK`, `product_key`, `cartons integer`, `loose integer`, `total integer` | `PK(submission_id, product_key)`; `CHECK (cartons >= 0 AND loose >= 0 AND total >= 0)` |
| `stk_count_combo_lines` **AO** | `submission_id FK`, `combo_key`, `sets integer CHECK(>=0)` | `PK(submission_id, combo_key)` |
| `stk_recount_requests` | `id char(26) PK`, `round_id FK`, `product_key`, `area`, `assignee_id`, `requested_by`, `requested_at`, `status CHECK IN('pending','done','cancelled')`, `result_submission_id null`, `version` | `idx(assignee_id, status)` |
| `stk_movements` | `id char(26) PK`, `round_id FK`, `area`, `product_key`, `quantity integer`, `at tz`, `counterpart_area null`, `pair_id char(26) null`, `reason varchar(120) null`, `actor_id`, `created_at`, `voided_at null`, `voided_by null` | Sửa được duy nhất `voided_*`; audit mỗi lần |
| `stk_variance_notes` **AO** | `id bigint`, `round_id FK`, `product_key`, `reason_key`, `note`, `actor_id`, `actor_name`, `at` | |
| `stk_count_drafts` | `round_id`, `area`, `user_id`, `payload json`, `updated_at` | `PK(round_id, area, user_id)`; **được `DELETE`** (danh sách trắng) |

#### Audit (`aud_`)

| Bảng | Cột | Chỉ mục / ràng buộc |
|---|---|---|
| `aud_entries` **AO** | `id bigint identity PK`, `occurred_at tz(6)`, `category varchar(8) CHECK IN('data','security','access','system')`, `module varchar(24)`, `object_type varchar(40)`, `object_id varchar(64)`, `object_label varchar(160)`, `action varchar(40)`, `field varchar(60) null`, `old_value text null`, `new_value text null`, `reason varchar(500) null`, `actor_id char(26) null`, `actor_name varchar(80)`, `actor_role varchar(40) null`, `actor_type varchar(8) CHECK IN('user','system','token')`, `request_id char(26)`, `ip_address varchar(45) null` (chỉ khi `category='security'`), `business_date date null`, `context json null`, `prev_hash char(64)`, `row_hash char(64) UNIQUE` | `(occurred_at)`, `(module, object_type, object_id)`, `(actor_id, occurred_at)`, `(category, occurred_at)`, `(request_id)` |
| `aud_chain_head` | `id smallint PK CHECK(id=1)`, `last_entry_id bigint`, `last_hash char(64)` | |
| `aud_anchors` **AO** | `id bigint`, `anchored_at`, `last_entry_id`, `last_hash`, `exported_to varchar(120) null` | |
| `aud_integrity_runs` **AO** | `id bigint`, `started_at`, `finished_at`, `ok boolean`, `summary json` | |

### 5.3 Quy tắc khoá ngoại giữa module (quyết định)

**Không có khoá ngoại ở cấp database giữa các module.** Tham chiếu liên module (`product_key`, `actor_id`, `tracking_code`, `session_code` ở Returns/StockTake…) là **tham chiếu mềm** (chuỗi khoá/ULID), được bảo vệ ba lớp:

1. **Lúc ghi**: handler kiểm tra qua Contract của module chủ (`ProductCatalog::require`, `ShipmentRegistry::find`), nên không ghi được tham chiếu mồ côi.
2. **Không ai xoá**: khoá chủ (`cat_products.key`, `idn_users.id`) không bao giờ bị xoá (không có use case xoá; role runtime không có `DELETE`), nên tham chiếu không thể "mồ côi sau".
3. **Lúc nghỉ**: mỗi module đăng ký `IntegrityCheck` quét mồ côi (`inventory.orphan_products`, `returns.orphan_tracking_codes`…), chạy mỗi đêm và ở trang "Sức khoẻ hệ thống".

Lý do chọn: giữ module tách được (có thể dời sang DB riêng), tránh ràng buộc thứ tự migration giữa module, tránh khoá chéo bảng khi sửa danh mục. Khoá ngoại **bắt buộc** cho mọi quan hệ trong cùng module (`ON DELETE RESTRICT`, `ON UPDATE RESTRICT`). Ngoại lệ duy nhất là các trigger "phòng thủ lớp hai" ở 5.5 (đọc `ord_day_locks` từ trigger của `inv_ledger_entries`), được ghi tên trong một sổ đăng ký `DbGuards` duy nhất và có test.

### 5.4 Di động SQLite (dev/test) và PostgreSQL 16 (production)

| Chủ đề | SQLite | PostgreSQL 16 | Cách xử lý chung |
|---|---|---|---|
| Boolean | `integer 0/1` | `boolean` | Schema builder `boolean`; điều kiện `CHECK` chỉ so sánh với `true/false` qua helper |
| JSON | `text` | `jsonb` | Schema builder `json`; không toán tử JSON trong truy vấn |
| Thời gian | chuỗi ISO UTC | `timestamptz` | `timestampTz`; luôn UTC; so sánh bằng tham số, không hàm ngày của DB |
| Chỉ mục duy nhất từng phần | hỗ trợ `WHERE` | hỗ trợ `WHERE` | Helper `Portable::partialUnique(table, columns, where)` (SQL thô, nằm trong danh sách trắng `#[AllowRawSql]`) |
| `CHECK` | hỗ trợ | hỗ trợ | Viết bằng cú pháp chung (`IN`, `IS NULL OR`, so sánh) |
| Trigger chỉ-thêm | `RAISE(ABORT, …)` | hàm `plpgsql` + trigger | `Portable::appendOnly(table)` chọn theo `DB::getDriverName()` (5.5) |
| Khoá hàng | không có (ghi tuần tự) | `SELECT … FOR UPDATE/SHARE` | `Portable::rowLock(query, mode)`: PG thêm khoá, SQLite bỏ qua. Cấu hình sqlite `transaction_mode = IMMEDIATE` để tránh nâng cấp khoá giữa chừng (giá trị mặc định hiện tại trong `config/database.php` là `DEFERRED`, cần đổi) |
| Khoá ngoại | bật (`foreign_key_constraints = true`) | bật | Cả hai bật; CI kiểm `PRAGMA foreign_keys` |
| Tên tìm kiếm | `LIKE` trên `search_text` | `LIKE` trên `search_text` | Không dùng `ILIKE`, `citext`, `unaccent` |
| Duy nhất không phân biệt hoa/thường | không có | `citext`/chỉ mục hàm | Lưu cột đã chuẩn hoá (`username` chữ thường, `tracking_code` in hoa) rồi `UNIQUE` thường |
| Sắp xếp tiếng Việt | theo byte | theo collation | Sắp xếp danh sách nhỏ trong PHP (`Collator` nếu có `intl`, không thì theo `search_text`) |
| Số nguyên tự tăng | `INTEGER PRIMARY KEY AUTOINCREMENT` | `GENERATED ALWAYS AS IDENTITY` | `bigIncrements`; **không giả định liền mạch** (có lỗ khi rollback) |
| Vai trò/quyền DB | không có | `REVOKE/GRANT` | Chỉ PG; `sf:db:verify-guards` bỏ qua phần này ở SQLite và nói rõ |

**Hai bộ kiểm thử bắt buộc**: bộ unit chạy trên SQLite in-memory (nhanh), bộ `Integration` chạy trên **cả hai driver** (CI có dịch vụ PostgreSQL 16). Bộ này gồm: chỉ-thêm (UPDATE/DELETE bị từ chối), khoá ngày ở trigger, chỉ mục duy nhất từng phần, chuỗi băm, đồng thời (hai tiến trình xác nhận cùng phiên).

### 5.5 Các "DB guard" (phòng thủ ở cấp database)

**Sổ đăng ký** `SharedKernel\Infrastructure\Database\DbGuardRegistry`: `APPEND_ONLY_TABLES` (mọi bảng đánh dấu AO ở 5.2), `DELETE_ALLOWLIST`, `CROSS_MODULE_GUARDS`. Migration của từng module gọi `Portable::appendOnly('inv_ledger_entries')`; guard liên module được cài ở migration cuối cùng `2026_12_01_900000_install_cross_module_guards`.

PostgreSQL:

```sql
CREATE FUNCTION sf_forbid_mutation() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
  RAISE EXCEPTION 'APPEND_ONLY: % on % is forbidden', TG_OP, TG_TABLE_NAME USING ERRCODE = 'P0001';
END $$;

CREATE TRIGGER inv_ledger_entries_no_mutation BEFORE UPDATE OR DELETE ON inv_ledger_entries
  FOR EACH ROW EXECUTE FUNCTION sf_forbid_mutation();
CREATE TRIGGER inv_ledger_entries_no_truncate BEFORE TRUNCATE ON inv_ledger_entries
  FOR EACH STATEMENT EXECUTE FUNCTION sf_forbid_mutation();

CREATE FUNCTION sf_ledger_day_lock() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
  IF NEW.after_close = false AND EXISTS (
      SELECT 1 FROM ord_day_locks WHERE business_date = NEW.business_date AND state = 'closed') THEN
    RAISE EXCEPTION 'DAY_LOCKED: %', NEW.business_date USING ERRCODE = 'P0001';
  END IF;
  RETURN NEW;
END $$;
CREATE TRIGGER inv_ledger_entries_day_lock BEFORE INSERT ON inv_ledger_entries
  FOR EACH ROW EXECUTE FUNCTION sf_ledger_day_lock();
```

SQLite:

```sql
CREATE TRIGGER inv_ledger_entries_no_update BEFORE UPDATE ON inv_ledger_entries
BEGIN SELECT RAISE(ABORT, 'APPEND_ONLY: UPDATE on inv_ledger_entries'); END;
CREATE TRIGGER inv_ledger_entries_no_delete BEFORE DELETE ON inv_ledger_entries
BEGIN SELECT RAISE(ABORT, 'APPEND_ONLY: DELETE on inv_ledger_entries'); END;
CREATE TRIGGER inv_ledger_entries_day_lock BEFORE INSERT ON inv_ledger_entries
WHEN NEW.after_close = 0 AND EXISTS (SELECT 1 FROM ord_day_locks
     WHERE business_date = NEW.business_date AND state = 'closed')
BEGIN SELECT RAISE(ABORT, 'DAY_LOCKED'); END;
```

Thêm: trigger trên `stk_count_submissions`/`stk_count_lines` từ chối `INSERT` khi `stk_rounds.status <> 'open'` (đóng băng đợt đã chốt); trigger trên `ord_day_locks` từ chối `DELETE`.

`sf:db:verify-guards` (chạy ở CI, ở khởi động container production, ở trang "Sức khoẻ hệ thống"): đọc `sqlite_master`/`pg_trigger` và `information_schema.role_table_grants`, so với `DbGuardRegistry`; thiếu bất kỳ guard nào thì thất bại.

### 5.6 Vai trò database (PostgreSQL production)

| Role | Quyền | Dùng bởi |
|---|---|---|
| `stockforest_owner` | Sở hữu schema, DDL | Chỉ `sf:migrate` (job triển khai) và `sf:demo:reset`; **không** có trong môi trường web |
| `stockforest_app` | `SELECT, INSERT, UPDATE` trên bảng thường; chỉ `SELECT, INSERT` trên bảng AO; `DELETE` chỉ trên `DELETE_ALLOWLIST`; không `TRUNCATE`, không DDL, không `CREATE` | Web, queue, scheduler |
| `stockforest_readonly` | `SELECT` | BI, đối soát |
| `stockforest_backup` | `SELECT` (hoặc `pg_read_all_data`) | Sao lưu |

`DELETE_ALLOWLIST`: `stk_count_drafts`, `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `notifications`. Mọi thay đổi danh sách này là thay đổi bảo mật, cần review và test.

---

## 6. Vai trò, quyền, quy tắc không tự duyệt

### 6.1 Vai trò

| Role key | Tên | Hệ thống | 2FA | Ghi chú |
|---|---|---|---|---|
| `admin` | Admin | Có | **Bắt buộc** | Bản nháp có hai tài khoản: `admin`, `admin2` (SPEC 1) |
| `staff` | NV Kho | Có | Tuỳ chọn trong demo, bắt buộc bằng cấu hình `stockforest.security.require_two_factor_for_all` ở production | `nvkho1`, `nvkho2` |
| (mở rộng) | tuỳ ý | Không | tuỳ | Admin tạo vai mới trên màn "Tài khoản và quyền" bằng cách chọn quyền từ danh mục. Ví dụ `warehouse_lead` (thêm duyệt điều chỉnh), `viewer` (chỉ xem báo cáo) |

Mỗi người dùng có **đúng một** vai trò (cột `role_key`): đơn giản hoá audit và ma trận. Nếu sau này cần nhiều vai, đổi sang bảng nối mà không đổi `Permission`.

### 6.2 Nơi cưỡng chế (lớp phòng thủ)

| Lớp | Cơ chế | Ghi chú |
|---|---|---|
| 1. Pipeline | `#[RequiresPermission]` + `Authorizer::authorize` trước mọi handler | **Lớp chính.** Test A8 bắt buộc mọi command/query có thuộc tính |
| 2. Quy tắc miền | `SelfApprovalForbidden`, `LastAdminGuard`, `DayLocked`, máy trạng thái | Đúng ngay cả khi ai đó gọi handler trực tiếp |
| 3. Truy vấn có người xem | `visibleTo(Actor)` ở repository đọc | Chống IDOR và rò đếm mù |
| 4. DB | `CHECK (decided_by <> proposer_id)`, trigger chỉ-thêm, trigger khoá ngày, grant | Chống lỗi ứng dụng |
| 5. Filament | `canAccess()`, `visible()` dùng cùng vị từ `Gate`→`Authorizer` | Chỉ để trải nghiệm; **không** được coi là kiểm soát. Panel bật `->strictAuthorization()` |
| 6. API | middleware `auth.token:{ability}` | Token có `abilities` ⊂ danh mục quyền |

### 6.3 Danh mục quyền (37 quyền, nguồn duy nhất: enum `Permission`)

Cột "Nháp" là khoá cũ trong `Quyen::BANG`. Mặc định: **A** = Admin, **S** = NV Kho. `(*)` = yêu cầu xác thực lại.

| Quyền | Nháp | A | S | Use case được bảo vệ |
|---|---|---|---|---|
| `identity.users.manage` | `tai_khoan` | ✓ (*) | | `CreateUser`, `UpdateUser`, `AssignRole`, `LockUser`, `UnlockUser`, `ResetUserPassword`, `ListUsers`, `GetPermissionMatrix` |
| `identity.roles.manage` | `tai_khoan` | ✓ (*) | | `CreateRole`, `UpdateRolePermissions` |
| `identity.users.reset_two_factor` | (mới) | ✓ (*) | | `ResetUserTwoFactor` |
| `identity.api_tokens.manage` | (mới) | ✓ (*) | | `IssueApiToken`, `RevokeApiToken`, `ListApiTokens` |
| `catalog.products.manage` | `san_pham` | ✓ | | `CreateProduct`, `UpdateProduct`, `Deactivate/ReactivateProduct`, `ListProducts`, `GetProduct` |
| `catalog.combos.manage` | `san_pham` | ✓ | | `DefineCombo`, `UpdateCombo`, `ListCombos` |
| `catalog.settings.manage` | (mới) | ✓ | | `AssignProductsToArea`, `UpsertCarrier`, `UpsertGiftRule`, `SetCartonSpec`, `ListAreas`, `ListCarriers`, `ListGiftRules` |
| `inventory.ledger.view` | `xem_don` (một phần) | ✓ | ✓ | `ListLedger`, `GetLedgerEntry`, `ListAdjustmentRequests` (lọc theo người xem) |
| `inventory.ledger.write` | `ghi_so` | ✓ | ✓ | `RecordLedgerEntry`, `RecordTransfer`, `CompleteTransfer`, `ListIncompleteTransfers` |
| `inventory.ledger.write_after_close` | `ghi_sau_chot` | ✓ (*) | | Ghi vào ngày đã chốt kèm lý do; `RecordOpeningBaseline`; duyệt tại ngày đã chốt |
| `inventory.stock.view` | `xem_ton` | ✓ | | `GetStockOnHand`, `StockQuery::balances` |
| `inventory.adjustment.propose` | `de_xuat` | ✓ | ✓ | `ProposeAdjustment`, `WithdrawAdjustment` |
| `inventory.adjustment.approve` | `duyet_de_xuat` | ✓ (*) | | `ApproveAdjustment`, `RejectAdjustment`, `PreviewAdjustment` |
| `inventory.adjustment.view_all` | (mới, tách từ bộ lọc) | ✓ | | Thấy mọi đề xuất và dòng điều chỉnh đang niêm phong |
| `orders.view` | `xem_don` | ✓ | ✓ | `ListPrintSessions`, `GetPrintSession`, `GetSlip`, `GetDailyStatistics`, `ListShipments`, `GetReconciliation*`, `GetDayLock*`, `PreviewConfirmExport` |
| `orders.ingest_session` | `nhan_phien` | ✓ | ✓ | `ReceiveSessionFromSkill` (cũng là ability của token skill), `CreateSessionFromFile` |
| `orders.confirm_export` | `xac_nhan_xuat` | ✓ | ✓ | `ConfirmExport` |
| `orders.supplement.add` | `xac_nhan_xuat` | ✓ | ✓ | `AddSupplementaryItems`, `DraftSupplementaryExport`, `PostSupplementaryExport`, `CancelSupplementaryExport` |
| `orders.cancel_confirmation` | `huy_xac_nhan` | ✓ (*) | | `CancelConfirmation` |
| `orders.tracking.manage` | `dan_ma` | ✓ | ✓ | `PasteTrackingCodes`, `MarkShipment` |
| `orders.reconcile` | `doi_chieu` | ✓ | ✓ | `UploadSaleworkExcel`, `AnnotateMismatch` |
| `orders.correct_from_excel` | `sua_theo_excel` | ✓ (*) | | `CorrectSlipFromExcel` |
| `orders.day.close` | `chot_ngay` | ✓ | | `CloseDay` |
| `orders.day.reopen` | `mo_khoa_ngay` | ✓ (*) | | `ReopenDay` |
| `returns.handle` | `hang_hoan` | ✓ | ✓ | `ScanHandover`, `ReportReturning`, `ScanParcelArrival`, `InspectParcels`, các query của màn |
| `returns.cases.manage` | `sua_ho_so` | ✓ | | `OpenReturnCase`, `UpdateReturnCase`, `TransitionReturnCase` |
| `stocktake.count` | `dem_kho` | ✓ | ✓ | `SubmitAreaCount`, `SaveCountDraft`, `RecordCountMovement`, `SubmitRecount`, `GetCountSheet`, `ListMyRecounts` |
| `stocktake.variance.view` | `xem_chenh` | ✓ | | `GetVarianceTable`, `GetVarianceDetail`, `GetCloseConditions` |
| `stocktake.round.manage` | `quan_ly_dot` | ✓ (*) | | `OpenStockTakeRound`, `RequestRecount`, `AnnotateVariance`, `ProposeAdjustmentFromVariance`, `CloseStockTakeRound` |
| `reporting.today.view` | (mới) | ✓ | ✓ | `GetTodayDashboard` (nội dung lọc theo quyền nguồn) |
| `reporting.monthly.view` | `xem_bao_cao` | ✓ | | `GetMonthlyReport` |
| `reporting.export` | (mới) | ✓ | | `ExportMonthlyReport` |
| `audit.history.view` | `xem_lich_su` | ✓ | | `SearchAuditTrail` |
| `audit.security.view` | (mới) | ✓ | | `ListSecurityEvents` |
| `system.health.view` | (mới) | ✓ | | `GetSystemHealth` |
| `system.integrity.run` | (mới) | ✓ | | `VerifyAuditChain`, `RunIntegrityChecks` |
| `system.demo.tools` | (mới) | ✓ (chỉ demo) | | `SimulateSkillSend`, `FillSampleCounts`, `ResetDemoData`, `SwitchDemoUser` |

Bản nháp có hai khoá **cố ý bị bỏ**: `sua_de_so` (sửa đè/xoá dòng sổ: chưa bao giờ ai có quyền) và `tu_duyet` (tự duyệt: chưa bao giờ ai có quyền). Chúng không còn là quyền mà là **bất biến**: không có use case nào làm việc đó, và test kiến trúc A6 đảm bảo không bao giờ có.

Quyền "mở rộng được": một vai mới chỉ là một tập con của enum này; thêm tính năng mới = thêm một phần tử enum + lời gọi `#[RequiresPermission]` + dòng trong `DefaultRoleMatrix`; test hoàn chỉnh (A17) buộc có nhãn tiếng Việt.

### 6.4 Quy tắc không tự duyệt và quy tắc khoá

| Quy tắc | Cưỡng chế |
|---|---|
| **Không tự duyệt điều chỉnh** (SPEC 1) | (a) miền: `AdjustmentRequest::approve(Actor $approver)` ném `SelfApprovalForbidden` khi `approver->id == proposerId` (so **id người dùng**, không so vai trò); (b) DB: `CHECK (decided_by IS NULL OR decided_by <> proposer_id)`; (c) UI: ẩn nút Duyệt trên đề xuất của mình; (d) test `AdjustmentApprovalTest::test_admin_cannot_approve_own_proposal`, `test_admin2_can_approve_admin_proposal` |
| Nhân viên không bao giờ gỡ được khoá ngày | `orders.day.reopen` không có trong vai `staff`; `ReopenDay` là command duy nhất ghi `state='open'`; không có đường nào khác (test A6b: không lớp nào ngoài `DayLockRepository` ghi `ord_day_locks`) |
| Ngày khoá từ chối mọi ghi của **cả hai** vai (SPEC 6) | `ConcernsBusinessDate` trong pipeline; chế độ `Strict` cho phiên in, đối chiếu, vận đơn, bổ sung, hủy xác nhận, dán mã |
| Dòng sổ lùi ngày vào ngày đã khoá: nhân viên bị từ chối; Admin chỉ khi có lý do, dòng gắn cờ `after_close` | `DayLockMode::AllowAfterClose` + quyền `inventory.ledger.write_after_close` + trigger chấp nhận khi `after_close = true` |
| Không khoá/hạ vai Admin cuối cùng; không tự khoá mình | `LastAdminGuard`, `UserAccount::lock()` |
| Chỉ Admin `Hủy xác nhận`, bắt buộc lý do, không xoá (chỉ thêm dòng đảo) | `orders.cancel_confirmation` + `ReversalPlanner` |
| Chỉ Admin sửa hồ sơ trả hàng; cả hai vai quét và kiểm | `returns.cases.manage` vs `returns.handle` |
| Nhân viên chỉ thấy đề xuất của mình | `AdjustmentVisibilityPolicy` ở truy vấn SQL (7.2.6) |
| Nhân viên không bao giờ thấy tồn sổ/chênh | không có `inventory.stock.view`/`stocktake.variance.view`; DTO màn đếm không có trường |

### 6.5 Xác thực lại (step-up)

Thao tác đánh dấu `(*)` bật hộp xác nhận "Nhập mật khẩu hoặc mã 2FA" nếu lần xác thực gần nhất quá 15 phút. Mốc lưu trong session (`recent_auth_at`), không tin client. Mỗi lần xác thực lại và mỗi lần thất bại ghi sự kiện bảo mật. Giới hạn 5 lần/phút.

---

## 7. Toàn vẹn dữ liệu

### 7.1 Chiến lược kiểm toán (audit)

**Nguyên tắc**: mỗi thay đổi của mỗi trường là một dòng, trả lời đủ "ai, lúc nào, đối tượng nào, trường nào, cũ, mới, vì sao", đúng với bảng "Lịch sử sửa" (SPEC 18). Dòng audit nằm **trong cùng transaction** với thay đổi nên không thể có thay đổi mà thiếu vết, hoặc vết mà thiếu thay đổi.

| Thuộc tính | Cột `aud_entries` | Nguồn |
|---|---|---|
| Lúc nào | `occurred_at` | `Clock::now()` của chính lệnh (một lệnh dùng **một** mốc cho mọi dòng) |
| Ai | `actor_id`, `actor_name`, `actor_role`, `actor_type` | `CurrentActor` (người dùng, hệ thống, hoặc token API) |
| Đối tượng | `module`, `object_type`, `object_id`, `object_label` | Aggregate khai báo qua `AuditSubject` (ví dụ `Orders`, `print_session`, `2711-P1`, "Phiên 2711-P1") |
| Hành động | `action` | Động từ cố định, `snake_case` (`confirm_export`, `reverse_entry`, `approve_adjustment`, `close_day`…) |
| Trường, cũ, mới | `field`, `old_value`, `new_value` | `FieldChange` do aggregate trả về từ phương thức đổi trạng thái (một dòng/trường). Giá trị là chuỗi chuẩn hoá (số, `Y-m-d H:i`, khoá enum), không lưu đối tượng |
| Vì sao | `reason` | Lý do người dùng nhập (bắt buộc ở thao tác nhạy cảm) |
| Truy vết yêu cầu | `request_id`, `context` | Liên kết với log ứng dụng; `context` chứa id dòng sổ sinh ra, số dòng đảo… |
| Ngày nghiệp vụ | `business_date` | Cho phép lọc "mọi thao tác chạm ngày 26/11" |

**Danh mục bắt buộc phải có audit**: mọi command `#[Mutating]`; sự kiện bảo mật (đăng nhập thành công/thất bại, khoá tạm, đổi mật khẩu, bật/tắt/đặt lại 2FA, xác thực lại, bị từ chối quyền, đổi vai trò/ma trận quyền, cấp/thu hồi token, chuyển người dùng demo); và **các lần đọc nhạy cảm** (category `access`): mở tab Tồn kho, mở Bảng chênh, xuất báo cáo CSV, xem Nhật ký bảo mật.

**Ngoại lệ có chủ ý** (khai báo `#[Mutating(auditExemption: '…')]`, test A8 liệt kê và đếm, hiện ở review): chỉ `SaveCountDraft` (bản nháp riêng tư tự lưu của chính người đếm; bản nộp thì có audit).

**Cơ chế "audit hoặc rollback"**: bước `AuditCompleteness` của pipeline đọc `AuditTrail::entriesInCurrentTransaction()` sau handler. Command `#[Mutating]` không có ngoại lệ mà đếm = 0 thì ném `AuditMissing` và **rollback** (cả ở production, không phải chỉ test). Điều này biến "quên ghi audit" thành lỗi bắt được ngay ở test chức năng đầu tiên.

**Sự kiện bảo mật ngoài transaction**: đăng nhập thất bại và bị từ chối quyền xảy ra *trước* khi có transaction (hoặc transaction đã rollback), nên `recordSecurityEvent` tự mở transaction ngắn riêng. Từ chối do quy tắc miền giữa chừng (ví dụ `DayLocked`) được ghi **sau** rollback bởi `UnitOfWork` (khối `catch` ghi `denied`).

**Chuỗi băm**: `row_hash = sha256(prev_hash || canonical_json(row_không_gồm_hash))`; JSON chuẩn hoá bằng khoá sắp xếp, `JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES`, thời gian dạng `Y-m-d\TH:i:s.u\Z`. Đầu chuỗi nằm ở `aud_chain_head`, cập nhật compare-and-swap (`UPDATE … WHERE last_entry_id = :expected`); đụng độ thì thử lại trong cùng transaction. Hằng giờ `AnchorAuditChain` ghi `(last_entry_id, last_hash)` vào `aud_anchors` và vào kênh log `anchor` (đẩy ra ngoài máy: file chỉ-ghi, hoặc email cho chủ tiệm). `VerifyAuditChain` quét lại toàn chuỗi (hoặc đoạn) và so với neo.

**Giữ lại**: không xoá. Từ tháng 24 trở đi (P2) PostgreSQL phân vùng theo tháng, vẫn chỉ-thêm.

**Dữ liệu mẫu**: các dòng audit của "thế giới demo" sinh từ chính các use case chạy trong seeder (mục 12), nên khớp tự nhiên với bản ghi (SPEC 18, "Seed entries match seed records").

### 7.2 Sổ kho chỉ-thêm

#### 7.2.1 Bảy lớp bảo vệ

| Lớp | Cơ chế | Ngăn điều gì |
|---|---|---|
| L1 Kiểu | `LedgerEntry` là `final readonly`, không có phương thức đổi trạng thái; chỉ `LedgerPostingService` dựng được | Lập trình viên vô tình sửa trong miền |
| L2 Repository | `LedgerEntryRepository` chỉ có `append`, `find…`, `sum…`; **không** có `save/update/delete` | Use case sửa sổ |
| L3 Eloquent | `LedgerEntryRecord` không có `$fillable`; `updating`, `deleting`, `saving` (khi `exists`) ném `AppendOnlyViolation`; bảng chỉ truy cập bởi `LedgerEntryStore` (test A6, A7) | Đi vòng bằng model |
| L4 Trigger DB | `BEFORE UPDATE/DELETE` (và `TRUNCATE` ở PG) ném `APPEND_ONLY` | SQL thô, tinh chỉnh bằng tay, tool quản trị |
| L5 Quyền DB | `REVOKE UPDATE, DELETE, TRUNCATE` cho `stockforest_app` | Lỗi trigger bị `DROP`/`DISABLE` bởi tài khoản ứng dụng |
| L6 Chuỗi băm | `prev_hash/row_hash` mỗi dòng và `inv_chain_head`; `sf:ledger:verify` và `IntegrityCheck inventory.ledger_chain` | Sửa lén bởi người có quyền DBA (phát hiện, không ngăn) |
| L7 Neo ngoài | `aud_anchors` + kênh log `anchor` đẩy đầu chuỗi ra ngoài hằng giờ | DBA tính lại toàn chuỗi băm |

L1 đến L3 là "guarded repository"; L4 đến L5 là cưỡng chế ở DB (yêu cầu của đề bài: "triggers or guarded repository"); L6 đến L7 chuyển bảo đảm từ "ngăn" sang "phát hiện được ngay cả khi mọi lớp trước bị phá".

#### 7.2.2 Quy tắc từng loại dòng

| Loại | Dấu `delta` | Ghi tay | Sinh bởi | Lý do bắt buộc | Khu |
|---|---|---|---|---|---|
| `OrderExport` (Xuất đơn) | − | Không | `ConfirmExport`, `PostSupplementaryExport` (hỏa tốc, ngoài sàn) | Không (`Phiên …`) | Khu A |
| `Receipt` (Nhập hàng) | + | Có | `RecordLedgerEntry` | Không | `to_area` bắt buộc |
| `ReturnRestock` (Hàng hoàn) | + | Có | `InspectParcels`, `RecordLedgerEntry` | Không | `to_area` (mặc định A) |
| `Transfer` (Chuyển khu) | ± (hai chân) | Có | `RecordTransfer` | Không | `from_area` + `to_area` |
| `SupplementGift` (Quà bổ sung) | − | Có | `PostSupplementaryExport`, `RecordLedgerEntry` | **Có** | `from_area` |
| `MakeUp` (Bù hàng) | − | Có | như trên | **Có** | `from_area` |
| `Sample` (Mẫu/KOC/live) | − | Có | `RecordLedgerEntry` | **Có** | `from_area` |
| `MarketplaceInbound` (Gửi kho Shopee) | − | Có | `RecordLedgerEntry` | Không | `from_area` |
| `Damage` (Hỏng/bể) | − | Có | `RecordLedgerEntry` | **Có** | `from_area` |
| `Adjustment` (Điều chỉnh) | ± | **Không** | chỉ `ApproveAdjustment` | **Có** | `from_area` hoặc `to_area` |

Ánh xạ lý do bổ sung → loại (SPEC 4): `Gift` → `SupplementGift`; `MakeUp` → `MakeUp`; `Express`, `OffPlatform` → `OrderExport`. Sản phẩm `deductsStock = false` bị bỏ qua.

#### 7.2.3 Sửa sai: không bao giờ xoá hay sửa đè

- **Đảo**: dòng mới có `delta` ngược dấu, `reverses_entry_id` trỏ dòng gốc, `origin` giống dòng gốc, khoá `rev:{origin}:{revision}:{entryId}`. Một dòng chỉ bị đảo **một lần** (test: `ReversalPlanner` bỏ qua dòng đã có dòng đảo; khoá duy nhất bảo đảm ở DB).
- **Sửa số lượng**: đảo + dòng đúng (hai dòng) hoặc một dòng `Adjustment` thông qua đề xuất duyệt. Không "sửa tại chỗ".
- **Hủy xác nhận** phiếu xuất: đảo mọi dòng còn hiệu lực của phiên và của phiếu bổ sung `Posted` thuộc phiên; phiên quay về `AwaitingConfirmation` và `confirmationRevision + 1` (khoá idempotency của lần xác nhận sau khác lần trước).
- **Lịch sử không đổi**: màn "Sổ kho" hiện cả dòng gốc, dòng đảo và liên kết giữa chúng.

#### 7.2.4 Công thức tồn (hàm duy nhất, `StockBalanceCalculator`)

Không bao giờ lưu tồn. Cho một sản phẩm `p`:

- `watermark W` của một **mốc** (`inv_baseline_sets`) là `max(id)` của sổ tại lúc mốc được tạo. Dòng có `id ≤ W` là **lịch sử đã nằm trong mốc**; dòng `id > W` là **sau mốc**. Dùng `id`, không dùng ngày, nên dòng nhập lùi ngày sau khi có mốc vẫn được tính đúng một lần.
- `balanceAt(p, T)` (tồn hệ thống biết tại thời điểm `T`, theo `recorded_at`): lấy mốc `B` mới nhất có `as_of ≤ T`; kết quả = `B.qty(p) + Σ delta` của dòng `id > B.W`, `type ≠ Transfer`, `recorded_at ≤ T`. Nếu `T` sớm hơn mọi mốc: lấy mốc đầu tiên `B0`, kết quả = `B0.qty(p) − Σ delta` của dòng `id ≤ B0.W`, `type ≠ Transfer`, `recorded_at > T` (tính ngược, tồn đầu tháng).
- `balanceOn(p, D)` (tồn cuối ngày nghiệp vụ `D`, theo `business_date`): cùng công thức nhưng thay điều kiện `recorded_at` bằng `business_date ≤ D` (cho báo cáo kỳ: nhập, xuất, tồn đầu, tồn cuối cùng một hệ quy chiếu, nên `tồn cuối = tồn đầu + Σ biến động`).
- Dòng `Transfer` **không** vào tổng (chuyển khu không đổi tổng tồn); lượt chuyển thiếu một đầu vì thế **không làm đổi tồn** (đúng SPEC 14: "không được đổi ảnh chụp 25/11"), nhưng bị bắt bởi `incompleteTransfers()` và chặn chốt đợt.
- Chưa có mốc nào: `GetStockOnHand` báo "Chưa có mốc tồn" và từ chối hiển thị số (tránh số sai lặng lẽ). Go-live bắt buộc ghi một mốc (`RecordOpeningBaseline`).
- Tồn **hiện tại** = `balanceAt(p, now)`; báo cáo tháng gọi `balanceOn`. Hai hàm trùng nhau với kỳ kết thúc hôm nay (không có dòng tương lai). Test `ReportClosingEqualsLiveStockTest` khẳng định điều đó trên dữ liệu demo.
- **Tồn âm**: `warnings[]` trong `LedgerPostingResult`, hiển thị cảnh báo, **không chặn** (SPEC 12).

#### 7.2.5 Chuyển khu

`RecordTransfer` luôn sinh **hai dòng** cùng `transfer_group` trong một batch nguyên tử: chân đi (`delta = −n`, `from_area`) và chân đến (`delta = +n`, `to_area`). Lượt chuyển thiếu một đầu (như Xịt 40ml D → A ở demo) chỉ xuất hiện ở dữ liệu nạp lịch sử hoặc seed; use case `CompleteTransfer` bù chân thiếu bằng dòng mới (không sửa dòng cũ).

#### 7.2.6 Đếm mù trong sổ: ai thấy dòng nào

`LedgerReader::page(filter, Actor)` áp bộ lọc ở SQL:

- Với người **không** có `inventory.adjustment.view_all` (nhân viên): dòng `type = adjustment` chỉ hiện nếu tồn tại `inv_adjustment_requests` có `ledger_entry_id = dòng` và (`proposer_id = actor` **hoặc** `seal_key IS NULL` **hoặc** `seal_released_at IS NOT NULL`). Nghĩa là: đề xuất của mình, và các dòng điều chỉnh đã được duyệt của **đợt đã chốt** (đã nhả niêm phong).
- `ListAdjustmentRequests` cho nhân viên: `WHERE proposer_id = :actor` (mọi trạng thái). Đề xuất chờ/bị từ chối của người khác **không bao giờ** trả về, kể cả khi truyền id trực tiếp (`find` cũng đi qua `visibleTo`).
- Nhãn "huy hiệu", số "chờ duyệt" chỉ tính trên tập đã lọc (`Hôm nay`, thanh bên).

#### 7.2.7 Đồng thời khi ghi sổ

Ghi một lô: (1) `inv_chain_head` cập nhật compare-and-swap trong transaction (tuần tự hoá các lô ghi; khối lượng nhỏ nên chấp nhận được, R1), (2) `INSERT` từng dòng với `prev_hash` nối tiếp, (3) cập nhật đầu chuỗi. Hai transaction cùng ghi: một bên chờ khoá hàng `inv_chain_head` (PostgreSQL) hoặc khoá ghi (SQLite `IMMEDIATE`) và không bao giờ tạo hai dòng cùng `prev_hash` (ràng buộc `UNIQUE(row_hash)` và CAS đảm bảo).

### 7.3 Khoá ngày (day lock)

**Mô hình**: `DayLock` theo `business_date`; trạng thái `Open` (mặc định, không có hàng) hoặc `Closed`. Mỗi lần chốt/mở sinh một `DayLockEvent` chỉ-thêm (ai, lúc nào, lý do).

**Bảng hiệu lực** (cả hai vai, SPEC 6):

| Thao tác chạm ngày D đã `Closed` | NV Kho | Admin |
|---|---|---|
| Nhận phiên từ skill, lập từ file, xác nhận xuất, thêm hàng bổ sung, hủy xác nhận, dán mã, đánh dấu mã, nạp Excel, ghi lý do đối chiếu, sửa theo Excel | **Từ chối** (`DayLocked`) | **Từ chối** (phải mở khoá trước) |
| Ghi dòng sổ có `business_date = D` | Từ chối | Cho phép **chỉ khi** có lý do; dòng gắn `after_close = true` và hiện nhãn "ghi sau chốt" |
| Duyệt đề xuất điều chỉnh có ngày ghi D | Không có quyền duyệt | Như dòng trên (cần lý do) |
| Kiểm hàng hoàn, quét bàn giao, nhận kiện (ngày sự kiện = hôm nay) | Cho phép (ngày sự kiện không bị khoá) | Cho phép |
| Mở khoá ngày D | **Không có quyền** | `ReopenDay`: lý do bắt buộc, xác thực lại |
| Chốt ngày D | Không có quyền | `CloseDay`: checklist phải đạt |

**Gắn vào pipeline**: command có ngày nghiệp vụ implement `ConcernsBusinessDate`; bước `DayLock` của pipeline gọi `DayLockGuard::assertWritable(date, mode, reason)` **trước** khi mở transaction nghiệp vụ, rồi giữ khoá hàng chia sẻ (`FOR SHARE` ở PG) lên `ord_day_locks` đến hết transaction, nên `CloseDay` (khoá `FOR UPDATE`) không thể chen vào giữa một lần ghi đang chạy. Lệnh có nhiều ngày (batch ghi vào hai ngày) khai báo mọi ngày qua `businessDates()`.

**Checklist chốt ngày** (`DayCloseChecklist`, mỗi mục có đường dẫn sửa): (1) mọi phiên của ngày đã `Confirmed`; (2) không còn phiếu xuất bổ sung `Draft` của ngày; (3) có file Excel đã nạp, mọi dòng lệch đã có lý do hoặc đã sửa; (4) số đơn khớp mã vận đơn từng kênh hoặc có lý do.

**Phòng thủ lớp hai**: trigger `inv_ledger_entries_day_lock` (5.5) từ chối `INSERT` có `after_close = false` vào ngày đã khoá, kể cả khi ứng dụng có lỗi. Đây là cạnh liên module duy nhất ở cấp DB và được ghi trong `CROSS_MODULE_GUARDS`.

### 7.4 Thời gian và ngày nghiệp vụ

- Mọi mốc từ `Clock`. Test A5 cấm `now()`, `Carbon::now`, `time()`, `date()`, `new DateTime` ngoài SharedKernel `Clock` và seeder.
- `recorded_at` (giờ server, UTC) khác `business_date` (ngày mà bút toán thuộc về). Giao diện hiển thị theo `Asia/Ho_Chi_Minh`.
- Demo (`DemoClock`): ngày cố định `2026-11-27`; giờ = `max(giờ thật VN, sự kiện cuối trong ngày + 1 phút)`; sự kiện cuối đọc từ `sys_clock_state` (cập nhật sau mỗi commit). Seeder dùng `travelTo` để tạo dữ liệu 26/11, 25/11 theo đúng trình tự thời gian.
- `counted_at` do người đếm khai: không được ở tương lai (quá 5 phút so với server), không trước `opened_at` của đợt; lưu cạnh `submitted_at` của server.

### 7.5 Idempotency

| Cổng vào | Khoá idempotency | Hành vi khi lặp |
|---|---|---|
| `ReceiveSessionFromSkill` | Header `Idempotency-Key` + `payload_sha256` (`ord_import_receipts`, `UNIQUE(source, key)`) | Cùng khoá, cùng payload: trả kết quả đã lưu (`replayed = true`), không ghi thêm. Cùng khoá, khác payload: `IdempotencyKeyReuse` (HTTP 422) |
| Phiếu Salework | `ord_slips.code` PK | Phiếu đã có, cùng nội dung: bỏ qua (`slipsDuplicate`). Phiếu đã có, **khác** nội dung: không ghi đè, báo `slipConflicts` (xử lý bằng `CorrectSlipFromExcel`) |
| Mã vận đơn | `ord_shipments.tracking_code` PK | Trùng cùng phiên: bỏ qua; thuộc phiên/ngày khác: báo lỗi |
| Phiên đã xác nhận nhận thêm phiếu | Máy trạng thái | Từ chối `SessionAlreadyConfirmed` (trừ replay y hệt); hàng thêm đi qua `AddSupplementaryItems` |
| `ConfirmExport` | `confirmationRevision` + khoá dòng sổ `export:{session}:{revision}:{product}` + `version` | Lần hai: `ConcurrencyConflict` hoặc replay vô hại; **không thể ghi gấp đôi** |
| `CancelConfirmation` | `rev:{origin}:{revision}:{entryId}` | Không đảo hai lần |
| `InspectParcels` | `ret:{parcelId}:{seq}:{product}`, `UNIQUE(parcel_id, seq)` | Gửi lại cùng biểu mẫu không cộng hàng hai lần |
| `ApproveAdjustment` | `adj:{requestId}` | Một đề xuất, một dòng |
| `RecordLedgerEntry`/`RecordTransfer` | `clientRequestId` (ULID sinh khi mở form) → `idempotency_key` | Bấm "Lưu" hai lần không ghi hai dòng |
| `SubmitAreaCount`, `SubmitRecount` | `client_submission_id` (`UNIQUE`) | Đồng bộ lại sau mất mạng không tạo trùng |
| `UploadSaleworkExcel` | `file_sha256` + `ord_reconciliation_uploads` | Nạp lại cùng file: no-op, trả kết quả cũ |
| `PasteTrackingCodes` | Như mã vận đơn | Lặp lại không tạo trùng; báo số trùng |
| Seeder demo | `sys_demo_seed_marker` + khoá tự nhiên | Chạy hai lần không đổi gì |

### 7.6 Đồng thời (concurrency)

| Tình huống | Cơ chế |
|---|---|
| Hai người cùng sửa một aggregate (sản phẩm, combo, vai trò, đề xuất, hồ sơ, đợt kiểm…) | **Optimistic**: `version` trong `UPDATE … WHERE id=? AND version=?`; `rowCount = 0` → `ConcurrencyConflict` ("Dữ liệu vừa được người khác thay đổi, tải lại"). Form giữ `expectedVersion` trong thuộc tính Livewire `#[Locked]` |
| Hai người cùng xác nhận một phiên | Máy trạng thái + `version`; người sau nhận thông báo "Phiên đã được X xác nhận lúc …" |
| Ghi sổ đồng thời | Compare-and-swap `inv_chain_head` (7.2.7) |
| `CloseDay` đối với ghi đang chạy | `FOR UPDATE` (đóng) vs `FOR SHARE` (ghi) trên `ord_day_locks` |
| Hạ vai/khoá hai Admin cùng lúc | `LastAdminGuard` khoá hàng (`FOR UPDATE`) mọi Admin đang hoạt động trong transaction |
| Mở đợt kiểm đồng thời | Chỉ mục duy nhất từng phần `stk_one_open_round` |
| Nộp lại cùng số đếm | `UNIQUE(client_submission_id)`, `UNIQUE(round_id, area, attempt_no)` |
| Deadlock hoặc hết thời gian khoá | `UnitOfWork::run` thử lại tối đa 3 lần (chỉ lỗi `40001`/`40P01`/`SQLITE_BUSY`), idempotency làm cho thử lại an toàn |
| SQLite (dev/test) | Một người ghi một lúc, `transaction_mode = IMMEDIATE`, `busy_timeout = 5000` |

### 7.7 Transaction và pipeline

Mỗi command là **một transaction**; handler lồng nhau (một use case gọi Contract của module khác) **tham gia** transaction hiện tại (savepoint của Laravel), không mở transaction độc lập. Query không mở transaction ghi.

Thứ tự bước của `UseCaseBus::dispatch(command)`:

| # | Bước | Thất bại thì |
|---|---|---|
| 1 | `RequestContext`: gán `request_id`, `ExecutionContext` (người, IP, kênh web/api/console) | |
| 2 | `Authentication`: có `Actor` (trừ `#[AllowGuest]`); tài khoản `Active` | `Unauthenticated` |
| 3 | `Authorization`: `Authorizer::authorize(actor, permission)` | `AuthorizationDenied` + sự kiện bảo mật |
| 4 | `RecentAuth`: nếu có `#[RequiresRecentAuth]` kiểm mốc xác thực lại | `RecentAuthRequired` (UI mở hộp xác nhận) |
| 5 | `DemoGuard`: `#[DemoOnly]` chỉ chạy khi `stockforest.demo.enabled` | `NotFound` |
| 6 | `DayLock`: với `ConcernsBusinessDate` gọi `DayLockGuard` | `DayLocked` |
| 7 | `Transaction` bắt đầu (thử lại khi deadlock) | |
| 8 | Handler | mọi ngoại lệ → rollback |
| 9 | `AuditCompleteness` (chỉ `#[Mutating]`) | `AuditMissing` → rollback |
| 10 | Commit; chạy `afterCommit` (phát sự kiện, thông báo, xoá cache) | lỗi ở bước này chỉ ghi log, không đổi kết quả |
| 11 | Ngoại lệ miền hiện cho người dùng bằng chuỗi `lang/vi` | |

### 7.8 Các luồng vàng

**A. `ConfirmExport(sessionCode = '2711-P1')`** (SPEC bất biến: ghi đúng −122 đơn vị `Xuất đơn`, hai lần là không thể)

1. Pipeline: có quyền `orders.confirm_export`; `DayLockGuard` ngày 27/11 `Open`.
2. Nạp `PrintSession` (khoá hàng); `status = AwaitingConfirmation`, `version` khớp `expectedVersion`.
3. `ExportPlanner` tính danh sách `(product, qty)` theo `Catalog::deductsStock`, bỏ sản phẩm số lượng 0 hoặc không trừ tồn. Tổng đơn vị = 122.
4. Dựng `LedgerBatch` (`OriginRef('print_session','2711-P1', revision)`), mỗi dòng có khoá `export:2711-P1:1:{product}`.
5. `LedgerWriter::append`: CAS đầu chuỗi, ghi 9 dòng (một dòng/sản phẩm), nối băm, trả cảnh báo tồn âm nếu có.
6. Nếu có hàng bổ sung kèm theo: tạo `SupplementaryExport` `Posted`, ghi dòng theo ánh xạ lý do.
7. `PrintSession::confirm(actor, at)`: `Confirmed`, `confirmationRevision = 1`, `version + 1` (`UPDATE … WHERE version=? AND status='awaiting_confirmation'`).
8. `AuditTrail::recordChanges(subject, 'confirm_export', [status: Chờ xác nhận → Đã xác nhận, units: 0 → 122, …])`.
9. Commit; sau commit phát `PrintSessionConfirmed` (xoá cache "Hôm nay", cập nhật huy hiệu).
10. Lặp lại: bước 2 thấy `Confirmed` → `ConcurrencyConflict`; nếu client gửi lại cùng `expectedVersion` đã cũ → cùng kết quả; khoá `export:…` duy nhất khiến cả đường vòng cũng không ghi thêm được.

**B. `ApproveAdjustment(requestId)`**

1. Quyền `inventory.adjustment.approve` + xác thực lại; `AllowAfterClose` cho ngày ghi.
2. `AdjustmentRequest::approve(approver, at)`: `status = Pending` và `proposerId ≠ approver.id`, nếu không `SelfApprovalForbidden`.
3. `LedgerWriter::append` một dòng `Adjustment` (khoá `adj:{requestId}`, `reverses_entry_id` nếu là sửa dòng cũ).
4. Cập nhật đề xuất (`Approved`, `decided_by`, `ledger_entry_id`) với `version`.
5. Audit `approve_adjustment` (sản phẩm, khu, delta, tồn trước → sau, lý do).
6. Sau commit: `AdjustmentDecided`. **Ảnh chụp tồn của đợt kiểm không đổi** (bảng `stk_round_book_snapshots` là AO).

**C. `SubmitAreaCount`** (đếm mù)

1. Quyền `stocktake.count`; đợt `Open`; khu thuộc đợt; `clientSubmissionId` chưa dùng.
2. Server tính `total = cartons × unitsPerCarton + loose` (không tin `total` của client), kiểm `countedAt`.
3. Ghi `AreaCountSubmission` + dòng (AO); xoá `CountDraft` của người này.
4. Audit `submit_area_count` (khu, số dòng, **không** ghi số liệu vào audit công khai: giá trị nằm ở bảng đếm; audit chỉ có số sản phẩm và tổng đơn vị, để người xem nhật ký không rút ra được chênh).
5. Sau commit: `AreaCountSubmitted(roundId, area)` (chỉ id).

### 7.9 Làm lại dữ liệu mẫu nhưng giữ tính chỉ-thêm

Nút "Làm lại dữ liệu mẫu" (SPEC 2) **không** chạy `DELETE`/`TRUNCATE` bằng role ứng dụng. Nó phát lệnh `sf:demo:reset` (tiến trình riêng, dùng kết nối `migrator` chỉ tồn tại ở môi trường demo): `migrate:fresh` rồi chạy seeder `DemoWorld`. Trigger và grant được tạo lại bởi chính migration, nên lược đồ bảo vệ sau reset giống hệt trước reset. Ở production: lệnh từ chối chạy khi `APP_ENV=production`, và không có thông tin kết nối `migrator` trong môi trường web, nút không hiển thị. Sau reset, dòng audit đầu tiên là `demo_reset` (ai bấm, lúc nào) do lệnh tự ghi.

---

## 8. Nhập file an toàn, bí mật, PII, đếm mù

### 8.1 Nhập file xlsx an toàn (Salework)

Không cài thêm package. Dùng `openspout/openspout` đã có trong `vendor` (phụ thuộc của Filament), **chỉ** bên trong `SharedKernel\Infrastructure\Spreadsheet\SafeSpreadsheetReader` (test A21: không lớp nào khác import `OpenSpout\`). Quy trình:

| Bước | Biện pháp |
|---|---|
| 1. Tiếp nhận | Giới hạn 5 MB (cấu hình `stockforest.import.max_bytes`), một file/lần, rate limit 10 lần/phút/người. Tên file gốc chỉ để hiển thị (đã chuẩn hoá, bỏ đường dẫn), không bao giờ dùng làm đường dẫn lưu |
| 2. Lưu tạm | Đĩa riêng tư (`storage/app/private/imports`, không phục vụ web), tên ngẫu nhiên ULID, quyền `0600`; xoá ngay sau khi đọc (giữ lại `sha256`, tên hiển thị, số dòng) |
| 3. Nhận dạng | Kiểm byte đầu `PK\x03\x04`, `finfo` ra `application/zip` hoặc xlsx; đuôi `.xlsx`; **từ chối** `.xlsm`, `.xlsb`, `.xls`, `.csv` đội lốt |
| 4. Tiền kiểm zip | `ZipArchive` mở chế độ chỉ đọc: số entry ≤ 200; từng entry `size` ≤ 20 MB; tổng giải nén ≤ 60 MB; **tỉ lệ nén** ≤ 100:1 mỗi entry; tên entry không chứa `..`, không bắt đầu `/`, không ký tự điều khiển; không có `xl/vbaProject.bin`, `xl/externalLinks/`, `xl/embeddings/`, `xl/activeX/`; không mã hoá |
| 5. Chống XXE/bom thực thể | Đọc nhanh 4 KB đầu của mỗi phần XML: **từ chối nếu có `<!DOCTYPE` hoặc `<!ENTITY`**; mọi `XMLReader` mở với `LIBXML_NONET`, không bao giờ `LIBXML_NOENT`/`LIBXML_DTDLOAD` |
| 6. Giới hạn đọc | Chỉ sheet đầu (hoặc sheet có tên khai báo), ≤ 5000 dòng, ≤ 60 cột, ≤ 1000 ký tự/ô, giới hạn thời gian 10 giây (`set_time_limit` cục bộ) và bộ nhớ 128 MB |
| 7. Danh sách cột cho phép | Tiêu đề cột được chuẩn hoá (bỏ dấu, chữ thường); **chỉ** các cột `ma_phieu, loai, trang_thai, san_pham, so_luong, nguoi_xu_ly, ngay_cap_nhat, mo_ta` được giữ (`mo_ta` chỉ để đếm số đơn bằng regex, **không lưu nguyên văn**). Mọi cột khác (có thể chứa thông tin khách) bị bỏ ngay tại bước đọc, không vào bất kỳ đối tượng, log hay bảng nào |
| 8. Xác thực giá trị | Công thức không bao giờ được tính; ô công thức đọc ra giá trị đã lưu hoặc từ chối; `so_luong` nguyên 1 đến 100.000; `ma_phieu` khớp mẫu; `trang_thai = HOÀN THÀNH` và `loai = Xuất bán hàng` mới tính (phiếu "Nhập hàng hoàn" chuyển sang hàng chờ hoàn, không cộng vào số bán); dòng sai được trả về `rejectedRows[]` kèm lý do tiếng Việt |
| 9. Ghi | Trong một transaction; chặn phiếu trùng theo mã (7.5); kết quả báo chính xác bao nhiêu dòng nhận, bao nhiêu bị loại |
| 10. Log | Chỉ ghi số lượng và sha256, không ghi nội dung dòng |

**Xuất CSV** (Báo cáo tháng): ô bắt đầu bằng `=`, `+`, `-`, `@`, tab, CR được thêm `'`; UTF-8 BOM; `Content-Disposition: attachment`, `X-Content-Type-Options: nosniff`; tối đa 50.000 dòng; mọi lần xuất ghi audit `access/export`.

*Nếu OpenSpout không dùng được* (R4): phương án dự phòng là bộ đọc tối giản `ZipArchive` + `XMLReader` (chỉ `sharedStrings.xml` và một `sheet*.xml`), cùng các bước 3 đến 8; hợp đồng `SpreadsheetReader` giữ nguyên nên đổi không ảnh hưởng nơi gọi.

### 8.2 Bí mật và cấu hình

| Biến (đọc **chỉ** trong `config/*.php`) | Ghi chú |
|---|---|
| `APP_KEY`, `APP_PREVIOUS_KEYS` | Sinh bằng `artisan key:generate`; xoay khoá bằng `APP_PREVIOUS_KEYS` (Laravel hỗ trợ giải mã khoá cũ); quy trình xoay có trong runbook |
| `DB_HOST`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Role `stockforest_app`. Thông tin `migrator` chỉ ở job triển khai |
| `SESSION_SECURE_COOKIE=true`, `SESSION_SAME_SITE=lax`, `SESSION_HTTP_ONLY=true`, `SESSION_DRIVER=database`, `SESSION_LIFETIME=120` | `session.serialization = json` giữ nguyên (đã có) |
| `HASH_DRIVER=argon2id` | Mặc định `bcrypt` cost 12 nếu PHP thiếu argon2 |
| `STOCKFOREST_DEMO_ENABLED`, `STOCKFOREST_DEMO_USER_SWITCHER`, `STOCKFOREST_DEMO_PASSWORD` | `ProductionSafetyGuard` bắt buộc `false`/rỗng khi `APP_ENV=production` |
| `STOCKFOREST_IMPORT_MAX_BYTES`, `STOCKFOREST_REQUIRE_2FA_ALL` | |
| `TRUSTED_PROXIES` | Danh sách cụ thể, không `*` ở production |

Quy tắc: không bí mật trong repo (`.env` nằm trong `.gitignore`, `.env.example` chỉ chứa giá trị giả); production nạp qua Docker secret/biến môi trường; `env()` ngoài `config/` bị test A4 chặn (và `config:cache` sẽ trả `null`); log chạy qua `SensitiveDataProcessor` che các khoá `password`, `token`, `otp`, `secret`, `authorization`, `cookie`; CI chạy quét bí mật (mẫu `sf_[A-Za-z0-9]{40}`, khoá riêng, `APP_KEY=base64:`); `composer audit` trong CI; backup PostgreSQL mã hoá (ví dụ `age`) và thử khôi phục hằng tháng (kèm `VerifyAuditChain` sau khôi phục). Mật khẩu tài khoản demo sinh từ `STOCKFOREST_DEMO_PASSWORD` (không viết cứng trong seeder); không bao giờ seed tài khoản demo khi `APP_ENV=production`.

### 8.3 Không PII khách hàng (privacy by design)

1. **Schema**: không bảng nào có cột kiểu `customer*`, `buyer*`, `recipient*`, `receiver*`, `phone`, `mobile`, `address`, `district`, `ward`, `province`, `email` (ngoại lệ có tên duy nhất: `idn_users.email` của **nhân viên**), `ten_khach`, `sdt`, `dia_chi`. Test A14 quét mọi migration.
2. **Nhập file**: danh sách cột cho phép (8.1); `Mô tả` chỉ để đếm số đơn.
3. **Văn bản tự do** (`Reason`, ghi chú): `FreeText` chặn mẫu điện thoại Việt Nam (`(?<!\d)(?:\+?84|0)\d{9,10}(?!\d)`) và email, với thông báo "Không nhập thông tin khách hàng". Mã vận đơn (13 chữ số bắt đầu `85/86`, có hậu tố `M`) không khớp mẫu này (test).
4. **Hồ sơ trả hàng**: chỉ có `platform`, `shop`, `order_code` (mã đơn của sàn, không định danh người), danh sách sản phẩm, tình trạng; không có trường người mua.
5. **Seeder/fixture**: test A14 quét `Database/Seeders`, `tests/Fixtures` tìm mẫu điện thoại/email.
6. **Log và audit**: không ghi nội dung dòng file; không ghi `payload` đầy đủ của skill (chỉ `sha256`, số lượng).
7. **Dữ liệu nhân viên** là dữ liệu cá nhân duy nhất: tên hiển thị, username, email tuỳ chọn, IP của sự kiện bảo mật. Giữ tối thiểu, không bán/chia sẻ.

### 8.4 Đếm mù: bảo mật bằng kiểu dữ liệu

| Rò rỉ tiềm tàng | Cách chặn |
|---|---|
| Màn đếm hiện tồn sổ hoặc chênh | `CountSheetView` **không có trường** tồn/chênh; `BookSnapshotReader` chỉ được inject vào `GetVarianceTable`/`GetVarianceDetail`/`OpenStockTakeRound`; test A9b: không lớp nào trong `StockTake\Presentation\Filament\Pages\CountPage*` hoặc `Application\Queries\GetCountSheet*` tham chiếu `BookSnapshotReader`, `StockQuery`, `SensitiveData` |
| HTML của trang đếm chứa tồn sổ | Test `CountPageNeverContainsBookStockTest`: dựng dữ liệu có tồn sổ nhận dạng được (ví dụ 4326), render trang đếm bằng Livewire, khẳng định không có chuỗi đó trong HTML **và trong payload Livewire** (`wire:snapshot`) |
| Thấy số của người khác | `CountSubmissionRepository::visibleTo(actor)`; phiếu nộp của người khác không xuất hiện (chỉ tiến độ "khu A đã nộp") |
| Đề xuất/dòng điều chỉnh của người khác | 7.2.6 |
| Số nội bộ trong payload Livewire | Thuộc tính public chỉ gồm giá trị đơn và `#[Locked]` cho id/phiên bản; không để `Collection` hoặc DTO chứa tồn trong component; Livewire serialise mọi thuộc tính public ra trình duyệt (test A9) |
| Suy luận qua yêu cầu đếm lại | Chấp nhận có điều kiện (R10): việc đếm lại chỉ hiện sản phẩm + khu, không hiện số; Admin có thể thêm ngẫu nhiên vài mục đếm lại "không có chênh" để nhiễu (tuỳ chọn) |
| Suy luận qua audit/thông báo | Thông báo "đề xuất mới" gửi cho người duyệt, không gửi cho nhân viên; audit không chứa số đếm (7.8C) |
| Bộ nhớ đệm/Hôm nay của nhân viên | `GetTodayDashboard` bỏ ô/việc có nguồn là quyền nhạy cảm; số "đề xuất chờ duyệt" của nhân viên chỉ đếm đề xuất của mình |

### 8.5 Xác thực, phiên, header HTTP

- Đăng nhập: `username` + mật khẩu → (nếu có 2FA) mã TOTP hoặc mã khôi phục (Filament `AppAuthentication`); mật khẩu argon2id; chính sách ≥ 12 ký tự, chặn danh sách phổ biến; `session()->regenerate()` sau xác thực; phiên hết hạn nhàn rỗi 120 phút và tuyệt đối 12 giờ (`absolute_expires_at`); không "ghi nhớ đăng nhập".
- Throttle: 5 lần/phút theo (username, IP) cho đăng nhập; 5 lần/phút cho nhập 2FA/xác thực lại; khoá tạm lũy tiến sau 5 lần sai liên tiếp (15 phút, 30, 60 … tối đa 24 giờ); thông báo sai chung chung; mọi lần sai ghi sự kiện bảo mật.
- Header (middleware `SecurityHeaders`): `Strict-Transport-Security: max-age=31536000; includeSubDomains`, `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: no-referrer`, `Permissions-Policy` (tắt camera, micro, định vị), `Cache-Control: no-store` cho trang đã đăng nhập, **CSP** với `nonce`: `default-src 'self'; script-src 'self' 'nonce-…'; style-src 'self' 'unsafe-inline'; frame-ancestors 'none'; form-action 'self'`. Lưu ý Alpine của Livewire/Filament có thể cần `'unsafe-eval'`; thử bật `livewire.csp_safe = true` (đã có khoá cấu hình trong `vendor/livewire/livewire/config/livewire.php`) và xác minh trước (R2). Nếu không tương thích: dùng CSP "báo cáo" (`Report-Only`) cho giai đoạn đầu và ghi rõ rủi ro còn lại.
- CSRF: `PreventRequestForgery` đã có trong middleware panel. API skill dùng Bearer, route nằm ngoài nhóm web, không dùng cookie.

### 8.6 API cho skill (nhận phiên in)

`POST /api/v1/skill/sessions` (route nhóm `api`, middleware `auth.token:orders.ingest_session`, `throttle:60,1`): token riêng cho skill (cấp ở "Token API"); `Idempotency-Key` bắt buộc; thân JSON ≤ 1 MB; schema được kiểm nghiêm (khoá lạ bị từ chối, không bỏ qua im lặng); trả `ReceiveResult`. Actor là `ActorType::ApiToken` kèm tên token, nên audit ghi được "do token X gửi". Token hết hạn tối đa 365 ngày, thu hồi tức thời; danh sách IP cho phép là tuỳ chọn (cấu hình).

### 8.7 Cấu hình demo không lọt production

`ProductionSafetyGuard` chạy khi khởi động (trong `SharedKernelServiceProvider::boot`, cả HTTP và console trừ `sf:demo:*`): nếu `APP_ENV=production` mà có bất kỳ điều sau → **ném lỗi và không phục vụ**: `APP_DEBUG=true`; `stockforest.demo.enabled`; `stockforest.demo.user_switcher`; tồn tại tài khoản `username IN ('admin','admin2','nvkho1','nvkho2')` với `mustChangePassword = false` và mật khẩu băm khớp mật khẩu demo; `session.secure = false`; `APP_URL` không phải `https`. Test `ProductionSafetyGuardTest` bao phủ từng điều kiện.

---

## 9. Cấu trúc thư mục, namespace, provider, Filament

### 9.1 Cây thư mục (trong `src/`, giữ nguyên PSR-4 `App\` → `app/`, không đổi composer)

```
src/
  app/
    Modules/
      ModuleLoaderServiceProvider.php          # khám phá + đăng ký module theo thứ tự phụ thuộc
      SharedKernel/
        Contracts/            # cổng: Clock, IdGenerator, CurrentActor, Authorizer, UnitOfWork, DayLockGuard, AuditTrail, IntegrityCheck, SpreadsheetReader
        Domain/               # VO, Actor, ngoại lệ, Instant, BusinessDate...
        Authorization/        # Permission (enum), DefaultRoleMatrix
        Application/          # UseCaseBus, Pipeline/*, Attributes/*
        Infrastructure/       # SystemClock, DemoClock, TransactionalUnitOfWork, HashChain, Database/{Portable,DbGuardRegistry}, Spreadsheet/SafeSpreadsheetReader, Logging/
        Presentation/Filament/ # TopBar (nhãn demo, chuyển người dùng, làm lại dữ liệu mẫu), SharedKernelPlugin
        Http/Middleware/      # SecurityHeaders, ...
        Console/              # sf:modules:cache, sf:db:verify-guards, sf:demo:reset
        Database/migrations/  # sys_*
        Resources/lang/vi/
        SharedKernelServiceProvider.php
      Identity/
        Contracts/            # UserDirectory, UserSummary
        Domain/               # UserAccount/, Role/, ApiToken/, Services/, Repositories/ (interface)
        Application/          # Commands/, Queries/, Listeners/
        Infrastructure/       # Persistence/{Records, Repositories}, Auth/{RoleBasedAuthorizer, SessionCurrentActor}, Adapters/
        Presentation/Filament/ # IdentityPlugin, Pages/{Login, Profile, UsersAndRoles, ApiTokens}, Widgets/PermissionMatrix
        Http/                 # Middleware (EnsureRecentAuth...), Controllers (nếu cần)
        Database/{migrations,seeders}/
        Resources/{lang/vi,views}/
        IdentityServiceProvider.php
      Catalog/ Inventory/ Orders/ Returns/ StockTake/ Reporting/ Audit/   # cùng khung
    Providers/
      AppServiceProvider.php
      Filament/AdminPanelProvider.php          # panel duy nhất, nạp plugin của module
  bootstrap/providers.php                      # AppServiceProvider, ModuleLoaderServiceProvider
  config/stockforest.php                       # demo, security, import, 2FA
  lang/vi/                                     # validation.php, attributes.php (chung); module có lang riêng
  database/seeders/DatabaseSeeder.php          # chỉ nạp seeder production an toàn; DemoDatabaseSeeder cho demo
  tests/
    Architecture/                              # A1..A24 (mục 10)
    Unit/<Module>/                             # domain thuần, nhanh
    Feature/<Module>/                          # use case + Livewire
    Integration/                               # chạy cả SQLite và PostgreSQL
    Support/                                   # DemoWorldBuilder, ArchitectureScanner
```

Namespace: `App\Modules\{Module}\{Contracts|Domain|Application|Infrastructure|Presentation|Http|Console|Database}\…`. `app/Filament/{Pages,Widgets}` cũ và `app/Support` được xoá sau khi module tương ứng đạt test (mục 13, WP-14).

### 9.2 Cấu trúc module và đăng ký tự động

Mỗi module có `{Module}ServiceProvider extends SharedKernel\ModuleServiceProvider` khai báo `manifest(): ModuleManifest` (tên, tiền tố bảng, tầng, phụ thuộc, danh sách `IntegrityCheck`, danh sách quyền sở hữu). Lớp cơ sở làm sẵn:

- `register()`: gắn **Contract → Infrastructure adapter** và **Domain repository → Eloquent/Query Builder implementation**; đăng ký `IntegrityCheck` với thẻ `sf.integrity_checks`.
- `boot()`: `loadMigrationsFrom(Database/migrations)`, `loadTranslationsFrom(Resources/lang, '{module}')` (khoá dạng `inventory::ledger.type.receipt`), `loadViewsFrom(Resources/views, '{module}')`, đăng ký Livewire component có tiền tố, listener sự kiện (mỗi listener `ShouldHandleEventsAfterCommit`), lệnh console.
- Handler của use case **không cần đăng ký**: bus tìm `…Handler` theo quy ước cùng thư mục với command/query.

`ModuleLoaderServiceProvider`: quét `app/Modules/*/*ServiceProvider.php` (sắp xếp theo `ModuleGraph`), đăng ký lần lượt từ tầng thấp; phát hiện chu trình hoặc cạnh không có trong `ModuleGraph::EDGES` thì **không khởi động**. Production dùng bản đã cache `bootstrap/cache/sf-modules.php` (`php artisan sf:modules:cache`, chạy trong build Docker).

**Migration**: mỗi module một thư mục `Database/migrations`; tên tệp `2026_12_01_{NNNNNN}_{module}_{mô_tả}.php` với số thứ tự theo tầng (SharedKernel 000xxx, Identity/Audit/Catalog 1xxxxx, Inventory 2xxxxx, Orders 3xxxxx, Returns/StockTake 4xxxxx, guard liên module 900000) để thứ tự chạy toàn cục khớp phụ thuộc. Test A20: tên bảng trong `Schema::create` phải có đúng tiền tố của module.

**Seeder**: `Database/Seeders/{Module}DemoSeeder` (đánh dấu `#[DemoOnly]`) và `{Module}BaselineSeeder` (vai trò, quyền, khu, đơn vị vận chuyển; an toàn cho production). `DemoDatabaseSeeder` gọi theo thứ tự tầng (mục 12).

**Bản dịch**: `Resources/lang/vi/*.php` mỗi module; toàn cục `lang/vi/validation.php` và `attributes.php` (SPEC 20). Ngoại lệ miền mang `messageKey`, lớp trình bày dịch bằng `__('{module}::errors.day_locked', [...])`. Test A17 bắt khoá dịch thiếu.

### 9.3 Panel Filament duy nhất và khám phá trang/widget của module

`AdminPanelProvider` (giữ id `admin`, đường dẫn `/admin`, màu `Amber`, `maxContentWidth('full')`) chỉ còn làm: cấu hình xác thực (`->login(...)`, `->multiFactorAuthentication(...)`, `->profile(...)`, `->strictAuthorization()`, `->authMiddleware([...])`), nhóm điều hướng (`Đơn hàng`, `Kho và kiểm kho`, `Quản trị`, `Hệ thống`), render hook, và:

```php
->plugins(app(ModuleRegistry::class)->filamentPlugins())
```

Mỗi module có `Presentation/Filament/{Module}Plugin implements Filament\Contracts\Plugin` (interface đã có trong `vendor/filament/filament/src/Contracts/Plugin.php`: `getId()`, `register(Panel)`, `boot(Panel)`), trong `register()` gọi:

```php
$panel->discoverPages(in: __DIR__.'/Pages', for: 'App\\Modules\\Inventory\\Presentation\\Filament\\Pages')
      ->discoverWidgets(in: __DIR__.'/Widgets', for: 'App\\Modules\\Inventory\\Presentation\\Filament\\Widgets')
      ->discoverClusters(...)  // nếu dùng cụm
      ->discoverResources(...) // nếu dùng Resource
```

(`discoverPages`/`discoverWidgets`/`discoverClusters` đều có sẵn ở `HasComponents` của Filament 5.12 và gọi nhiều lần được). Trang/widget **nằm trong module sở hữu màn hình**, không còn ở `app/Filament`. Điều hướng (`navigationGroup`, `navigationSort`) khai báo trên trang như hiện nay. `canAccess()` của trang gọi `Authorizer::can` (qua `Gate`), chỉ để ẩn menu.

Quy tắc trang Filament: (1) chỉ gọi `UseCaseBus` (`$this->bus->dispatch(new ConfirmExport(...))`), không dùng model, repository, `DB`, `session()`; (2) bắt `BusinessRuleViolation` trong lớp cơ sở `ModulePage::guard(callable)` để hiện thông báo `danger` và dừng; (3) thuộc tính public chỉ là giá trị đơn/mảng đơn giản, id và `expectedVersion` là `#[Locked]`; (4) dữ liệu hiển thị là DTO `readonly` từ query.

---

## 10. Quy tắc phân tầng và test kiến trúc tự động

### 10.1 Quy tắc

| Tầng | Được import | Cấm |
|---|---|---|
| `Domain` | Cùng module `Domain`, `SharedKernel\Domain`, `SharedKernel\Contracts`, kiểu chuẩn PHP | `Illuminate\*`, `Filament\*`, `Livewire\*`, `Carbon`, Eloquent, `DB`, `Cache`, `Session`, `Auth`, `Http`, hàm `now()/today()/request()/session()/auth()/config()/env()/app()`; module khác (kể cả `Contracts`); `Infrastructure`, `Application`, `Presentation` |
| `Application` | Cùng module `Domain` + `Application`, `SharedKernel`, **`Contracts` của module được phép** | Eloquent, `DB`, `Filament\*`, `Livewire\*`, `Facades\{DB,Cache,Session,Auth,Request}`; `Infrastructure`, `Presentation` |
| `Infrastructure` | Mọi thứ của module mình, `Contracts` của module được phép, Laravel | `Presentation`; `Domain/Application/Infrastructure` của module khác |
| `Presentation` | **`Application` (Commands, Queries, DTO) của chính module**, `SharedKernel\{Application,Authorization}`, Filament, Livewire | `Domain` (aggregate, repository), `Infrastructure`, `Eloquent`, `DB`, `Contracts` của module khác, `session()` (trừ Identity) |
| `Contracts` | Interface, enum, DTO `readonly`, sự kiện `readonly`; chỉ phụ thuộc `SharedKernel\Domain` | Eloquent, Illuminate (trừ `Collection` không dùng), logic nghiệp vụ |
| Giữa module | Chỉ `X\Contracts\*` theo cạnh trong `ModuleGraph::EDGES`; không chu trình | Chạm `Domain`, `Infrastructure` của module khác; tên bảng của module khác |

### 10.2 Cách kiểm tra (không có package nào)

`tests/Support/ArchitectureScanner` đọc mọi tệp `app/Modules/**/*.php` bằng `token_get_all`: rút ra `namespace`, các `use` (kể cả nhóm `use A\{B, C}`), tên đủ điều kiện (`T_NAME_QUALIFIED`/`T_NAME_FULLY_QUALIFIED`), lời gọi hàm (`T_STRING` + `(`), chuỗi literal, thuộc tính (`T_ATTRIBUTE`). Phần cần kiểu thật dùng `ReflectionClass` (lớp `final`, `readonly`, tham số constructor, thuộc tính public, phương thức công khai). Mỗi quy tắc là một test PHPUnit trong bộ `Architecture` (khai báo trong `phpunit.xml`), chạy ở CI trước mọi bộ khác, **hỏng build khi vi phạm**.

| ID | Quy tắc | Cách kiểm |
|---|---|---|
| A1 | Phụ thuộc theo tầng (bảng 10.1) | Token `use` + vị trí tệp |
| A2 | Đồ thị module không chu trình và khớp `ModuleGraph::EDGES`; chỉ import `Contracts` | Dựng đồ thị từ `use`, sắp xếp tô-pô, so với hằng |
| A3 | Domain/Application không dùng facade/helper hạ tầng (`DB`, `Cache`, `Session`, `Auth`, `request()`, `session()`, `auth()`, `app()`, `config()`) | Token |
| A4 | `env(` chỉ trong `config/` | Token |
| A5 | `now(`, `today(`, `time(`, `date(`, `strtotime(`, `Carbon::now`, `new DateTime(`, `new DateTimeImmutable(` không tham số ngoài SharedKernel `Clock` và seeder | Token |
| A6 | Không lớp nào ngoài `LedgerEntryStore` chạm bảng `inv_ledger_entries`; không `->update(`/`->delete(` trên bảng AO (danh sách từ `DbGuardRegistry`) | Quét chuỗi literal tên bảng + token |
| A6b | Chỉ `DayLockRepository` ghi `ord_day_locks`; chỉ `ApproveAdjustmentHandler` tạo dòng `Adjustment`; chỉ `ConfirmExportHandler`/`PostSupplementaryExportHandler` tạo `OrderExport` | Token + quét `LedgerEntryType::` |
| A7 | Chuỗi tên bảng có tiền tố của module khác không xuất hiện trong module này (trừ `DbGuardRegistry`, migration guard liên module) | Quét literal |
| A8 | Mỗi `*Command`/`*Query` có `*Handler` cùng thư mục; handler là `final`; mỗi command/query có `#[RequiresPermission]` hoặc `#[Authenticated]` hoặc `#[AllowGuest]`; mỗi command có `#[Mutating]`; handler `Query` chỉ nhận `*Reader`/`*ReadModel`, không nhận repository ghi; liệt kê các `auditExemption` | Reflection |
| A9 | Presentation không dùng Domain/Infrastructure/Eloquent/DB/session; thuộc tính public của Livewire chỉ kiểu đơn/mảng/enum/DTO `readonly`; id và `expectedVersion` có `#[Locked]` | Token + Reflection |
| A9b | Trang đếm kho và query `GetCountSheet` không tham chiếu `BookSnapshotReader`, `StockQuery`, `SensitiveData` | Token + Reflection |
| A10 | SQL thô (`DB::raw`, `DB::statement`, `DB::unprepared`, `whereRaw`, `selectRaw`, `orderByRaw`, `havingRaw`) chỉ trong lớp có `#[AllowRawSql]`, và không nối chuỗi với biến | Token |
| A11 | Không `{!! !!}`, `->html()`, `HtmlString` trong view/trang module, trừ danh sách trắng có lý do | Quét `.blade.php` + Token |
| A12 | Không `Model::unguard`, `forceFill`, `fill($request->…)`, `create($request->all())`; record có `$guarded = ['*']` | Token + Reflection |
| A13 | Aggregate/VO `final`; VO `readonly`; không phương thức công khai `set*`; ngoại lệ miền kế thừa `BusinessRuleViolation` | Reflection |
| A14 | PII: không cột tên cấm trong migration; không mẫu điện thoại/email trong seeder/fixture/lang | Quét migration + regex |
| A15 | Seeder demo có `#[DemoOnly]` và không được `DatabaseSeeder` gọi; `ProductionSafetyGuard` có test | Reflection |
| A16 | Mỗi command có đúng một handler; tên theo quy ước | Reflection |
| A17 | Hoàn chỉnh dịch: mọi `messageKey`, mọi `Permission`, mọi enum hiển thị có khoá trong `lang/vi` | Quét + so khớp |
| A18 | Sự kiện công khai chỉ ở `Contracts/Events`, `final readonly`, chỉ id và giá trị đơn | Reflection |
| A19 | `Contracts` chỉ chứa interface/enum/DTO/event; không Illuminate/Eloquent | Token |
| A20 | Manifest module đầy đủ; tên bảng trong migration đúng tiền tố; mỗi bảng AO trong migration có `Portable::appendOnly` | Quét |
| A21 | Chỉ `SafeSpreadsheetReader` import `OpenSpout\`; chỉ gói trong allowlist (`Illuminate`, `Filament`, `Livewire`, `Carbon`, `PragmaRX`, `Symfony`, `Psr`, `OpenSpout`) | Token + `composer.lock` |
| A22 | Mọi bảng `AO` có trigger (kiểm tích hợp trên cả hai driver) và đủ trong `DbGuardRegistry` | Tích hợp |
| A23 | Mỗi `#[RequiresPermission]` trỏ tới `Permission` có hàng trong `DefaultRoleMatrix` | Reflection |
| A24 | Không `session()`/`Session::` ngoài Identity và SharedKernel `Infrastructure` (dữ liệu nghiệp vụ không bao giờ vào session) | Token |

Ngoài ra bộ `Architecture` chạy `ModuleGraphDocTest`: so khớp bảng cạnh ở mục 2.2 của tài liệu này với `ModuleGraph::EDGES`.

---

## 11. Bảng truy vết: 20 quyết định và mọi bất biến trong SPEC

Tên test là tên đề xuất (lớp `…Test`, phương thức `test_…`); nằm trong bộ `Feature/<Module>` trừ khi ghi khác.

### 11.1 Hai mươi quyết định sản phẩm

| # | Quyết định (rút gọn) | Được bảo đảm bởi | Kiểm thử |
|---|---|---|---|
| 1 | 4 người dùng mẫu; chuyển người dùng ở thanh trên; không tự duyệt (so id người dùng) | Seeder `IdentityDemoSeeder`; `SwitchDemoUser` (`#[DemoOnly]`, audit `demo_switch_user`) trong SharedKernel TopBar; khoá `vai_tro` cũ **bị bỏ**, thay bằng `Actor.roleKey`; `AdjustmentRequest::approve` + `CHECK` DB (6.4) | `DemoUserSwitcherTest`, `AdjustmentApprovalTest::test_admin_cannot_approve_own_proposal` |
| 2 | Một công cụ "Làm lại dữ liệu mẫu" toàn cục; bỏ nút reset từng trang | `ResetDemoData` → `sf:demo:reset` (7.9); không trang nào còn nút reset | `DemoResetTest`; test `NoPerPageResetTest` quét Presentation tìm `reset`/`lamLai` |
| 3 | Đồng hồ mẫu: hôm nay 27/11/2026, giờ không sớm hơn sự kiện cuối | `DemoClock` + `sys_clock_state` (7.4) | `DemoClockTest::test_time_never_earlier_than_latest_event` |
| 4 | Xác nhận xuất theo phiên tạo dòng sổ; ánh xạ lý do → loại; khu A; `tru_ton=false` bỏ qua | `ExportPlanner`, `SupplementLedgerMapper`, bảng 7.2.2 | `ConfirmExportTest`, `SupplementReasonMappingTest`, `NonDeductingProductSkippedTest` |
| 5 | Thêm hàng bổ sung bất cứ lúc nào khi ngày chưa khoá; Hủy xác nhận chỉ Admin, có lý do, thêm dòng đảo | `AddSupplementaryItems`, `CancelConfirmation` + `ReversalPlanner` (7.2.3); quyền `orders.cancel_confirmation` | `SupplementAfterConfirmTest`, `CancelConfirmationTest::test_staff_denied_admin_appends_reversals_never_deletes` |
| 6 | Khoá ngày trong store cho mọi thao tác; mở khoá chỉ Admin có lý do; nhân viên không gỡ được; dòng sổ lùi ngày bị từ chối/gắn cờ | `ConcernsBusinessDate` + bước `DayLock` của pipeline; `DayLockGuard`; trigger `DAY_LOCKED`; `ReopenDay` (7.3) | `DayLockEnforcementTest` (data provider: mọi command có ngày × hai vai), `LedgerDayLockTriggerTest` (cả hai driver), `ReopenDayTest` |
| 7 | 27/11 chỉ có P1 (94 đơn, 122 đơn vị, 94 mã) chưa xác nhận; nút giả lập skill thêm P2 một lần; 26/11 có 2 phiên đã xác nhận, đối chiếu khớp, khoá; có bộ chọn ngày | `DemoTimeline` (mục 12) đi qua `ReceiveSessionFromSkill`; `SimulateSkillSend` đi qua cùng use case; `ListPrintSessions(date)` | `DemoWorldTest::test_p1_has_94_orders_122_units_94_codes_unconfirmed`, `SimulateSkillSendOnceTest`, `DemoWorldTest::test_2611_two_sessions_confirmed_reconciled_locked` |
| 8 | Excel mẫu = phiếu hiện có; kịch bản `lech` với ba lỗi; "Sửa theo Excel" có lý do; số đơn khớp mã vận đơn theo kênh | `DemoWorkbookFactory` tạo **xlsx thật** đưa qua `UploadSaleworkExcel`/`SafeSpreadsheetReader`; `CorrectSlipFromExcel`; `OrderCountMatcher` | `ReconciliationScenarioTest` (3 lỗi EX180465447 u30 7→8, EX116042921 thiếu, EXMINHHOA01 thừa), `OrderCountMatchTest::test_per_channel_18_18_and_76_76`, `CorrectSlipFromExcelTest` |
| 9 | Chuỗi trạng thái mã vận đơn; dán mã: kiểm rồi "Lưu N mã hợp lệ"; tiền tố GHN | `ShipmentStatus::canTransitionTo`, `PasteTrackingCodes(mode)`, `cat_carriers.ghn` | `ShipmentTransitionTest`, `PastedCodesPersistTest`, `GhnPrefixTest` |
| 10 | Màn Hàng bom/huỷ/hoàn 3 tab; chỉ đơn vị đạt tạo dòng sổ; cả hai vai quét/kiểm, chỉ Admin sửa hồ sơ; không tab "Đơn gói sai" | Module `Returns`; `InspectionLedgerPlanner`; quyền `returns.handle` vs `returns.cases.manage` | `InspectParcelsLedgerGoodOnlyTest`, `ReturnCaseAdminOnlyTest`, `HandoverScanTest` |
| 11 | Báo cáo tháng (Admin) 4 tab, mọi số tính từ store; xuất CSV UTF-8 BOM | `GetMonthlyReport`, `ExportMonthlyReport`, `CsvSanitizer`; lịch sử 01–25/11 từ `DemoTimeline` | `MonthlyReportClosingEqualsLedgerTest`, `CsvBomAndFormulaEscapeTest` |
| 12 | Tab "Tồn kho" chỉ Admin; tồn âm cảnh báo không chặn; không tồn theo khu | `inventory.stock.view`; `LedgerPostingResult.warnings`; công thức 7.2.4 không có tồn theo khu | `StockTabAdminOnlyTest`, `NegativeStockWarnsNotBlocksTest` |
| 13 | Đếm mù: nhân viên chỉ thấy đề xuất của mình (mọi trạng thái) và dòng điều chỉnh của đợt đã chốt; màn đếm không có tồn sổ | 7.2.6, 8.4, `CountSheetView`, test A9b | `StaffSeesOnlyOwnProposalsTest`, `CountPageNeverContainsBookStockTest` |
| 14 | Một đợt mở; 25/11 mở với 6 nộp khu + hai điều kiện chặn thật; bảng chênh tính từ các lần nộp (mới nhất theo khu, đếm lại ghi đè, ra/vào, tách combo); yêu cầu đếm lại hiện cho người được giao; chốt đóng băng; "Mở đợt kiểm" tạo đợt thật; không "giả lập đủ điều kiện" | `stk_one_open_round`; `VarianceCalculator`; `CloseConditionsEvaluator` (đọc `draftSupplementaryExports`, `incompleteTransfers`); `OpenStockTakeRound`; `CloseStockTakeRound` + `comboFreeze`; `FillSampleCounts` (`#[DemoOnly]`, chỉ đợt mới) | `OneOpenRoundTest`, `SubmissionChangesVarianceTest`, `RecountAppearsForAssigneeTest`, `CloseConditionsAreRealTest`, `ApprovalDoesNotChangeSnapshotTest`, `ClosedRoundIsFrozenTest` |
| 15 | Combo: cặp gội xả = gy+xy; Xả+Oil; Kem ủ+Oil (giả định); Combo 3 Yoneya chưa tách + cảnh báo; Admin sửa; dùng chung với Đếm kho; Mineoki ở khu A | `Combo`, `ComboSplitter`, `ComboCatalog::split`; `CatalogBaselineSeeder` | `ComboSplitTest`, `UnconfirmedComboStaysUnsplitTest`, `MineokiInAreaATest` |
| 16 | Sản phẩm: sửa, thêm, ngừng dùng (không xoá); mọi màn dùng danh mục (đổi tên hiện khắp nơi); bản ghi lưu khoá; cốc `tru_ton=true` | `Product`, `ProductKey`, không có use case xoá, `ProductCatalog::nameOf` | `RenameShowsOnOtherScreensTest`, `DeactivateNotDeleteTest` |
| 17 | Tài khoản: thêm, sửa, khoá/mở (không tự khoá, không Admin cuối); ma trận quyền sinh từ một bảng và store cưỡng chế | `UserAccount`, `LastAdminGuard`, `GetPermissionMatrix` từ `Permission::cases()`; pipeline cưỡng chế | `LockUserRulesTest`, `PermissionMatrixSingleSourceTest`, `PipelineEnforcesPermissionTest` |
| 18 | Mọi ghi ghi lại thời gian, người, loại đối tượng, đối tượng, trường, cũ, mới, lý do; dữ liệu seed khớp | Module `Audit`, `AuditTrail`, bước `AuditCompleteness` (7.1) | `EveryMutatingCommandAuditsTest` (tự động quét), `AuditChainVerifyTest` |
| 19 | "Hôm nay" mọi thứ được tính; chi tiết việc ở dòng thứ hai | `GetTodayDashboard`, `TodayTaskAssembler` | `TodayDashboardComputedTest`, `TodayDashboardHidesSensitiveForStaffTest` |
| 20 | Thông báo kiểm tra bằng tiếng Việt, có tên thuộc tính | `lang/vi/validation.php`, `attributes.php`, `errors.php` của module; test A17 | `VietnameseValidationTest`, A17 |

### 11.2 Các bất biến bắt buộc kiểm thử (cuối SPEC)

| # | Bất biến | Cơ chế | Test |
|---|---|---|---|
| I-1 | Xác nhận P1 ghi đúng −122 đơn vị `Xuất đơn` và đổi tồn; hai lần là không thể | 7.8A: `export:…` duy nhất, máy trạng thái, `version` | `ConfirmExportTest::test_confirming_p1_writes_exactly_minus_122_once` |
| I-2 | Ngày khoá từ chối mọi ghi, cả hai vai | 7.3 | `DayLockEnforcementTest` |
| I-3 | Mã dán được lưu bền | `PasteTrackingCodes(save)` ghi `ord_shipments` | `PastedCodesPersistTest` (tải lại trang vẫn còn) |
| I-4 | Một phiếu đếm làm đổi bảng chênh | `VarianceCalculator` từ bảng nộp | `SubmissionChangesVarianceTest` |
| I-5 | Đếm lại hiện cho người được giao và kết quả đổi dòng | `RecountRequest` + `ListMyRecounts` + ghi đè theo (sp, khu) | `RecountAppearsForAssigneeTest`, `RecountResultChangesRowTest` |
| I-6 | Duyệt đổi tồn hiện tại nhưng không đổi ảnh chụp đóng băng của đợt | `stk_round_book_snapshots` là AO; `GetStockOnHand` đọc sổ | `ApprovalDoesNotChangeSnapshotTest` |
| I-7 | Đổi tên hiện ở màn khác | Tham chiếu theo khoá | `RenameShowsOnOtherScreensTest` |
| I-8 | Nhân viên không thấy đề xuất chờ/bị từ chối của người khác | `AdjustmentVisibilityPolicy` ở SQL | `StaffSeesOnlyOwnProposalsTest` (cả truy cập trực tiếp theo id) |
| I-9 | HTML trang đếm không bao giờ chứa tồn sổ | 8.4 | `CountPageNeverContainsBookStockTest` (HTML và `wire:snapshot`) |
| I-10 | Kiểm hàng hoàn chỉ ghi đơn vị đạt | `InspectionLedgerPlanner` | `InspectParcelsLedgerGoodOnlyTest` |
| I-11 | Tồn cuối của báo cáo = tồn sổ | `StockBalanceCalculator` duy nhất; `ReportConsistencyCheck` | `MonthlyReportClosingEqualsLedgerTest` |
| I-12 | "Không giá trị session nào là đối tượng PHP" (nay: **không có dữ liệu nghiệp vụ trong session** và không có đối tượng trong trạng thái Livewire) | Dữ liệu ở DB; test A9, A24; `session.serialization = json` | `NoBusinessStateInSessionTest`, A9, A24 |

### 11.3 Quy tắc kiến trúc/sổ trong SPEC

| Quy tắc SPEC | Bảo đảm | Test |
|---|---|---|
| Sổ chỉ thêm, sửa sai bằng dòng mới có `dong_goc` | 7.2 (`reverses_entry_id`) | `LedgerAppendOnlyIntegrationTest` (cả hai driver) |
| Giá trị suy diễn không lưu (tồn, chênh, thống kê, đối chiếu, huy hiệu, báo cáo) | Không có bảng/cột lưu chúng; review checklist | `NoDerivedColumnsTest` (danh sách cột cấm) |
| Mọi ghi qua phương thức kiểm quyền + khoá + nhật ký; từ chối = thông báo tiếng Việt, dừng | Pipeline 7.7; `BusinessRuleViolation` | `PipelineOrderTest`, `MutatingCommandsAuditTest` |
| Bản ghi tham chiếu sản phẩm bằng khoá | `ProductKey` VO, cột `product_key` | A7, `ProductKeyReferenceTest` |
| `moc` = tồn cuối 25/11 = số `kiem2511.ton_so`; dòng 01–25/11 là lịch sử; tồn đầu tháng tính ngược không âm | `inv_baseline_sets` + watermark; `HistoryPlanner` | `BaselineEqualsKiem2511Test`, `OpeningNeverNegativeTest` |
| Bỏ dòng `Xuất đơn` 27/11 cũ; giữ dòng hoàn 26/11 (+8 u50, +1 oil) khớp kiện mẫu và quà 26/11 | `DemoTimeline` (không còn dòng 27/11 trước xác nhận) | `Demo2711HasNoExportBeforeConfirmTest`, `Return2611LinesMatchParcelsTest` |
| Giá trị kiểm sau xác nhận P1 không viết cứng (tính lại và so khớp) | `DemoWorldInvariantsTest` so `StockQuery` với `baseline + Σ dòng sau mốc` | `DemoWorldInvariantsTest` |
| Không trường tên khách; mọi dữ liệu mẫu bịa; không đụng `Resources/` (trừ file phân tích) | 8.3, A14; quy tắc quy trình: CI cấm đường dẫn `Resources/**` trong diff | A14, kiểm diff ở CI |
| Giao diện tiếng Việt, mã tiếng Anh | A17; bảng thuật ngữ Phụ lục B | A17 |

---

## 12. Chiến lược dữ liệu demo

### 12.1 Nguyên tắc

1. **Xác định tuyệt đối**: không `faker`, không `rand()` ở runtime. ID sinh bằng `SequentialUlidGenerator` có hạt giống cố định theo module; dữ liệu "lịch sử" sinh bằng **công thức** (ví dụ `units(product, day) = base[product] + ((dayIndex × 7 + productIndex × 3) mod 11)`), không ngẫu nhiên.
2. **Đi cửa chính**: mọi thứ từ 26/11 trở đi (và các việc đủ điều kiện ở 25/11) chạy bằng chính use case (`ConfirmExport`, `InspectParcels`, `SubmitAreaCount`…) dưới `DemoClock::travelTo` theo **đúng thứ tự thời gian**. Nhờ đó audit, chuỗi băm, ràng buộc và khoá ngày được thực thi đúng như production.
3. **Chỉ lịch sử trước mốc mới đi cửa sau**: các dòng sổ 01–25/11 (lịch sử đã nằm trong mốc), mốc `moc`, đợt kiểm 25/11 (mở lúc 14:00 trong quá khứ), phiếu xuất nháp 18:41, lượt chuyển một đầu, và DC-005 (nằm trước mốc) đi qua `DemoBackfiller` (chỉ có trong gói demo, `#[DemoOnly]`, ném lỗi ở production), ghi audit `category = system`, `action = demo_backfill`, với thời gian khai tường minh.
4. **Hai loại seeder**: `*BaselineSeeder` (vai trò, ma trận quyền, khu, đơn vị vận chuyển, danh mục: an toàn cho production) và `*DemoSeeder` (`#[DemoOnly]`).
5. **Idempotent**: `sf:demo:seed` hai lần không đổi gì (`sys_demo_seed_marker`).
6. **Dữ liệu bịa nhưng hợp lệ**: mã vận đơn đúng quy tắc `CodeRule` (tiền tố giả như hiện nay), mã phiếu `EX…` giả, không số điện thoại/email.

### 12.2 Kịch bản thời gian (`DemoTimeline`)

Mỗi module cung cấp lớp `…DemoSteps` (danh sách bước `{at, tier, label, run}`); `DemoWorld` (một work-package riêng) gom, sắp theo `(at, tier)` và chạy.

| Thời điểm (giờ VN) | Bước | Module | Cách chạy |
|---|---|---|---|
| 01/11 08:00 | Vai trò, ma trận quyền, 4 tài khoản (`admin`, `admin2`, `nvkho1`, `nvkho2`), mật khẩu từ `STOCKFOREST_DEMO_PASSWORD` | Identity | Baseline + demo seeder |
| 01/11 08:00 | 15 sản phẩm (gy, xy, ku, oil, u50, u30, u10, x120, x40, g330, x330, g100, x100, mineoki, coc), 6 khu A–F (Mineoki ở A), 4 combo (Combo 3 Yoneya chưa xác nhận), đơn vị vận chuyển (spx, jt, best, ghn, hoa-toc, ngoai-san), 4 quy tắc quà, quy cách thùng | Catalog | Baseline |
| 01 → 25/11, theo ngày | Lịch sử sổ kho (nhập, xuất, quà, hoàn…) tính theo công thức, kèm nhật ký; **tồn đầu 01/11 tính ngược từ mốc, không âm** (g330 xuất ≥ 84 mỗi ngày trong 19–26/11 để không âm) | Inventory | `DemoBackfiller` |
| 25/11 14:00 | Mở đợt kiểm `DK-2511` (6 khu A–F), ảnh chụp tồn = `moc.ton` | StockTake | `DemoBackfiller` |
| 25/11 16:40 đến 17:24 | 6 phiếu nộp khu (nvkho1 đếm A, C; nvkho2 đếm B, D; E, F theo `KiemKhoMau`) tái hiện số phiếu giấy | StockTake | `DemoBackfiller` (giờ đếm/nộp khai tường minh) |
| 25/11 18:20 | Xuất gộp 25/11 (lịch sử) | Inventory | `DemoBackfiller` |
| 25/11 18:41 | Phiếu xuất bổ sung **nháp** (chặn chốt đợt) | Orders | `DemoBackfiller` |
| 25/11 (trước mốc) | Chuyển Xịt 40ml × 40 từ D sang A **mới ghi một đầu** (chân đi); DC-005 | Inventory | `DemoBackfiller` |
| 25/11 23:59 | **Mốc tồn** `moc` (`ledger_watermark` = id cuối lịch sử), `source = demo` | Inventory | `DemoBackfiller` |
| 26/11 08:xx | Phiên `2611-P1` nhận từ skill (Shopee, TikTok); mã vận đơn | Orders | `ReceiveSessionFromSkill` |
| 26/11 10:xx | `ConfirmExport 2611-P1` | Orders | use case |
| 26/11 13:xx | Phiên `2611-P2`, xác nhận; quà bổ sung (+ dòng `SupplementGift`) | Orders | use case |
| 26/11 | Kiện hoàn mẫu (21 kiện: 14 đã kiểm, 4 chờ kiểm, 3 chờ về; 8 hồ sơ) với các kiện dẫn tới **+8 u50, +1 oil**; `InspectParcels` | Returns | use case |
| 26/11 | Nạp Excel kịch bản `khop`; `CloseDay 2026-11-26` bởi `admin` | Orders | use case |
| 26/11 → 27/11 | Đề xuất DC-001..004 (đa trạng thái: chờ, đã duyệt bởi admin2, bị từ chối, rút); đề xuất do `admin` gửi **không thể tự duyệt** | Inventory | use case |
| 27/11 09:30 | `ReceiveSessionFromSkill` gói Shopee của `2711-P1`: 18 đơn, các phiếu, 18 mã `SPXVN…` | Orders | use case (qua lớp API nội bộ) |
| 27/11 09:31 | Gói TikTok của `2711-P1`: 76 đơn, 71 mã J&T + 5 mã BEST. Tổng **94 đơn, 122 đơn vị, 94 mã**, **chưa xác nhận** | Orders | use case |
| 27/11 (giờ thật, ≥ 09:32) | `DemoClock` chạy tiếp; người xem thao tác | | |

**Cấu hình hồ sơ** (`DemoProfile`): mặc định `full` theo SPEC (6 khu đã nộp, bảng chênh đầy đủ). `counting-trial` (theo `DANG_DO.md`, bước 3) để khu E, F trống cho người xem thử đếm, có thêm số mẫu "Điền số mẫu". Chọn qua `STOCKFOREST_DEMO_PROFILE`. **Cần trưởng nhóm chốt** (Q1): hai tài liệu khác nhau, SPEC thắng theo quy ước của đề bài nên mặc định là `full`; để demo thứ Sáu vừa có bảng chênh đầy đủ vừa cho sếp thử đếm, khuyến nghị đợt **mới** (sau khi chốt 25/11 hoặc bằng nút "Mở đợt kiểm" sau khi xử lý điều kiện) cùng "Điền số mẫu".

### 12.3 Kiểm tra nhất quán thế giới demo

`DemoWorldInvariantsTest` (chạy sau seeder): (1) tồn mỗi sản phẩm tại 25/11 cuối ngày = `moc`; (2) tồn hiện tại = `moc + Σ dòng sau mốc` và bằng `StockQuery::balances`; (3) tồn đầu mọi sản phẩm mọi ngày ≥ 0; (4) sau `ConfirmExport 2711-P1`: tổng dòng `Xuất đơn` mới = −122, tồn từng sản phẩm giảm đúng số lượng phiếu; (5) các kiện hoàn 26/11 sinh đúng +8 u50 và +1 oil; (6) `VerifyAuditChain` và `inventory.ledger_chain` xanh; (7) không có dòng audit nào thiếu `request_id`; (8) quét PII sạch; (9) 26/11 `Closed`, 27/11 `Open`; (10) `stk_one_open_round` có đúng một đợt mở (25/11) và hai điều kiện chặn thật còn đó; (11) hai chạy seeder liên tiếp cho cùng `row_hash` cuối chuỗi (xác định).

### 12.4 Tài khoản và mật khẩu demo

Bốn tài khoản sinh từ `STOCKFOREST_DEMO_PASSWORD` (đặt khi dựng demo, không nằm trong repo). Với demo trên máy cá nhân có thể bật `STOCKFOREST_DEMO_USER_SWITCHER=true` (chuyển người dùng không cần mật khẩu, mỗi lần chuyển ghi audit). Bản demo cho khách có thể tắt switcher và dùng đăng nhập thật + 2FA để thể hiện tính bảo mật; **khuyến nghị cho buổi thứ Sáu**: Admin đăng nhập thật có 2FA (cho thấy chị khách yêu cầu bảo mật), nhân viên chuyển bằng switcher.

---

## 13. Kế hoạch build theo work-package

Nguyên tắc: **hợp đồng trước**. WP-00 viết toàn bộ `Contracts/**` của mọi module (chữ ký ở mục 3) và các bản giả (`InMemory…`) cho test; các WP sau code theo hợp đồng đã đóng băng, nên chạy song song. Thay đổi hợp đồng cần trưởng nhóm duyệt (một yêu cầu thay đổi, không sửa tay).

Quy tắc sở hữu tệp: mỗi WP chỉ ghi vào thư mục của nó (cột "Sở hữu"). Tệp dùng chung (`bootstrap/providers.php`, `config/*`, `AdminPanelProvider`, `phpunit.xml`, `composer.*`) chỉ WP-00 và WP-11 đụng, các WP khác gửi yêu cầu.

| WP | Phạm vi | Sở hữu (đường dẫn ghi) | Phụ thuộc | Hoàn thành khi (DoD) |
|---|---|---|---|---|
| **WP-00 Nền tảng** | SharedKernel đầy đủ (VO, cổng, bus, pipeline, `Permission`, `DefaultRoleMatrix`, UnitOfWork, `DemoClock`, `HashChain`, `Portable`, `DbGuardRegistry`, `SafeSpreadsheetReader`, `ModuleServiceProvider`, `ModuleLoaderServiceProvider`, `ModuleGraph`, `ProductionSafetyGuard`, `SecurityHeaders`, lọc log), **toàn bộ `Contracts/**` của 8 module kia** + bản giả, `config/stockforest.php`, `phpunit.xml` (bộ Architecture/Unit/Feature/Integration), `ArchitectureScanner` và các test A1 đến A24 (ban đầu xanh vì rỗng), `lang/vi/validation.php`, `attributes.php`, `bootstrap/providers.php` | `app/Modules/SharedKernel/**`, `app/Modules/*/Contracts/**`, `app/Modules/ModuleLoaderServiceProvider.php`, `bootstrap/providers.php`, `config/stockforest.php`, `config/database.php` (đổi `transaction_mode`), `config/auth.php`, `config/session.php`, `phpunit.xml`, `tests/Architecture/**`, `tests/Support/**`, `lang/vi/**` | Không | Pipeline chạy một command mẫu qua đủ 11 bước; test kiến trúc xanh; hợp đồng biên dịch; `sf:modules:cache`, `sf:db:verify-guards` chạy |
| **WP-01 Identity** | Mục 3.1: aggregate, 2FA qua Filament MFA, đăng nhập, throttle, step-up, ma trận quyền từ DB, token API, màn Đăng nhập/Hồ sơ/Tài khoản và quyền/Token API, `RoleBasedAuthorizer`, `SessionCurrentActor` | `app/Modules/Identity/**` | WP-00 | Test miền + feature xanh; Admin bắt buộc 2FA; `LastAdminGuard` có test song song |
| **WP-02 Audit** | Mục 3.8 và 7.1: `DatabaseAuditTrail`, chuỗi băm, neo, `VerifyAuditChain`, `RunIntegrityChecks`, màn Lịch sử sửa, Nhật ký bảo mật, Sức khoẻ hệ thống | `app/Modules/Audit/**` | WP-00 | `EveryMutatingCommandAuditsTest` chạy được; chuỗi băm xác minh được |
| **WP-03 Catalog** | Mục 3.2: aggregate, `ComboSplitter`, `CodeRuleMatcher`, màn Sản phẩm và combo (+ widget) | `app/Modules/Catalog/**` | WP-00 | `ComboSplitTest`, `RenameShowsOnOtherScreensTest` |
| **WP-04 Inventory** | Mục 3.3 và 7.2: sổ chỉ-thêm (migration + trigger + grant script), `StockBalanceCalculator`, baseline, chuyển khu, đề xuất/duyệt, màn Sổ kho (+ tab Tồn kho) và Duyệt điều chỉnh | `app/Modules/Inventory/**` | WP-00 (dùng bản giả Catalog/Identity đến khi WP-01/03 có) | `LedgerAppendOnlyIntegrationTest` (SQLite + PG), `StaffSeesOnlyOwnProposalsTest`, `AdjustmentApprovalTest` |
| **WP-05 Orders A** | Phiên in, phiếu, hàng bổ sung, vận đơn, thống kê ngày, `ReceiveSessionFromSkill` + API route, màn Phiên in đơn và Vận đơn | `app/Modules/Orders/{Domain/PrintSession,Domain/Shipment,Application/{Commands,Queries}/{PrintSession,Shipment},Infrastructure/{PrintSession,Shipment},Presentation/Filament/Pages/{PrintSessions,Shipments}.php, …}` | WP-00, WP-04 | `ConfirmExportTest`, `PastedCodesPersistTest`, `IdempotentIngestTest`, `SupplementAfterConfirmTest` |
| **WP-06 Orders B** | `DayClose` + Reconciliation: `DayLock`, `DatabaseDayLockGuard`, trigger khoá ngày, đối chiếu, `UploadSaleworkExcel`, `CorrectSlipFromExcel`, `OrderCountMatcher`, màn Đối chiếu Salework | `app/Modules/Orders/{Domain/DayClose,Domain/Reconciliation,Application/*/{DayClose,Reconciliation},Infrastructure/{DayClose,Reconciliation},Presentation/Filament/Pages/Reconciliation*.php}`, `Orders/Providers/ReconciliationBindings.php` | WP-00, WP-04, WP-05 (đọc phiếu qua repository nội bộ) | `DayLockEnforcementTest`, `LedgerDayLockTriggerTest`, `ReconciliationScenarioTest`, `SafeSpreadsheetReaderTest` (zip bomb, XXE, macro, công thức) |
| **WP-07 Returns** | Mục 3.5 + màn Hàng bom/huỷ/hoàn | `app/Modules/Returns/**` | WP-00, WP-04, WP-05 | `InspectParcelsLedgerGoodOnlyTest`, `HandoverScanTest`, `ReturnCaseAdminOnlyTest` |
| **WP-08 StockTake** | Mục 3.6 + màn Đếm kho (mù, dùng trên điện thoại) và Bảng chênh tồn | `app/Modules/StockTake/**` | WP-00, WP-04, WP-05 | `CountPageNeverContainsBookStockTest`, `VarianceCalculatorTest` (thuần), `CloseConditionsAreRealTest`, `OneOpenRoundTest` (cả hai driver) |
| **WP-09 Reporting** | Mục 3.7: Hôm nay, Báo cáo tháng, xuất CSV an toàn | `app/Modules/Reporting/**` | WP-04 đến WP-08 (hợp đồng đã đóng băng, dùng bản giả đến khi có) | `TodayDashboardComputedTest`, `MonthlyReportClosingEqualsLedgerTest`, `CsvBomAndFormulaEscapeTest` |
| **WP-10 Thế giới demo** | `DemoWorld`, `DemoTimeline`, `DemoBackfiller`, `DemoWorkbookFactory`, gom `*DemoSteps` của các module (mỗi module viết file `*DemoSteps` trong thư mục `Database/Demo` của mình, **WP-10 chỉ viết khung và bộ kiểm**), `sf:demo:seed`, `sf:demo:reset`, `DemoWorldInvariantsTest`, kịch bản duyệt tay | `database/seeders/**`, `app/Modules/SharedKernel/Demo/**`, `tests/Feature/Demo/**` | WP-01 đến WP-09 | Một lệnh dựng đủ thế giới 26/11, 27/11; invariants xanh; hai lần seed cho cùng `row_hash` cuối |
| **WP-11 Bảo mật vận hành** | Docker (web, queue, scheduler, PostgreSQL 16, vai trò DB và `sf:db:grants`), CI (kiến trúc, unit, tích hợp SQLite + PG, `composer audit`, quét bí mật, Pint), tiêu đề HTTP/CSP thử nghiệm, runbook (xoay `APP_KEY`, khôi phục + xác minh chuỗi băm, lập neo), `docs/security/*` (mô hình đe dọa, kiểm thử xâm nhập tự kiểm) | `docker/**`, `.github/workflows/**`, `scripts/**`, `docs/security/**`, `docs/runbooks/**` | WP-00 | Pipeline CI chạy toàn bộ; production bị `ProductionSafetyGuard` chặn khi cấu hình sai |
| **WP-12 Dọn bản nháp và truy vết** | Chuyển test nháp (`KhoTest`, `HangHoanTest`, `DemKhoTest`, `BanPhacThaoTest`) thành test đặc tả của module mới (giữ số liệu: 94 mã, −122, …); xoá `app/Support/**`, `app/Filament/**` cũ, `VaiTro`, `DuLieuMau`; `docs/traceability.md` (mục 11 thành bảng chạy được); cập nhật README | `tests/Feature/Legacy/**` (tạm), `app/Support/**` (xoá), `app/Filament/**` (xoá), `docs/**` (trừ `docs/_design`, `security`, `runbooks`) | WP-01 đến WP-10 | Không còn `App\Support\Kho`; toàn bộ test đặc tả xanh |

### 13.1 Thứ tự và lịch (hôm nay thứ Hai 30/11; demo thứ Sáu 04/12)

| Ngày | Việc | Ghi chú |
|---|---|---|
| T2 30/11 | WP-00 (nền tảng + hợp đồng + test kiến trúc) | Chặn mọi WP khác; làm **trước tiên**, ưu tiên hợp đồng và pipeline hơn là hoàn thiện hạ tầng phụ |
| T3 01/12 | WP-01, WP-02, WP-03, WP-04 song song | Mỗi WP dùng bản giả của module chưa xong |
| T4 02/12 | WP-05, WP-06, WP-07, WP-08 song song | Ưu tiên lát cắt dọc "xác nhận phiên in → sổ kho → đối chiếu → khoá ngày" và "đếm mù → bảng chênh" |
| T5 03/12 | WP-09, WP-10, tích hợp, sửa lỗi, WP-11 (CI/Docker tối thiểu) | Đóng băng tính năng cuối ngày |
| T6 04/12 sáng | Diễn tập demo theo kịch bản; WP-12 phần còn lại làm sau demo | |

**Đường cắt cho demo thứ Sáu** (nếu chậm):

| Bắt buộc có | Có thể làm sau (P2) |
|---|---|
| Đăng nhập thật + 2FA cho Admin, switcher cho nhân viên; pipeline phân quyền; sổ kho chỉ-thêm với trigger (SQLite) + chuỗi băm; xác nhận phiên in; khoá ngày; đối chiếu Excel (file xlsx thật qua bộ đọc an toàn); đếm mù + bảng chênh; hàng hoàn; Hôm nay; báo cáo tháng; Lịch sử sửa; Sức khoẻ hệ thống (bản tối thiểu có "chuỗi băm hợp lệ") | Lịch sử mật khẩu, phân vùng audit, four-eyes mở khoá, neo băm ra ngoài (chỉ log), CSP chế độ chặn (dùng Report-Only), giao diện Token API (cấp bằng artisan), PostgreSQL trong CI (demo dùng SQLite), grant PG (chỉ có script và tài liệu) |

---

## 14. Rủi ro và câu hỏi mở

### 14.1 Rủi ro

| ID | Rủi ro | Mức | Giảm thiểu | Chủ |
|---|---|---|---|---|
| R1 | Chuỗi băm tuần tự hoá việc ghi sổ/audit (một đầu chuỗi) | Thấp (cửa hàng nhỏ, hàng trăm dòng/ngày) | Giữ giao dịch ngắn; đo p95; nếu cần chuyển sang chuỗi theo ngày nghiệp vụ | WP-04, WP-02 |
| R2 | CSP nghiêm ngặt có thể vỡ Alpine/Livewire/Filament (`unsafe-eval`) | Trung bình | Thử `livewire.csp_safe`; nếu vỡ dùng `Report-Only` và ghi rủi ro; không chặn demo | WP-11 |
| R3 | API Filament MFA (tên tham số bắt buộc theo vai, hook sau xác thực) chưa được xác minh ở bản 5.12 | Trung bình | Đọc `HasAuth.php`, `AppAuthentication.php` trước khi viết; có phương án dự phòng: middleware riêng `EnsureTwoFactorForRole` | WP-01 |
| R4 | `openspout/openspout` là phụ thuộc gián tiếp (qua Filament), không khai báo ở `composer.json` | Trung bình | `composer.lock` ghim phiên bản; bọc sau cổng `SpreadsheetReader`; phương án dự phòng `ZipArchive + XMLReader` | WP-00 |
| R5 | Trigger SQLite và PostgreSQL lệch hành vi | Trung bình | Bộ `Integration` chạy cả hai driver ở CI; test thật cho `UPDATE/DELETE/INSERT sau khoá` | WP-04, WP-11 |
| R6 | Trigger khoá ngày đọc bảng module khác (vi phạm cô lập module ở cấp DB) | Thấp | Ghi trong `CROSS_MODULE_GUARDS`; thay bằng hợp đồng nếu tách DB | WP-06 |
| R7 | Reset demo xung đột với chỉ-thêm | Đã xử lý | Reset bằng `migrate:fresh` dưới role migrator, không bằng `DELETE` | WP-10 |
| R8 | Thành phần Combo 3 Yoneya và "Kem ủ + Oil" chưa xác nhận | Nghiệp vụ | `compositionConfirmed=false` → không tách, cảnh báo | WP-03 |
| R9 | Một Admin tự mở khoá ngày và ghi lại (không có người thứ hai) | Trung bình | Cờ `stockforest.four_eyes.reopen_day` (cần Admin thứ hai xác nhận); mặc định tắt (SPEC chỉ yêu cầu lý do); mọi lần mở đều audit và thông báo cho Admin khác | WP-06 |
| R10 | Yêu cầu đếm lại tự gợi ý có chênh (rò đếm mù mức thấp) | Thấp | Chỉ hiện sản phẩm + khu; tuỳ chọn thêm mục đếm lại nhiễu | WP-08 |
| R11 | Livewire serialise thuộc tính public ra trình duyệt (rò dữ liệu) | Cao nếu bỏ sót | Test A9 + test HTML/`wire:snapshot`; DTO riêng cho màn đếm | WP-08 |
| R12 | Sai múi giờ (UTC lưu, VN hiển thị) làm lệch `business_date` quanh nửa đêm | Trung bình | `BusinessDate::fromInstant` duy nhất; test các mốc 16:59/17:00 UTC | WP-00 |
| R13 | Mốc `watermark` đặt sai lúc go-live hoặc dòng nhập muộn "đã nằm trong số đếm" bị tính hai lần | Cao nếu bỏ qua | Quy trình go-live: chốt giờ cắt, đóng băng nhập, `RecordOpeningBaseline` ngay sau đếm; dòng nhập sau mốc **được coi là sau mốc**; runbook + màn cảnh báo "mốc cũ hơn dòng lùi ngày" | WP-04, WP-11 |
| R14 | Aggregate `StockTakeRound` lớn (nhiều lần nộp) | Thấp | Repository nạp lười; tính chênh bằng truy vấn tổng hợp | WP-08 |
| R15 | Ảnh chụp tên người (`actor_name`) lệch khi đổi tên | Thấp | Chấp nhận (đúng bản chất lịch sử); `actor_id` vẫn liên kết | WP-02 |
| R16 | Dùng sai `delta` của dòng `Transfer` (bị loại khỏi tổng) | Trung bình | Một hàm tính tồn duy nhất; test có dòng chuyển; tài liệu 7.2.4 | WP-04 |
| R17 | Mã nháp 10 nghìn dòng chứa quy tắc ẩn mà tài liệu chưa nêu | Trung bình | WP-12 chuyển test nháp thành test đặc tả **trước khi xoá**; không xoá lớp nào chưa có test tương đương | WP-12 |
| R18 | Lịch rất chặt (4 ngày) | Cao | Hợp đồng đóng băng, song song, đường cắt demo (13.1); thà bỏ P2 hơn bỏ kiểm thử bảo mật lõi | Trưởng nhóm |
| R19 | Mất bản sao lưu hoặc bản sao lưu bị giả mạo | Trung bình | Backup mã hoá, thử khôi phục, `VerifyAuditChain` sau khôi phục, đối chiếu với neo | WP-11 |
| R20 | Nhân viên gõ thông tin khách vào ghi chú dưới dạng không khớp mẫu | Thấp | Heuristic + nhắc nhở trên form; không thể loại bỏ hoàn toàn | WP-00 |

### 14.2 Câu hỏi mở cho trưởng nhóm

| # | Câu hỏi | Khuyến nghị |
|---|---|---|
| Q1 | Demo mặc định đợt 25/11 có 6 khu đã nộp (SPEC) hay 4 khu A đến D (DANG_DO)? | `full` theo SPEC; thêm đợt mới có "Điền số mẫu" để sếp thử đếm |
| Q2 | Có bật "hai người" (four-eyes) cho `ReopenDay`? | Không cho buổi demo (SPEC chỉ cần lý do); bật bằng cấu hình ở production |
| Q3 | Bắt buộc 2FA cho nhân viên? | Chỉ Admin bắt buộc ở demo; `require_two_factor_for_all=true` ở production |
| Q4 | Nơi chứa neo băm ngoài máy (email chủ, kho object, máy khác)? | Kênh log `anchor` tới nơi chị khách chỉ định; chưa cần cho demo |
| Q5 | Quy trình go-live: ai chốt giờ cắt và mốc tồn đầu tiên (R13)? | Admin + người kiểm tổng; ghi vào runbook |
| Q6 | Dữ liệu khách có thể xuất hiện ở tab `CASE TRẢ HÀNG HOÀN TIỀN` của sheet gốc (chứa tên người dùng) | Không nhập tab này; hồ sơ trong app chỉ có mã đơn của sàn; xác nhận với chị khách |
| Q7 | Có cần lưu IP của sự kiện bảo mật? | Có (chỉ category `security`), giữ 12 tháng; xác nhận quy định nội bộ |

---

## Phụ lục A. Trang Filament hiện có và module đích

| Trang/widget nháp | Module | Lớp đích (gợi ý) |
|---|---|---|
| `HomNay`, `HomNaySoLieu`, `HomNayViecCanLam` | Reporting | `…\Presentation\Filament\Pages\TodayPage`, `Widgets\TodayStats`, `Widgets\TodayTasks` |
| `PhienInDon`, `PhienInDonThongKeNgay` | Orders | `Pages\PrintSessionsPage`, `Widgets\DailyStatistics` |
| `VanDon` | Orders | `Pages\ShipmentsPage` |
| `DoiChieuSalework` | Orders | `Pages\ReconciliationPage` |
| `SoKho` | Inventory | `Pages\LedgerPage` (tab Sổ, tab Tồn kho) |
| `DuyetDieuChinh` | Inventory | `Pages\AdjustmentApprovalPage` |
| `BangChenhTon`, `TomTatBangChenh` | StockTake | `Pages\VariancePage`, `Widgets\VarianceSummary` |
| `DemKho` + `views/filament/dem-kho` | StockTake | `Pages\CountPage` + view `stocktake::count.*` |
| `HangHoan`, `HangHoanSoLieu` | Returns | `Pages\ReturnsPage`, `Widgets\ReturnTiles` |
| `BaoCaoThang` | Reporting | `Pages\MonthlyReportPage` |
| `SanPhamVaCombo`, `BangCombo`, `BangCampaign` | Catalog | `Pages\ProductsAndCombosPage`, `Widgets\ComboTable`, `Widgets\GiftRulesTable` |
| `TaiKhoanVaQuyen`, `MaTranQuyen` | Identity | `Pages\UsersAndRolesPage`, `Widgets\PermissionMatrix` |
| `LichSuSua` | Audit | `Pages\AuditTrailPage` |
| `views/filament/chuyen-vai-tro` | SharedKernel | `Presentation\Filament\TopBar\DemoUserSwitcher` |

## Phụ lục B. Bảng thuật ngữ Việt → Anh

| Việt | Anh (định danh mã) | | Việt | Anh (định danh mã) |
|---|---|---|---|---|
| Sổ cái / Sổ kho | `Ledger` | | Kiện | `ReturnParcel` / `Parcel` |
| Phiên in đơn | `PrintSession` | | Bàn giao | `Handover` |
| Phiếu (Salework) | `Slip` | | Hồ sơ trả hàng | `ReturnCase` |
| Vận đơn / Mã vận đơn | `Shipment` / `TrackingCode` | | Đợt kiểm | `StockTakeRound` |
| Đối chiếu | `Reconciliation` | | Đếm lại | `Recount` |
| Chốt ngày / Khoá ngày | `DayClose` / `DayLock` | | Chênh | `Variance` |
| Hàng bổ sung | `SupplementaryExport` | | Ảnh chụp tồn sổ | `BookSnapshot` |
| Xuất đơn | `OrderExport` | | Mốc (tồn) | `Baseline` |
| Hàng hoàn | `ReturnRestock` (dòng sổ), `Return*` (nghiệp vụ) | | Đề xuất điều chỉnh | `AdjustmentRequest` |
| Khu | `Area` | | Duyệt | `Approve` |
| Sản phẩm / Combo | `Product` / `Combo` | | Lịch sử sửa | `AuditTrail` / `AuditEntry` |
| Đơn vị vận chuyển | `Carrier` | | Tài khoản / Vai trò / Quyền | `UserAccount` / `Role` / `Permission` |
| Quy cách thùng | `CartonSpec` | | Đếm mù | `BlindCount` |
| Chương trình quà | `GiftRule` | | Ghi sau chốt | `AfterClose` |

## Phụ lục C. Khoá cấu hình `config/stockforest.php`

| Khoá | Mặc định | Ghi chú |
|---|---|---|
| `demo.enabled` | `false` | Bật nhãn "Dữ liệu mẫu", công cụ demo, `DemoClock` |
| `demo.user_switcher` | `false` | Chuyển người dùng không mật khẩu (chỉ demo) |
| `demo.profile` | `full` | `full` hoặc `counting-trial` |
| `security.require_two_factor_roles` | `['admin']` | Vai bắt buộc 2FA |
| `security.require_two_factor_for_all` | `false` | Production nên `true` |
| `security.recent_auth_minutes` | `15` | Step-up |
| `security.session_absolute_hours` | `12` | |
| `security.login_throttle_per_minute` | `5` | |
| `security.password_min_length` | `12` | |
| `security.four_eyes.reopen_day` | `false` | R9 |
| `import.max_bytes` | `5242880` | |
| `import.max_rows` | `5000` | |
| `api.skill.throttle_per_minute` | `60` | |
| `audit.anchor_channel` | `anchor` | Kênh log neo băm |
