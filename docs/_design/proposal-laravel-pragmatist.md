# StockForest: đề xuất kiến trúc (góc nhìn "Laravel pragmatist")

Tác giả: architect, góc nhìn laravel-pragmatist. Ngày soạn: 30/11/2026. Demo cho sếp: thứ Sáu 04/12/2026 (còn 4 ngày làm việc).
Phạm vi: chỉ thiết kế, không có mã ứng dụng. Mọi định danh mã nguồn dùng tiếng Anh theo bảng thuật ngữ ở mục 0.3; văn bản và nhãn giao diện dùng tiếng Việt.

Nguồn đã đọc: `SPEC.md` (thắng khi lệch), `gaps.json` (36 chỗ hở + `shared_store_proposal`), `DANG_DO.md`, `Phan_tich_chuc_nang_app.md`, và mã nháp trong `src/app/Support/Kho` (khoảng 10 nghìn dòng, 15 lớp tĩnh + 8 lớp dữ liệu mẫu), `src/app/Filament`, `src/tests` (53 test theo DANG_DO, là "đặc tả chạy được" của các luật nghiệp vụ).

Đã kiểm trong `src/vendor` (không dùng mạng, không chạy composer), vì thiết kế dựa vào các điểm này:

| Điểm | Kết quả | Hệ quả thiết kế |
|---|---|---|
| Filament 5.12 có `Panel::multiFactorAuthentication($providers, $setUpRequiredAction, bool $isRequired)` và `AppAuthentication::recoverable()` | Có | 2FA TOTP + mã khôi phục dùng đồ có sẵn, không tự viết |
| `Table::records(?Closure $dataSource)` (bảng lấy dữ liệu tuỳ ý, không cần Eloquent) | Có | Trang Filament có thể hiển thị kết quả của query handler (DTO) mà không chạm Eloquent trong Presentation |
| `Panel::plugin()` và `discoverPages/Widgets/Clusters(in:, for:)` | Có | Mỗi module là một Filament plugin, panel duy nhất gom lại |
| `pragmarx/google2fa(-qrcode)`, `openspout`, `danharrin/livewire-rate-limiting` có trong vendor | Có | TOTP và QR sẵn; đọc xlsx có thể dùng `openspout` sau demo (cần khai báo trực tiếp trong composer, việc của sau Friday) |
| `spatie/laravel-permission` | Không có | RBAC tự viết, nhỏ, nằm trong module Identity |
| `config/database.php` sqlite có khoá `transaction_mode` | Có | Dùng `IMMEDIATE` cho SQLite để tránh deadlock nâng khoá |
| PHP local: `pdo_sqlite`, `intl`, `tokenizer` có; `pdo_pgsql` không có | Hệ quả | PostgreSQL 16 chỉ chạy được trong Docker/CI; kiểm thử cục bộ chạy SQLite |

---

## 0. Tóm tắt điều hành

### 0.1 Quan điểm

1. **DDD mỏng nhưng giữ đường biên.** Bốn tầng cố định trong mỗi module: `Domain`, `Application`, `Infrastructure`, `Presentation`, cộng một thư mục `Contracts` là mặt công khai duy nhất của module. Không thêm tầng nào khác. Không event sourcing, không CQRS tách DB, không command bus của bên thứ ba, không repository tổng quát, không outbox.
2. **Modular monolith, một DB, một panel Filament.** Chín module (kể cả SharedKernel), nằm trong `App\Modules\*` (đúng PSR-4 `App\` hiện có, không sửa composer).
3. **Eloquent chỉ nằm trong `Infrastructure`.** Aggregate là lớp PHP thuần (không `extends Model`). Model Eloquent đặt tên hậu tố `Record` và không bao giờ rời khỏi `Infrastructure`.
4. **Trang Filament gọi use case, không gọi repository.** Ghi: `Handler` (command). Đọc: `QueryHandler` trả DTO. Bảng Filament dùng `->records()` với DTO, không `->query()` với Eloquent.
5. **Đường biên giữa module bằng interface trong `Contracts`**, đồng bộ trong cùng một transaction khi cần nhất quán, sự kiện miền chỉ cho phản ứng không cần nhất quán. Đồ thị phụ thuộc khai báo trong mã (mỗi module có một `ModuleDescriptor`) và được test kiểm tự động là không có chu trình và mã thật không vượt khai báo.
6. **Mọi luật trong SPEC.md nằm trong Domain hoặc Application**, không nằm trong trang. Trang chỉ hiển thị điều kiện bằng đúng predicate của use case (`can...`), nên "nút ẩn" và "bị từ chối" không lệch nhau.
7. **Đóng "khoá ngày", "sổ cái chỉ thêm", "không tự duyệt", "đếm mù" ở nhiều lớp**: kiểu dữ liệu (DTO đếm mù không có trường tồn sổ), Domain (chính sách), Application (template handler tự gọi `DayLockGuard`), DB (trigger chặn UPDATE/DELETE trên sổ cái và nhật ký), và test kiến trúc.
8. **Chiến lược chuyển đổi (strangler).** Lớp tĩnh `App\Support\Kho\*` giữ nguyên đến khi từng màn được nối sang module mới; 53 test cũ được chuyển thể từng cái một thành test của use case mới (đó là bộ kiểm thử đặc tả); xoá lớp cũ ở gói cuối.

### 0.2 Mười quyết định cốt lõi (có chủ ý, ngược chiều số đông ở vài chỗ)

| # | Quyết định | Lý do ngắn |
|---|---|---|
| D1 | **Không khoá ngoại (FK) giữa các module.** Tham chiếu chéo bằng khoá tự nhiên (`product_key`, `area_code`, `carrier_code`, mã phiên, mã vận đơn) hoặc `user_id` không FK. FK thật chỉ trong cùng module. Toàn vẹn nhờ: danh mục không bao giờ bị xoá (chỉ ngừng dùng), kiểm ở use case qua Contracts, và lệnh `integrity:check` quét mồ côi (chạy trong test và nightly). | Module độc lập về migration/seeder/thứ tự xoá; tách schema về sau; SQLite và PostgreSQL xử FK khác nhau |
| D2 | **Sổ kho là sổ cái chỉ thêm + bảng số dư dẫn xuất** `inventory_stock_balances` cập nhật cùng transaction. Số dư luôn bằng mốc + tổng dòng (có lệnh `inventory:verify-balances` và test). | Đọc tồn O(1), không cần tính lại; vẫn kiểm chứng được |
| D3 | **Một role mỗi user** (`users.role_id`), quyền là tập khoá chuỗi `module.area.action` lưu ở `role_permissions`. Admin KHÔNG phải siêu quyền ngầm: được cấp tường minh bằng lệnh `permissions:sync` mỗi lần triển khai. Role mới thêm được qua UI. | Mở rộng được, kiểm toán được, không có đường vòng "is_admin" |
| D4 | **"Không tự duyệt", "không sửa đè sổ", "không xoá" là bất biến, không phải quyền.** Không có khoá quyền cho chúng (khác nháp cũ có `tu_duyet`, `sua_de_so` cùng là `false` trong bảng); ma trận quyền hiển thị chúng như hàng cố định. | Không ai gán nhầm được |
| D5 | **Nhật ký sửa ghi tường minh trong handler, cùng transaction**, không dùng Eloquent observer. Test kiến trúc bắt buộc mỗi handler hoặc ghi nhật ký hoặc khai `#[NoAudit('lý do')]`. Nhật ký có chuỗi băm (hash chain) và trigger chặn sửa/xoá. | Observer vô hình và đi vòng được; chuỗi băm phát hiện can thiệp trực tiếp DB |
| D6 | **Khoá ngày là cổng chung ở SharedKernel (`DayLockGuard`), cài đặt ở Inventory (`DayClose`).** Template của `CommandHandler` tự gọi cổng cho mọi command mang `#[GuardsBusinessDate]`. | Mọi module (Fulfillment, Inventory, StockTake...) dùng được mà không phụ thuộc vòng |
| D7 | **Giờ giả lập chỉ là một cài đặt khác của `Clock`** (`DemoClock`), bật bằng `APP_DEMO=true`. Mã nghiệp vụ cấm `now()` trực tiếp (test kiểm). | Dữ liệu mẫu 26/11 và 27/11 tái tạo được bit-by-bit |
| D8 | **Dữ liệu mẫu đi qua chính use case** (không INSERT tắt) cho ngày 26/11, 27/11 và các kiểm kê; chỉ lịch sử trước mốc (01 đến 25/11) nạp hàng loạt qua `ImportLedgerHistory`. | Nhật ký sửa của dữ liệu mẫu tự nhất quán; bất biến được kiểm ngay lúc seed |
| D9 | **2FA dùng cơ chế sẵn của Filament** (TOTP + mã khôi phục), bắt buộc cho role có quyền quản trị. Đăng nhập, đổi mật khẩu, chặn dò (rate limit), khoá tài khoản nằm trong module Identity. Công cụ "chuyển nhanh tài khoản" của bản nháp chỉ còn trong môi trường demo, bị chặn hẳn khi `APP_ENV=production`. | Khách yêu cầu bảo mật mạnh; giữ nhịp demo |
| D10 | **Màn hình sống trong module sở hữu nghiệp vụ**; trang "Hôm nay" và "Báo cáo tháng" ở module Reporting (đọc-thuần), lấy việc cần làm bằng tag `WorkItemProvider` do mỗi module tự đóng góp, nên Reporting không phải biết ruột module khác. | Đảo ngược phụ thuộc, thêm module không sửa Reporting |

### 0.3 Bảng thuật ngữ Việt sang Anh (dùng cho tên lớp, bảng, cột)

| Việt (nháp) | Anh | Việt (nháp) | Anh |
|---|---|---|---|
| SoCai / Sổ kho | Ledger (`LedgerEntry`) | DotKiem | StockTakeRound |
| Mốc (moc) | Anchor (`StockAnchor`) | HoanHang (kiện) | ReturnParcel |
| PhienIn | PrintSession | Hồ sơ trả hàng | ComplaintCase |
| Phiếu Salework | Slip (`PrintSessionSlip`) | DoiChieu | Reconciliation |
| Hàng bổ sung | Supplement | ChotNgay / khoá ngày | DayClose / DayLock |
| VanDon / mã vận đơn | Shipment / TrackingCode | DeXuat | AdjustmentProposal |
| DanhMuc | Catalog | Khu (A..F) | StorageArea (`AreaCode`) |
| Đơn vị vận chuyển | Carrier | NhatKy / Lịch sử sửa | AuditEntry / AuditTrail |
| NguoiDung / Quyen | UserAccount / Permission | Đếm lại | Recount |
| Chênh | Variance | Hàng ra vào khi đếm | AreaMovement |
| Đạt / Bể / Đã dùng / Tráo / Thiếu | Good / Broken / Used / Swapped / Missing | Quà, Bù hàng, Hỏa tốc, Ngoài sàn | Gift, Replacement, Express, OffPlatform |

---

## 1. Bounded context và module

Chín module. Thứ tự dưới đây cũng là thứ tự tầng của đồ thị (tầng thấp không biết tầng cao).

| # | Module (`App\Modules\...`) | Trách nhiệm | Màn hình sở hữu (nhãn tiếng Việt, slug giữ nguyên) | Tầng |
|---|---|---|---|---|
| 1 | **SharedKernel** | Kiểu giá trị dùng chung, các cổng (port) xuyên suốt: `Clock`, `TransactionRunner`, `EventBus`, `Authorizer`, `ActorContext`, `UserDirectory`, `AuditRecorder`, `DayLockGuard`, `SequenceGenerator`, `IdempotencyStore`, `Notifier`, `BlockerProvider`, `WorkItemProvider`, `HealthProbe`, `DemoSeeder`; lớp nền `CommandHandler`/`QueryHandler`; helper Filament (`TableQueryAdapter`, `HandlesBusinessErrors`); tiện ích test kiến trúc | Không có màn hình riêng (chỉ helper) | 0 |
| 2 | **Identity** | Tài khoản, vai trò, quyền, đăng nhập, 2FA, đổi mật khẩu, khoá/mở khoá, phiên đăng nhập, ma trận quyền | Đăng nhập, Xác thực 2 bước, **Hồ sơ và bảo mật** (mới), **Tài khoản và quyền** (`tai-khoan`) | 1 |
| 3 | **Audit** | Nhật ký sửa chỉ thêm + chuỗi băm, tra cứu, xuất CSV, kiểm chuỗi, sức khoẻ hệ thống | **Lịch sử sửa** (`lich-su`), **Sức khoẻ hệ thống** (mới, `suc-khoe-he-thong`) | 1 |
| 4 | **Catalog** | Dữ liệu gốc: sản phẩm, combo, khu (thứ tự phiếu đếm), đơn vị vận chuyển và tiền tố mã | **Sản phẩm và combo** (`san-pham`) | 1 |
| 5 | **Inventory** | Sổ kho (ledger chỉ thêm), mốc tồn, số dư, chuyển khu, đề xuất và duyệt điều chỉnh, khoá ngày (`DayClose`), báo cáo tồn | **Sổ kho** (`so-kho`, có tab **Tồn kho** chỉ Admin), **Duyệt điều chỉnh** (`duyet-dieu-chinh`) | 2 |
| 6 | **Fulfillment** | Phiên in đơn, phiếu Salework, hàng bổ sung, xác nhận xuất (ghi sổ), vận đơn (mã, trạng thái), đối chiếu Salework, chốt ngày | **Phiên in đơn** (`phien-in-don`), **Vận đơn** (`van-don`), **Đối chiếu Salework** (`doi-chieu-salework`) | 3 |
| 7 | **StockTake** | Đợt kiểm, nộp số đếm theo khu (đếm mù), đếm lại, hàng ra vào khi đếm, bảng chênh, điều kiện chốt đợt | **Đếm kho** (`dem-kho`), **Bảng chênh tồn** (`bang-chenh`) | 3 |
| 8 | **Returns** | Kiện hoàn/bom/huỷ, kiểm hàng hoàn, hồ sơ trả hàng (khiếu nại); quét bàn giao gọi sang Fulfillment | **Hàng bom, huỷ, hoàn** (`hang-hoan`; 3 tab: Quét bàn giao, Kiện về, Hồ sơ trả hàng) | 4 |
| 9 | **Reporting** | Chỉ đọc: tổng hợp việc cần làm, báo cáo tháng, xuất CSV | **Hôm nay** (trang chủ), **Báo cáo tháng** (`bao-cao-thang`) | 5 |

Ngoài module: `App\Platform\*` (gốc ghép, không ai phụ thuộc vào nó): thanh trên cùng, công cụ demo ("Làm lại dữ liệu mẫu", chuyển nhanh tài khoản, đồng hồ giả), chủ đề giao diện, middleware tiêu đề bảo mật, lệnh `modules:cache`. Xem mục 7.

Ghi chú về chia ranh giới (có chủ ý):
- **Khoá ngày ở Inventory, lệnh "Chốt ngày" ở Fulfillment.** Điều kiện chốt (mọi phiên đã xác nhận, đối chiếu khớp hoặc đã giải thích, hết phiếu nháp) là nghiệp vụ đơn hàng; ảnh hưởng của khoá (chặn ghi sổ lùi ngày) là nghiệp vụ kho. Fulfillment kiểm điều kiện rồi gọi `Inventory\Contracts\DayClosing::lock()`.
- **Đối chiếu (Reconciliation) nằm trong Fulfillment** ở dạng thư mục con riêng (`PrintSessions`, `Shipments`, `Reconciliation`). Rủi ro: Fulfillment là module lớn nhất (khoảng 35% công). Giảm thiểu: ba gói việc song song với thư mục sở hữu rời nhau (mục 11); nếu trễ, tách `Reconciliation` thành module thứ mười không phải đổi mã vì ranh giới thư mục và Contracts đã đúng (xem R2).
- **Đề xuất điều chỉnh ở Inventory** (vì nó kết thúc bằng một dòng sổ) nhưng được tạo từ màn Bảng chênh của StockTake qua `Inventory\Contracts\AdjustmentProposals`.
- **Danh mục đơn vị vận chuyển ở Catalog**, vì phân loại mã (`CarrierDirectory::resolve`) cần ở nhiều module (Fulfillment dán mã, Returns, Reporting).

---

## 2. Thiết kế từng module

Quy ước chung cho mọi module, để các bảng dưới ngắn gọn:

- **Command** = lớp `XxxCommand` (readonly, chỉ scalar/mảng/VO) + `XxxHandler extends CommandHandler`. Handler tự: kiểm quyền theo `#[Requires(Permission::X)]`, mở transaction, (nếu command có `idempotencyKey`) bọc `IdempotencyStore`, (nếu có `#[GuardsBusinessDate]`) gọi `DayLockGuard`, chạy `execute()`, ghi nhật ký, phát sự kiện sau commit.
- **Query** = `XxxQuery` + `XxxQueryHandler extends QueryHandler`, trả DTO `final readonly` hoặc `Page<T>`; luật nhìn thấy dữ liệu (đếm mù) áp dụng ở đây, không ở trang.
- Mọi `ProductKey`, `AreaCode`, `BusinessDate`, `UserId` là VO của SharedKernel.
- Mọi dòng "Lý do" là VO `Reason` (đã cắt khoảng trắng, từ 3 đến 500 ký tự).
- Tên sự kiện miền dùng quá khứ; sự kiện công khai nằm trong `Contracts\Events`.

### 2.1 SharedKernel

**Value object (Domain, công khai):** `BusinessDate` (Y-m-d, múi Asia/Ho_Chi_Minh, `fromString`, `isBefore`, `addDays`, `monthKey`), `YearMonth`, `ProductKey` (`^[a-z0-9_]{2,32}$`), `AreaCode` (`^[A-Z]$`), `UserId` (int dương), `Units` (số nguyên có dấu, khác 0 khi đi vào sổ), `Reason` (VO ở trên), `TrackingCode` (chuẩn hoá chữ hoa, bỏ khoảng trắng), `SalesChannel` (enum `Shopee`, `TikTok`), `Actor` (`?UserId`, `name`, `roleKey`, `isSystem`), `PermissionKey` (interface: `key()`).
**Ngoại lệ:** `BusinessRuleViolation` (mang `errorKey` dịch được như `inventory::errors.day_locked` + tham số), con: `AuthorizationDenied`, `DayLocked`, `ConcurrencyConflict`, `DuplicateOperation`, `NotFound`. Giao diện bắt `BusinessRuleViolation` bằng trait `HandlesBusinessErrors` và hiện thông báo đỏ bằng tiếng Việt (thay `LoiNghiepVu`).
**Lớp nền:** `AggregateRoot` (`recordThat()`, `pullEvents()`), `CommandHandler`, `QueryHandler`, `Page<T>` + `PageRequest` (trang, cỡ trang, sắp xếp, lọc, tìm).
**Hạ tầng:** `SystemClock`, `DemoClock`, `LaravelTransactionRunner` (lồng nhau thì "tham gia" transaction ngoài, thử lại 3 lần khi deadlock), `LaravelEventBus` (đăng ký `DB::afterCommit`), `DatabaseSequenceGenerator`, `DatabaseIdempotencyStore`.
**Bảng:** `sequences`, `idempotency_keys` (mục 4.1).
**Bất biến:** thời gian luôn lấy từ `Clock`; không có hàm tĩnh giữ trạng thái; `BusinessDate` không bao giờ suy ra từ múi UTC.

### 2.2 Identity

**Aggregate `UserAccount`:** `id`, `username` (VO `Username`, so khớp không phân biệt hoa thường qua cột chuẩn hoá), `displayName`, `roleKey`, `status` (`active|locked`), `passwordHash` (VO), `passwordChangedAt`, `mustChangePassword`, `failedLoginCount`, `lockedAt`, `lockedReason`, `mfa` (VO `MfaEnrollment`: `secret`, `recoveryCodes`, `confirmedAt`), `lastLoginAt`, `version`.
**Aggregate `Role`:** `key`, `name`, `description`, `isSystem`, `permissionKeys` (tập). Role hệ thống: `admin`, `staff` (hiển thị "Admin", "Nhân viên"); `admin` không bị xoá, không bị bỏ các quyền khoá hệ thống (`identity.users.manage`, `identity.roles.manage`, `audit.view`) để không tự khoá mình ra ngoài.
**VO:** `Username`, `PlainPassword` (kiểm chính sách), `PasswordHash`, `RoleKey`, `MfaEnrollment`.
**Chính sách mật khẩu:** tối thiểu 12 ký tự, không trùng tên đăng nhập, không nằm trong danh sách 1000 mật khẩu thông dụng đóng gói sẵn, không trùng 3 mật khẩu gần nhất.
**Sự kiện:** `UserCreated`, `UserLocked`, `UserUnlocked`, `UserRoleChanged`, `PasswordChanged`, `MfaEnabled`, `MfaReset`, `LoginSucceeded`, `LoginFailed`, `SessionsRevoked` (nhóm an ninh, ghi vào nhật ký loại `security`).
**Repository (Domain):** `UserAccountRepository` {`find(UserId)`, `findByUsername(Username)`, `save(UserAccount)`, `countActiveHolding(PermissionKey)`, `nextId()`}, `RoleRepository` {`find(RoleKey)`, `all()`, `save(Role)`, `delete(RoleKey)`}.
**Dịch vụ miền:** `LastAdminGuard` (không khoá/hạ vai/xoá người cuối cùng còn đủ quyền quản trị), `PasswordPolicy`, `LoginThrottlePolicy` (5 lần sai trong 1 phút theo cặp tên + IP thì chặn 1 phút; 10 lần liên tiếp thì khoá mềm 15 phút).

| Use case | Input | Output | Quyền | Ghi chú |
|---|---|---|---|---|
| `AttemptLogin` (command) | `username`, `password`, `ip`, `userAgent` | `LoginOutcome` {`userId`, `needsMfa`, `mustChangePassword`} | công khai | Đếm sai, khoá mềm, ghi nhật ký `security`; thông báo lỗi chung không lộ "sai tên" hay "sai mật khẩu" |
| `CreateUser` | `username`, `displayName`, `roleKey`, `temporaryPassword` | `UserId` | `identity.users.manage` | Buộc đổi mật khẩu lần đầu |
| `UpdateUser` | `userId`, `displayName`, `roleKey` | void | `identity.users.manage` | Không tự hạ vai mình; `LastAdminGuard` |
| `LockUser` / `UnlockUser` | `userId`, `reason` | void | `identity.users.manage` | Không khoá chính mình, không khoá Admin cuối cùng; khoá thì thu hồi mọi phiên |
| `ResetPassword` | `userId` | mật khẩu tạm một lần (hiện đúng một lần) | `identity.users.manage` | Thu hồi phiên, buộc đổi |
| `ChangeOwnPassword` | `current`, `new` | void | `identity.profile.manage` | Thu hồi các phiên khác |
| `ResetMfa` | `userId`, `reason` | void | `identity.users.manage` | Ghi nhật ký `security` |
| `DefineRole` / `GrantPermissions` | `key`, `name`, `permissionKeys` | void | `identity.roles.manage` | Kiểm khoá hệ thống; khoá quyền phải có trong `PermissionRegistry` |
| `RevokeSessions` | `userId` | số phiên | `identity.users.manage` | Xoá hàng trong `sessions` |
| `ListUsers` (query) | `PageRequest` | `Page<UserRow>` | `identity.users.manage` | Dùng chung cho ô chọn người phụ trách đếm lại qua `UserDirectory` |
| `GetPermissionMatrix` (query) | — | `PermissionMatrix` (hàng: quyền gom theo nhóm module; cột: role; ô: được/không; cộng các hàng cố định "không ai có": sửa đè sổ, tự duyệt) | `identity.users.manage` | Dựng từ `PermissionRegistry` + `role_permissions`, không từ bảng viết tay |
| `GetMySecurityProfile` (query) | — | `SecurityProfile` | `identity.profile.manage` | Trạng thái 2FA, phiên đang mở |

**Invariants của Identity:** tên đăng nhập duy nhất (không phân biệt hoa thường); không bao giờ lộ mật khẩu hoặc bí mật 2FA trong DTO, log hoặc nhật ký (giá trị bị che); tài khoản khoá không đăng nhập được và mọi phiên bị thu hồi; luôn còn ít nhất một người đang dùng giữ `identity.users.manage`; người dùng không tự đổi vai/khoá chính mình; role `admin` bắt buộc 2FA (cấu hình `stockforest.security.mfa_required_roles`).
**Hạ tầng đặc biệt:** `Infrastructure/Auth/UserRecord` là model Eloquent đồng thời là `Authenticatable`, `FilamentUser`, `HasAppAuthentication`, `HasAppAuthenticationRecovery`. Đây là **ngoại lệ duy nhất, ghi tên trong whitelist** của test kiến trúc cho phép Infrastructure import `Filament\Models\Contracts\*` và `Filament\Auth\MultiFactor\*`.
**Cài đặt cổng của Kernel:** `LaravelAuthorizer` (cài `Authorizer`), `AuthActorContext` (cài `ActorContext`), `EloquentUserDirectory` (cài `UserDirectory`), `FilamentNotifier` (cài `Notifier`, dùng bảng `notifications` của Laravel).

### 2.3 Audit

**Thực thể `AuditEntry`** (bản ghi chỉ thêm, không phải aggregate giàu hành vi): `seq` (gapless, cấp trong cùng transaction), `occurredAt`, `businessDate`, `actorId?`, `actorName` + `actorRole` (ảnh chụp tại thời điểm ghi), `category` (`data|security|system`), `action` (như `ledger.record`), `objectType`, `objectId`, `objectLabel` (ảnh chụp tên đọc được), `field?`, `oldValue?`, `newValue?`, `reason?`, `correlationId` (một lệnh nhiều trường cùng id), `ip?`, `prevHash`, `hash`.
Quy tắc ghi: **một dòng cho mỗi trường đổi** (đáp ứng "ai, lúc nào, đối tượng, trường, cũ, mới, lý do"); hành động không có trường (ghi sổ, duyệt, đăng nhập) ghi một dòng `field = null`, `newValue` là tóm tắt JSON.
**Hash:** `hash = sha256(prevHash || canonicalJson(row không gồm hash))`. Đầu chuỗi trong bảng một dòng `audit_chain_head` khoá `FOR UPDATE` (PostgreSQL) hoặc khoá ghi toàn DB (SQLite `IMMEDIATE`). Rollback transaction nghiệp vụ thì dòng nhật ký cũng rollback: **không có thay đổi nào không có nhật ký, không có nhật ký của thay đổi không xảy ra**. Sự kiện an ninh thất bại (đăng nhập sai, bị từ chối quyền) ghi bằng đường riêng `recordOutOfBand()` (transaction độc lập) để không mất khi rollback.
**Repository:** `AuditEntryRepository` {`append(AuditEntry)`, `appendMany(list)`, `head()`, `slice(fromSeq, toSeq)`}; **không có** `update`/`delete` (test kiến trúc cấm).
**Cổng cài đặt:** `HashChainedAuditRecorder` cài `AuditRecorder` của Kernel (`record`, `recordMany`, `recordOutOfBand`).

| Use case | Input | Output | Quyền |
|---|---|---|---|
| `SearchAuditTrail` | `AuditFilter` {`from`,`to`,`actorId?`,`objectType?`,`objectId?`,`action?`,`category?`,`text?`}, `PageRequest` | `Page<AuditRow>` | `audit.view` |
| `GetObjectHistory` | `objectType`, `objectId` | `list<AuditRow>` | `audit.view` |
| `ExportAuditCsv` | `AuditFilter` | `CsvFile` (UTF-8 BOM) | `audit.export` (xuất cũng được ghi nhật ký) |
| `VerifyAuditChain` | `fromSeq?`, `toSeq?` | `ChainVerification` {`ok`, `checked`, `firstBadSeq?`} | `audit.verify` (và lệnh `audit:verify` chạy mỗi đêm) |
| `GetRecentActivity` | `userId`, `limit` | `list<ActivityView>` | chính chủ hoặc `audit.view` |
| `GetSystemHealth` | — | `HealthReport` (gom mọi `HealthProbe`) | `system.health.view` |

**Probe sức khoẻ mặc định:** DB ping, trạng thái migration, hàng đợi (jobs chờ/lỗi), nhịp scheduler, ghi được storage, chuỗi nhật ký còn nguyên (lần kiểm gần nhất), tuổi bản sao lưu gần nhất (file đánh dấu), `integrity:check`, `inventory:verify-balances`, tỉ lệ tài khoản đã bật 2FA, số tài khoản khoá, cờ demo đang bật (cảnh báo đỏ nếu bật ở production), phiên bản ứng dụng/PHP/commit.
**Bất biến:** chỉ thêm; `seq` liên tục; `hash` khớp; sửa DB thủ công bị phát hiện bởi `audit:verify`.

### 2.4 Catalog

**Aggregate `Product`:** `key` (`ProductKey`, bất biến sau khi tạo), `name`, `shortName`, `barcode` (duy nhất), `saleworkCode?` (duy nhất sau chuẩn hoá), `countsInStats` (vào thống kê đơn), `deductsStock` (trừ tồn), `unitsPerCarton?` (quy cách thùng cho phiếu đếm), `active`, `sortOrder`, `version`.
**Aggregate `Combo`:** `key`, `name`, `components` (map `ProductKey` → số lượng > 0), `confirmed`, `active`. Combo chưa xác nhận thành phần (ví dụ "Combo 3 Yoneya") **không bao giờ được tách**, kèm cảnh báo cho tới khi Admin nhập thành phần và xác nhận.
**Aggregate `StorageArea`:** `code` (`AreaCode`), `name`, `description`, `orderedProducts` (thứ tự đúng phiếu giấy; một sản phẩm tối đa một lần/khu), `countsCombos` (khu A), `sortOrder`.
**Aggregate `Carrier`:** `code`, `name`, `channel?`, `prefixes` (tập tiền tố, duy nhất toàn hệ thống: J&T `86`,`85`; BEST `TT`; SPX `SP`; GHN `GY`,`G8` (mẫu thêm theo SPEC 9); Hỏa tốc `25`), `pattern` (regex neo hai đầu), `active`.
**Dịch vụ miền:** `ComboSplitter::split(array $comboCounts): ComboSplit` {`perProduct`, `unsplit` (combo chưa xác nhận)}, `CarrierResolver::resolve(TrackingCode): ?Carrier`, `SaleworkCodeNormalizer`, `PrefixConflictDetector`.
**Sự kiện:** `ProductCreated`, `ProductRenamed`, `ProductDeactivated`, `ProductReactivated`, `ComboRedefined`, `AreaProductsChanged`, `CarrierRulesChanged` (không module nào lưu tên sản phẩm nên đổi tên tự hiện ở mọi màn: INV-7 đúng theo cấu trúc).
**Repository:** `ProductRepository`, `ComboRepository`, `AreaRepository`, `CarrierRepository` (mỗi cái: `find`, `all`, `save`, `exists...`; không `delete`).

| Use case | Input | Output | Quyền |
|---|---|---|---|
| `CreateProduct` | `key`, `name`, `shortName`, `barcode`, `saleworkCode?`, `countsInStats`, `deductsStock`, `unitsPerCarton?` | `ProductKey` | `catalog.manage` |
| `UpdateProduct` | `key`, các trường đổi, `reason?` | void | `catalog.manage` |
| `DeactivateProduct` | `key`, `reason`, `acknowledgeWarnings` | `list<Objection>` | `catalog.manage` (thu thập `DeactivationGuard` (tag): Inventory cảnh báo khi tồn khác 0; Fulfillment CHẶN khi còn phiếu chưa xác nhận có dòng sản phẩm này) |
| `ReactivateProduct` | `key` | void | `catalog.manage` |
| `SaveCombo` / `ConfirmComboComposition` | `key`, `name`, `components`, `confirmed` | void | `catalog.manage` |
| `SaveArea` / `ReorderAreaProducts` | `code`, `name`, `orderedProductKeys` | void | `catalog.manage` |
| `SaveCarrier` | `code`, `name`, `channel?`, `prefixes`, `pattern` | void | `catalog.manage` | Phát hiện trùng tiền tố |
| `ListProducts`, `ListCombos`, `ListAreas`, `ListCarriers` (query) | lọc cơ bản | DTO | `catalog.view` |

**Invariants:** khoá sản phẩm bất biến và không xoá (chỉ ngừng dùng); barcode, mã Salework, tiền tố vận chuyển duy nhất; combo không đệ quy (chỉ chứa sản phẩm); `unitsPerCarton >= 1`; sản phẩm đã ngừng dùng vẫn hiện ở lịch sử nhưng không nhận dòng mới.

### 2.5 Inventory

**Aggregate/thực thể `LedgerEntry`** (bất biến): `id`, `businessDate`, `recordedAt`, `type` (`LedgerEntryType`: `ExportOrder` "Xuất đơn", `Receipt` "Nhập hàng", `ReturnGood` "Hàng hoàn", `Transfer` "Chuyển khu", `Gift` "Quà bổ sung", `Replacement` "Bù hàng", `Sample` "Mẫu / KOC / live", `ShopeeInbound` "Gửi kho Shopee", `Damage` "Hỏng / bể", `Adjustment` "Điều chỉnh"), `productKey`, `quantity` (có dấu, khác 0), `fromArea?`, `toArea?`, `reason?`, `actorId`, `source` (`SourceRef`: `type` ∈ `print_session|supplement|adjustment|return_parcel|manual|stocktake|history`, `id`), `transferGroup?`, `reversesEntryId?`, `postedAfterClose`, `isHistory`, `idempotencyKey`.
**Aggregate `StockAnchor`** (mốc): `effectiveAt`, `label`, `balances` (`ProductKey` → số lượng). Ví dụ: cuối 25/11 = tồn sổ của phiếu kiểm 25/11 (14 sản phẩm; cốc theo `deductsStock`).
**Chiếu `StockBalance`:** `productKey`, `onHand`, `version` (không phải aggregate; chỉ `LedgerPoster` cập nhật).
**Aggregate `AdjustmentProposal`:** `id`, `code` (`DX-0001`), `proposerId`, `productKey`, `area?`, `quantity` (có dấu, ≠ 0), `reason`, `origin?` (`{type:'stocktake_round', id: code}`), `status` (`Pending|Approved|Rejected|Withdrawn`), `resolvedBy?`, `resolvedAt?`, `resolutionNote?`, `ledgerEntryId?`, `roundClosedAt?`, `baseEntryId?` (dòng gốc cần sửa), `version`.
**Aggregate `DayClose`:** `businessDate`, `status` (`Open|Locked`), `lockedBy`, `lockedAt`, `events` (lịch sử khoá/mở khoá kèm người, lúc, lý do).
**VO:** `LedgerEntryType`, `SourceRef`, `TransferGroupId`, `AfterCloseNote`.
**Dịch vụ miền:**
- `LedgerPostingPolicy`: dấu số lượng theo loại (vào: Receipt, ReturnGood > 0; ra: Gift, Replacement, Sample, ShopeeInbound, Damage, ExportOrder < 0; Adjustment/Transfer hai chiều), lý do bắt buộc (Gift, Replacement, Sample, Damage, Adjustment), loại nào được ghi tay (Receipt, ReturnGood, Transfer, Gift, Replacement, Sample, ShopeeInbound, Damage), loại nào chỉ do hệ thống (ExportOrder qua `LedgerPoster` nguồn `print_session|supplement`; Adjustment chỉ qua đề xuất được duyệt).
- `StockCalculator`: `onHand(product, at)` = mốc + tổng dòng sau mốc; trước mốc: mốc trừ tổng dòng giữa `at` và mốc. **Dòng `Transfer` không tính** (không có tồn theo khu; chuyển khu không đổi tổng; dòng một đầu cũng không làm lệch tồn).
- `ApprovalPolicy`: người duyệt khác người đề xuất (so `UserId`, không ngoại lệ cho Admin), người duyệt phải có quyền duyệt.
- `DayLockPolicy`: nhân viên không bao giờ ghi vào ngày đã khoá; Admin chỉ ghi khi có lý do, dòng được đánh dấu `postedAfterClose`; không khoá ngày tương lai.
- `NegativeStockWarning`: tồn âm là cảnh báo (`StockWarning`), không chặn.
- `TransferPairing`: sinh cặp (ra khu đi, vào khu đến) cùng `transferGroup`; phát hiện nhóm chỉ có một đầu.
**Sự kiện:** `LedgerLinesPosted` {`entryIds`, `source`, `productKeys`}, `StockWentNegative`, `TransferLegRecorded`, `AdjustmentProposed`, `AdjustmentApproved`, `AdjustmentRejected`, `AdjustmentWithdrawn`, `DayLocked`, `DayUnlocked`.
**Repository:** `LedgerRepository` {`append(list<LedgerEntry>)`, `findBySource(SourceRef)`, `openTransferGroups()`, `existsByIdempotencyKey`, `sumBetween(...)`; **không update/delete**}, `StockBalanceRepository` {`lockAndGet(list<ProductKey>)` (khoá theo thứ tự khoá tăng dần để tránh deadlock), `apply(deltas)`}, `StockAnchorRepository`, `AdjustmentProposalRepository`, `DayCloseRepository`.

| Use case | Input | Output | Quyền | Chốt |
|---|---|---|---|---|
| `RecordManualEntry` | `businessDate`, `type`, `productKey`, `units` (dương, hướng theo loại), `fromArea?`, `toArea?`, `reason?`, `afterCloseReason?`, `idempotencyKey` | `PostResult` {`entryIds`, `warnings`} | `inventory.ledger.record` (+ `inventory.ledger.record_after_close` khi ngày đã khoá) | Từ chối `ExportOrder`, `Adjustment`; ngày ≤ mốc bị từ chối; `#[GuardsBusinessDate]` |
| `RecordAreaTransfer` | `businessDate`, `productKey`, `units`, `fromArea`, `toArea`, `reason?`, `idempotencyKey` | `TransferGroupId` | `inventory.ledger.record` | Sinh hai dòng nguyên tử |
| `RecordTransferLeg` | `businessDate`, `productKey`, `units`, `area`, `direction`, `group?` | `TransferGroupId` | `inventory.ledger.record` | Cho phép một đầu (sẽ thành điều kiện chặn khi chốt đợt kiểm) |
| `CompleteOpenTransfer` | `group`, `afterCloseReason?` | `entryId` | `inventory.ledger.record` | Ghi đầu còn thiếu |
| `ReverseLedgerEntry` | `entryId`, `reason`, `afterCloseReason?` | `entryId` | `inventory.ledger.reverse` (Admin) | Dòng đảo có `reversesEntryId`, một dòng chỉ đảo một lần |
| `SubmitAdjustmentProposal` | `productKey`, `area?`, `units` (±), `reason`, `origin?`, `baseEntryId?` | `ProposalId` | `inventory.adjustment.propose` | Phát `AdjustmentProposed` thì thông báo người duyệt |
| `ApproveAdjustmentProposal` | `proposalId`, `afterCloseReason?` | `entryId` | `inventory.adjustment.approve` | `ApprovalPolicy`; ghi đúng một dòng `Adjustment` ở giờ duyệt; duyệt lần 2 bị chặn bởi trạng thái và `idempotency_key` duy nhất |
| `RejectAdjustmentProposal` | `proposalId`, `reason` | void | `inventory.adjustment.approve` | |
| `WithdrawAdjustmentProposal` | `proposalId` | void | `inventory.adjustment.propose` | Chỉ người đề xuất, chỉ khi còn chờ |
| `LockDay` / `UnlockDay` | `businessDate` / `businessDate`, `reason` | void | `inventory.day.lock` / `inventory.day.unlock` (Admin) | Mở khoá bắt buộc lý do; cả hai ghi `day_close_events` và nhật ký |
| `SetOpeningAnchor` | `effectiveAt`, `balances` | `AnchorId` | `inventory.anchor.manage` (không role nào mặc định; dùng khi chuyển đổi) | Chỉ một mốc đang hiệu lực |
| `ImportLedgerHistory` | `list<HistoryLine>` | số dòng | `inventory.history.import` (chỉ tác nhân hệ thống) | Chỉ ngày ≤ mốc; `isHistory = true` |
| `ListLedgerEntries` (query) | `LedgerFilter` {ngày, loại, sản phẩm, nguồn, người, chỉ dòng sau chốt}, `PageRequest` | `Page<LedgerEntryRow>` | `inventory.ledger.view` | Nhân viên không thấy dòng `Adjustment` mà đề xuất gốc chưa thuộc đợt đã chốt (đếm mù) |
| `GetStockBoard` (query) | — | `list<StockRow>` {`productKey`, `onHand`, `warning`} | `inventory.stock.view` (Admin) | Tab "Tồn kho"; không có chiều khu |
| `ListAdjustmentProposals` (query) | `status?`, `PageRequest` | `Page<ProposalRow>` | `inventory.adjustment.propose` | Nhân viên chỉ thấy đề xuất của chính mình (mọi trạng thái) + dòng đã duyệt của đợt đã chốt |
| `GetDayStatus`, `ListOpenTransfers` (query) | `businessDate` / — | `DayStatus` / `list<OpenTransfer>` | `inventory.ledger.view` | |

**Invariants của Inventory:**
1. Sổ chỉ thêm, không có đường code nào sửa/xoá dòng (kiểm kiến trúc + trigger DB).
2. `quantity ≠ 0`, dấu đúng theo loại; lý do bắt buộc theo loại.
3. `ExportOrder` chỉ sinh từ xác nhận phiên/hàng bổ sung; `Adjustment` chỉ từ đề xuất đã duyệt.
4. Dòng ngày ≤ mốc chỉ là lịch sử, không ghi tay.
5. Ngày đã khoá: nhân viên bị từ chối mọi ghi; Admin chỉ ghi kèm lý do và dòng bị đánh dấu `postedAfterClose`.
6. `onHand = anchor + Σ(dòng không phải Transfer sau mốc)`; bảng `inventory_stock_balances` luôn bằng giá trị này.
7. Mỗi nguồn ghi sổ xảy ra đúng một lần (khoá `idempotency_key` + `source`).
8. Không tự duyệt; một đề xuất chỉ được duyệt một lần; duyệt không đổi ảnh chụp tồn của đợt kiểm (ảnh chụp nằm ở StockTake).
9. Tồn âm cảnh báo, không chặn.
10. Báo cáo kỳ: tồn cuối bằng `onHand` tại cuối kỳ.

### 2.6 Fulfillment

Ba thư mục con trong Domain/Application: `PrintSessions`, `Shipments`, `Reconciliation`.

**Aggregate `PrintSession`:** `code` (`ddMM-P{n}`, ví dụ `2711-P1`), `businessDate`, `sequenceNo`, `source` (`skill|file`), `status` (`Received|Confirmed`), `receivedAt`, `slips` (thực thể `Slip`: `code` duy nhất toàn hệ thống, `channel`, `printedAt`, `orderCount`, `lines` `ProductKey → số lượng`, `revision`), `supplements` (thực thể `Supplement`: `id`, `reason` ∈ `Gift|Replacement|Express|OffPlatform`, `lines`, `trackingCode?`, `status` ∈ `Draft|Posted|Cancelled`, `note`), `confirmation?` (`by`, `at`), `version`.
**Aggregate `Shipment`:** `trackingCode` (duy nhất toàn hệ thống), `businessDate`, `sessionCode?`, `carrierCode` (ảnh chụp lúc đăng ký), `channel?`, `source` (`skill|pasted|manual|history`), `status`, `events` (lịch sử chuyển: lúc, người, từ, đến, ghi chú), `version`. Chuỗi trạng thái (SPEC 9): `Printed → HandedOver → Returning → ReturnReceived → Inspected`; nhánh phụ: `Cancelled`, `PrintError` (chỉ từ `Printed`).
**Aggregate `DayReconciliation`:** `businessDate`, `file?` (`name`, `scenario`, `uploadedAt`, `by`, các hàng `ExcelSlipLine`), `reasons` (giải thích theo phiếu hoặc sản phẩm: `type`, `note`, `by`, `at`). Kết quả so sánh **luôn tính khi đọc**, không lưu.
**Dịch vụ miền:**
- `SessionMergePolicy`: gộp theo mã phiên; mã phiếu trùng nội dung thì bỏ qua, trùng mã khác nội dung thì từ chối cả gói.
- `SupplementLedgerMapper` (SPEC 4): `Gift → Gift ("Quà bổ sung")`, `Replacement → Replacement ("Bù hàng")`, `Express`, `OffPlatform → ExportOrder`; mọi dòng tại khu A; sản phẩm `deductsStock = false` bị bỏ qua.
- `SessionStatsCalculator`: cột theo sản phẩm × phiên × kênh + `HT` (hỏa tốc) + `NS` (ngoài sàn) + bổ sung + tổng, tính từ phiếu (thay `PhienInDonThongKeNgay`).
- `ShipmentTransitionPolicy`: ma trận chuyển hợp lệ; chỉ Returns được chuyển sang `Inspected`.
- `TrackingCodeValidator`: dùng `CarrierDirectory`; báo trùng, sai định dạng, không nhận ra đơn vị.
- `ReconciliationComparator`: Salework (file) so với phiếu skill, theo sản phẩm × kênh; kết quả `Match|Mismatch|SkillMissing|NoExcel|AwaitingFile`; cộng thêm so số đơn với số mã vận đơn theo kênh (Shopee 18/18, TikTok 76/76) và hiện đỏ kèm chênh.
- `DayCloseConditions`: mọi phiên của ngày đã xác nhận, không còn hàng bổ sung nháp, mọi lệch đã có lý do (hoặc đã sửa theo Excel).
**Sự kiện:** `PrintSessionReceived`, `SlipsAdded`, `PrintSessionConfirmed` {`code`,`businessDate`,`totalUnits`,`entryIds`}, `PrintSessionConfirmationUndone`, `SupplementPosted`, `SlipCorrectedFromExcel`, `ShipmentsRegistered` {`count`,`date`}, `ShipmentStatusChanged`, `ShipmentMarkedReturning` (công khai, Returns lắng nghe), `ReconciliationFileUploaded`, `DayClosed`, `DayReopened`.
**Repository:** `PrintSessionRepository` {`find(code)`, `findForUpdate(code)`, `findByDate`, `slipCodeExists`, `save`}, `ShipmentRepository` {`findByCode`, `addMany` (đụng khoá duy nhất thì báo `DuplicateShipment` cho từng mã), `save`}, `ReconciliationRepository` {`forDate`, `save`}.

| Use case | Input | Output | Quyền | Chốt |
|---|---|---|---|---|
| `ReceiveSkillPayload` | `SkillPayload` {`sessionCode`, `date`, `channel`, `slips[] {code, time, orderCount, lines {salework_code: qty}}`, `shipments[] {code, carrier}`}, `idempotencyKey` | `ReceiveResult` {`sessionCode`, `newSlips`, `duplicateSlips`, `newShipments`} | `fulfillment.session.receive` | Ánh xạ mã Salework sang `ProductKey` qua `ProductCatalog`; mã lạ thì từ chối cả gói; `#[GuardsBusinessDate]` |
| `SimulateSkillSend` (chỉ demo) | — | `ReceiveResult` + JSON xem trước | `system.demo.use` | Thêm P2 (2711-P2) một lần |
| `CreateSessionFromReconciliationFile` ("Lập từ file") | `businessDate` | `sessionCode` | `fulfillment.session.receive` | |
| `ConfirmPrintSession` | `sessionCode`, `afterCloseReason?` | `ConfirmResult` {`entryIds`, `totalUnits`, `warnings`} | `fulfillment.session.confirm` | Khoá hàng phiên `FOR UPDATE`; trạng thái chỉ `Received`; gọi `LedgerPoster::post` một lần cho cả phiên + hàng bổ sung nháp; từ chối lần hai |
| `UndoSessionConfirmation` | `sessionCode`, `reason` | `entryIds` đảo | `fulfillment.session.undo` (Admin) | `LedgerPoster::reverseBySource`, không xoá |
| `AddSupplement` | `sessionCode`, `reason`, `lines`, `trackingCode?`, `note?`, `idempotencyKey` | `supplementId` | `fulfillment.supplement.add` | Phiên đã xác nhận: ghi sổ ngay (`Posted`); chưa xác nhận: `Draft` |
| `ConfirmDraftSupplement` / `CancelDraftSupplement` | `supplementId` / `supplementId`, `reason` | void | `fulfillment.supplement.add` | |
| `CorrectSlipFromExcel` | `slipCode`, `reason` | `revision` | `fulfillment.reconcile.correct` (Admin) | Chỉ khi lý do là "Skill đọc sai số lượng"/"Skill bỏ sót phiếu"; lưu bản cũ ở `slip_revisions`; phiên đã xác nhận thì ghi dòng sổ bù chênh |
| `RegisterTrackingCodes` | `businessDate`, `sessionCode?`, `codes[]`, `carrierCode?` | `RegisterResult` {`saved`, `rejected[{code, reason}]`} | `fulfillment.shipment.register` | Hai bước ở giao diện: `ValidateTrackingCodes` (query) rồi "Lưu N mã hợp lệ" |
| `ChangeShipmentStatus` | `trackingCode`, `to`, `note?` | void | `fulfillment.shipment.register` | Chỉ `Cancelled`/`PrintError` từ `Printed` |
| `HandOverShipments` | `codes[]`, `idempotencyKey` | `HandOverResult` {`handedOver`, `duplicates`, `unknown`, `progress`} | `fulfillment.shipment.handover` | "Quét bàn giao"; cảnh báo trùng/lạ |
| `UploadReconciliationFile` | `businessDate`, `fileRef`, `scenario?` | void | `fulfillment.reconcile.upload` | Demo: cổng `ReconciliationFileReader` là bộ đọc kịch bản dựng sẵn (`lech`, `khop`); thực: bộ đọc xlsx (sau demo) |
| `ExplainMismatch` | `businessDate`, `subject`, `reasonType`, `note` | void | `fulfillment.reconcile.explain` | |
| `CloseDay` | `businessDate` | void | `fulfillment.day.close` (Admin) | Kiểm `DayCloseConditions` rồi `DayClosing::lock` |
| `ReopenDay` | `businessDate`, `reason` | void | `fulfillment.day.reopen` (Admin) | `DayClosing::unlock` |
| Queries | `ListPrintSessions(date)`, `GetPrintSession(code)`, `GetDailyStats(date)`, `ListSlips`, `ListShipments(filter)`, `GetShipmentCounts(date)`, `ValidateTrackingCodes(block)`, `GetReconciliation(date)`, `GetSkillPreview` | DTO | `fulfillment.view` | |

**Invariants của Fulfillment:** mã phiếu và mã vận đơn duy nhất toàn hệ thống; phiên xác nhận đúng một lần và ghi đúng tổng đơn vị của các phiếu (với sản phẩm trừ tồn), ví dụ P1 = −122; sau xác nhận phiếu bất biến trừ qua `CorrectSlipFromExcel`; mọi ghi vào ngày đã khoá bị chặn (so sánh, lý do, xác nhận, bổ sung, huỷ xác nhận, dán mã); chuyển trạng thái vận đơn chỉ theo ma trận; Salework không có mã vận đơn nên "khớp" là khớp số lượng theo kênh, không nối từng đơn.

### 2.7 StockTake

**Aggregate `StockTakeRound`:** `code` (`DK-2511`), `name`, `businessDate`, `cutoffAt`, `areas` (tập `AreaCode`), `status` (`Open|Closed`), `openMarker` (1 khi mở, NULL khi đóng: khoá duy nhất cho "một đợt mở một lúc"), `bookSnapshot` (ảnh chụp tồn sổ `ProductKey → số lượng`, **đóng băng khi mở**), `submissions` (`AreaSubmission`: `area`, `attempt`, `counterId`, `countedAt` (giờ đếm), `submittedAt`, `lines` {`productKey`, `cartons`, `loose`, `total`}, `combos` {`comboKey`, `quantity`}), `recounts` (`RecountRequest`: `productKey`, `area`, `assigneeId`, `status` ∈ `Requested|Done|Cancelled`, `requestedAt`, `result?` {`total`, `countedAt`, `submittedAt`}), `movements` (`AreaMovement`: `groupId`, `area`, `productKey`, `quantity` có dấu, `kind` ∈ `Transfer|Out|In`, `outsideReason?`, `at`, `actorId`), `varianceReasons` (`productKey → {type, note, by, at}`), `closure?`, `version`.
Bản nháp đếm (`CountDraft`, mỗi người mỗi khu) là thực thể ngoài aggregate, lưu tự động.
**VO:** `CartonCount` {thùng, lẻ} với `total = cartons × unitsPerCarton + loose` (thay `tinhThung`), `CountedAt`, `VarianceType` (các lý do chênh trong `DotKiem::LY_DO_CHENH`).
**Dịch vụ miền:**
- `ActualCountCalculator::actual(round, product)`: lần nộp mới nhất của mỗi khu; yêu cầu đếm lại đã xong ghi đè theo (sản phẩm, khu); cộng/trừ hàng ra vào sau giờ đếm của khu đó (chuyển khu có hai đầu, bỏ một lượt là bỏ cả hai); tách combo của khu `countsCombos` qua `ComboCatalog`; trả `{perArea, combo, total, hasAllAreas}`.
- `VarianceCalculator::table(round)`: hàng `{product, bookQty (từ ảnh chụp), actual?, diff?, previousDiff?, adjusted (tổng điều chỉnh đã duyệt gắn đợt), remaining, status, proposals}`; **không lưu**.
- `CloseReadiness`: gom (a) khu chưa nộp, (b) yêu cầu đếm lại còn mở, (c) mọi `BlockerProvider` (tag) với `processKey = 'stocktake.close'`: Fulfillment báo hàng bổ sung nháp, Inventory báo chuyển khu một đầu; mỗi điều kiện kèm đường dẫn tới chỗ sửa.
**Sự kiện:** `StockTakeRoundOpened`, `AreaCountSubmitted`, `RecountRequested`, `RecountSubmitted`, `AreaMovementRecorded`, `AreaMovementRemoved`, `VarianceReasonNoted`, `StockTakeRoundClosed`.
**Repository:** `StockTakeRoundRepository` {`find(code)`, `findOpen()`, `findForUpdate`, `save`, `all`}, `CountDraftRepository`.

| Use case | Input | Output | Quyền | Chốt |
|---|---|---|---|---|
| `OpenStockTakeRound` | `name`, `cutoffAt`, `areas[]`, `idempotencyKey` | `roundCode` | `stocktake.round.manage` (Admin) | Từ chối khi đã có đợt mở; `StockQuery::snapshotAt(cutoffAt)` |
| `SaveCountDraft` | `roundCode`, `area`, `formState` | void | `stocktake.count` | Tự lưu, mỗi người một bản |
| `SubmitAreaCount` | `roundCode`, `area`, `countedAt`, `lines[{productKey, cartons, loose}]`, `combos[{comboKey, quantity}]`, `idempotencyKey` | `attempt` | `stocktake.count` | Đợt phải đang mở; khu thuộc đợt; xoá bản nháp |
| `RequestRecount` | `roundCode`, `productKey`, `area`, `assigneeId` | `recountId` | `stocktake.round.manage` | Người phụ trách phải đang dùng (`UserDirectory`) |
| `SubmitRecount` | `recountId`, `cartons`, `loose`, `countedAt` | void | `stocktake.count` | Chỉ người được giao |
| `RecordAreaMovement` / `RemoveAreaMovement` | `roundCode`, `productKey`, `units`, `fromArea?`, `toArea?`, `outsideReason?` / `movementId` | `groupId` | `stocktake.movement.record` | Hai khu đều có trong đợt thì ghi cả hai đầu; ra/vào ngoài kho bắt buộc lý do |
| `NoteVarianceReason` | `roundCode`, `productKey`, `type`, `note` | void | `stocktake.round.manage` | |
| `CloseStockTakeRound` | `roundCode` | void | `stocktake.round.manage` | Chỉ khi `CloseReadiness` sạch; sau đó gọi `AdjustmentProposals::markRoundClosed`; đóng băng |
| `FillDemoCounts` (chỉ demo) | `roundCode`, `area` | void | `system.demo.use` | Nút "Điền số mẫu" ở đợt nháp |
| `GetCountSheet` (query) | `roundCode`, `area` | `CountSheet` | `stocktake.count` | **Kiểu `CountSheet` không có trường tồn sổ**, chỉ chứa sản phẩm theo thứ tự phiếu, quy cách thùng và bản nháp của chính người xem |
| `ListMyRecounts` (query) | — | `list<RecountTask>` | `stocktake.count` | Chỉ của chính mình, vẫn đếm mù |
| `GetVarianceTable` / `GetVarianceDetail` / `GetRoundSummary` / `GetCloseReadiness` / `ListRounds` (query) | `roundCode`... | DTO | `stocktake.variance.view` (Admin) | Chi tiết: theo khu, giao dịch ra vào |

**Invariants của StockTake:** một đợt mở tại một thời điểm (khoá duy nhất DB); ảnh chụp tồn sổ không bao giờ đổi sau khi mở (duyệt điều chỉnh đổi tồn sống nhưng không đổi ảnh chụp: INV-6); nhân viên chỉ thấy bản nộp/nháp/yêu cầu đếm lại của chính mình và không bao giờ thấy tồn sổ hoặc chênh (INV-8, INV-9); mỗi lần nộp thay đổi bảng chênh (INV-4); kết quả đếm lại đổi đúng hàng (INV-5); đợt đã chốt đóng băng nộp, đếm lại, hàng ra vào; "Giả lập đủ điều kiện chốt" không tồn tại, điều kiện là thật.

### 2.8 Returns

**Aggregate `ReturnParcel`:** `id`, `trackingCode` (duy nhất; tham chiếu mềm tới Shipment), `kind` ∈ `Bom|Cancelled|CustomerReturn|Unclassified`, `status` ∈ `AwaitingArrival|AwaitingInspection|Inspected|Voided`, `reasonNote`, `receivedAt?`, `inspection?` (`Inspection`: `inspectorId`, `inspectedAt`, `lines` {`productKey`, `good`, `broken`, `used`, `swapped`, `missing`}, `outcome` ∈ `FullyRestocked|PartiallyRestocked|NotRestocked`, `ledgerPosted`), `voidReason?`, `version`.
**Aggregate `ComplaintCase`:** `code` (`HS-001`), `parcelId?`, `platform`, `shopName`, `platformOrderCode`, `items` (`ProductKey → số lượng`), `condition` ∈ `Intact|Broken|PartlyUsed|Swapped|Missing`, `status` ∈ `AwaitingVideo → Complaining → Succeeded|Failed → Done`, `deadline` (ngày; "còn x ngày/quá hạn" tính khi đọc), `events`, `version`. **Không có trường khách hàng** (không tên, điện thoại, địa chỉ, người nhận): bất biến thiết kế, test quét tên cột.
**Dịch vụ miền:** `InspectionPolicy` (mỗi dòng: `good + broken + used + swapped + missing` bằng số thực nhận; chỉ `good` của sản phẩm `deductsStock` thành dòng sổ), `CaseAutoOpenPolicy` (kiểm có bất kỳ đơn vị không đạt thì tự mở hồ sơ), `CaseTransitionPolicy` (bảng bước tiếp), `CaseDeadlineCalculator`.
**Sự kiện:** `ParcelReceived`, `ParcelInspected` {`parcelId`, `goodUnitsByProduct`}, `ComplaintCaseOpened`, `ComplaintCaseStatusChanged`.
**Repository:** `ReturnParcelRepository` {`find`, `findByCode`, `save`, `existsByCode`}, `ComplaintCaseRepository`.
**Listener sự kiện:** `CreateParcelOnShipmentReturning` (nghe `Fulfillment\Contracts\Events\ShipmentMarkedReturning`, tạo kiện `AwaitingArrival` nếu chưa có).

| Use case | Input | Output | Quyền | Chốt |
|---|---|---|---|---|
| `MarkParcelsReturning` | `codes[]`, `kind?` | `result` | `returns.parcel.handle` | Gọi `ShipmentRegistry::markReturning` |
| `ReceiveParcels` | `codes[]`, `kind` | `result` | `returns.parcel.handle` | Gọi `markReturnReceived`; cảnh báo mã lạ/trùng |
| `ClassifyParcel` | `parcelId`, `kind`, `note?` | void | `returns.parcel.handle` | |
| `InspectParcel` | `parcelId`, `lines[]`, `note?`, `idempotencyKey` | `InspectResult` {`ledgerEntryIds`, `caseCode?`} | `returns.parcel.handle` | `LedgerPoster::post(kind=ReturnGood, nguồn return_parcel)`; **chỉ đơn vị đạt**; kiểm một lần; `markInspected` |
| `InspectParcelsBatch` | `parcelIds[]`, `linesPerParcel` | `list<InspectResult>` | `returns.parcel.handle` | Một transaction |
| `VoidParcel` | `parcelId`, `reason` | void | `returns.parcel.handle` | Không xoá |
| `OpenComplaintCase` / `EditComplaintCase` / `AdvanceComplaintCase` | các trường hồ sơ / `code`, `to`, `note` | `code` | `returns.case.manage` (Admin) | |
| Queries | `GetReturnStats` (4 ô), `ListParcels(filter)`, `ListCases(filter)`, `GetCase(code)` | DTO | `returns.view` | |

**Invariants của Returns:** kiểm hàng ghi dòng sổ chỉ cho đơn vị đạt (INV-10); một kiện chỉ có một lần kiểm; mọi mã kiện tồn tại trong Shipment hoặc được cảnh báo; chỉ Admin sửa hồ sơ; hạn xử lý thật, tính theo `Clock`; không có tab "Đơn gói sai".

### 2.9 Reporting

Không aggregate, không bảng riêng ở v1 (chỉ tạo bảng cache khi đo thấy chậm; xem R9).
**Truy vấn:**

| Query | Input | Output | Quyền | Nguồn dữ liệu |
|---|---|---|---|---|
| `GetTodayOverview` | `BusinessDate`, `Actor` | `TodayOverview` {`tiles[]`, `tasks[] WorkItem` (có dòng chi tiết thứ hai), `recentActivity[]`} | `reporting.today.view` | Tag `WorkItemProvider` (Fulfillment: phiên chưa xác nhận, đối chiếu; StockTake: tiến độ đợt mở, đếm lại của tôi; Inventory: đề xuất tôi duyệt được; Returns: kiện chờ kiểm, hồ sơ gần hạn), `Audit` |
| `GetMonthlyReport` | `YearMonth`, `ledgerTypes?`, `section` | `MonthlyReport` (4 phần: Xuất theo ngày; Nhập, xuất, tồn; Giao theo đơn vị; Hàng hoàn) | `reporting.monthly.view` (Admin) | `Inventory\LedgerReportQuery`, `StockQuery::periodReport`, `Fulfillment\ShipmentReportQuery`, `Returns\ReturnsReportQuery` |
| `ExportMonthlyCsv` | `YearMonth`, `section` | `CsvFile` (UTF-8 có BOM) | `reporting.monthly.export` (Admin) | như trên; việc xuất ghi nhật ký |

**Invariant:** mọi con số là kết quả tính, không gõ tay; tồn cuối kỳ bằng `StockQuery::onHand` (INV-11).
`WorkItem` {`key`, `titleKey`, `detail` (dòng thứ hai luôn hiển thị), `count`, `severity`, `routeName`, `requiredPermission`}.

---

## 3. Contracts công khai, đồ thị phụ thuộc, đồng bộ hay sự kiện

### 3.1 Quy tắc cho `Contracts`

- Thư mục `Contracts` của module chỉ chứa: `interface`, DTO `final readonly`, `enum`, sự kiện miền công khai (`Contracts\Events`), thuộc tính (attribute) và khoá quyền (`Permission` enum). Không logic, không import `Domain`/`Infrastructure`.
- Module khác chỉ được `use` các lớp trong `Contracts` của module mà nó **khai báo phụ thuộc**. Cài đặt (adapter) nằm trong `Infrastructure` của module chủ và được bind bởi service provider của module đó.
- Đổi chữ ký một Contract chỉ do gói việc sở hữu module đó làm; gói khác muốn đổi thì ghi yêu cầu vào `docs/modules/<module>/contract-requests.md` (một dòng: ai, cần gì, vì sao) và chờ chủ module. Bản đóng băng Contracts đầu tiên là gói WP-01 (mục 11).

### 3.2 Chữ ký chính xác (DTO rút gọn về dạng constructor)

```php
// ---------- SharedKernel\Contracts (mọi module được dùng) ----------
namespace App\Modules\SharedKernel\Contracts;

interface Clock { public function now(): \DateTimeImmutable; public function today(): BusinessDate; }

interface TransactionRunner {
    /** @template T @param callable():T $work @return T  Lồng nhau thì tham gia transaction ngoài; deadlock thử lại tối đa $attempts lần. */
    public function run(callable $work, int $attempts = 3): mixed;
}

interface EventBus { public function publish(DomainEvent ...$events): void; } // phát sau commit

interface Authorizer {
    public function can(PermissionKey $permission, ?UserId $user = null): bool;
    /** @throws AuthorizationDenied */
    public function authorize(PermissionKey $permission): void;
}

interface ActorContext {
    public function actor(): Actor;
    /** Chạy dưới danh nghĩa khác (seeder, lệnh console). Không dùng được khi APP_ENV=production trừ Actor::system(). */
    public function runAs(Actor $actor, callable $work): mixed;
}

interface UserDirectory {
    public function displayName(UserId $id): string;
    public function exists(UserId $id): bool;
    public function isActive(UserId $id): bool;
    /** @return list<UserSummary> */ public function activeUsers(?string $roleKey = null): array;
}

interface AuditRecorder {
    public function record(AuditEntry $entry): void;
    /** @param list<AuditEntry> $entries */ public function recordMany(array $entries): void;
    /** Ghi trong transaction độc lập (sự kiện an ninh thất bại). */
    public function recordOutOfBand(AuditEntry $entry): void;
}
// AuditEntry: __construct(string $category, string $action, string $objectType, string $objectId,
//   ?string $objectLabel, list<FieldChange> $changes, ?string $reason, ?BusinessDate $businessDate = null)
// FieldChange: __construct(string $field, mixed $old, mixed $new)

interface DayLockGuard {
    public function isLocked(BusinessDate $date): bool;
    /** @throws DayLocked  Nhân viên: luôn ném khi khoá. Admin: ném nếu $afterCloseReason null. */
    public function assertWritable(BusinessDate $date, ?Reason $afterCloseReason = null): void;
}

interface SequenceGenerator { public function next(string $scope): int; }
interface IdempotencyStore { public function once(string $scope, string $key, callable $work): mixed; }

interface Notifier {
    public function toPermission(PermissionKey $permission, Notification $notification): void;
    public function toUser(UserId $user, Notification $notification): void;
}

interface BlockerProvider {          // đóng góp bởi nhiều module (tag 'stockforest.blockers')
    public function processKey(): string;                       // ví dụ 'stocktake.close'
    /** @return list<Blocker> */ public function blockers(string $subjectRef): array;
}
// Blocker: __construct(string $code, string $messageKey, array $params, ?string $fixRoute)

interface WorkItemProvider {         // tag 'stockforest.work_items'
    /** @return list<WorkItem> */ public function itemsFor(Actor $actor, BusinessDate $today): array;
}
interface HealthProbe { public function name(): string; public function check(): HealthResult; }   // tag 'stockforest.health'
interface DeactivationGuard { /** @return list<Objection> */ public function objections(ProductKey $key): array; } // tag
interface DemoSeeder { public function order(): int; /** @return list<string> module keys that must seed first */ public function after(): array; public function seed(DemoContext $context): void; }

// ---------- Catalog\Contracts ----------
namespace App\Modules\Catalog\Contracts;

interface ProductCatalog {
    public function find(ProductKey $key): ?ProductView;
    /** @return list<ProductView> */ public function all(bool $onlyActive = true): array;
    public function nameOf(ProductKey $key): string;                  // tên hiển thị ở mọi màn (INV-7)
    public function byBarcode(string $barcode): ?ProductView;
    public function bySaleworkCode(string $code): ?ProductView;
    /** @throws UnknownProduct|ProductInactive */ public function assertActive(ProductKey ...$keys): void;
}
// ProductView: __construct(ProductKey $key, string $name, string $shortName, string $barcode, ?string $saleworkCode,
//   bool $countsInStats, bool $deductsStock, ?int $unitsPerCarton, bool $active, int $sortOrder)

interface ComboCatalog {
    /** @return list<ComboView> */ public function all(): array;
    /** @param array<string,int> $comboCounts comboKey => số bộ  @return ComboSplit {perProduct: array<string,int>, unsplit: list<string>} */
    public function split(array $comboCounts): ComboSplit;
}
interface AreaCatalog {
    /** @return list<AreaView> */ public function all(): array;
    public function find(AreaCode $code): ?AreaView;                  // AreaView: code, name, description, countsCombos, list<ProductKey> orderedProducts
}
interface CarrierDirectory {
    public function resolve(TrackingCode $code): ?CarrierView;
    /** @return list<CarrierView> */ public function all(): array;
    public function check(TrackingCode $code, ?SalesChannel $expectedChannel = null): CodeCheck; // Ok | UnknownCarrier | WrongChannel | BadFormat
}

// ---------- Inventory\Contracts ----------
namespace App\Modules\Inventory\Contracts;

interface LedgerPoster {                 // đồng bộ, chạy trong transaction của người gọi
    /** @throws DayLocked|DuplicatePosting|UnknownProduct */
    public function post(PostLines $command): PostResult;
    public function reverseBySource(SourceRef $source, Reason $reason, ?Reason $afterCloseReason = null): PostResult;
    public function hasPosted(SourceRef $source): bool;
}
// PostLines: __construct(BusinessDate $date, SystemEntryKind $kind /* ExportOrder|Gift|Replacement|ReturnGood */,
//   list<PostLine> $lines /* PostLine(ProductKey, int $units>0, ?AreaCode) */, SourceRef $source,
//   ?Reason $reason, ?Reason $afterCloseReason, string $idempotencyKey)
// PostResult: __construct(list<int> $entryIds, list<StockWarning> $warnings)
// SourceRef: __construct(string $type, string $id)

interface StockQuery {                    // KHÔNG có tham số khu (không có tồn theo khu)
    public function onHand(ProductKey $key, ?\DateTimeImmutable $at = null): int;
    /** @return array<string,int> productKey => tồn */ public function onHandAll(?\DateTimeImmutable $at = null): array;
    public function snapshotAt(\DateTimeImmutable $at): StockSnapshot;
    public function periodReport(BusinessDate $from, BusinessDate $to): PeriodReport; // opening, in/out theo loại, adjustments, closing
}
interface LedgerReportQuery {
    /** @param list<LedgerEntryType>|null $types @return list<DailyProductTotal> (date, productKey, type, units) */
    public function totalsByDay(BusinessDate $from, BusinessDate $to, ?array $types = null): array;
    /** @return list<LedgerEntryRef> dòng sổ của một ô (ngày × sản phẩm) để xem chi tiết */
    public function entriesFor(BusinessDate $date, ProductKey $key, ?array $types = null): array;
}
interface DayClosing {                    // chỉ Fulfillment gọi
    public function lock(BusinessDate $date): void;                       // Admin
    public function unlock(BusinessDate $date, Reason $reason): void;     // Admin
    /** @return list<BusinessDate> */ public function lockedDates(BusinessDate $from, BusinessDate $to): array;
}
interface AdjustmentProposals {
    public function propose(ProposeAdjustment $command): int;             // dùng từ Bảng chênh
    public function markRoundClosed(string $roundCode): void;             // StockTake gọi khi chốt đợt
    public function approvedForRound(string $roundCode): array;           // list<ApprovedAdjustment> cho cột "đã điều chỉnh"
    public function pendingCountFor(UserId $viewer): int;
}
interface OpenTransferQuery { /** @return list<OpenTransfer> */ public function openTransfers(): array; }

// ---------- Fulfillment\Contracts ----------
namespace App\Modules\Fulfillment\Contracts;

interface ShipmentRegistry {              // Returns dùng
    public function find(TrackingCode $code): ?ShipmentView;
    public function handOver(HandOverCommand $command): HandOverResult;   // quét bàn giao (cả hai role)
    public function markReturning(TrackingCode $code, ?string $note = null): void;
    public function markReturnReceived(TrackingCode $code): void;
    public function markInspected(TrackingCode $code): void;
    public function handoverProgress(BusinessDate $date): HandoverProgress; // đã bàn giao / đã in
}
interface ShipmentReportQuery {
    /** @return list<CarrierDayCount> (date, carrierCode, channel, count) */ public function countsByCarrierDay(BusinessDate $from, BusinessDate $to): array;
}
interface DaySalesQuery {                 // Reporting, Today
    /** @return list<SessionView> */ public function sessionsOf(BusinessDate $date): array;
    public function unconfirmedSessionCount(BusinessDate $date): int;
    public function reconciliationStatus(BusinessDate $date): ReconciliationStatus; // Match | Mismatch | AwaitingFile
}
// Sự kiện công khai: Contracts\Events\ShipmentMarkedReturning(string $trackingCode, string $businessDate, ?string $sessionCode)

// ---------- StockTake\Contracts ----------
namespace App\Modules\StockTake\Contracts;

interface StockTakeStatusQuery {          // Reporting, Today
    public function openRound(): ?RoundSummary;                           // mã, tên, số khu đã nộp / tổng, cutoff
    public function recountsFor(UserId $user): int;
    public function varianceSummary(string $roundCode): VarianceSummary; // số sản phẩm lệch, tổng lệch, đã điều chỉnh
}

// ---------- Returns\Contracts ----------
namespace App\Modules\Returns\Contracts;

interface ReturnsReportQuery {
    public function monthly(YearMonth $month): ReturnsMonthly;            // đếm theo loại, đơn vị, tình trạng hàng, kết quả hồ sơ
}
interface ReturnsWorkQuery {
    public function awaitingInspectionCount(): int;
    /** @return list<CaseNearDeadline> */ public function casesNearDeadline(int $withinDays): array;
}

// ---------- Audit\Contracts ----------
namespace App\Modules\Audit\Contracts;
interface RecentActivityQuery { /** @return list<ActivityView> */ public function forUser(UserId $user, int $limit = 5): array; }
```

Identity không phơi Contracts riêng: nó cài các cổng của SharedKernel (`Authorizer`, `ActorContext`, `UserDirectory`, `Notifier`) và công bố khoá quyền của mình. Cách này cắt cạnh Identity khỏi mọi module khác.

### 3.3 Đồ thị phụ thuộc (khai báo trong `ModuleDescriptor::dependsOn()`, test kiểm không chu trình)

```
                    SharedKernel (tầng 0)
        ┌───────────┬────────────┬────────────┐
     Identity     Audit        Catalog        (tầng 1; chỉ phụ thuộc SharedKernel)
                                  │
                              Inventory ───► Catalog                (tầng 2)
                   ┌──────────────┼──────────────┐
              Fulfillment      StockTake                           (tầng 3)
              ► Catalog        ► Catalog
              ► Inventory      ► Inventory
                   │
                Returns  ► Catalog, Inventory, Fulfillment          (tầng 4)
                   │
               Reporting ► Audit, Catalog, Inventory, Fulfillment,
                           StockTake, Returns                       (tầng 5)
```

| Module | `dependsOn()` (ngoài SharedKernel) |
|---|---|
| Identity | (không) |
| Audit | (không) |
| Catalog | (không) |
| Inventory | Catalog |
| Fulfillment | Catalog, Inventory |
| StockTake | Catalog, Inventory |
| Returns | Catalog, Inventory, Fulfillment |
| Reporting | Audit, Catalog, Inventory, Fulfillment, StockTake, Returns |

Không có cạnh ngược: Inventory không biết Fulfillment/StockTake/Returns (nên mọi "phản hồi ngược" như `markRoundClosed`, khoá ngày, điều kiện chặn đều dùng hướng "xuôi" hoặc cổng ở Kernel); Fulfillment không biết StockTake (điều kiện chặn đi qua `BlockerProvider` ở Kernel).

### 3.4 Đồng bộ (Contract) hay bất đồng bộ (sự kiện)

Luật chọn: **cần nhất quán trong cùng một thao tác của người dùng thì gọi Contract đồng bộ trong cùng transaction; chỉ phản ứng phụ, có thể hơi trễ, mới dùng sự kiện.** Listener chỉ được nghe sự kiện của module mà nó đã khai báo phụ thuộc (test kiểm).

| # | Tương tác | Hướng | Cơ chế | Lý do |
|---|---|---|---|---|
| 1 | Xác nhận phiên, ghi sổ xuất | Fulfillment → Inventory | `LedgerPoster::post` (đồng bộ) | Phải nguyên tử: phiên đã xác nhận ⇔ có đủ dòng sổ |
| 2 | Huỷ xác nhận | Fulfillment → Inventory | `LedgerPoster::reverseBySource` | Như trên |
| 3 | Chốt ngày, mở khoá | Fulfillment → Inventory | `DayClosing::lock/unlock` | Khoá phải có hiệu lực ngay |
| 4 | Kiểm khoá ngày mọi ghi | mọi module → Kernel (cài ở Inventory) | `DayLockGuard::assertWritable` | Cổng chung |
| 5 | Kiểm hàng hoàn ghi tồn | Returns → Inventory | `LedgerPoster::post(ReturnGood)` | Nguyên tử với trạng thái kiện |
| 6 | Đổi trạng thái vận đơn từ màn hoàn | Returns → Fulfillment | `ShipmentRegistry::*` | Cùng transaction |
| 7 | Mở đợt kiểm lấy ảnh chụp tồn | StockTake → Inventory | `StockQuery::snapshotAt` | |
| 8 | Đề xuất điều chỉnh từ bảng chênh | StockTake → Inventory | `AdjustmentProposals::propose` | |
| 9 | Chốt đợt thì mở hiển thị dòng điều chỉnh cho nhân viên | StockTake → Inventory | `AdjustmentProposals::markRoundClosed` (đồng bộ vì Inventory không được nghe StockTake) | Giữ đồ thị xuôi |
| 10 | Điều kiện chặn chốt đợt | Kernel ← Fulfillment, Inventory | tag `BlockerProvider` (kéo khi cần) | Không tạo cạnh StockTake → Fulfillment |
| 11 | Việc cần làm ở Hôm nay | Kernel ← mọi module | tag `WorkItemProvider` | Reporting không biết ruột module |
| 12 | Vận đơn bị đánh dấu hoàn → tạo kiện chờ về | Fulfillment → Returns | **Sự kiện** `ShipmentMarkedReturning` (Returns nghe) | Phản ứng phụ, không cần nhất quán với thao tác gốc |
| 13 | Đề xuất điều chỉnh mới → thông báo người duyệt | nội bộ Inventory | **Sự kiện** `AdjustmentProposed` + `Notifier` | Thông báo, sau commit |
| 14 | Khoá tài khoản → thu hồi phiên | nội bộ Identity | **Sự kiện** `UserLocked` (cùng module, đồng bộ sau commit) | |
| 15 | Ngừng dùng sản phẩm → hỏi các module | Catalog ← Inventory, Fulfillment | tag `DeactivationGuard` | Không tạo cạnh Catalog → Inventory |
| 16 | Đổi tên sản phẩm hiện ở mọi màn | (không cần cơ chế) | Không ai lưu tên, mọi màn gọi `ProductCatalog::nameOf` | INV-7 theo cấu trúc |
| 17 | Nhật ký sửa | mọi module → Audit | `AuditRecorder` (đồng bộ, cùng transaction) | Không thay đổi nào thiếu nhật ký |

Sự kiện nội bộ module (các `*Posted`, `*Confirmed`...) vẫn được phát để (a) gắn thông báo, (b) test kiểm hành vi; mặc định không có người nghe ngoài module. Không dùng hàng đợi trong v1 (listener chạy đồng bộ sau commit; cần hàng đợi sau này chỉ đổi cấu hình, listener đã idempotent).

Lưu ý hiện thực: `AuditRecorder`, `DayLockGuard`, `Authorizer` là cổng ở Kernel nhưng cài đặt nằm ở module khác (Audit, Inventory, Identity). Module cài đặt đăng ký binding trong provider của mình; Kernel không biết cài đặt. Test kiến trúc kiểm mọi interface của Kernel đều resolve được khi ứng dụng khởi động.

---

## 4. Thiết kế cơ sở dữ liệu

### 4.0 Luật chung (cả SQLite dev/test và PostgreSQL 16 production)

| Luật | Nội dung |
|---|---|
| Tiền tố bảng | Mỗi module có tiền tố: Identity dùng `users`, `roles`, `role_permissions`, `password_histories`, `login_attempts`; `audit_*`; `catalog_*`; `inventory_*`; `fulfillment_*`; `stocktake_*`; `returns_*`; Kernel: `sequences`, `idempotency_keys`. Bảng hạ tầng Laravel giữ nguyên (`sessions`, `cache`, `jobs`, `notifications`, `migrations`). |
| Khoá chính | `id` `bigIncrements` cho mọi bảng thực thể; bảng nối dùng khoá chính ghép. Mã nghiệp vụ (`code`) là cột `string` duy nhất riêng, không làm PK. |
| **FK chéo module** | **Cấm (quyết định D1).** Tham chiếu chéo là cột thường + chỉ mục: `product_key varchar(32)`, `area_code char(1)`, `carrier_code varchar(16)`, `actor_id bigint`, `*_code`. FK thật (`restrictOnDelete`) chỉ giữa các bảng cùng module. Test kiến trúc quét migration, `constrained()`/`references()` trỏ sang bảng module khác thì đỏ. |
| Kiểu dữ liệu | Số lượng `integer` có dấu; cờ `boolean`; JSON `jsonb` (SQLite lưu text; **không lọc theo nội dung JSON**); thời điểm `timestampTz` lưu UTC (`app.timezone = UTC`); ngày nghiệp vụ `date`, tính bằng `Clock` theo Asia/Ho_Chi_Minh khi ghi (không suy từ UTC khi đọc). Không dùng `enum` của DB: dùng `string(24)` + kiểm ở ứng dụng + `CHECK` đơn giản cả hai hệ hiểu (`quantity <> 0`). |
| Chữ hoa/thường | Mọi duy nhất không phân biệt hoa thường dùng cột chuẩn hoá (`username_normalized`...), không dùng chỉ mục hàm/collation riêng của PostgreSQL. Tìm kiếm: `LOWER(col) LIKE`. |
| Sắp xếp tiếng Việt | Sắp theo `sort_order` hoặc khoá; khi bắt buộc sắp theo tên thì sắp trong PHP bằng `Collator('vi')` (có `intl`), không dựa collation DB. |
| "Duy nhất có điều kiện" | Cột đánh dấu nullable + chỉ mục duy nhất (cả hai hệ coi nhiều NULL là khác nhau): ví dụ `stocktake_rounds.open_marker` (1 hoặc NULL) bảo đảm một đợt mở. Không dùng chỉ mục từng phần vì Schema builder không có. |
| Khoá/đồng thời | Cột `version` (lạc quan) cho aggregate sửa được; `lockForUpdate()` (SQLite bỏ qua, vì khoá cả DB khi `transaction_mode = IMMEDIATE`, `busy_timeout = 5000`, WAL) cho số dư, chuỗi, đầu chuỗi nhật ký, hàng phiên khi xác nhận; luôn khoá theo thứ tự khoá tăng dần. |
| Trigger chặn sửa | Bảng chỉ-thêm (`inventory_ledger_entries`, `audit_entries`, `inventory_day_close_events`, `fulfillment_slip_revisions`) có trigger `BEFORE UPDATE/DELETE` ném lỗi. Một migration riêng, rẽ nhánh theo `DB::getDriverName()`: SQLite `RAISE(ABORT, ...)`, PostgreSQL hàm PL/pgSQL + trigger; tài liệu triển khai thêm `REVOKE UPDATE, DELETE, TRUNCATE` cho role ứng dụng. Test chạy `UPDATE` thô và mong ngoại lệ. |
| Migration | Mỗi module tự có `Infrastructure/Database/Migrations`. Chỉ thêm, không sửa migration đã chạy; tránh `dropColumn`/`change()` (SQLite). Chạy trên cả SQLite và PostgreSQL trong CI. |
| Chỉ mục | Mọi cột lọc/nối chính có chỉ mục; chỉ mục ghép viết theo thứ tự truy vấn; mọi `unique` ghi rõ ở dưới. |
| Không dữ liệu khách | Tên cột bị cấm (test quét): `customer*`, `buyer*`, `recipient*`, `consignee*`, `phone`, `address`, `cccd`, `cmnd`; riêng `users` được có `email`/`name` của nhân viên. |

### 4.1 SharedKernel

| Bảng | Cột chính | Khoá/Chỉ mục |
|---|---|---|
| `sequences` | `scope varchar(64)`, `value bigint` | PK `scope` (cấp số bằng `UPDATE ... SET value = value + 1` rồi đọc lại dưới khoá) |
| `idempotency_keys` | `id`, `scope varchar(64)`, `key varchar(100)`, `result jsonb null`, `created_at` | unique(`scope`,`key`) |

### 4.2 Identity

| Bảng | Cột chính | Khoá/Chỉ mục |
|---|---|---|
| `users` (mở rộng bảng Laravel sẵn có) | `id`, `username varchar(40)`, `username_normalized varchar(40)`, `name varchar(100)`, `email varchar(190) null`, `password varchar(255)`, `role_id bigint` (FK nội bộ), `status varchar(12)`, `must_change_password bool`, `password_changed_at`, `failed_login_count int`, `soft_locked_until null`, `locked_reason null`, `last_login_at null`, `app_authentication_secret text null` (cast `encrypted`), `app_authentication_recovery_codes text null` (cast `encrypted:array`), `mfa_confirmed_at null`, `remember_token`, `version int`, timestamps | unique(`username_normalized`), unique(`email`) khi có, index(`status`) |
| `roles` | `id`, `key varchar(32)`, `name`, `description`, `is_system bool`, timestamps | unique(`key`) |
| `role_permissions` | `role_id` (FK nội bộ), `permission_key varchar(80)` | PK(`role_id`,`permission_key`) |
| `password_histories` | `id`, `user_id` (FK nội bộ), `hash`, `created_at` | index(`user_id`,`created_at`) |
| `login_attempts` | `id`, `username_normalized`, `ip varchar(45)`, `succeeded bool`, `at` | index(`username_normalized`,`at`), index(`ip`,`at`) |
| `sessions` (Laravel, `SESSION_DRIVER=database`) | có `user_id` | index sẵn |

### 4.3 Audit

| Bảng | Cột chính | Khoá/Chỉ mục |
|---|---|---|
| `audit_entries` (chỉ-thêm) | `id`, `seq bigint`, `occurred_at timestampTz`, `business_date date`, `actor_id null`, `actor_name`, `actor_role`, `category varchar(12)`, `action varchar(60)`, `object_type varchar(40)`, `object_id varchar(64)`, `object_label null`, `field varchar(60) null`, `old_value text null`, `new_value text null`, `reason text null`, `correlation_id char(26)`, `ip varchar(45) null`, `prev_hash char(64)`, `hash char(64)` | unique(`seq`), index(`occurred_at`), index(`actor_id`,`occurred_at`), index(`object_type`,`object_id`), index(`action`), index(`category`,`occurred_at`), index(`correlation_id`) |
| `audit_chain_head` | `id=1`, `last_seq`, `last_hash` | một dòng; khoá `FOR UPDATE` khi ghi |
| `system_checks` | `name`, `status`, `detail jsonb`, `checked_at` | PK(`name`) |

### 4.4 Catalog

| Bảng | Cột chính | Khoá/Chỉ mục |
|---|---|---|
| `catalog_products` | `id`, `key varchar(32)`, `name`, `short_name varchar(16)`, `barcode varchar(32)`, `salework_code varchar(64) null`, `counts_in_stats bool`, `deducts_stock bool`, `units_per_carton int null`, `active bool`, `sort_order int`, `version`, timestamps | unique(`key`), unique(`barcode`), unique(`salework_code`), index(`active`,`sort_order`) |
| `catalog_combos` | `id`, `key`, `name`, `confirmed bool`, `active bool`, `version` | unique(`key`) |
| `catalog_combo_components` | `combo_id` (FK nội bộ), `product_key`, `quantity int` | PK(`combo_id`,`product_key`) |
| `catalog_areas` | `id`, `code char(1)`, `name`, `description`, `counts_combos bool`, `sort_order` | unique(`code`) |
| `catalog_area_products` | `area_id` (FK nội bộ), `product_key`, `position int` | PK(`area_id`,`product_key`), unique(`area_id`,`position`) |
| `catalog_carriers` | `id`, `code varchar(16)`, `name`, `channel varchar(12) null`, `pattern varchar(190)`, `active bool`, `sort_order` | unique(`code`) |
| `catalog_carrier_prefixes` | `carrier_id` (FK nội bộ), `prefix varchar(8)` | PK(`carrier_id`,`prefix`), **unique(`prefix`)** (bắt trùng tiền tố toàn hệ thống) |

### 4.5 Inventory

| Bảng | Cột chính | Khoá/Chỉ mục |
|---|---|---|
| `inventory_ledger_entries` (chỉ-thêm) | `id`, `business_date date`, `recorded_at timestampTz`, `type varchar(24)`, `product_key varchar(32)`, `quantity int` (`CHECK <> 0`), `from_area char(1) null`, `to_area char(1) null`, `reason text null`, `actor_id bigint`, `source_type varchar(24)`, `source_id varchar(64)`, `transfer_group char(26) null`, `reverses_entry_id bigint null`, `posted_after_close bool`, `is_history bool`, `idempotency_key varchar(120)` | unique(`idempotency_key`), unique(`reverses_entry_id`), index(`product_key`,`recorded_at`), index(`business_date`,`type`), index(`source_type`,`source_id`), index(`transfer_group`) |
| `inventory_stock_balances` | `product_key varchar(32)`, `on_hand int`, `version int`, `updated_at` | PK(`product_key`) |
| `inventory_anchors` | `id`, `effective_at timestampTz`, `label`, `active bool`, `created_by`, `created_at` | index(`active`) |
| `inventory_anchor_balances` | `anchor_id` (FK nội bộ), `product_key`, `quantity int` | PK(`anchor_id`,`product_key`) |
| `inventory_adjustment_proposals` | `id`, `code varchar(12)`, `proposer_id`, `product_key`, `area char(1) null`, `quantity int`, `reason text`, `origin_type varchar(24) null`, `origin_id varchar(40) null`, `base_entry_id null`, `status varchar(12)`, `resolved_by null`, `resolved_at null`, `resolution_note null`, `ledger_entry_id bigint null`, `round_closed_at null`, `version`, timestamps | unique(`code`), unique(`ledger_entry_id`), index(`status`,`proposer_id`), index(`origin_type`,`origin_id`) |
| `inventory_day_closes` | `business_date date`, `status varchar(8)`, `locked_by null`, `locked_at null`, `version` | PK(`business_date`) |
| `inventory_day_close_events` (chỉ-thêm) | `id`, `business_date`, `action varchar(8)`, `actor_id`, `reason null`, `at` | index(`business_date`,`at`) |

### 4.6 Fulfillment

| Bảng | Cột chính | Khoá/Chỉ mục |
|---|---|---|
| `fulfillment_print_sessions` | `id`, `code varchar(16)`, `business_date date`, `sequence_no int`, `source varchar(8)`, `status varchar(12)`, `received_at`, `confirmed_by null`, `confirmed_at null`, `version` | unique(`code`), unique(`business_date`,`sequence_no`), index(`business_date`,`status`) |
| `fulfillment_slips` | `id`, `session_id` (FK nội bộ), `code varchar(40)`, `channel varchar(8)`, `printed_at`, `order_count int`, `revision int` | unique(`code`), index(`session_id`) |
| `fulfillment_slip_lines` | `slip_id` (FK nội bộ), `product_key`, `quantity int` | PK(`slip_id`,`product_key`) |
| `fulfillment_slip_revisions` (chỉ-thêm) | `id`, `slip_id`, `revision`, `lines jsonb`, `changed_by`, `changed_at`, `reason` | index(`slip_id`) |
| `fulfillment_supplements` | `id`, `code`, `session_id` (FK nội bộ), `reason_key varchar(12)`, `status varchar(10)`, `tracking_code null`, `note null`, `created_by`, `created_at`, `posted_at null` | unique(`code`), index(`session_id`,`status`) |
| `fulfillment_supplement_lines` | `supplement_id` (FK nội bộ), `product_key`, `quantity int` | PK(`supplement_id`,`product_key`) |
| `fulfillment_shipments` | `id`, `tracking_code varchar(40)`, `business_date date`, `session_code varchar(16) null`, `carrier_code varchar(16)`, `channel varchar(8) null`, `source varchar(8)`, `status varchar(16)`, `registered_by`, `registered_at`, `version` | **unique(`tracking_code`)**, index(`business_date`,`carrier_code`), index(`status`), index(`session_code`) |
| `fulfillment_shipment_events` | `id`, `shipment_id` (FK nội bộ), `at`, `actor_id`, `from_status`, `to_status`, `note null` | index(`shipment_id`,`at`) |
| `fulfillment_reconciliation_files` | `id`, `business_date`, `file_name`, `scenario varchar(12) null`, `uploaded_by`, `uploaded_at`, `is_current bool` | index(`business_date`,`is_current`) |
| `fulfillment_reconciliation_rows` | `file_id` (FK nội bộ), `slip_code`, `channel`, `product_key`, `quantity int` | PK(`file_id`,`slip_code`,`product_key`) |
| `fulfillment_reconciliation_reasons` | `id`, `business_date`, `subject_type varchar(8)`, `subject_key varchar(60)`, `reason_type varchar(24)`, `note`, `by_id`, `at` | unique(`business_date`,`subject_type`,`subject_key`) |

### 4.7 StockTake

| Bảng | Cột chính | Khoá/Chỉ mục |
|---|---|---|
| `stocktake_rounds` | `id`, `code varchar(16)`, `name`, `business_date`, `cutoff_at`, `status varchar(8)`, `open_marker smallint null`, `opened_by`, `opened_at`, `closed_by null`, `closed_at null`, `version` | unique(`code`), **unique(`open_marker`)** |
| `stocktake_round_areas` | `round_id` (FK nội bộ), `area_code char(1)` | PK |
| `stocktake_book_snapshot` | `round_id` (FK nội bộ), `product_key`, `quantity int` | PK(`round_id`,`product_key`) |
| `stocktake_submissions` | `id`, `round_id` (FK nội bộ), `area_code`, `attempt int`, `counter_id`, `counted_at`, `submitted_at`, `idempotency_key` | unique(`round_id`,`area_code`,`attempt`), unique(`idempotency_key`), index(`counter_id`) |
| `stocktake_submission_lines` | `submission_id` (FK nội bộ), `product_key`, `cartons int`, `loose int`, `total int` | PK |
| `stocktake_submission_combos` | `submission_id` (FK nội bộ), `combo_key`, `quantity int` | PK |
| `stocktake_recounts` | `id`, `round_id`, `product_key`, `area_code`, `assignee_id`, `status varchar(10)`, `requested_by`, `requested_at`, `result_total int null`, `result_counted_at null`, `result_submitted_at null` | index(`assignee_id`,`status`), index(`round_id`,`product_key`) |
| `stocktake_movements` | `id`, `round_id`, `group_id char(26)`, `area_code`, `product_key`, `quantity int`, `kind varchar(8)`, `outside_reason null`, `at`, `actor_id` | index(`round_id`,`product_key`), index(`group_id`) |
| `stocktake_variance_reasons` | `round_id`, `product_key`, `type varchar(24)`, `note null`, `by_id`, `at` | PK(`round_id`,`product_key`) |
| `stocktake_count_drafts` | `user_id`, `round_id`, `area_code`, `payload jsonb`, `updated_at` | PK(`user_id`,`round_id`,`area_code`) |

### 4.8 Returns

| Bảng | Cột chính | Khoá/Chỉ mục |
|---|---|---|
| `returns_parcels` | `id`, `tracking_code varchar(40)`, `kind varchar(16)`, `status varchar(20)`, `reason_note null`, `received_at null`, `void_reason null`, `created_by`, `created_at`, `version` | **unique(`tracking_code`)**, index(`status`), index(`kind`) |
| `returns_inspections` | `id`, `parcel_id` (FK nội bộ), `inspector_id`, `inspected_at`, `outcome varchar(20)`, `ledger_posted bool` | unique(`parcel_id`) |
| `returns_inspection_lines` | `inspection_id` (FK nội bộ), `product_key`, `good int`, `broken int`, `used int`, `swapped int`, `missing int` | PK(`inspection_id`,`product_key`) |
| `returns_cases` | `id`, `code varchar(12)`, `parcel_id null` (FK nội bộ), `platform varchar(12)`, `shop_name varchar(100)`, `platform_order_code varchar(60)`, `condition varchar(12)`, `status varchar(20)`, `deadline date`, `created_by`, `version`, timestamps | unique(`code`), index(`status`,`deadline`) |
| `returns_case_items` | `case_id` (FK nội bộ), `product_key`, `quantity int` | PK |
| `returns_case_events` | `id`, `case_id` (FK nội bộ), `at`, `actor_id`, `from_status null`, `to_status`, `note null` | index(`case_id`,`at`) |

Reporting: không bảng (xem R9).

### 4.9 Kiểm toàn vẹn thay cho FK chéo

- `php artisan integrity:check` (module Audit sở hữu lệnh; mỗi module đóng góp `IntegrityRule` qua tag): mọi `product_key` thuộc `catalog_products`; mọi `area_code` thuộc `catalog_areas`; `carrier_code` thuộc `catalog_carriers`; `actor_id` thuộc `users`; `session_code` của vận đơn thuộc `fulfillment_print_sessions`; `inventory_stock_balances` khớp mốc cộng sổ.
- Chạy: trong test (`CrossModuleIntegrityTest`), sau mỗi lần dựng dữ liệu mẫu, và hằng đêm (probe sức khoẻ báo kết quả).

---

## 5. Vai trò và danh mục quyền

### 5.1 Mô hình

- Mỗi module khai báo khoá quyền của mình bằng một `enum <Module>Permission: string implements PermissionKey` trong `Contracts`; `ModuleDescriptor::defaultGrants()` nêu role nào mặc định có quyền nào. `PermissionRegistry` (Kernel) gom tất cả khi khởi động.
- Lệnh `php artisan permissions:sync` (chạy sau mỗi migrate/deploy) thêm quyền mới vào bảng `role_permissions` theo `defaultGrants()` cho role **hệ thống** (`admin`, `staff`) nhưng **không bao giờ gỡ** quyền Admin đã tuỳ chỉnh và không đụng role do người dùng tạo. Không có siêu quyền ngầm: nếu một quyền không có trong `role_permissions`, Admin cũng không có.
- Role tuỳ chỉnh: Admin tạo qua màn "Tài khoản và quyền" (ví dụ "Trưởng kho": như Nhân viên + `inventory.stock.view` + `stocktake.variance.view`). Role hệ thống `admin` không bị gỡ ba quyền khoá (xem 2.2).
- Ma trận quyền trên màn hình dựng từ `PermissionRegistry` + `role_permissions` (đáp ứng SPEC 17: "dựng từ một bảng quyền trong mã mà kho cũng thực thi"), và có hai hàng cố định "không ai có" (sửa đè/xoá dòng sổ; tự duyệt đề xuất của mình).

### 5.2 Danh mục quyền (A = Admin, S = Nhân viên kho; mặc định)

| Khoá quyền | A | S | Use case dùng (chính) |
|---|:-:|:-:|---|
| `identity.users.manage` | ✓ |  | CreateUser, UpdateUser, LockUser, UnlockUser, ResetPassword, ResetMfa, RevokeSessions, ListUsers, GetPermissionMatrix |
| `identity.roles.manage` | ✓ |  | DefineRole, GrantPermissions |
| `identity.profile.manage` | ✓ | ✓ | ChangeOwnPassword, GetMySecurityProfile, thiết lập 2FA của chính mình |
| `audit.view` | ✓ |  | SearchAuditTrail, GetObjectHistory |
| `audit.export` | ✓ |  | ExportAuditCsv |
| `audit.verify` | ✓ |  | VerifyAuditChain |
| `system.health.view` | ✓ |  | GetSystemHealth |
| `catalog.view` | ✓ | ✓ | List*/Get* của Catalog |
| `catalog.manage` | ✓ |  | Create/Update/Deactivate Product, SaveCombo, SaveArea, SaveCarrier |
| `inventory.ledger.view` | ✓ | ✓ | ListLedgerEntries (nhân viên: đã lọc đếm mù), GetDayStatus, ListOpenTransfers |
| `inventory.ledger.record` | ✓ | ✓ | RecordManualEntry, RecordAreaTransfer, RecordTransferLeg, CompleteOpenTransfer |
| `inventory.ledger.record_after_close` | ✓ |  | Ghi vào ngày đã khoá (bắt buộc lý do, dòng gắn cờ "ghi sau chốt") |
| `inventory.ledger.reverse` | ✓ |  | ReverseLedgerEntry |
| `inventory.stock.view` | ✓ |  | GetStockBoard (tab Tồn kho) |
| `inventory.adjustment.propose` | ✓ | ✓ | SubmitAdjustmentProposal, WithdrawAdjustmentProposal, ListAdjustmentProposals |
| `inventory.adjustment.approve` | ✓ |  | ApproveAdjustmentProposal, RejectAdjustmentProposal |
| `inventory.day.lock` / `inventory.day.unlock` | ✓ |  | LockDay / UnlockDay |
| `inventory.anchor.manage`, `inventory.history.import` |  |  | Chỉ chuyển đổi dữ liệu và seeder (tác nhân hệ thống); không role nào mặc định có |
| `fulfillment.view` | ✓ | ✓ | List*/Get* của Fulfillment |
| `fulfillment.session.receive` | ✓ | ✓ | ReceiveSkillPayload, CreateSessionFromReconciliationFile |
| `fulfillment.session.confirm` | ✓ | ✓ | ConfirmPrintSession |
| `fulfillment.session.undo` | ✓ |  | UndoSessionConfirmation |
| `fulfillment.supplement.add` | ✓ | ✓ | AddSupplement, ConfirmDraftSupplement, CancelDraftSupplement |
| `fulfillment.shipment.register` | ✓ | ✓ | RegisterTrackingCodes, ChangeShipmentStatus |
| `fulfillment.shipment.handover` | ✓ | ✓ | HandOverShipments |
| `fulfillment.reconcile.upload` / `.explain` | ✓ | ✓ | UploadReconciliationFile / ExplainMismatch |
| `fulfillment.reconcile.correct` | ✓ |  | CorrectSlipFromExcel |
| `fulfillment.day.close` / `.reopen` | ✓ |  | CloseDay / ReopenDay |
| `stocktake.count` | ✓ | ✓ | SaveCountDraft, SubmitAreaCount, SubmitRecount, GetCountSheet, ListMyRecounts (đếm mù cho cả hai role) |
| `stocktake.movement.record` | ✓ | ✓ | RecordAreaMovement, RemoveAreaMovement |
| `stocktake.variance.view` | ✓ |  | GetVarianceTable, GetVarianceDetail, GetRoundSummary, GetCloseReadiness |
| `stocktake.round.manage` | ✓ |  | OpenStockTakeRound, RequestRecount, NoteVarianceReason, CloseStockTakeRound |
| `returns.view` | ✓ | ✓ | Query của Returns |
| `returns.parcel.handle` | ✓ | ✓ | MarkParcelsReturning, ReceiveParcels, ClassifyParcel, InspectParcel(sBatch), VoidParcel |
| `returns.case.manage` | ✓ |  | OpenComplaintCase, EditComplaintCase, AdvanceComplaintCase |
| `reporting.today.view` | ✓ | ✓ | GetTodayOverview |
| `reporting.monthly.view` / `.export` | ✓ |  | GetMonthlyReport / ExportMonthlyCsv |
| `system.demo.use` | ✓ |  | Chỉ tồn tại khi `APP_DEMO=true`: ResetDemoWorld, chuyển nhanh tài khoản, SimulateSkillSend, FillDemoCounts |

### 5.3 Ánh xạ từ bảng `Quyen::BANG` của bản nháp (để chuyển thể không sót)

| Khoá cũ | Khoá mới | Ghi chú |
|---|---|---|
| `xem_don` | `fulfillment.view` | |
| `nhan_phien` | `fulfillment.session.receive` | |
| `xac_nhan_xuat` | `fulfillment.session.confirm` + `fulfillment.supplement.add` | tách hai quyền cùng gán cho cả hai role |
| `huy_xac_nhan` | `fulfillment.session.undo` | Admin |
| `dan_ma` | `fulfillment.shipment.register` | |
| `doi_chieu` | `fulfillment.reconcile.upload` + `.explain` | |
| `sua_theo_excel` | `fulfillment.reconcile.correct` | Admin |
| `chot_ngay` / `mo_khoa_ngay` | `fulfillment.day.close` / `fulfillment.day.reopen` | và `inventory.day.lock/unlock` ở lớp dưới (phòng thủ nhiều lớp) |
| `hang_hoan` | `returns.parcel.handle` + `fulfillment.shipment.handover` | |
| `sua_ho_so` | `returns.case.manage` | Admin |
| `ghi_so` | `inventory.ledger.record` | |
| `ghi_sau_chot` | `inventory.ledger.record_after_close` | Admin, kèm lý do |
| `sua_de_so` (`false`/`false`) | (không có khoá) | Bất biến cấu trúc: sổ không có đường sửa/xoá |
| `xem_ton` | `inventory.stock.view` | Admin |
| `de_xuat` / `duyet_de_xuat` | `inventory.adjustment.propose` / `.approve` | |
| `tu_duyet` (`false`/`false`) | (không có khoá) | Bất biến `ApprovalPolicy` |
| `dem_kho` | `stocktake.count` | đếm mù cả hai role |
| `xem_chenh` / `quan_ly_dot` | `stocktake.variance.view` / `stocktake.round.manage` | Admin |
| `xem_bao_cao` | `reporting.monthly.view` | Admin |
| `san_pham` | `catalog.manage` (+ `catalog.view` cho xem) | |
| `tai_khoan` | `identity.users.manage` | |
| `xem_lich_su` | `audit.view` | Admin |

### 5.4 Nơi cưỡng chế (phòng thủ nhiều lớp, từ ngoài vào trong)

1. **Đường dẫn:** mọi route sau middleware `auth` + `mfa` (đăng nhập, thử thách 2FA, `/up` là ngoại lệ có danh sách trắng); test liệt kê toàn bộ `Route::getRoutes()` để chắc không route nào hở.
2. **Giao diện:** `canAccess()` của mỗi Page/Widget và `->visible()` của hành động gọi **cùng** `Authorizer::can(...)` với use case (trait `ChecksPermission` khai báo khoá quyền; test bắt buộc mọi Page/Widget dùng trait). Giao diện chỉ để tiện dụng, không phải ranh giới an ninh.
3. **Use case (ranh giới thật):** `CommandHandler`/`QueryHandler` đọc `#[Requires(Permission::X)]` và gọi `Authorizer::authorize` **trước** mọi việc khác. Handler thiếu thuộc tính này hoặc `#[PublicUseCase]` thì test kiến trúc đỏ.
4. **Miền:** các luật không phụ thuộc quyền và không ai bỏ qua được: `ApprovalPolicy` (không tự duyệt, so `UserId`), `DayLockPolicy`, `LastAdminGuard`, `LedgerPostingPolicy`, đếm mù (kiểu DTO + bộ lọc trong query handler).
5. **DB:** trigger chặn sửa/xoá sổ cái và nhật ký; unique cho idempotency và một đợt mở; role DB của ứng dụng bị thu quyền UPDATE/DELETE trên các bảng chỉ-thêm.

### 5.5 Luật không tự duyệt và khoá ngày (tóm tắt chính xác)

- **Không tự duyệt:** `ApproveAdjustmentProposal` ném `AuthorizationDenied('inventory::errors.self_approval')` khi `proposal.proposerId == actor.id`, kể cả Admin duy nhất; đó là lý do dữ liệu mẫu có `admin2`. Đề xuất của người đã bị khoá vẫn duyệt được bởi người khác.
- **Khoá ngày:** `DayLockGuard::assertWritable(date, afterCloseReason)`: ngày chưa khoá thì cho; đã khoá + nhân viên thì luôn `DayLocked`; đã khoá + Admin có `record_after_close` và có lý do thì cho và đánh dấu; thiếu lý do thì `DayLocked`. Nhân viên **không bao giờ** mở khoá (`inventory.day.unlock` chỉ Admin, bắt buộc lý do); cả khoá lẫn mở khoá ghi `day_close_events` + nhật ký.
- **Admin sửa người khác:** Admin không đọc được mật khẩu/bí mật 2FA; chỉ đặt lại.

### 5.6 Nền tảng bảo mật (chi phí thấp, làm trong WP-00/WP-02)

- Mật khẩu: Argon2id (`HASH_DRIVER=argon2id`), chính sách ở 2.2; `must_change_password` cho mật khẩu tạm.
- 2FA: Filament `AppAuthentication` (TOTP) `->recoverable()`, bắt buộc với role trong `stockforest.security.mfa_required_roles` (mặc định `['admin']`); 8 mã khôi phục băm.
- Chống dò: `LoginThrottlePolicy` + `danharrin/livewire-rate-limiting` ở trang đăng nhập; mọi lần thất bại ghi `audit_entries` loại `security` bằng đường out-of-band.
- Phiên: `SESSION_DRIVER=database`, `SESSION_SECURE_COOKIE=true`, `SameSite=Lax`, `HttpOnly`, tái sinh id khi đăng nhập, rảnh tối đa 30 phút (middleware `IdleTimeout`), tuyệt đối 12 giờ; đổi mật khẩu thì thu hồi các phiên khác.
- Tiêu đề bảo mật (middleware ở Platform): `Strict-Transport-Security`, `X-Content-Type-Options`, `X-Frame-Options: DENY`, `Referrer-Policy`, `Permissions-Policy`; CSP ở chế độ `Report-Only` trước (Filament dùng script nội tuyến, rủi ro R10).
- Bí mật: chỉ trong `.env`; `APP_DEBUG=false`; cột bí mật mã hoá bằng cast `encrypted`; log che trường nhạy cảm.
- Khởi động có "người gác" (`StartupGuard`): ở `APP_ENV=production` mà `APP_DEMO=true`, hoặc `SF_DEMO_MFA_BYPASS` bật, hoặc `APP_DEBUG=true` thì ứng dụng từ chối khởi động; probe sức khoẻ báo đỏ.
- Tải lên (đối chiếu): chỉ `.xlsx`, tối đa 5 MB, kiểm MIME thật, lưu tên ngẫu nhiên ngoài thư mục công khai.
- Phụ thuộc: `composer audit` trong CI.

---

## 6. Nhật ký, sổ chỉ thêm, khoá ngày, idempotency, đồng thời, transaction

### 6.1 Chiến lược nhật ký sửa (audit)

- **Ghi tường minh trong handler, cùng transaction** (D5). Mọi aggregate có `snapshot(): array` phẳng; handler gọi `$this->audit->changed(objectType, objectId, label, $before, $after, ?Reason)`; helper `Changes::diff` sinh `FieldChange` chỉ cho trường đổi (lấy tên trường là khoá tiếng Anh, nhãn tiếng Việt dịch ở Presentation).
- **Ghi cái gì:** tạo/sửa danh mục (từng trường), mọi dòng sổ (một dòng nhật ký `ledger.record` kèm tóm tắt), duyệt/từ chối/rút đề xuất, xác nhận/huỷ xác nhận phiên (kèm danh sách dòng sổ), bổ sung, sửa theo Excel (trường cũ → mới), dán mã (một dòng tóm tắt số mã + danh sách mã bị từ chối), chuyển trạng thái vận đơn, khoá/mở khoá ngày, mở/chốt đợt kiểm, nộp số đếm (tóm tắt, không lộ số tồn sổ), yêu cầu đếm lại, kiểm hàng hoàn, hồ sơ, tài khoản/vai trò/quyền, đăng nhập (thành công/thất bại), 2FA, xuất CSV, công cụ demo.
- **Bắt buộc lý do** (kiểm ở VO `Reason` trong command, không ở nhật ký): mở khoá ngày, huỷ xác nhận, ghi sau chốt, từ chối đề xuất, sửa theo Excel, đảo dòng sổ, ngừng dùng sản phẩm, khoá tài khoản, đặt lại 2FA, sửa hồ sơ trả hàng chuyển trạng thái xong.
- **Bao phủ được kiểm tự động:** test kiến trúc đòi mỗi `CommandHandler` có lời gọi `audit->` hoặc khai `#[NoAudit('lý do')]` (ví dụ `SaveCountDraft`). Test hành vi: chạy từng use case trong dữ liệu mẫu rồi khẳng định có dòng nhật ký tương ứng.
- **Chuỗi băm + trigger:** xem 2.3. `audit:verify` (hằng đêm + nút ở màn Sức khoẻ) phát hiện sửa DB trực tiếp (sửa dòng, xoá dòng, chèn giữa chuỗi).
- **Ai xem được:** `audit.view` (Admin). Nhân viên chỉ thấy "hoạt động gần đây của tôi" (`GetRecentActivity` cho chính mình) trên Hôm nay.
- **Lưu giữ:** không xoá. Khi lớn, chia phân vùng theo tháng ở PostgreSQL (không cần cho demo).

### 6.2 Sổ cái chỉ thêm

- Chỉ có `LedgerRepository::append`. Sửa sai = dòng mới: đảo (`reversesEntryId`) hoặc `Adjustment` qua đề xuất. Đảo hai lần một dòng bị chặn bởi `unique(reverses_entry_id)`.
- `inventory_stock_balances` cập nhật trong cùng transaction với việc thêm dòng: khoá các hàng số dư cần thiết theo thứ tự `product_key` tăng dần, `UPDATE on_hand = on_hand + :delta`. Lệnh `inventory:verify-balances` và test so với `mốc + tổng dòng` (không tính `Transfer`).
- Dòng lịch sử (≤ mốc) có `is_history = true`; chỉ `ImportLedgerHistory` ghi được. "Tồn đầu tháng" của báo cáo tính ngược từ mốc (không tồn đầu âm là điều kiện của dữ liệu mẫu).
- Xem sổ ở ngày bất kỳ: `onHand(product, at)` (SPEC: tồn tại thời điểm).

### 6.3 Khoá ngày (day lock)

- Trạng thái: `inventory_day_closes`. Cổng: `DayLockGuard` (Kernel). Template `CommandHandler` tự gọi khi command mang `#[GuardsBusinessDate('businessDate')]`; với use case lấy ngày từ aggregate (xác nhận phiên theo mã) handler gọi tường minh `$this->dayGuard->assertWritable($session->businessDate(), $cmd->afterCloseReason)` và gắn `#[GuardsBusinessDate(fromAggregate: true)]` để test biết.
- **Danh sách phải bị chặn khi ngày khoá** (SPEC 6): đối chiếu (nạp Excel, ghi lý do, sửa theo Excel), xác nhận, bổ sung, huỷ xác nhận, nhận phiên từ skill, dán/đổi trạng thái mã vận đơn, ghi sổ lùi ngày, đề xuất duyệt có ngày hiệu lực trong ngày khoá. Test sinh tự động: với mỗi command mang thuộc tính này, dựng ngày đã khoá rồi gọi lần lượt bằng nhân viên (kỳ vọng `DayLocked`) và Admin không lý do (kỳ vọng `DayLocked`).
- Ngoại lệ có chủ ý (ghi vào tài liệu): thao tác về hàng hoàn xảy ra "hôm nay" và quy tắc ngày chốt chỉ áp cho dòng sổ ghi (như nháp).

### 6.4 Idempotency (ba lớp)

1. **Tự nhiên (mạnh nhất):** `fulfillment_slips.code` duy nhất, `fulfillment_shipments.tracking_code` duy nhất, `returns_parcels.tracking_code` duy nhất, `returns_inspections.parcel_id` duy nhất, `inventory_ledger_entries.idempotency_key` duy nhất (khoá có dạng `confirm:{sessionCode}:{productKey}`, `undo:...`, `inspect:{parcelId}:{productKey}`, `adjust:{proposalCode}`), `stocktake_rounds.open_marker`.
2. **Trạng thái:** xác nhận chỉ từ `Received`; duyệt chỉ từ `Pending`; kiểm chỉ từ `AwaitingInspection`.
3. **Khoá do client gửi:** form Livewire sinh `idempotencyKey` (UUID) khi mount; lệnh có khoá thì bọc `IdempotencyStore::once(scope, key, work)`: bấm đúp hoặc retry trả lại kết quả lần đầu, không làm lại. Gói skill idempotent theo (mã phiên, mã phiếu).

### 6.5 Đồng thời

- **Lạc quan:** `version` trên aggregate sửa được; `UPDATE ... WHERE id = ? AND version = ?`; 0 hàng thì `ConcurrencyConflict` và thông báo "Dữ liệu vừa được người khác thay đổi, hãy tải lại".
- **Bi quan có chọn lọc:** khoá hàng số dư (theo thứ tự khoá), hàng phiên khi xác nhận/huỷ xác nhận, hàng đợi kiểm khi nộp/chốt, đầu chuỗi nhật ký, bộ đếm `sequences`. SQLite: `transaction_mode = IMMEDIATE` làm cho người ghi tuần tự, `lockForUpdate` là no-op nhưng vô hại; PostgreSQL: `READ COMMITTED` + khoá tường minh ở trên.
- **Hai người cùng nộp một khu:** `unique(round_id, area_code, attempt)` + tính `attempt = max + 1` dưới khoá hàng đợi; người thứ hai nhận lần nộp kế tiếp (lần mới nhất thắng, đúng luật).
- **Hai Admin cùng duyệt:** trạng thái + `unique(ledger_entry_id)` bảo đảm đúng một dòng sổ.

### 6.6 Transaction

- Một command = một transaction mở bởi `CommandHandler` (không mở ở trang, không mở ở repository). Handler gọi handler khác hoặc Contract của module khác thì **tham gia** transaction đang mở (Kernel `TransactionRunner` lồng thành savepoint không cần thiết, chỉ đếm độ sâu).
- Sự kiện miền thu trong aggregate, phát bằng `EventBus` **sau commit** (`DB::afterCommit`); listener lỗi không làm hỏng giao dịch gốc (ghi log + dòng `system` vào nhật ký), vì vậy listener phải idempotent.
- Nhật ký ghi trong transaction của lệnh (cùng sống cùng chết); ngoại lệ out-of-band ở 2.3.
- Thử lại deadlock tối đa 3 lần chỉ khi lệnh có khoá idempotency hoặc là lệnh thuần (không gửi thông báo trong transaction).

### 6.7 Thời gian và ngày nghiệp vụ

- Mọi nơi lấy giờ qua `Clock`. Production: `SystemClock` (UTC lưu, hiển thị và tính `BusinessDate` ở Asia/Ho_Chi_Minh). Demo: `DemoClock` (hôm nay = 27/11/2026, giờ = `max(giờ thật, sự kiện mới nhất của ngày + 1 phút)`), `travelTo()` cho seeder; thay cho `DongHo` của nháp.
- Test kiến trúc cấm `now()`, `today()`, `Carbon::now`, `date(`, `time(` ngoài `SystemClock`/`DemoClock`/Presentation chỉ để định dạng.

### 6.8 Thông báo lỗi tiếng Việt

- Mọi lỗi nghiệp vụ là `BusinessRuleViolation` với khoá dịch dạng `inventory::errors.day_locked`; file `Resources/lang/vi/errors.php` của từng module; `lang/vi/validation.php` toàn cục với tên thuộc tính (SPEC 20). Test: mọi khoá dùng trong mã (quét `errorKey` và `__()`) tồn tại trong file `vi`.

---

## 7. Cấu trúc thư mục, namespace, nạp module, Filament

### 7.1 Cây thư mục (mọi thứ dưới `App\` hiện có, không sửa composer)

```
src/
├─ app/
│  ├─ Modules/
│  │  ├─ SharedKernel/
│  │  │  ├─ Domain/            (BusinessDate, ProductKey, AreaCode, UserId, Reason, TrackingCode, Actor, exceptions, AggregateRoot)
│  │  │  ├─ Application/       (CommandHandler, QueryHandler, attributes: Requires, GuardsBusinessDate, NoAudit, PublicUseCase)
│  │  │  ├─ Contracts/         (các cổng ở 3.2, DTO chung, PermissionKey, ModuleDescriptor)
│  │  │  ├─ Infrastructure/    (SystemClock, DemoClock, TransactionRunner, EventBus, Sequence, Idempotency, ModuleServiceProvider, ModuleRegistry, Console/*)
│  │  │  └─ Presentation/      (HandlesBusinessErrors, ChecksPermission, TableQueryAdapter, IdempotentForm)
│  │  └─ <Module>/             (Identity, Audit, Catalog, Inventory, Fulfillment, StockTake, Returns, Reporting)
│  │     ├─ <Module>Module.php               # implements ModuleDescriptor
│  │     ├─ Contracts/                        # interface, DTO, enum, Events, <Module>Permission
│  │     ├─ Domain/<Aggregate>/               # LedgerEntry/, Adjustment/, DayClose/ ...  (+ ValueObjects, Services, Events, Repositories(interface), Exceptions)
│  │     ├─ Application/
│  │     │  ├─ Commands/<UseCase>/{<UseCase>Command.php, <UseCase>Handler.php}
│  │     │  ├─ Queries/<UseCase>/{<UseCase>Query.php, <UseCase>QueryHandler.php, <UseCase>Result.php}
│  │     │  └─ Listeners/, Ports/ (cổng riêng như ReconciliationFileReader)
│  │     ├─ Infrastructure/
│  │     │  ├─ Persistence/{Models/*Record.php, Repositories/Eloquent*Repository.php, Mappers/}
│  │     │  ├─ Database/{Migrations/, Seeders/ReferenceDataSeeder.php}
│  │     │  ├─ Seeding/<Module>DemoSeeder.php   # + Data/ (mảng dữ liệu mẫu chuyển từ Support/Kho/Mau)
│  │     │  ├─ Providers/<Module>ServiceProvider.php
│  │     │  ├─ Bindings/*.php                   # mỗi file trả mảng interface => cài đặt (nhiều gói việc thêm file riêng)
│  │     │  ├─ Adapters/, Console/
│  │     ├─ Presentation/
│  │     │  ├─ Filament/{Pages/, Widgets/, Resources/ (nếu cần), <Module>FilamentPlugin.php}
│  │     │  ├─ Livewire/, Http/
│  │     └─ Resources/{lang/vi/<module>.php, lang/vi/errors.php, views/}
│  ├─ Platform/                                 # gốc ghép, không module nào được phụ thuộc
│  │  ├─ Demo/{DemoWorld.php, ResetDemoWorld.php, DemoUserSwitcher.php, DemoClock wiring, Seeding/Orchestrator}
│  │  ├─ Filament/{Theme/, Topbar/ (views), Support/}
│  │  ├─ Http/Middleware/{SecurityHeaders.php, IdleTimeout.php}
│  │  └─ Console/{ModulesCacheCommand.php, ...}
│  ├─ Providers/{AppServiceProvider.php, Filament/AdminPanelProvider.php}
│  ├─ Support/Kho/ ... (CŨ, giữ đến gói WP-13 rồi xoá)
│  └─ Filament/Pages|Widgets/ (CŨ, xoá dần theo từng màn được chuyển)
├─ config/stockforest.php                       # demo, security, modules, idle timeout, mfa_required_roles
├─ database/seeders/{DatabaseSeeder.php, DemoWorldSeeder.php}
├─ lang/vi/{validation,auth,passwords,pagination}.php
├─ public/css/stockforest.css                   # CSS thủ công (không có Node để biên dịch Tailwind)
└─ tests/
   ├─ Architecture/                             # mục 8
   ├─ Modules/<Module>/{Domain,Application,Feature}/
   ├─ Demo/                                     # kiểm dữ liệu mẫu
   └─ Support/{ActAs.php, FrozenClock.php, InMemory*.php, BuildsWorld.php}
```

Quy ước đặt tên: thư mục `Commands`/`Queries` theo use case (một thư mục một use case, tránh tệp khổng lồ); lớp Eloquent hậu tố `Record`; repository cài Eloquent tiền tố `Eloquent`; DTO hậu tố `View`/`Row`/`Result`; sự kiện là động từ quá khứ. Slug URL tiếng Việt giữ nguyên (đặt trong thuộc tính `$slug` của Page).

### 7.2 Mô tả module và nạp tự động

- `ModuleDescriptor` (Kernel `Contracts`): `key(): string` (`'inventory'`), `dependsOn(): array<string>`, `provider(): class-string`, `permissions(): array<class-string<PermissionKey>>`, `defaultGrants(): array<roleKey, list<PermissionKey>>`, `filamentPlugin(): ?class-string`, `navigationGroup(): ?string`, `demoSeeder(): ?class-string`.
- `ModuleRegistry` (Kernel Infrastructure) trả mọi descriptor: đọc `bootstrap/cache/modules.php` nếu có, nếu không thì quét `app/Modules/*/*Module.php` (lớp kết thúc `Module` và implements `ModuleDescriptor`). Lệnh `php artisan modules:cache` / `modules:clear` (Platform/Console) sinh/xoá tệp cache (CI và Docker image chạy `modules:cache`).
- `AppServiceProvider::register()` (thuộc WP-00, tệp duy nhất ngoài module phải sửa) lặp `ModuleRegistry::all()` và `$this->app->register($descriptor->provider())`. `bootstrap/providers.php` giữ nguyên hai dòng hiện có. Thêm module mới = thêm thư mục + `XxxModule.php`, không sửa tệp chung nào.
- `ModuleServiceProvider` (lớp nền ở Kernel) làm sẵn: `loadMigrationsFrom(Infrastructure/Database/Migrations)`; `loadTranslationsFrom(Resources/lang, key)` (dùng `__('inventory::ledger.type.export_order')`); `loadViewsFrom(Resources/views, key)`; đọc `Infrastructure/Bindings/*.php` để `bind`/`tag` (tên tag chuẩn: `stockforest.blockers`, `stockforest.work_items`, `stockforest.health`, `stockforest.deactivation_guards`, `stockforest.integrity_rules`, `stockforest.demo_seeders`); đăng ký `PermissionRegistry`; đăng ký lệnh trong `Infrastructure/Console`; map listener trong `Infrastructure/Listeners.php`; chỉ đăng ký `DemoSeeder` khi `config('stockforest.demo.enabled')`.
- **Migration:** mỗi module chỉ thư mục riêng; tên tệp `YYYY_MM_DD_HHMMSS_<module>_<mô tả>.php`; thứ tự giữa module được bảo đảm vì không có FK chéo (chỉ cần các module tầng thấp có mốc thời gian đứng trước để dễ đọc).
- **Seeder:** `Infrastructure/Database/Seeders/ReferenceDataSeeder` (dữ liệu bắt buộc ở mọi môi trường: vai trò hệ thống và quyền, đơn vị vận chuyển mặc định, khu A đến F, cấu hình tối thiểu) và `Infrastructure/Seeding/<Module>DemoSeeder` (chỉ khi `APP_DEMO`). `DatabaseSeeder` gọi `permissions:sync`, các `ReferenceDataSeeder` theo tag, rồi `DemoWorldSeeder` nếu bật demo.
- **Bản dịch:** `Resources/lang/vi/<module>.php` (nhãn, trạng thái, enum), `errors.php` (thông báo lỗi nghiệp vụ). Dịch ở Presentation; Domain chỉ giữ khoá tiếng Anh của enum. `APP_LOCALE=vi`, `APP_FALLBACK_LOCALE=vi`, `APP_FAKER_LOCALE=vi_VN`.

### 7.3 Một panel Filament, nhiều plugin

- `AdminPanelProvider` (giữ vị trí hiện tại, sửa ở WP-00): `->login(Identity Login)`, `->multiFactorAuthentication([AppAuthentication::make()->recoverable()], isRequired: <closure kiểm role>)`, `->profile(Identity SecurityProfilePage)`, `->passwordReset()` tắt (chỉ Admin đặt lại), `->sidebarCollapsibleOnDesktop()`, `->maxContentWidth('full')`, `->databaseNotifications()`, `->navigationGroups(['Đơn hàng', 'Kho và kiểm kho', 'Quản trị'])`, `->colors(['primary' => Color::Amber])`, hook thanh trên (`TOPBAR_END`: tài khoản, công cụ demo khi bật), và **`foreach (ModuleRegistry::all() as $m) { if ($m->filamentPlugin()) $panel->plugin(new ($m->filamentPlugin())); }`**.
- `<Module>FilamentPlugin implements Filament\Contracts\Plugin`: `register(Panel $p)` gọi `discoverPages(in: __DIR__.'/Pages', for: 'App\\Modules\\<M>\\Presentation\\Filament\\Pages')`, `discoverWidgets(...)`, `discoverResources(...)` nếu có. Không dùng Filament Resource gắn Eloquent; trang tự dựng bảng bằng `Table::records()`.
- **Thứ tự menu** (số `$navigationSort` chia sẵn để không tranh chấp): Đơn hàng: Phiên in đơn 1, Vận đơn 2, Đối chiếu Salework 3, Hàng bom, huỷ, hoàn 4. Kho và kiểm kho: Sổ kho 1, Đếm kho 2, Bảng chênh tồn 3, Duyệt điều chỉnh 4. Quản trị: Sản phẩm và combo 1, Tài khoản và quyền 2, Lịch sử sửa 3, Báo cáo tháng 4, Sức khoẻ hệ thống 5. "Hôm nay" là trang chủ của panel (route `/admin`).
- **Trang gọi use case:** trang inject handler (hoặc `app(...)`) và gọi `$handler($command)`; gọi query rồi đổ vào bảng bằng `TableQueryAdapter` (đổi `$page/$recordsPerPage/$sortColumn/$sortDirection/$search/$filters` của `->records()` thành `PageRequest`, trả `LengthAwarePaginator` từ `Page<T>`). Lỗi `BusinessRuleViolation` bắt bằng `HandlesBusinessErrors` rồi hiện thông báo đỏ và dừng. Trạng thái Livewire public chỉ là scalar/mảng/DTO-mảng (INV-12), có test phản chiếu kiểm kiểu thuộc tính public của mọi Page.
- **Widgets:** thuộc module sở hữu số liệu (ví dụ `PrintSessionDailyStatsWidget` ở Fulfillment); widget nào cần số liệu từ module khác thì gọi Contracts của module đó.
- **Giao diện "đẹp" không cần Node:** dùng API màu/phông/biểu tượng của Filament và một tệp `public/css/stockforest.css` viết tay đăng ký bằng `FilamentAsset::register(Css::make(...))`; không dùng lớp Tailwind tuỳ biến mới (không có bước build). Việc này thuộc WP-11.

---

## 8. Luật phân tầng và cưỡng chế bằng test kiến trúc

### 8.1 Ma trận import (hàng được `use` cột)

| Từ \ Tới | Domain cùng module | Application cùng module | Infrastructure cùng module | Presentation cùng module | `Contracts` module khác (đã khai báo) | Kernel (Domain, Application, Contracts) | `Illuminate\*` | Eloquent, `DB`, `Schema` | `Filament\*`, `Livewire\*` |
|---|:-:|:-:|:-:|:-:|:-:|:-:|:-:|:-:|:-:|
| **Contracts** | không | không | không | không | không (chỉ Kernel và chính nó) | có | không | không | không |
| **Domain** | có | không | không | không | không | chỉ `Domain` của Kernel | không | không | không |
| **Application** | có | có | không | không | có | có | chỉ `Illuminate\Contracts\*` | không | không |
| **Infrastructure** | có | có | có | không | có | có | có | **có (chỉ ở đây)** | chỉ ngoại lệ Identity `Auth/` |
| **Presentation** | chỉ enum và VO (hiển thị) | có (Command, Query, Result, Handler) | không | có | có | có | có (View, Request) | không | có |

Quy tắc phụ: (1) module khác chỉ qua `Contracts` và chỉ khi nằm trong `dependsOn()`; (2) không import `Domain`/`Application`/`Infrastructure`/`Presentation` của module khác; (3) `Platform` được import mọi `Contracts` nhưng không ai import `Platform`; (4) `Infrastructure` của module A không dùng lớp Eloquent của module B (kể cả cùng DB: đọc dữ liệu B chỉ qua Contracts của B).

### 8.2 Bộ test kiến trúc (`tests/Architecture/*`, chạy bằng PHPUnit thường, không thêm gói)

Công cụ chung: `Tests\Support\SourceIndex` dựng chỉ mục mã nguồn bằng `PhpToken::tokenize()` (đã có `tokenizer`): với mỗi tệp trong `app/Modules` và `app/Platform` lấy `namespace`, các `use` (kể cả `use X\{A, B}` và alias), khai báo kiểu (`class|interface|trait|enum`, `extends`, `implements`), mọi tên đủ điều kiện (`T_NAME_QUALIFIED`, `T_NAME_FULLY_QUALIFIED`, `T_STRING` đã phân giải qua `use`), lời gọi hàm tự do và lời gọi tĩnh (`DB::`, `Schema::`, `Cache::`), thuộc tính (attribute). Phản chiếu (`ReflectionClass`) cho kiểm kiểu và thuộc tính. Khoảng 250 dòng, viết ở WP-00 và dùng lại cho mọi module.

| Mã | Kiểm | Phương pháp |
|---|---|---|
| A01 | Mỗi tệp: namespace khớp đường dẫn (PSR-4), một kiểu một tệp | SourceIndex |
| A02 | Ma trận 8.1 theo tầng | So `use`/tên đủ điều kiện với tầng của tệp và tệp đích |
| A03 | Module chỉ import `Contracts` của module trong `dependsOn()` (và không import tầng khác) | SourceIndex + `ModuleRegistry` |
| A04 | Đồ thị khai báo không chu trình; đồ thị thực (từ import) là tập con của đồ thị khai báo; cạnh khai báo mà không dùng thì cảnh báo | DFS |
| A05 | Eloquent/`DB`/`Schema` chỉ ở `Infrastructure`; lớp `extends Model` chỉ ở `Infrastructure/Persistence/Models` và tên kết thúc `Record` | SourceIndex |
| A06 | Domain thuần: không `Illuminate\*`, không `Carbon`, không hàm `now/today/date/time/app/config/request/session/auth/rand/random_int/uniqid/env/logger`, không thuộc tính tĩnh có thể đổi | Token |
| A07 | Application/Domain/Infrastructure không gọi giờ trực tiếp (chỉ `SystemClock`, `DemoClock`) | Token |
| A08 | Mọi `*Handler` trong `Application/Commands` kế thừa `CommandHandler`, có `#[Requires]` hoặc `#[PublicUseCase]`; mọi `*QueryHandler` kế thừa `QueryHandler` và có `#[Requires]`; mỗi `CommandHandler` có `audit->` hoặc `#[NoAudit('...')]` | Reflection + token |
| A09 | Mọi command mang `#[GuardsBusinessDate]` thuộc một danh sách do test sinh (module ghi theo ngày: Fulfillment, Inventory, Returns) và có test "ngày đã khoá" tương ứng | Reflection + sinh test |
| A10 | Mọi khoá quyền: có trong `defaultGrants()` hoặc nằm trong danh sách "không role nào" có chủ ý; có bản dịch nhãn; mọi `#[Requires]` trỏ tới enum thật | Reflection |
| A11 | `Contracts` chỉ chứa interface, DTO `final readonly`, enum, sự kiện, attribute; không import Domain/Infrastructure | Reflection |
| A12 | Sự kiện miền: `final readonly`, chỉ thuộc tính scalar/VO/mảng; chỉ phát qua `EventBus` (cấm `event(`, `Event::dispatch` ngoài Kernel); listener chỉ nghe sự kiện của module đã khai báo | Reflection + token |
| A13 | Repository của bảng chỉ-thêm không có phương thức `update|delete|truncate|save` trên bản ghi đã tồn tại; trigger DB chặn UPDATE/DELETE (test chạy SQL thô, mong ngoại lệ) | Reflection + chạy DB |
| A14 | Migration: nằm ở `Infrastructure/Database/Migrations`; tên bảng có tiền tố module; không `constrained()/foreign()->references()` trỏ sang bảng module khác; không tên cột thuộc danh sách cấm (dữ liệu khách) | Quét mã migration |
| A15 | Presentation: mọi Page/Widget dùng trait `ChecksPermission` và khai báo khoá quyền; thuộc tính public của Page/Livewire chỉ kiểu `int|float|string|bool|array|null` | Reflection |
| A16 | Mọi route (ngoài danh sách trắng đăng nhập, 2FA, `/up`) có middleware `auth` (+ MFA) | `Route::getRoutes()` |
| A17 | Định danh tiếng Anh: tên lớp/hàm/thuộc tính/biến không có dấu tiếng Việt và không chứa từ trong bảng thuật ngữ cũ (`SoCai`, `PhienIn`, `VanDon`, `DotKiem`, `HoanHang`, `DoiChieu`, `ChotNgay`, `NguoiDung`, `DanhMuc`, `DeXuat`, `NhatKy`...) | Token (`T_STRING`, `T_VARIABLE`) |
| A18 | Mỗi module có đủ: `*Module.php`, `Contracts/`, provider, thư mục migration, `Resources/lang/vi`, README ngắn ở `docs/modules/<module>/README.md`, thư mục test | File system |
| A19 | Mọi interface của Kernel và mọi Contract resolve được khi khởi động ứng dụng (không thiếu binding) | Boot + `app()->make` |
| A20 | Mã Seeder demo không dùng `rand/mt_rand/random_int/uniqid/Str::random/now()` | Token |
| A21 | Khoá dịch: mọi `__('mod::key')`, `errorKey` và khoá quyền xuất hiện trong mã đều có trong file `vi` | Quét mã + tải file |
| A22 | Nhân viên đếm mù: mọi lớp trong `StockTake/Application/Queries/GetCountSheet|ListMyRecounts` và `Presentation/**/Count*` không import hoặc nhắc tới `bookSnapshot`, `BookQuantity`, `StockQuery`, `GetVarianceTable` | Token |

Bảng ngoại lệ có tên và lý do trong `tests/Architecture/allowlist.php` (mỗi mục ghi tệp, luật, lý do, ngày hết hạn); ngoại lệ đầu tiên và cho đến nay duy nhất: Identity `Infrastructure/Auth/UserRecord.php` import `Filament`. Thư mục cũ `app/Support/Kho`, `app/Filament`, `app/Support/DuLieuMau.php`, `app/Support/VaiTro.php` bị loại trừ khỏi A01 đến A21 cho tới gói WP-13, sau đó test `LegacyRetiredTest` đòi chúng không còn tồn tại.

---

## 9. Truy vết: từng quyết định và từng bất biến trong SPEC.md

Ghi chú: "Test" là tên test dự kiến trong `tests/Modules/<Module>/...` (kèm tên lớp chính). INV-n là mục n trong "Invariants that tests must cover" của SPEC (đánh số theo thứ tự câu, 1 đến 12).

### 9.1 Mười hai bất biến kiểm thử

| INV | Nội dung (rút gọn) | Bảo đảm bởi | Test |
|---|---|---|---|
| INV-1 | Xác nhận P1 ghi đúng −122 "Xuất đơn", làm đổi tồn; lần hai là không thể | `ConfirmPrintSession` (trạng thái `Received` → `Confirmed`, khoá hàng phiên) + `LedgerPoster` (`idempotency_key` duy nhất) + `SupplementLedgerMapper` | `ConfirmPrintSessionTest::confirming_p1_posts_minus_122_and_second_time_fails` |
| INV-2 | Ngày đã khoá từ chối mọi ghi, cho cả hai role | `DayLockGuard` trong template handler + `DayLockPolicy`; test sinh theo A09 | `DayLockedWritesTest` (tự sinh theo mọi command có `#[GuardsBusinessDate]`) |
| INV-3 | Mã dán được lưu | `RegisterTrackingCodes` + `fulfillment_shipments` | `RegisterTrackingCodesTest::pasted_codes_persist` |
| INV-4 | Một lần nộp số đếm làm đổi bảng chênh | `VarianceCalculator` tính khi đọc từ `submissions` | `VarianceTableTest::submission_changes_variance` |
| INV-5 | Đếm lại hiện cho người được giao, kết quả đổi hàng | `RequestRecount`, `ListMyRecounts`, `ActualCountCalculator` (đếm lại ghi đè sản phẩm+khu) | `RecountTest` |
| INV-6 | Duyệt đổi tồn sống nhưng không đổi ảnh chụp của đợt | `stocktake_book_snapshot` tách khỏi sổ; `ApproveAdjustmentProposal` chỉ ghi sổ | `ApprovalDoesNotChangeSnapshotTest` |
| INV-7 | Đổi tên hiện ở mọi màn | Không module nào lưu tên; `ProductCatalog::nameOf` lúc render | `RenameShowsEverywhereTest` (render nhiều trang, tìm tên mới) |
| INV-8 | Nhân viên không thấy đề xuất chờ/bị từ chối của người khác | `ListAdjustmentProposals` + `ListLedgerEntries` lọc theo người xem; `round_closed_at` | `StaffBlindVisibilityTest` |
| INV-9 | HTML trang đếm không bao giờ chứa tồn sổ | `CountSheet` không có trường tồn sổ; A22; không nạp ảnh chụp trong bất kỳ query của trang đếm | `CountPageHtmlHasNoBookStockTest` (quét HTML + snapshot Livewire theo từng con số của ảnh chụp) |
| INV-10 | Kiểm hàng hoàn chỉ ghi sổ phần đạt | `InspectionPolicy` + `LedgerPoster::post(ReturnGood)` chỉ nhận `good` | `InspectParcelTest::only_good_units_post` |
| INV-11 | Tồn cuối báo cáo bằng tồn sổ | `StockQuery::periodReport` dùng cùng `StockCalculator` với `onHand` | `MonthlyReportClosingEqualsOnHandTest` |
| INV-12 | Không giá trị session là object PHP | Phiên chuyển sang DB; trạng thái Livewire chỉ scalar/mảng (A15); tuần tự hoá JSON giữ nguyên | `LivewireStateIsScalarTest` (phản chiếu mọi Page) |

### 9.2 Hai mươi quyết định sản phẩm

| # | Quyết định (rút gọn) | Cơ chế bảo đảm | Test / nơi kiểm |
|---|---|---|---|
| 1 | Bốn người dùng mẫu, bộ chuyển trên thanh trên, không tự duyệt (so id) | `IdentityDemoSeeder` (admin, admin2, nvkho1, nvkho2); `DemoUserSwitcher` (Platform, chỉ khi `APP_DEMO`); `ApprovalPolicy` so `UserId`. Khoá phiên `vai_tro` bị bỏ (quyền đến từ role) | `ApprovalPolicyTest`; `DemoSwitcherTest` (bị chặn ở production) |
| 2 | Một công cụ "Làm lại dữ liệu mẫu", bỏ nút reset từng trang | `Platform\Demo\ResetDemoWorld` (có xác nhận, quyền `system.demo.use`, chỉ khi `APP_DEMO`); không Page nào có hành động reset | `ResetDemoWorldTest`; A16/`NoPerPageResetTest` quét tên hành động |
| 3 | Đồng hồ mẫu: hôm nay 27/11/2026, giờ không lùi | `DemoClock` + A07 | `DemoClockTest::never_goes_backwards` |
| 4 | Xác nhận xuất theo phiên, tạo dòng sổ; ánh xạ lý do → loại sổ; khu A; sản phẩm không trừ tồn bị bỏ qua | `SupplementLedgerMapper`, `ConfirmPrintSession`, `Product.deductsStock` | `SupplementLedgerMapperTest`, `ConfirmSkipsNonDeductingProductsTest` |
| 5 | Thêm bổ sung bất cứ lúc nào khi ngày chưa khoá (kể cả sau xác nhận, ở cả hai trang); huỷ xác nhận chỉ Admin, bắt buộc lý do, thêm dòng đảo, không xoá | `AddSupplement` (phiên đã xác nhận thì `Posted` ngay), `UndoSessionConfirmation` (`fulfillment.session.undo`, `Reason`, `reverseBySource`) | `AddSupplementAfterConfirmTest`, `UndoConfirmationTest` |
| 6 | Khoá ngày trong kho cho mọi ghi; mở khoá Admin + lý do; ghi sau chốt chỉ Admin, có cờ | `DayLockGuard`, `DayClose`, `LockDay/UnlockDay`, `postedAfterClose`, `day_close_events` | `DayLockedWritesTest`, `UnlockDayTest`, `PostAfterCloseFlagTest` |
| 7 | Phiên: 27/11 chỉ P1 (94 đơn, 122 đơn vị, 94 mã, nhận 09:30/09:31, chưa xác nhận); nút "Giả lập skill gửi phiên mới" thêm P2 một lần kèm JSON; 26/11 có hai phiên đã xác nhận, đã khớp, đã khoá; có bộ chọn ngày | `ReceiveSkillPayload`, `SimulateSkillSend` (demo), seeder của Fulfillment (mục 10); truy vấn theo ngày | `DemoWorldTest::p1_totals`, `SimulateSkillSendTest::only_once` |
| 8 | Excel dựng sẵn = phiếu của ngày; kịch bản `lech` (3 lỗi); giải thích; "Sửa theo file Excel" với lý do; số đơn khớp mã vận đơn theo kênh | `ReconciliationFileReader` (cổng; bộ đọc kịch bản), `ReconciliationComparator`, `CorrectSlipFromExcel` (+ `slip_revisions`), `GetReconciliation` | `ReconciliationScenarioLechTest`, `CorrectSlipFromExcelTest`, `OrderCountMatchTest` |
| 9 | Chuỗi trạng thái mã vận đơn; dán mã: kiểm rồi "Lưu N mã hợp lệ"; mẫu GHN | `ShipmentTransitionPolicy`, `ValidateTrackingCodes` + `RegisterTrackingCodes`, `CarrierDirectory` (tiền tố GHN `GY`, `G8`) | `ShipmentTransitionTest`, `ValidateThenSaveTest` |
| 10 | Màn hoàn 3 tab, bốn ô số liệu, chỉ đơn vị đạt vào sổ, hồ sơ tự tạo, chỉ Admin sửa hồ sơ, không tab "Đơn gói sai" | Module Returns (2.8); quyền `returns.case.manage`; tab Quét bàn giao gọi `ShipmentRegistry::handOver` | `InspectParcelTest`, `AutoOpenComplaintCaseTest`, `ComplaintCaseAdminOnlyTest` |
| 11 | Báo cáo tháng: bốn tab, tồn cuối = tồn sổ, mọi số tính từ kho dữ liệu; xuất CSV UTF-8 BOM | Module Reporting + `LedgerReportQuery`/`StockQuery::periodReport`; `ExportMonthlyCsv` | `MonthlyReportTest`, `CsvHasBomTest`, INV-11 |
| 12 | Tab Tồn kho chỉ Admin; tồn âm cảnh báo không chặn; không tồn sổ theo khu | `inventory.stock.view`; `NegativeStockWarning`; `StockQuery` không có tham số khu (cấu trúc) | `StockBoardAdminOnlyTest`, `NegativeStockWarnsTest` |
| 13 | Đếm mù: nhân viên chỉ thấy của chính mình; trang đếm không có tồn sổ | `CountSheet` DTO, bộ lọc query, A22, INV-8/9 | như INV-8, INV-9 |
| 14 | Đợt kiểm: một đợt mở; 25/11 đang mở với bản nộp mẫu và hai điều kiện chặn thật; bảng chênh tính từ bản nộp; đếm lại, lý do, đề xuất điều chỉnh điền sẵn; chốt đóng băng; "Mở đợt kiểm" tạo đợt thật; không có "Giả lập đủ điều kiện chốt"; "Điền số mẫu" chỉ ở đợt nháp | `open_marker` duy nhất; `BlockerProvider` (Fulfillment: bổ sung nháp; Inventory: chuyển khu một đầu); `CloseReadiness`; `ProposeAdjustment` điền sẵn; `FillDemoCounts` (demo) | `OneOpenRoundTest`, `CloseReadinessTest`, `ClosedRoundIsFrozenTest`, `SeedBlockersDoNotChangeSnapshotTest` |
| 15 | Combo: Cặp gội xả = gy+xy; Xả+Oil = xy+oil; Kem ủ+Oil = ku+oil (giả định); Combo 3 chưa rõ nên không tách và cảnh báo; sửa được (Admin) và dùng chung với Đếm kho; thêm Mineoki vào khu A | `ComboSplitter` (combo chưa xác nhận → `unsplit`), `SaveCombo`, `ComboCatalog` dùng bởi `ActualCountCalculator`; khu A ở `AreaCatalog` | `ComboSplitterTest`, `UnconfirmedComboStaysUnsplitTest` |
| 16 | Sản phẩm: sửa, thêm, ngừng dùng (không xoá); mọi màn dùng danh mục; cốc `tru_ton = true` | `Product` (không có delete), `DeactivateProduct` + `DeactivationGuard`; `deductsStock` | `ProductLifecycleTest`, INV-7 |
| 17 | Tài khoản: thêm, sửa, khoá/mở khoá (không khoá chính mình, không khoá Admin cuối); cấp cho bộ chuyển, ô chọn người phụ trách, bộ lọc lịch sử; ma trận dựng từ một bảng quyền mà kho cũng thực thi | `LastAdminGuard`, `UserDirectory`, `GetPermissionMatrix` từ `PermissionRegistry` + `role_permissions`; `Authorizer` dùng đúng bảng đó | `LastAdminTest`, `PermissionMatrixMatchesEnforcementTest` (với mỗi ô, thử chạy use case) |
| 18 | Lịch sử: mỗi lần ghi có giờ, người, loại đối tượng, đối tượng, trường, cũ, mới, lý do; seed khớp bản ghi seed | `AuditRecorder` + A08; seeder đi qua use case (D8) | `EveryHandlerAuditsTest`, `SeedAuditMatchesRecordsTest` |
| 19 | Hôm nay: mọi thứ tính từ dữ liệu; chi tiết là dòng thứ hai hiển thị | `GetTodayOverview` + `WorkItemProvider` (`detail`) | `TodayOverviewComputedTest` |
| 20 | Thông báo kiểm hợp lệ tiếng Việt, có tên thuộc tính | `lang/vi/validation.php`, A21 | `VietnameseValidationTest` |

### 9.3 Bất biến bổ sung của thiết kế mới

| Mã | Bất biến | Cơ chế |
|---|---|---|
| X-1 | Nhật ký và sổ cái không thể bị sửa kể cả bằng SQL của ứng dụng | Trigger + A13 + chuỗi băm |
| X-2 | Mọi thay đổi dữ liệu có dòng nhật ký, và ngược lại | A08, cùng transaction |
| X-3 | Quyền không bị bỏ qua bằng cách gọi thẳng use case | `#[Requires]` ở template handler (A08) |
| X-4 | Không tồn tại FK chéo module, không mồ côi | A14 + `integrity:check` |
| X-5 | Đồ thị module không chu trình, không lách `Contracts` | A02 đến A04 |
| X-6 | Demo không bao giờ chạy ở production | `StartupGuard` + `system.demo.use` + test |
| X-7 | Không dữ liệu khách hàng | A14 (tên cột), không trường nào ở DTO/Livewire |
| X-8 | Tồn kho luôn bằng mốc + sổ | `inventory:verify-balances` + test + probe |

---

## 10. Chiến lược dữ liệu mẫu (đủ cho thế giới 26/11 và 27/11)

### 10.1 Nguyên tắc

1. **Tất định tuyệt đối:** không `rand`, không `now()`, mã giả sinh bằng công thức từ chỉ số (`sprintf('%s%08d', $prefix, 10000 + $i * 37)`), mọi giờ từ `DemoClock::travelTo()`; chạy hai lần trên DB trống cho cùng một dấu vân tay (hash của sổ + nhật ký + thống kê), có test (`DemoWorldDeterminismTest`). Toàn bộ dữ liệu là bịa, không có trường khách (HARD RULE 1).
2. **Đi qua use case** cho mọi thứ từ mốc trở về sau (D8) và cho các thao tác có bất biến; chỉ **lịch sử trước mốc** (sổ 01 đến 25/11, vận đơn lịch sử của tháng, phiên `2511-P1`, một đầu chuyển khu D→A của 25/11, đề xuất DC-005) nạp bằng đường seed (`ImportLedgerHistory`, repository của seeder) vì use case cấm ghi ≤ mốc.
3. **Dữ liệu nguồn là các lớp mẫu có sẵn** `App\Support\Kho\Mau\*` (DanhMucMau, SoCaiMau, DonHangMau, VanDonMau, HoanHangMau, KiemKhoMau) và `DuLieuMau`: chuyển nguyên số liệu vào `Infrastructure/Seeding/Data/*.php` của từng module (đổi khoá tiếng Việt sang tiếng Anh theo bảng 0.3, không đổi con số), để kiểm: tổng sổ 326 dòng, tồn đầu tháng không âm, mốc = tồn sổ phiếu 25/11. `LichSuMau`, `NhatKyMau` không chuyển: nhật ký mẫu tự sinh ra từ use case; chúng chỉ là kỳ vọng để so.

### 10.2 Dòng thời gian dựng thế giới (`DemoWorldSeeder`, một transaction lớn, `ActorContext::runAs` + `DemoClock::travelTo`)

| Bước | Giờ giả lập | Việc làm | Qua |
|---|---|---|---|
| 0 | — | Tạo role + `permissions:sync`; bốn tài khoản (mật khẩu đọc từ `SF_DEMO_PASSWORD`, bắt buộc có khi `APP_DEMO=true`, không đưa vào mã) | Identity seeder |
| 1 | — | Danh mục: 15 sản phẩm (có Mineoki, cốc `deductsStock = true`), combo (3 xác nhận/giả định + Combo 3 chưa rõ), khu A đến F đúng thứ tự phiếu, đơn vị vận chuyển và tiền tố (J&T 86/85, BEST TT, SPX SP, GHN GY/G8, Hỏa tốc 25) | Catalog seeder (`SaveProduct`, `SaveArea`...) |
| 2 | 01/11 đến 25/11 | Lịch sử: 326 dòng sổ; mốc `2026-11-25 23:59` bằng tồn sổ của phiếu kiểm 25/11; vận đơn lịch sử theo ngày và đơn vị (cho báo cáo "Giao theo đơn vị"); các kiện hoàn lịch sử | `ImportLedgerHistory`, `SetOpeningAnchor`, seeder lịch sử |
| 3 | 25/11 18:41 | Phiên lịch sử `2511-P1` với **hàng bổ sung nháp** (điều kiện chặn 1); **một đầu** chuyển khu D→A x40 (điều kiện chặn 2) ghi bằng đường lịch sử nên không đổi ảnh chụp | seeder lịch sử |
| 4 | 25/11 | Đợt kiểm `DK-2511` đang mở: ảnh chụp tồn = mốc; bản nộp các khu A đến D bằng `SubmitAreaCount` (lần sau cùng khớp phiếu giấy); các khu E, F để trống cho người xem thử đếm | StockTake seeder + `OpenStockTakeRound` |
| 5 | 26/11 | Hai phiên (P1, P2) qua `ReceiveSkillPayload`, mã vận đơn, quà bổ sung (3 dòng); `ConfirmPrintSession` cả hai; nạp Excel kịch bản `khop` và `CloseDay` (khoá ngày); kiện hoàn khớp +8 u50 và +1 oil qua `InspectParcel` | Fulfillment, Returns seeder |
| 6 | 26/11 đến 27/11 | Hàng hoàn mẫu: tổng 21 kiện (14 đã kiểm, 4 chờ kiểm, 3 chờ về), 8 hồ sơ (hạn thật tính theo giờ giả lập) | Returns seeder |
| 7 | 25/11 đến 27/11 | Đề xuất DC-001 đến DC-005 với trạng thái như bản nháp (DC-005 trước mốc nên là lịch sử đã duyệt, không tính hai lần) | Inventory seeder |
| 8 | 27/11 09:30, 09:31 | Phiên `2711-P1`: Shopee 18 đơn, TikTok 76 đơn; 122 đơn vị; 94 mã vận đơn (Shopee EX 18; J&T 71; BEST 5); **chưa xác nhận**; P2 chỉ đến khi bấm "Giả lập skill gửi" | Fulfillment seeder |
| 9 | 27/11 mới nhất | Đặt `DemoClock` ở `max(sự kiện mới nhất + 1 phút, giờ thật)`; kiểm `integrity:check`, `inventory:verify-balances`, `audit:verify` | Orchestrator |

Ghi chú quyết định: bản nháp mới nhất (DANG_DO) đã đổi đợt kiểm 25/11 thành "A đến D đã nộp, E và F trống" để người xem thử đếm; SPEC 14 ghi "sáu khu đã nộp". Đề xuất theo DANG_DO cho demo (trình diễn đếm thật), đồng thời giữ bản "đủ sáu khu" ở tiện ích test `BuildsWorld::withAllAreasCounted()` và nút "Điền số mẫu" (xem R16, cần lead xác nhận).

### 10.3 Công cụ vận hành

- `php artisan demo:reset` (cùng use case `ResetDemoWorld` mà nút trên thanh trên gọi): xoá dữ liệu mọi bảng module theo thứ tự ngược tầng (trigger chỉ-thêm bị tạm bỏ trong chế độ demo bằng cách `TRUNCATE`/tạo lại DB, không bằng UPDATE/DELETE: SQLite `migrate:fresh`, PostgreSQL `TRUNCATE ... CASCADE` trong một transaction), nạp lại tham chiếu + `DemoWorldSeeder`. Mục tiêu dưới 5 giây trên SQLite (lịch sử nạp theo lô, chuỗi băm tính trong bộ nhớ qua `recordMany`).
- Chặn cứng ngoài demo: lệnh và nút chỉ đăng ký khi `config('stockforest.demo.enabled')` và `APP_ENV != production`.

### 10.4 Kiểm định thế giới mẫu (tests/Demo)

- Số liệu chốt: P1 = 94 đơn, 122 đơn vị, 94 mã; sau khi xác nhận P1 không bổ sung: ghi đúng −122 và `onHand` mỗi sản phẩm bằng `mốc + Σ dòng` (khẳng định nhất quán thay vì chốt cứng các số oil 964, u50 1941, u30 4295 theo ghi chú SPEC, vì phiên 26/11 cũng trừ tồn).
- Tồn đầu tháng (tính ngược) không âm; bảng chênh đợt 25/11 sau khi nộp nốt E, F trùng phiếu giấy (theo DANG_DO), các điều kiện chặn đúng hai điều.
- Mỗi bản ghi mẫu có dòng nhật ký tương ứng; chuỗi băm hợp lệ.
- Hai lần dựng cho cùng dấu vân tay.

---

## 11. Kế hoạch xây dựng (gói việc cho các agent chạy song song)

### 11.1 Giao thức làm việc song song

- **Sở hữu tệp rời nhau:** mỗi gói chỉ ghi vào đường dẫn của mình (cột "Sở hữu"). Cần tệp ngoài sở hữu thì đề xuất ở `docs/modules/<module>/contract-requests.md` hoặc nhờ gói chủ; tuyệt đối không sửa tệp dùng chung (`composer.json`, `phpunit.xml`, `AppServiceProvider`, `AdminPanelProvider`) ngoài WP-00.
- **Contract trước, màn hình trước dữ liệu giả:** WP-01 đóng băng (a) mọi `Contracts`, (b) lớp `Query`/`Result` của mọi màn hình (hình DTO), (c) bản `InMemory*` và `Fake*QueryHandler` trong `tests/Support` + fixtures. Nhờ đó gói lõi (Domain/Application) và gói giao diện của cùng module chạy song song; gói module cao tầng không chờ module thấp tầng (dùng giả cho tới khi bản thật vào).
- **Cổng nghiệm thu mỗi gói:** (1) test của module xanh trên SQLite; (2) test kiến trúc xanh cho module (A01 đến A22); (3) `vendor/bin/pint` trên tệp của mình; (4) các test cũ tương ứng đã được chuyển thể (53 test của bản nháp là bộ kiểm thử đặc tả: mỗi test cũ có một test mới cùng ý nghĩa); (5) giao diện: bản chụp ở 390 px và desktop khi được phép chạy trình duyệt.
- **Không commit, không máy chủ, không composer** trong phạm vi tác vụ thiết kế này; các quy tắc đó cũng áp dụng cho các agent xây dựng trừ khi lead cho phép.

### 11.2 Danh sách gói (theo thứ tự phụ thuộc)

| Gói | Tên | Sở hữu (đường dẫn) | Phụ thuộc | Nội dung chính | Ước lượng |
|---|---|---|---|---|---|
| **WP-00** | Nền móng và rào chắn | `app/Modules/SharedKernel/**`, `app/Providers/**`, `app/Platform/{Console,Http}/**`, `config/stockforest.php`, `config/{database,session,app}.php`, `lang/vi/**`, `phpunit.xml`, `tests/Architecture/**`, `tests/Support/{SourceIndex,ActAs,FrozenClock}.php`, `.env.example` | — | Kernel (VO, ngoại lệ, `CommandHandler`/`QueryHandler`, attributes, các cổng + cài đặt), `ModuleRegistry`, `ModuleServiceProvider`, `modules:cache`, `AdminPanelProvider` có vòng plugin, `TableQueryAdapter` (thử trên một bảng), `StartupGuard`, cấu hình SQLite (`IMMEDIATE`, WAL, busy_timeout), `SourceIndex` + A01 đến A22 (khung), testsuite `Architecture`/`Modules` | 0,5 ngày |
| **WP-01** | Đóng băng Contracts và hình màn hình | `app/Modules/*/Contracts/**`, `app/Modules/*/*Module.php`, `app/Modules/*/Application/{Queries,Commands}/**/{*Command,*Query,*Result}.php` (chỉ lớp dữ liệu), `tests/Support/{InMemory*,Fake*,Fixtures}/**`, `docs/modules/*/README.md` | WP-00 (cổng Kernel) | Chữ ký ở mục 3.2, enum quyền, descriptor, sự kiện công khai, DTO `Query`/`Result`, bản giả và fixtures dùng chung (một tập sản phẩm, khu, người dùng) | 0,5 ngày |
| **WP-02** | Identity (lõi + giao diện) | `app/Modules/Identity/**` (trừ Contracts đã đóng băng), `tests/Modules/Identity/**` | WP-01 | Bảng users mở rộng, đăng nhập (throttle, khoá mềm), 2FA, hồ sơ và bảo mật, tài khoản, vai trò, ma trận quyền, cài đặt `Authorizer/ActorContext/UserDirectory/Notifier`, `permissions:sync`, trang Đăng nhập, Hồ sơ, Tài khoản và quyền | 1 ngày |
| **WP-03** | Audit (lõi + giao diện) | `app/Modules/Audit/**`, `tests/Modules/Audit/**` | WP-01 | `HashChainedAuditRecorder`, trigger, `audit:verify`, `integrity:check`, trang Lịch sử sửa (lọc, xuất CSV), trang Sức khoẻ hệ thống | 0,75 ngày |
| **WP-04** | Catalog (lõi + giao diện) | `app/Modules/Catalog/**`, `tests/Modules/Catalog/**` | WP-01 | Bốn aggregate, `ComboSplitter`, `CarrierResolver`, hợp đồng đọc, trang Sản phẩm và combo (sản phẩm, combo, khu, đơn vị) | 0,75 ngày |
| **WP-05** | Inventory lõi | `app/Modules/Inventory/{Domain,Application,Infrastructure}/**`, `tests/Modules/Inventory/{Domain,Application,Feature}/**` | WP-01 (+WP-04 khi tích hợp) | Sổ cái, số dư, mốc, chuyển khu, đề xuất và duyệt, `DayClose`, `LedgerPoster`, `StockQuery`, `DayLockGuard` cài đặt, báo cáo, `BlockerProvider` (chuyển khu một đầu), trigger | 1,25 ngày |
| **WP-05u** | Inventory giao diện | `app/Modules/Inventory/Presentation/**`, `app/Modules/Inventory/Resources/**`, `tests/Modules/Inventory/Ui/**` | WP-01 (fixtures) | Sổ kho (bộ lọc, ghi dòng, chuyển khu, tab Tồn kho Admin), Duyệt điều chỉnh, widgets | 0,75 ngày |
| **WP-06a** | Fulfillment: Phiên in đơn | `app/Modules/Fulfillment/{Domain,Application,Presentation}/PrintSessions/**`, `Fulfillment/Infrastructure/{Persistence,Bindings}/PrintSessions*`, `FulfillmentModule.php`, `FulfillmentServiceProvider.php`, `FulfillmentFilamentPlugin.php`, migration `*_fulfillment_print_sessions*` | WP-01 (+WP-05 khi tích hợp) | `PrintSession`, tiếp nhận skill, xác nhận/huỷ, bổ sung, thống kê ngày, trang Phiên in đơn + widget, `SimulateSkillSend` | 1,25 ngày |
| **WP-06b** | Fulfillment: Vận đơn | `.../Shipments/**`, migration `*_fulfillment_shipments*` | WP-01, WP-04 (CarrierDirectory) | `Shipment`, dán và kiểm mã, chuyển trạng thái, `ShipmentRegistry` + `ShipmentReportQuery`, trang Vận đơn | 1 ngày |
| **WP-06c** | Fulfillment: Đối chiếu và chốt ngày | `.../Reconciliation/**`, migration `*_fulfillment_reconciliation*` | WP-06a (phiếu), WP-05 (`DayClosing`) | Bộ đọc kịch bản, `ReconciliationComparator`, giải thích, sửa theo Excel, `CloseDay/ReopenDay`, trang Đối chiếu | 1 ngày |
| **WP-07** | StockTake lõi | `app/Modules/StockTake/{Domain,Application,Infrastructure}/**`, `tests/Modules/StockTake/{Domain,Application,Feature}/**` | WP-01 (+WP-05) | `StockTakeRound`, bản nộp, đếm lại, ra vào, `VarianceCalculator`, `ActualCountCalculator`, `CloseReadiness`, bản nháp đếm, `StockTakeStatusQuery` | 1,25 ngày |
| **WP-07u** | StockTake giao diện (Đếm kho quan trọng nhất) | `app/Modules/StockTake/Presentation/**`, `.../Resources/**`, `tests/Modules/StockTake/Ui/**` | WP-01 (fixtures) | **Đếm kho** (mỗi sản phẩm một dòng Thùng, Lẻ, Tổng; tiến độ và nút Nộp dính; chọn khu bằng nút; dùng tốt trên điện thoại; hàng ra vào), **Bảng chênh tồn** (chi tiết, đếm lại, lý do, đề xuất điền sẵn, chốt đợt, mở đợt) | 1 ngày |
| **WP-08** | Returns (lõi + giao diện) | `app/Modules/Returns/**`, `tests/Modules/Returns/**` | WP-01 (+WP-05, WP-06b) | Kiện, kiểm hàng, hồ sơ, nghe `ShipmentMarkedReturning`, trang Hàng bom, huỷ, hoàn (3 tab, 4 ô) | 1,25 ngày |
| **WP-09** | Reporting (lõi + giao diện) | `app/Modules/Reporting/**`, `tests/Modules/Reporting/**` | WP-01 (+ các lõi khác khi tích hợp) | `GetTodayOverview` + trang Hôm nay, `GetMonthlyReport` + trang Báo cáo tháng, CSV | 1 ngày |
| **WP-10** | Thế giới dữ liệu mẫu | `app/Platform/Demo/**`, `database/seeders/**`, `tests/Demo/**`, và `Infrastructure/Seeding/**` của mọi module (mỗi gói module tự viết seeder của mình theo bảng 10.2 trong gói của nó; WP-10 chỉ sở hữu bộ điều phối, `DemoClock` wiring, công cụ và kiểm định) | WP-02 đến WP-09 (chạy từ ngày 2) | `DemoWorldSeeder`, `ResetDemoWorld`, `demo:reset`, bộ chuyển tài khoản, nút trên thanh trên, kiểm định 10.4 | 1 ngày |
| **WP-11** | Giao diện và chủ đề | `app/Platform/Filament/**`, `public/css/stockforest.css`, `resources/views/platform/**` | WP-00; hoàn thiện sau WP-05u/06/07u | Chủ đề, thanh trên, thẻ số liệu, bố cục di động, trạng thái rỗng thật, kiểm 390 px; bỏ `sf-custom.blade.php` cũ | 1 ngày (rải) |
| **WP-12** | Docker, CI/CD, tài liệu | `docker/**`, `Dockerfile`, `compose*.yml`, `.github/**` (hoặc thư mục CI tương ứng), `Makefile`, `docs/**` (ngoài `docs/_design`) | WP-00 | Image PHP 8.4 + PostgreSQL 16, compose dev/demo/prod, CI: pint, test SQLite, test PostgreSQL (nhóm `pgsql`), kiến trúc, `composer audit`, `modules:cache`; tài liệu tiếng Việt: kiến trúc, module, vận hành, bảo mật, hướng dẫn demo | 1 ngày (rải) |
| **WP-13** | Gỡ mã cũ | `app/Support/Kho/**`, `app/Support/{DuLieuMau,DeXuatMau,VaiTro}.php`, `app/Filament/Pages|Widgets/**`, `tests/Feature/*` cũ, `resources/views/filament/*` cũ | Mọi màn đã chuyển | Xoá theo từng màn khi màn mới xong; cuối cùng `LegacyRetiredTest` | 0,25 ngày |
| **WP-14** | Cứng hoá và diễn tập | toàn bộ (chỉ sửa lỗi), `docs/demo/**` | WP-10, WP-11 | Quét bảo mật (mục 5.6), hiệu năng (bảng lớn), kịch bản demo 10 phút, diễn tập hai lần, đóng băng | 0,75 ngày |

### 11.3 Lịch (thực tế còn 4 ngày làm việc đến thứ Sáu 04/12; rủi ro cao, xem R1)

| Ngày | Việc | Mốc ra |
|---|---|---|
| Thứ Hai 30/11 | WP-00, WP-01 (tuần tự, hai agent), WP-12 bắt đầu | Kernel + Contracts + fixtures đóng băng; CI dựng được |
| Thứ Ba 01/12 | Song song: WP-02, 03, 04, 05, 05u, 06a, 06b, 07, 07u, 08, 09 (bám bản giả) | Mỗi lõi xanh với bản giả; Identity, Catalog, Audit, Inventory thật vào cuối ngày |
| Thứ Tư 02/12 | WP-06c, tích hợp thật các cạnh (06a↔05, 07↔05, 08↔05/06b, 09↔tất cả); WP-10 bắt đầu; WP-13 theo từng màn | **18:00 cắt phạm vi** (11.4) |
| Thứ Năm 03/12 | WP-10 xong, WP-11, WP-13, WP-14 (diễn tập lần 1 và 2) | Đóng băng 17:00 |
| Thứ Sáu 04/12 | Chỉ sửa lỗi đã biết, diễn tập sáng, demo | |

### 11.4 Thang cắt phạm vi (nhờ chiến lược bóc dần, màn cũ còn chạy song song nên cắt không làm gãy app, chỉ làm dữ liệu màn đó tách rời)

| Mức | Màn | Hành động nếu trễ |
|---|---|---|
| P0 (không cắt) | Đăng nhập + 2FA, Tài khoản và quyền, Hôm nay, Phiên in đơn (xác nhận), Sổ kho, Đếm kho, Bảng chênh tồn, Duyệt điều chỉnh, Lịch sử sửa, Sản phẩm và combo | Giảm tính năng phụ trong màn, không bỏ màn |
| P1 | Vận đơn, Đối chiếu Salework + chốt ngày | Nếu trễ: giữ chốt ngày, cắt "sửa theo Excel" |
| P2 | Hàng bom, huỷ, hoàn; Báo cáo tháng | Nếu trễ: để màn cũ (session) kèm nhãn "dữ liệu mẫu cục bộ"; không ghép vào kho mới |
| P3 | Sức khoẻ hệ thống, xuất CSV, mã khôi phục 2FA đẹp | Cắt đầu tiên |

---

## 12. Rủi ro và điểm cần chú ý

| Mã | Rủi ro | Mức | Giảm thiểu |
|---|---|:-:|---|
| R1 | Lịch quá chặt (4 ngày, 14 gói, khoảng 110 use case) | Cao | Contract-first + bản giả cho phép song song thật; thang cắt 11.4 chốt 18:00 thứ Tư; mỗi gói có định nghĩa xong rõ; không làm thêm tính năng ngoài SPEC |
| R2 | Fulfillment quá lớn, ba gói chung một module | Cao | Thư mục con rời, tệp dùng chung chỉ do WP-06a sở hữu, `Bindings/*.php` tách theo gói; nếu căng thì tách `Reconciliation` thành module thứ mười (ranh giới đã đúng) |
| R3 | Bảng Filament dùng `->records()` (dữ liệu tuỳ ý) phải tự nối sắp xếp/tìm/lọc/phân trang/hành động hàng loạt | Trung bình | `TableQueryAdapter` làm và thử trên một bảng thật ngay ở WP-00 (đã kiểm có API trong vendor, chưa kiểm hành vi chạy); phương án lùi: bảng dựng tay bằng Blade cho các màn nhỏ |
| R4 | Identity: model Eloquent buộc phải implements các hợp đồng Filament (ngoại lệ phân tầng); hành vi MFA/hồ sơ của Filament 5.12 chưa chạy thử | Trung bình | Ngoại lệ có tên, cô lập trong `Infrastructure/Auth`; thử MFA đầu tiên trong WP-02; nếu vướng, dùng TOTP trực tiếp qua `pragmarx/google2fa` (đã có) |
| R5 | Không có composer/mạng: không gói mới; không `pdo_pgsql` ở máy cục bộ | Trung bình | RBAC tự viết; đọc xlsx thật để sau (cần khai báo `openspout` trực tiếp trong composer, hiện chỉ có gián tiếp qua Filament); PostgreSQL kiểm trong Docker/CI |
| R6 | PostgreSQL chưa được kiểm chứng đến khi CI chạy (trigger, `jsonb`, khoá hàng) | Trung bình | WP-12 giao CI có job `pgsql` ngay ngày 1; SQL toàn bộ qua Query Builder; trigger có hai bản và test riêng; nhóm test `#[Group('pgsql')]` |
| R7 | Rò tồn sổ vào trang đếm mù qua trạng thái Livewire/HTML | Cao (SPEC 13) | Kiểu `CountSheet` không có trường tồn; A22; test quét HTML và snapshot Livewire theo từng con số của ảnh chụp; không đưa ảnh chụp vào bất kỳ query nào của trang đếm |
| R8 | Chuỗi băm nhật ký tuần tự hoá ghi; seed chậm | Thấp | Khối lượng nhỏ; `recordMany` tính chuỗi trong bộ nhớ; seed theo lô; mục tiêu < 5 giây (đo ở WP-10) |
| R9 | Báo cáo tháng chậm khi dữ liệu lớn | Thấp (demo) | Chỉ mục ở 4.5/4.6; nếu p95 > 500 ms thì thêm bảng chiếu `reporting_daily_totals` cập nhật bằng sự kiện (không cần cho demo) |
| R10 | CSP chặt xung đột với script nội tuyến của Filament/Alpine | Thấp | Bắt đầu `Report-Only`, siết dần sau demo |
| R11 | Ma sát lúc demo: 2FA bắt buộc, đổi mật khẩu lần đầu | Trung bình | Bộ chuyển tài khoản (demo) là đường mặc định; đăng nhập thật + 2FA là phần trình diễn có kịch bản; mật khẩu demo qua `SF_DEMO_PASSWORD` |
| R12 | Lệch hành vi so với bản nháp khi chuyển thể | Trung bình | 53 test cũ là đặc tả; chuyển thể trước khi viết mã; số liệu mẫu chuyển nguyên |
| R13 | Kiến trúc quá tay (test kiến trúc, nhiều lớp) làm chậm | Trung bình | Ít luật nhưng tự động; `SourceIndex` viết một lần; ngoại lệ có danh sách; cấm thêm tầng/khái niệm mới ngoài tài liệu này |
| R14 | Câu hỏi nghiệp vụ còn mở (thành phần combo, B/C đếm lúc nào, "Gui VN"...) | Thấp với thiết kế | Đã để làm dữ liệu cấu hình (combo `confirmed`, khu có `countsCombos`), không cứng trong mã |
| R15 | Lệch ngày gần nửa đêm (UTC và Asia/Ho_Chi_Minh) | Trung bình | `BusinessDate` chỉ tính từ `Clock`; test với `FrozenClock` ở 23:59 và 00:01 giờ VN |
| R16 | Khác biệt SPEC 14 (sáu khu đã nộp) và DANG_DO (A đến D đã nộp, E/F trống) | Thấp | Đề xuất theo DANG_DO cho demo; cần lead xác nhận; cả hai đều có sẵn (nút "Điền số mẫu" + `BuildsWorld`) |
| R17 | `ExampleTest` cũ (GET `/` trả 302) đang hỏng từ trước | Thấp | Thay bằng test "khách chưa đăng nhập bị chuyển về trang đăng nhập" ở WP-02 |

### Câu hỏi cho lead (không chặn thiết kế, cần trả lời trước thứ Ba)

1. Chốt phương án R16 (đợt 25/11 để E, F trống?).
2. 2FA bắt buộc cho role nào trong demo (đề xuất: chỉ `admin`, bộ chuyển tài khoản vẫn bỏ qua)?
3. Có cho phép sau demo khai báo trực tiếp `openspout` trong composer để đọc xlsx Salework thật (v1 dùng bộ đọc kịch bản)?
4. Mật khẩu demo: chấp nhận biến môi trường `SF_DEMO_PASSWORD` do người trình diễn tự đặt?

---

## 13. Thứ tự đọc nhanh cho agent mới vào dự án

1. Mục 0.2 (quyết định), 1 (module), 3.3 (đồ thị), 8.1 (ma trận tầng).
2. Mục 2.x của module mình, 3.2 (Contracts), 4.x (bảng của module).
3. Mục 9 (bất biến phải có test), 11.1 (giao thức làm việc), 11.2 (gói của mình).

