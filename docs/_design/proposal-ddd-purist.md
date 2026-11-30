# StockForest: đề xuất kiến trúc theo DDD thuần (angle `ddd-purist`)

| | |
|---|---|
| Vai trò | Kiến trúc sư, góc nhìn "domain first": aggregate giàu hành vi, value object, domain event, repository là interface, lớp domain PHP thuần (không import framework), anti-corruption layer giữa các bounded context |
| Ngày viết | 30/11/2026 (demo cho sếp: thứ Sáu 04/12/2026) |
| Phạm vi | CHỈ là đề xuất thiết kế. Không viết code ứng dụng, không đụng `src/`, `Resources/`, `Video/`, `_sao_luu/` |
| Nguồn nghiệp vụ | `SPEC.md` (thắng khi có khác biệt), `gaps.json`, `sheets.json`, `DANG_DO.md`, `Phan_tich_chuc_nang_app.md`, và code nháp hiện có trong `src/app/Support/Kho`, `src/app/Filament`, `src/tests` |
| Quy ước | Văn bản tiếng Việt, mọi định danh trong code bằng tiếng Anh (bảng thuật ngữ ở mục 0.3). Mọi dữ liệu mẫu là bịa và cố định, không có trường tên khách hay dữ liệu cá nhân của khách ở bất kỳ đâu |

---

## 0. Tóm tắt và lập trường

### 0.1 Lập trường (những điều tôi cố ý chọn, có thể bị phản biện)

1. **Modular Monolith, 9 module** (gồm `SharedKernel`), một cơ sở dữ liệu, một panel Filament. Mỗi module là một bounded context có ngôn ngữ riêng: `Identity`, `Catalog`, `Audit`, `Ledger`, `Fulfilment`, `Returns`, `StockTake`, `Reporting`.
2. **Domain thuần PHP**: thư mục `Domain/`, `Application/` và `Contracts/` của mọi module không được import `Illuminate\*`, `Filament\*`, `Livewire\*`, `Carbon\*`, không gọi `now()`, `auth()`, `config()`, `DB::`. Thời gian, ID, quyền, giao dịch đi qua cổng (port) do `SharedKernel` định nghĩa. Kiểm bằng test kiến trúc (mục 8).
3. **Chỉ module cấp dưới mới được biết module cấp trên qua `Contracts/`**, và chỉ ở lớp `Infrastructure/Acl/` hoặc `Presentation/`. Domain và Application của module X không bao giờ `use` thứ gì của module Y. Mỗi module tự định nghĩa cổng (port) cho thứ nó cần, adapter ACL dịch sang `Contracts` của module bên kia.
4. **Sổ kho (Ledger) append-only đến tận cơ sở dữ liệu**: không UPDATE, không DELETE (trigger SQLite và PostgreSQL), sửa sai bằng dòng đảo (reversal) tối đa một lần cho mỗi dòng gốc. Tồn kho không bao giờ lưu, luôn tính từ mốc kiểm kho (baseline) cộng các dòng sổ.
5. **Quy tắc "ngày đã chốt" nằm ở một chỗ duy nhất** (middleware của command bus, đọc marker `ConcernsBusinessDate`), không rải trong từng use case. Cổng `BusinessDayLock` do `SharedKernel` định nghĩa, `Fulfilment` triển khai (nó sở hữu `BusinessDay`). Nhờ đảo phụ thuộc này `Ledger` kiểm khoá được mà không phải biết `Fulfilment`, đồ thị vẫn không có chu trình.
6. **Audit ghi trong cùng giao dịch với thay đổi**, có hash chain chống sửa lén, mỗi lệnh ghi (command) phải đi qua `AuditRecorder` hoặc khai báo `#[NotAudited]` có lý do (test kiến trúc bắt buộc).
7. **Phân quyền ở bốn lớp**: thuộc tính `#[RequiresPermission]` trên command/query (middleware bus), bất biến trong aggregate (ví dụ không tự duyệt, không dựa vào quyền), vị từ hiển thị trong UI dùng cùng `Authorizer`, và `canAccess()` của trang Filament. Danh mục quyền do từng module tự khai báo (`PermissionProvider`), `Identity` chỉ gom lại để dựng ma trận và gán cho vai trò.
8. **Không khoá ngoại (FK) giữa các module**. FK chỉ trong cùng module. Tham chiếu chéo là khoá mềm (`product_key`, `user_id`, `area_code`, `carrier_key`), kiểm bằng ACL lúc ghi và lệnh `sf:integrity:check` hằng đêm. Đổi lại, module có thể tách thành service sau này mà không phải cắt FK.
9. **Dùng bộ 2FA có sẵn của Filament 5.12 làm giao diện, nhưng chủ quyền dữ liệu giữ ở domain `Identity`**: `UserRecord` chỉ là adapter mỏng cho `HasAppAuthentication` (đã xác minh trong `vendor/filament/filament/src/Auth/MultiFactor/App/Contracts`), mọi ghi đi qua command và audit. Có spike 1 giờ ở WP-IDENTITY để xác nhận (mục 11).
10. **Mỗi module đăng ký vào panel Filament duy nhất bằng một `Filament\Contracts\Plugin`** (`{Module}FilamentPlugin`), `AdminPanelProvider` chỉ gọi `->plugins(ModuleRegistry::filamentPlugins())`. Không còn `discoverPages(app_path('Filament/Pages'))` chung.
11. **Contract-first để chạy song song**: ngày đầu đóng băng toàn bộ thư mục `Contracts/` (interface, DTO, event) theo mục 3.3, kèm bản giả `InMemory*` trong `Testing/` của từng module. Sau đó 8 module có thể xây đồng thời.
12. **Dữ liệu mẫu đi qua use case thật** ở những chỗ khối lượng nhỏ (để audit và event đúng), chỉ nhập khối lượng lớn (lịch sử sổ kho 01 đến 25/11, hàng nghìn mã vận đơn) bằng lệnh nhập hệ thống có kiểm tra nhất quán.

### 0.2 Năm dòng tóm tắt

1. 9 module: `SharedKernel`, `Identity`, `Catalog`, `Audit`, `Ledger`, `Fulfilment`, `Returns`, `StockTake`, `Reporting`; đồ thị phụ thuộc 7 tầng (0 đến 6), không chu trình (mục 3.1).
2. 20 aggregate root, tách đúng ranh giới giao dịch: `LedgerEntry` bất biến, `AdjustmentProposal` có máy trạng thái, `PrintSession`, `Shipment`, `BusinessDay`, `StockTakeRound`, `ReturnParcel`, `Inspection`, `ComplaintCase`...
3. Đồng bộ qua `Contracts` khi cần nhất quán mạnh (xác nhận xuất kho ghi sổ cùng một giao dịch), bất đồng bộ qua domain event (outbox) cho thông báo, cache, việc phụ.
4. Bảo mật: đăng nhập thật + 2FA (TOTP) + RBAC theo quyền + step-up (nhập lại mật khẩu) cho việc nhạy cảm + audit hash chain + sổ kho append-only có trigger + khoá ngày ở middleware.
5. 11 gói việc (WP) với quyền sở hữu thư mục tách rời, đóng băng Contracts trước, mốc cắt cho thứ Sáu 04/12 và phương án lui (giữ bản nháp session cũ chạy song song đến khi đủ tính năng).

### 0.3 Bảng thuật ngữ Việt sang Anh (định danh code)

| Tiếng Việt (nháp cũ) | Tiếng Anh dùng trong code | Ghi chú |
|---|---|---|
| SoCai, dòng sổ | `Ledger`, `LedgerEntry` | sổ kho append-only |
| Tồn, ton(sp, at) | `StockBalance`, `stockOf(product, at)` | luôn tính, không lưu |
| moc | `StockBaseline` | mốc tồn đầu kỳ (25/11 23:59) |
| DeXuat (đề xuất điều chỉnh) | `AdjustmentProposal` | DC-001... |
| PhienIn | `PrintSession` | mã `2711-P1` |
| Phiếu Salework | `SalesSlip` | mã phiếu (`EX...`) |
| Hàng bổ sung, phiếu nháp | `SupplementaryExport` | quà, bù hàng, hỏa tốc, ngoài sàn |
| VanDon, mã vận đơn | `Shipment`, `TrackingCode` | chuỗi trạng thái 5 bước |
| DoiChieuNgay, đối chiếu | `DayReconciliation` | so Excel Salework với phiên |
| ChotNgay, khoá ngày | `BusinessDay`, `closeDay`, `reopenDay` | |
| DotKiem | `StockTakeRound` | đợt kiểm |
| Nộp khu | `AreaSubmission` | mỗi lần nộp là một attempt |
| Đếm lại | `RecountRequest` | |
| Ra vào khi đếm | `StockFlow` | không ghi sổ kho |
| Bảng chênh | `VarianceTable` (dẫn xuất) | |
| HoanHang, kiện về | `ReturnParcel` | bom, huỷ, khách trả |
| Kiểm hàng | `Inspection` | |
| Hồ sơ trả hàng | `ComplaintCase` | khiếu nại sàn |
| DanhMuc | `Catalog` | sản phẩm, combo, khu, đơn vị vận chuyển |
| Combo | `Combo`, `ComboSplit` | |
| Khu A..F | `WarehouseArea`, `AreaCode` | |
| Đơn vị vận chuyển | `Carrier` | J&T, BEST, SPX, GHN |
| NhatKy, lịch sử sửa | `AuditEntry`, `AuditTrail` | |
| Quyen | `Permission`, `Role` | |
| NguoiDung | `User` | |
| LoiNghiepVu | `DomainException` + `ErrorCode` | thông báo dịch ở Presentation |
| KhoTam (session store) | bị xoá | thay bằng cơ sở dữ liệu |
| DongHo | `Clock`, `DemoClock` | |
| Mau/* | `Demo seeders` của từng module | |

### 0.4 Cách đọc tài liệu này

Mục 1 và 2 mô tả mô hình, mục 3 là hợp đồng công khai và đồ thị phụ thuộc, mục 4 là cơ sở dữ liệu, mục 5 và 6 là bảo mật và vận hành, mục 7 và 8 là cấu trúc thư mục và kiểm tra kiến trúc tự động, mục 9 là bảng truy vết yêu cầu, mục 10 là dữ liệu mẫu, mục 11 là kế hoạch xây dựng, mục 12 là rủi ro. Mã bất biến có dạng `INV-<MODULE>-<n>` (ví dụ `INV-LED-5`) để bảng truy vết trỏ tới.

---

## 1. Bounded context và module

### 1.1 Bản đồ module

| # | Module | Trách nhiệm (một câu) | Màn hình / trang Filament sở hữu | Loại |
|---|---|---|---|---|
| 1 | `SharedKernel` | Nguyên thủy dùng chung: kiểu giá trị, cổng (port) hạ tầng, command bus, giao dịch, outbox, idempotency, khung dữ liệu mẫu, trang công cụ demo | Công cụ demo ("Làm lại dữ liệu mẫu", chuyển vai khi demo) trên thanh trên cùng | Shared kernel |
| 2 | `Identity` | Ai là ai và được làm gì: tài khoản, vai trò, quyền, đăng nhập, 2FA, hồ sơ cá nhân, phiên, step-up | **Tài khoản và quyền** (kèm ma trận quyền), **Đăng nhập**, **Xác thực hai lớp** (thiết lập và thử thách), **Hồ sơ cá nhân** (đổi mật khẩu, 2FA, mã khôi phục) | Generic/Supporting |
| 3 | `Catalog` | Danh mục tham chiếu: sản phẩm, combo, khu kho (bố cục), đơn vị vận chuyển (định dạng mã) | **Sản phẩm và combo** (kèm tab Khu kho và Đơn vị vận chuyển) | Supporting |
| 4 | `Audit` | Nhật ký không sửa được, truy vết ai/lúc nào/đối tượng/trường/cũ/mới/lý do; sức khoẻ hệ thống | **Lịch sử sửa** (kèm tab Nhật ký bảo mật), **Sức khoẻ hệ thống** (mới) | Supporting |
| 5 | `Ledger` | Sự thật về tồn kho: sổ kho append-only, mốc kiểm, chuyển khu, đề xuất điều chỉnh và duyệt | **Sổ kho** (tab Sổ, tab **Tồn kho** chỉ Admin), **Duyệt điều chỉnh** | Core |
| 6 | `Fulfilment` | Luồng đơn trong ngày: phiên in đơn, phiếu Salework, xác nhận xuất kho, hàng bổ sung, mã vận đơn và bàn giao, đối chiếu Excel, chốt/mở khoá ngày | **Phiên in đơn**, **Vận đơn**, **Đối chiếu Salework**, component "Quét bàn giao" (nhúng bằng alias Livewire vào trang Hàng bom/huỷ/hoàn) | Core |
| 7 | `Returns` | Hàng về kho: kiện bom/huỷ/khách trả, kiểm hàng theo sản phẩm, hồ sơ trả hàng với sàn | **Hàng bom, huỷ, hoàn** (tab Quét bàn giao nhúng từ Fulfilment, tab Kiện về, tab Hồ sơ trả hàng) | Core |
| 8 | `StockTake` | Kiểm kho: đợt kiểm, đếm mù theo khu, đếm lại, chênh lệch, điều kiện chốt | **Đếm kho** (nhân viên), **Bảng chênh tồn** (Admin) | Core |
| 9 | `Reporting` | Phía đọc: bảng việc hôm nay và báo cáo tháng. Không có aggregate, không lưu con số nào | **Hôm nay**, **Báo cáo tháng** | Supporting (read-side) |

Ba trang mới ngoài danh sách cũ: Đăng nhập/2FA/Hồ sơ (Identity), Sức khoẻ hệ thống (Audit), Công cụ demo (SharedKernel, chỉ bật khi `sf.demo.enabled`).

### 1.2 Quan hệ giữa các context (Context Map)

| Quan hệ | Mẫu DDD | Giải thích |
|---|---|---|
| mọi module sau `SharedKernel` | Shared Kernel (nhỏ, chỉ nguyên thủy) | `ProductKey`, `BusinessDate`, `Actor`, các cổng. Không chứa luật nghiệp vụ |
| `Fulfilment` / `Returns` / `StockTake` sau `Ledger` | Customer/Supplier: `Ledger` là upstream, công bố `LedgerPosting`, `StockQuery`, `AreaMovements`, `AdjustmentProposals` | Ledger không biết ai gọi mình. Khi cần biết ngữ cảnh (ví dụ nhân viên có được thấy dòng điều chỉnh của đợt đang mở không) Ledger công bố **điểm mở rộng** `LedgerVisibilityPolicy` để `StockTake` triển khai (đảo phụ thuộc) |
| `Returns` sau `Fulfilment` | Customer/Supplier | Returns hỏi `ShipmentTracking`, đẩy trạng thái vận đơn qua `advance()`. Fulfilment không biết Returns |
| `Ledger` kiểm khoá ngày | Dependency inversion | `BusinessDayLock` (cổng ở SharedKernel) do `Fulfilment` triển khai |
| mọi module sau `Catalog` | Open Host Service + Published Language | `ProductCatalog`, `ComboCatalog`, `AreaCatalog`, `CarrierCatalog` trả DTO chỉ đọc. Mỗi module có ACL riêng dịch DTO sang mô hình của mình (`ProductLookup`, `AreaLookup`...) |
| `Reporting` sau tất cả | Conformist đọc | Chỉ dùng `Contracts` kiểu thống kê (`LedgerStatistics`, `ShipmentStatistics`, `ReturnsStatistics`); riêng bảng việc "Hôm nay" dùng `TodayContributor` (cổng ở SharedKernel, mỗi module tự đóng góp) nên không phải phụ thuộc ngược |
| `Audit` | Cổng ghi `AuditRecorder` (SharedKernel) | Mọi module ghi vào audit mà không biết `Audit`; `Audit` chỉ triển khai cổng |

---

## 2. Mô hình từng module

Quy ước chung cho mọi module:

- Namespace gốc `App\Modules\<Module>\`. Lớp con: `Domain\`, `Application\Command\`, `Application\Query\`, `Application\Port\`, `Infrastructure\`, `Presentation\`, `Contracts\`.
- Command là `final readonly class X implements Command`, handler là `final class XHandler { public function __invoke(X $c): R }` cùng namespace. Query tương tự (`implements Query`). Mọi command ghi có thêm `IdempotencyKey $key` (UUID sinh khi dựng form) trừ khi có khoá tự nhiên.
- ID thực thể: ULID 26 ký tự (`char(26)`), mã hiển thị người dùng (ví dụ `2711-P1`, `DC-006`, `SK0123`) là cột `code` riêng, cấp bởi `SequenceGenerator`.
- Số lượng luôn là số nguyên (`int`). Thời điểm là `Instant` (UTC), ngày nghiệp vụ là `BusinessDate` (giờ Việt Nam, múi `Asia/Ho_Chi_Minh`).
- Mọi lỗi nghiệp vụ là `DomainException` mang một `ErrorCode` (enum có khoá dịch `module::errors.snake_case`) và tham số; Presentation dịch sang tiếng Việt (quyết định 20).

### 2.1 `SharedKernel`

**Mục đích**: chỉ chứa thứ mà từ 3 module trở lên cùng cần, không có luật nghiệp vụ của bên nào.

**Domain (thuần)**

| Loại | Tên | Ghi chú / bất biến |
|---|---|---|
| Value object | `ProductKey` | `^[a-z][a-z0-9_]{0,23}$`, bất biến, so sánh theo giá trị (`u30`, `oil`) |
| | `AreaCode` | `^[A-Z][A-Z0-9]?$` (A..F hiện tại, mở rộng được) |
| | `BusinessDate` | ngày `Y-m-d` giờ VN; `fromInstant(Instant)`, `isBefore`, `addDays`, `monthKey()` |
| | `Instant` | thời điểm UTC bọc `DateTimeImmutable`; `toLocal(): DateTimeImmutable` |
| | `UserId`, `EntityId` | ULID hợp lệ |
| | `Units` | số nguyên > 0 (số lượng dương); `SignedUnits` số nguyên khác 0 |
| | `Reason` | chuỗi đã trim, 3 đến 500 ký tự, không rỗng; thay mọi `?string $lyDo` |
| | `IdempotencyKey` | UUID v4 |
| | `Actor` | `UserId`, `username`, `displayName`, `roleKeys[]`, `impersonatedBy: ?UserId` (ảnh chụp lúc ghi audit) |
| | `Permission` | khoá `^[a-z]+(\.[a-z_]+)+$` |
| | `SalesChannel` | enum `Shopee`, `TikTok`, `OffPlatform` |
| Cơ sở | `AggregateRoot` | `record(DomainEvent)`, `pullEvents()`, `version()` |
| | `DomainEvent` | `eventId()`, `occurredAt()`, `name()`, `aggregateId()` |
| | `DomainException`, `ErrorCode` | `errorCode()`, `params()` |
| Dịch vụ | `PageRequest`, `Page<T>` | phân trang thuần |

**Application (cổng, không có cài đặt)**: `Clock`, `IdGenerator`, `Authorizer`, `CommandBus`, `QueryBus`, `UnitOfWork`, `AuditRecorder`, `BusinessDayLock`, `IdempotencyStore`, `SequenceGenerator`, `Outbox`, `EventDispatcher`, `PermissionProvider`, `TodayContributor`, `HealthCheck`, `DemoSeederStep`, `SecretCipher`, `PasswordHasher`; thuộc tính (attribute) `RequiresPermission`, `RequiresStepUp`, `PublicUseCase`, `NotAudited`, `WritesBusinessDate`, `Idempotent`; marker `Command`, `Query`, `ConcernsBusinessDate`.

**Infrastructure (Laravel)**: `SystemClock`, `DemoClock`, `UlidGenerator`, `LaravelCommandBus` với chuỗi middleware cố định (xem 6.1), `DbUnitOfWork`, `DbOutbox`, `DbIdempotencyStore`, `DbSequenceGenerator`, `AppendOnlyGuard` (trigger SQLite/PostgreSQL), `DemoWorldSeeder`, `DemoWorldResetter`, `DeterministicIds`, `SqlDialect` (hàm khác biệt giữa SQLite và PostgreSQL), `IntegrityChecker`.

**Presentation**: trait `HandlesDomainErrors` (bắt `DomainException`, hiện thông báo danger tiếng Việt, dừng), component Blade dùng chung (ô số liệu, nhãn trạng thái, tiêu đề trang gọn), hook thanh trên cùng (nhãn "Dữ liệu mẫu", công cụ demo, đồng hồ).

**Sự kiện**: không có.

### 2.2 `Identity`

**Aggregate**

| Aggregate root | Thành phần | Bất biến bảo đảm |
|---|---|---|
| `User` | `Username`, `DisplayName`, `PasswordHash` (VO đục), `UserStatus` (`Active`, `Locked`), tập `RoleKey`, thực thể `TwoFactorSetup` (`secretCiphertext`, `confirmedAt`, `lastUsedStep`), thực thể `RecoveryCode` (hash, `usedAt`), `FailedLoginCounter`, `autoLockedUntil`, `mustChangePassword`, lịch sử băm mật khẩu (5 gần nhất) | `INV-IDN-1` username duy nhất sau chuẩn hoá (chữ thường). `INV-IDN-2` không tự khoá chính mình. `INV-IDN-3` không khoá hay gỡ vai Admin của Admin đang hoạt động cuối cùng (kiểm qua domain service `LastAdminPolicy` dùng `UserRepository::countActiveHolders(RoleKey)`). `INV-IDN-4` tài khoản khoá không xác thực được và mọi phiên bị thu hồi. `INV-IDN-5` mật khẩu theo `PasswordPolicy` (tối thiểu 12 ký tự, không chứa username, không nằm trong danh sách phổ biến đóng gói sẵn, không trùng 5 mật khẩu gần nhất). `INV-IDN-6` 2FA là máy trạng thái `NotEnrolled → Pending → Enabled`, mã TOTP chỉ dùng một lần cho mỗi bước 30 giây (chống phát lại), mã khôi phục dùng một lần. `INV-IDN-8` luôn có ít nhất một vai. `INV-IDN-9` 5 lần sai trong 15 phút thì khoá tự động 15 phút (đếm trong aggregate, throttle IP ở Infrastructure) |
| `Role` | `RoleKey`, tên, `isSystem`, tập `Permission` | `INV-IDN-7` vai trò hệ thống (`admin`, `warehouse_staff`) không xoá, không đổi khoá; `admin` luôn giữ `identity.users.manage` và `identity.roles.manage` (không tự khoá hệ thống); mỗi `Permission` phải có trong `PermissionCatalog` |

**Domain service**: `PasswordPolicy`, `LastAdminPolicy`, `TotpVerifier` (RFC 6238, HMAC-SHA1, cửa sổ ±1 bước, `hash_hmac` có sẵn nên không cần gói), `RecoveryCodeGenerator`, `PermissionCatalog` (gom `PermissionProvider` của mọi module qua cổng).

**Value object**: `Username`, `DisplayName`, `PasswordHash`, `RoleKey`, `TotpCode` (6 chữ số), `OtpAuthUri`, `LoginOutcome` (`Authenticated`, `TwoFactorRequired`, `Locked`, `InvalidCredentials`, `MustChangePassword`).

**Domain event**: `UserRegistered`, `UserProfileChanged`, `UserRolesChanged`, `UserLocked`, `UserUnlocked`, `PasswordChanged`, `PasswordResetByAdmin`, `TwoFactorEnrollmentStarted`, `TwoFactorEnabled`, `TwoFactorReset`, `LoginSucceeded`, `LoginFailed`, `AccountAutoLocked`, `ImpersonationStarted`, `ImpersonationStopped`.

**Repository (interface trong `Domain\Repository`)**: `UserRepository` (`get(UserId)`, `findByUsername`, `add`, `save` với kiểm phiên bản, `countActiveHolders`), `RoleRepository` (`get(RoleKey)`, `all`, `save`).

**Use case**

| Command | Đầu vào | Đầu ra | Quyền | Ghi chú |
|---|---|---|---|---|
| `RegisterUser` | username, displayName, initialPassword, roleKeys[], key | `UserId` | `identity.users.manage` + step-up | tự đặt `mustChangePassword` |
| `EditUser` | userId, displayName, reason | void | `identity.users.manage` | audit field-level |
| `AssignRoles` | userId, roleKeys[], reason | void | `identity.users.manage` + step-up | chạy `LastAdminPolicy` |
| `LockUser` / `UnlockUser` | userId, reason | void | `identity.users.manage` | `INV-IDN-2/3`; thu hồi phiên |
| `AdminResetPassword` | userId, temporaryPassword, reason | void | `identity.users.reset_credentials` + step-up | bắt đổi ở lần đăng nhập sau |
| `ChangeOwnPassword` | currentPassword, newPassword | void | `PublicUseCase` (đã đăng nhập) | |
| `Authenticate` | username, password, ip, userAgentHash | `LoginOutcome` (+ `UserId`) | `PublicUseCase` | đếm sai, khoá tự động, ghi audit bảo mật |
| `CompleteTwoFactorChallenge` | userId (từ phiên chờ), code hoặc recoveryCode | `LoginOutcome` | `PublicUseCase` | chống phát lại |
| `BeginTwoFactorEnrollment` | (người dùng hiện tại) | `OtpAuthUri`, secret hiển thị một lần | `identity.profile.manage_own` | |
| `ConfirmTwoFactorEnrollment` | code | danh sách mã khôi phục (hiển thị một lần) | `identity.profile.manage_own` | |
| `RegenerateRecoveryCodes` | code | mã khôi phục mới | `identity.profile.manage_own` + step-up | |
| `ResetTwoFactor` | userId, reason | void | `identity.users.reset_credentials` + step-up | |
| `ElevateSession` | password hoặc code | `StepUpGrant` (hiệu lực 10 phút) | `PublicUseCase` | |
| `CreateRole` / `UpdateRolePermissions` | roleKey, name, permissions[], reason | void | `identity.roles.manage` + step-up | `INV-IDN-7` |
| `StartImpersonation` / `StopImpersonation` (chỉ khi demo) | targetUserId | void | `identity.demo.impersonate` | ghi audit hai ID, biểu ngữ cố định |
| `RecordLogout` | (hiện tại) | void | `PublicUseCase` | audit |

| Query | Đầu ra |
|---|---|
| `ListUsers(filter)` | `Page<UserRow>` (tên, username, vai, trạng thái, 2FA bật/tắt; "hoạt động gần nhất" lấy từ `Audit\Contracts\AuditQuery`, không lưu) |
| `GetUser(userId)`, `ListRoles`, `GetMyProfile` | DTO |
| `GetPermissionMatrix` | hàng = quyền theo nhóm, cột = vai, sinh từ `PermissionCatalog` (quyết định 17: một bảng quyền duy nhất trong code mà kho cũng thực thi) |

**Hạ tầng đáng chú ý**: `UserRecord` (Eloquent, `Authenticatable`, `FilamentUser`, `HasAppAuthentication`, `HasAppAuthenticationRecovery`) chỉ ủy quyền cho command bus; `IdentityUserProvider` (guard provider xác thực qua `Authenticate`); `SessionAuthorizer` (triển khai `Authorizer`, đọc quyền hiệu lực đã nạp một lần mỗi request, cache theo `user.version`); `ThrottleLogins` (RateLimiter theo IP + username); `StepUpStore` (khoá trong phiên, chỉ lưu thời điểm hết hạn); `LaravelSecretCipher` (mã hoá secret 2FA bằng `APP_KEY`).

**Presentation**: `IdentityFilamentPlugin` cấu hình panel (`->login(CustomLogin::class)`, `->profile(...)`, `->authGuard('web')`, `->multiFactorAuthentication([AppAuthentication::make()->recoverable()], isRequired: <cấu hình theo vai>)`), trang `TaiKhoanVaQuyen` (tên lớp tiếng Anh `UserAdministrationPage`), `ProfilePage`, widget `PermissionMatrixWidget`. Middleware `EnsureAdminHasTwoFactor` bắt Admin phải bật 2FA trước khi dùng các trang khác.

**Contract công bố**: `UserDirectory`, `UserSummary`, sự kiện `UserLocked`, `UserRolesChanged` (xem 3.3).

### 2.3 `Catalog`

| Aggregate root | Thành phần | Bất biến |
|---|---|---|
| `Product` | `ProductKey` (bất biến), `name`, `shortName`, `Barcode`, `?SaleworkCode`, `countsInDailyStats` (vao_thong_ke), `deductsStock` (tru_ton), `active`, `sortOrder`, `?packSize` | `INV-CAT-1` khoá không đổi và duy nhất. `INV-CAT-2` tên, tên ngắn, barcode (8 đến 14 chữ số), mã Salework (nếu có) đều duy nhất sau chuẩn hoá. `INV-CAT-3` không xoá, chỉ ngừng dùng/dùng lại (quyết định 16). `INV-CAT-6` mọi sửa kèm `Reason` và đi vào audit từng trường. Cốc mặc định `deductsStock=true` (giả định ghi rõ, quyết định 16) |
| `Combo` | `ComboKey`, `name`, `ComboComposition` (map `ProductKey→qty`), `confirmed` | `INV-CAT-4` mọi sản phẩm trong thành phần phải tồn tại và đang dùng; `confirmed=true` đòi thành phần không rỗng; combo chưa xác nhận không được tách (Combo 3 Yoneya) và có cảnh báo |
| `WarehouseArea` | `AreaCode`, `name`, `description`, danh sách có thứ tự `AreaShelf(ProductKey, position)` | `INV-CAT-5` không trùng sản phẩm, thứ tự là thứ tự phiếu đếm giấy. Mineoki thuộc khu A |
| `Carrier` | `CarrierKey` (`jt`, `best`, `spx`, `ghn`, `express`, `off_platform`, `unknown`), tên, `?SalesChannel`, `?TrackingCodeFormat` (regex), màu, `isSystem` | `INV-CAT-7` regex hợp lệ, độ dài tối đa 200, bị kiểm thử chống backtracking thảm hoạ khi lưu. Có định dạng mẫu GHN (`^GHNVN\d{7}M$`) |

**Domain service**: `ComboSplitter::split(array $setsByCombo, ComboRepository): ComboSplit {byProduct, unsplit}`, `CarrierIdentifier::identify(string $code, list<Carrier>): CarrierKey` (so định dạng theo thứ tự ưu tiên, không khớp thì `unknown`).

**Domain event**: `ProductAdded`, `ProductRenamed`, `ProductDetailsChanged`, `ProductDeactivated`, `ProductReactivated`, `ComboRedefined`, `AreaLayoutChanged`, `CarrierFormatChanged`. Tất cả mang trường cũ và mới.

**Repository**: `ProductRepository`, `ComboRepository`, `WarehouseAreaRepository`, `CarrierRepository`.

| Command | Đầu vào | Đầu ra | Quyền |
|---|---|---|---|
| `AddProduct` | key, name, shortName, barcode, ?saleworkCode, countsInDailyStats, deductsStock, areaCodes[], key | `ProductKey` | `catalog.products.manage` |
| `EditProduct` | key, changes{field:value}, reason | void | `catalog.products.manage` |
| `DeactivateProduct` / `ReactivateProduct` | key, reason | void | `catalog.products.manage` |
| `DefineCombo` / `EditCombo` | key, name, composition, confirmed, reason | void | `catalog.combos.manage` |
| `SetAreaLayout` | areaCode, orderedProductKeys[], reason | void | `catalog.areas.manage` |
| `EditCarrier` | key, name, formatPattern, reason | void | `catalog.carriers.manage` |

| Query | Đầu ra |
|---|---|
| `ListProducts(includeInactive)`, `GetProduct`, `ListCombos`, `ListAreas`, `ListCarriers`, `ProductOptions(activeOnly, keepKeys[])` | DTO danh sách và ô chọn |

**Contract**: `ProductCatalog`, `ComboCatalog`, `AreaCatalog`, `CarrierCatalog` và sự kiện `CatalogChanged` (để ACL của module khác xoá cache).

### 2.4 `Audit`

`Audit` ghi nhận chứ không ra quyết định nghiệp vụ. Nó chỉ có một "aggregate" đặc biệt là bản ghi bất biến.

| Thành phần | Mô tả |
|---|---|
| `AuditEntry` (thực thể bất biến, root của chính nó) | `AuditEntryId`, `occurredAt`, `businessDate`, `Actor` (ảnh chụp: id, username, tên hiển thị, vai, `impersonatedBy`), `requestId`, `correlationId` (id command), `changeSetId` (gom các trường cùng một lần sửa), `category` (`data`, `security`, `system`), `module`, `AuditSubject` (`type`, `id`, `label`), `action` (động từ), danh sách `AuditChange(field, old, new)`, `?Reason`, `afterClose`, `prevHash`, `rowHash` |
| `HashChain` (domain service) | `rowHash = sha256(canonical(row) || prevHash)`; `verify(list<AuditEntry>)` |
| Repository | `AuditLogRepository::append(AuditEntry)` (chỉ có `append`, không `update/delete`), cổng đọc `AuditLogReader` (Application) |

**Bất biến**: `INV-AUD-1` bảng chỉ thêm, chuỗi hash liên tục; `INV-AUD-2` mọi command ghi đi qua `AuditRecorder` hoặc `#[NotAudited(reason)]` (test kiến trúc); `INV-AUD-3` ghi trong cùng giao dịch với thay đổi (không có "mất log" khi giao dịch rollback hay "thay đổi mà không log"); `INV-AUD-4` đủ ai/lúc nào/đối tượng/trường/cũ/mới/lý do (quyết định 18); `INV-AUD-5` giá trị nhạy cảm (mật khẩu, secret 2FA, mã khôi phục) ghi là `***`.

**Domain event**: `AuditChainBroken` (phát hiện lệch hash).

| Command / Query | Đầu vào | Đầu ra | Quyền |
|---|---|---|---|
| `CheckpointAuditChain` (định kỳ) | (không) | `CheckpointId` (đóng dấu HMAC bằng `APP_KEY` cho đầu chuỗi) | hệ thống |
| `VerifyAuditChain` (query) | `fromSeq?` | `ChainStatus {ok, brokenAtSeq?}` | `audit.chain.verify` |
| `SearchAuditLog` | from, to, actorId?, module?, objectType?, objectId?, field?, category?, text?, page | `Page<AuditRow>` | `audit.log.view` |
| `GetObjectHistory` | subjectType, subjectId | `list<AuditRow>` | `audit.log.view` |
| `ExportAuditLog` | cùng bộ lọc | CSV UTF-8 BOM | `audit.log.export` + step-up |
| `RunHealthChecks` | (không) | `list<HealthResult {name, status, detail}>` | `audit.health.view` |

**Kiểm tra sức khoẻ** (qua cổng `HealthCheck`, mỗi module đóng góp): kết nối DB, migration chưa chạy, độ trễ outbox, chuỗi audit hợp lệ, trigger append-only còn tồn tại, tồn kho âm, `APP_DEBUG` tắt ở production, `APP_KEY` đã đặt, thư mục ghi được, bản sao lưu gần nhất (đọc dấu thời gian do lệnh sao lưu ghi), heartbeat của scheduler, cấu hình HTTPS/cookie secure. Điểm cuối `GET /health/ready` trả JSON tối giản (không lộ chi tiết) cho Docker/CI.

**Contract**: `AuditQuery::forObject(type, id)`, `AuditQuery::lastActivityOf(UserId): ?Instant` (Identity dùng cho "hoạt động gần nhất").

**Presentation**: `AuditFilamentPlugin`, trang `AuditLogPage` (tab Dữ liệu, tab Bảo mật, bộ lọc quyết định 18), `SystemHealthPage`.

### 2.5 `Ledger`

**Aggregate**

| Aggregate root | Thành phần | Bất biến |
|---|---|---|
| `LedgerEntry` (bất biến, mỗi dòng là một aggregate nhỏ) | `EntryId`, `EntryCode` (SK0001...), `LedgerEntryType`, `ProductKey`, `SignedUnits quantity`, `?AreaCode areaFrom`, `?AreaCode areaTo`, `BusinessDate`, `recordedAt`, `effectiveAt`, `?Reason`, `actorId`, `?EntrySource` (`type`, `id`, `line`), `?TransferGroupId` + `TransferSide`, `?reversesEntryId`, `isReversal`, `isHistory`, `postedAfterClose`, `?afterCloseReason` | `INV-LED-1` không sửa, không xoá (trigger DB). `INV-LED-2` số lượng khác 0 và dấu đúng loại (nhập, hàng hoàn dương; xuất đơn, quà, bù, mẫu, gửi Shopee, hỏng âm; điều chỉnh có dấu). `INV-LED-3` lý do bắt buộc cho quà, bù hàng, mẫu, hỏng, điều chỉnh, dòng đảo. `INV-LED-4` `OrderExport` chỉ sinh từ nguồn `print_session` hoặc `supplementary_export`; `Adjustment` chỉ từ đề xuất đã duyệt; chỉ các loại `LOAI_GHI_TAY` được ghi tay. `INV-LED-5` cặp `(source.type, source.id, source.line)` duy nhất nên "xác nhận hai lần là bất khả" ở tầng dữ liệu. `INV-LED-6` mỗi dòng bị đảo tối đa một lần, dòng đảo ngược dấu cùng sản phẩm, không đảo một dòng đảo. `INV-LED-7` chuyển khu là hai đầu cùng sản phẩm cùng số lượng, `from ≠ to`, nhóm thiếu đầu phát hiện được, chuyển khu không tính vào tổng tồn. `INV-LED-9` không ghi tay vào ngày ≤ ngày mốc (lịch sử chỉ nhập bằng lệnh hệ thống) |
| `StockBaseline` | `BaselineId`, `effectiveAt`, `BusinessDate`, `map ProductKey→int`, `isActive` | `INV-LED-17` chỉ một mốc đang hiệu lực (chỉ mục duy nhất một phần); mốc cũ giữ lại để tính tồn quá khứ |
| `AdjustmentProposal` | `ProposalId`, `ProposalCode` (DC-006), `ProductKey`, `?AreaCode`, `SignedUnits delta`, `Reason`, `?ProposalOrigin` (`type`, `id`, ví dụ `stock_take_round`), `?correctsEntryId` (dong_goc), `ProposalStatus` (`Pending`, `Approved`, `Rejected`, `Withdrawn`), `proposedBy/At`, `?Resolution(by, at, note)`, `?resultingEntryId` | `INV-LED-12` chỉ `Pending → Approved/Rejected/Withdrawn`. `INV-LED-13` **không tự duyệt**: `approve(Actor)` ném lỗi nếu `actor.id == proposedBy`, bất kể quyền, kể cả Admin (quyết định 1). `INV-LED-14` duyệt sinh đúng một dòng `Adjustment` với giờ duyệt, người ghi là người duyệt, nối `resultingEntryId`. Rút lại chỉ người đề xuất, chỉ khi `Pending`. Từ chối đòi lý do |

**Domain service**: `PostingPolicy` (kiểm loại, dấu, lý do, ngày), `ReversalFactory` (tạo dòng đảo từ dòng gốc), `TransferFactory` (tạo hai đầu cùng `TransferGroupId`), `StockCalculator` (thuần: baseline + dòng, dùng trong test và cho cổng đọc SQL kiểm chéo), `NegativeStockPolicy` (`INV-LED-11`: tồn âm chỉ cảnh báo, không chặn), `ProposalVisibility` (quyết định 13, xem 5.3).

**Domain event**: `LedgerEntryPosted`, `LedgerEntriesReversed`, `AreaTransferPosted`, `TransferCompleted`, `StockBaselineEstablished`, `AdjustmentProposed`, `AdjustmentApproved`, `AdjustmentRejected`, `AdjustmentWithdrawn`, `NegativeStockDetected`.

**Bất biến bổ sung của module** (không gắn riêng một aggregate): `INV-LED-10` tồn tại thời điểm T là hàm thuần của mốc và các dòng sổ (không lưu số dư), và tồn đầu kỳ tính ngược từ mốc không bao giờ âm; `INV-LED-15` đếm mù: nhân viên chỉ thấy đề xuất của mình (mọi trạng thái) cộng dòng điều chỉnh đã duyệt của đợt đã chốt, qua `ProposalVisibility` và mọi `LedgerVisibilityPolicy` đã đăng ký (tất cả cùng phải đồng ý hiện); `INV-LED-16` duyệt điều chỉnh làm đổi tồn hiện tại nhưng không đụng ảnh chụp tồn sổ của đợt kiểm (ảnh chụp là bản sao ở `StockTake`, Ledger không biết đến nó).

**Repository**: `LedgerEntryRepository` (`append`, `find`, `findBySource`, `findReversalOf`, `findByTransferGroup`), `AdjustmentProposalRepository`, `StockBaselineRepository`.
**Cổng đọc (Application\Port, không phải repository)**: `StockBalanceReader` (`stockOf(product, at)`, `allStocks(at)`), `LedgerEntryReader`, `AreaMovementReader`, `PeriodSummaryReader`, `ProposalReader`.

**Cổng ra**: `ProductLookup` (có tồn tại, đang dùng, `deductsStock`) triển khai bằng ACL sang `Catalog\Contracts\ProductCatalog`; `AreaLookup`.

| Command | Đầu vào | Đầu ra | Quyền / ghi chú |
|---|---|---|---|
| `PostLedgerEntry` | type (nhập hàng, hàng hoàn, quà, bù hàng, mẫu, gửi Shopee, hỏng), product, units (dương), area, reason?, businessDate, afterCloseReason?, key | `EntryCode` + cảnh báo tồn âm | `ledger.entries.post`; `ConcernsBusinessDate`, ngày đã chốt chỉ ai có `ledger.entries.post_after_close` và kèm lý do (`INV-LED-8`) |
| `PostAreaTransfer` | product, units, fromArea, toArea, reason, businessDate, afterCloseReason? | `TransferGroupId` | `ledger.entries.post` (sinh hai dòng một lần) |
| `CompleteOneEndedTransfer` | transferGroupId, reason | `EntryCode` | `ledger.entries.post` (ghi đầu còn lại, cho điều kiện chốt đợt) |
| `PostFromSource` (nội bộ, qua `LedgerPosting`) | source, businessDate, lines[(product, type, units, area, reason?, lineKey)] | `PostingReceipt` | bỏ qua kiểm quyền ghi tay nhưng kiểm `ConcernsBusinessDate` và nguồn hợp lệ |
| `ReverseSource` / `ReverseLines` | source, lineKeys?, reason | `PostingReceipt` | dùng cho huỷ xác nhận, huỷ hàng bổ sung |
| `ProposeAdjustment` | product, area?, delta, reason, origin?, correctsEntryId? | `ProposalCode` | `ledger.proposals.create` |
| `ApproveAdjustment` | proposalId, note? | `EntryCode` | `ledger.proposals.approve` + step-up (+ `INV-LED-13`) |
| `RejectAdjustment` | proposalId, reason | void | `ledger.proposals.approve` |
| `WithdrawAdjustment` | proposalId | void | chỉ người đề xuất |
| `EstablishBaseline` | effectiveAt, counts{product:int}, reason | `BaselineId` | `ledger.baseline.establish` + step-up |
| `ImportHistoricalEntries` | lines[] đã tính sẵn | `count` | chỉ hệ thống/demo, đánh dấu `isHistory` |

| Query | Đầu ra | Quyền |
|---|---|---|
| `ListLedgerEntries(filter, page)` | `Page<LedgerLineView>`; nhân viên bị lọc theo `LedgerVisibilityPolicy` | `ledger.entries.view` |
| `GetStockOverview(at?)` | bảng tồn theo sản phẩm, cảnh báo âm, so với mốc | `ledger.stock.view` (Admin, quyết định 12) |
| `GetStockOf(product, at?)` | `int` | nội bộ/Contracts |
| `ListAdjustmentProposals(filter)` | đã lọc theo `ProposalVisibility` | `ledger.entries.view` |
| `GetProposalPreview(id)` | tồn hiện tại sang tồn sau duyệt (tính từ sổ thật, không dùng hằng số đóng băng) | `ledger.proposals.create` |
| `ListOneEndedTransfers` | `list<TransferGapView>` | `ledger.entries.view` |

**Presentation**: `LedgerFilamentPlugin`, trang `LedgerPage` (Sổ kho, tab Sổ và tab Tồn kho), `AdjustmentApprovalPage`.

### 2.6 `Fulfilment`

Module lớn nhất, chia thành năm aggregate độc lập (mỗi cái một giao dịch):

| Aggregate root | Thành phần | Bất biến |
|---|---|---|
| `PrintSession` | `SessionCode` (`2711-P1`, `ngày + số thứ tự` duy nhất trong ngày), `BusinessDate`, `SessionSource` (`Skill`, `File`), `receivedAt`, `SessionStatus` (`PendingConfirmation`, `Confirmed`), `?Confirmation(by, at)`, thực thể `SalesSlip` (`SlipCode`, `SalesChannel`, `slipTime`, `orderCount`, `lines map ProductKey→Units`, `revision`), `SlipRevision` (lịch sử giá trị cũ), `Transmission` (lần gửi: kênh, thời điểm, số phiếu/đơn/mã, `payloadHash`) | `INV-FUL-1` xác nhận đúng một lần (máy trạng thái + khoá duy nhất bên sổ kho). `INV-FUL-2` xác nhận ghi đúng tổng số lượng từng sản phẩm của các phiếu (P1 27/11: tổng 122, mỗi dòng âm, loại "Xuất đơn", khu A), bỏ qua sản phẩm `deductsStock=false`. `INV-FUL-3` mã phiếu duy nhất toàn hệ thống; gửi lại cùng nội dung là no-op (theo `payloadHash`), khác nội dung trên phiên đã xác nhận bị từ chối và đưa vào đối chiếu. `INV-FUL-5` phiếu của phiên đã xác nhận bất biến, chỉ `correctSlip` (lệnh Admin, kèm lý do, giữ revision cũ, sinh dòng sổ bù). `INV-FUL-6` huỷ xác nhận: chỉ Admin, có lý do, tạo dòng đảo, phiên về `PendingConfirmation`, không xoá gì, không làm được khi ngày đã chốt |
| `SupplementaryExport` | `SupplementCode` (XB0001), `BusinessDate`, `?SessionCode`, danh sách `SupplementLine(ProductKey, Units, SupplementReason, ?TrackingCode)`, `SupplementStatus` (`Draft`, `Posted`, `Cancelled`, `Reversed`), người/giờ tạo, người/giờ ghi sổ | `INV-FUL-7` bốn lý do cố định `Gift` (Quà không hiện → loại sổ Quà bổ sung), `Replacement` (Bù hàng → loại Bù hàng), `ExpressOrder` và `OffPlatformOrder` (→ Xuất đơn); chỉ khi ngày còn mở; `Draft` không chạm sổ kho; `Posted` đúng một lần (khoá duy nhất `supplementary_export/XB…/Lk`); sản phẩm `deductsStock=false` bị bỏ qua (quyết định 4); hàng bổ sung sau xác nhận được phép bất kỳ lúc nào khi ngày còn mở (quyết định 5) |
| `Shipment` | `TrackingCode` (chuẩn hoá in hoa, bỏ khoảng trắng), `CarrierKey`, `?SalesChannel`, `SessionCode?`, `BusinessDate`, `ShipmentOrigin` (`Skill`, `Pasted`, `Manual`), `?manualReason`, `ShipmentStage` + danh sách `ShipmentEvent(from, to, at, actor, note)` | `INV-FUL-8` mã duy nhất toàn hệ thống; chuỗi hợp lệ `Printed → HandedOver → Returning → ReturnReceived → Inspected`; nhánh phụ `Cancelled`, `PrintFailed` chỉ trước `HandedOver` (quyết định 9); bàn giao đúng một lần; nhận diện đơn vị bằng `CarrierIdentifier` lúc đăng ký (sửa tay được) |
| `BusinessDay` | khoá `BusinessDate`, `DayStatus` (`Open`, `Closed`), `?closedBy/At`, `lockVersion` (bộ đếm "chạm"), danh sách `DayLockEvent(action, by, at, ?reason)` | `INV-FUL-10` chốt chỉ Admin và qua `DayCloseReadiness` (mọi phiên đã xác nhận, đã có file đối chiếu và mọi lệch đã có lý do hoặc đã sửa theo Excel, không còn phiếu hàng bổ sung nháp); mở khoá chỉ Admin có lý do; cả hai ghi ai/lúc nào; nhân viên không bao giờ gỡ khoá. Ngày chưa có bản ghi mặc định là `Open` (tạo lười) |
| `DayReconciliation` | `BusinessDate`, thực thể `ReconciliationFile(fileHash, name, parsedSlips, uploadedBy/At, isCurrent)`, thực thể `MismatchExplanation(slipCode, reasonKey, note, by, at)` | `INV-FUL-11` cùng hash cùng ngày bị từ chối; lý do thuộc danh sách cố định (`skill_misread_quantity`, `skill_missed_slip`, `slip_outside_skill`...); kết quả so sánh **luôn dẫn xuất** bằng `SlipComparator`, không lưu; `INV-FUL-12` "số đơn khớp mã vận đơn" tính theo kênh từ dữ liệu thật (Shopee 18/18, TikTok 76/76) và đỏ khi lệch |

**Domain service**: `ExportPlanner` (phiên → danh sách dòng xuất, dùng `deductsStock`), `SupplementReasonMapper`, `SlipComparator` (thuần: ba loại sai lệch hiện có là `EX180465447` Ủ 30ml 7→8, thiếu `EX116042921`, thừa `EXMINHHOA01`, trả `ComparisonResult` theo phiếu và theo sản phẩm), `PastedCodeAnalyzer` (phân loại: hợp lệ, trùng, sai định dạng, đơn vị lạ), `DayCloseReadiness`, `DailyStatsBuilder` (ma trận sản phẩm × phiên × kênh + cột hàng bổ sung + tổng, tôn trọng `countsInDailyStats`).

**Domain event**: `PrintSessionReceived`, `PrintSessionMerged`, `PrintSessionConfirmed`, `ConfirmationUndone`, `SlipCorrectedFromExcel`, `SupplementDrafted`, `SupplementPosted`, `SupplementCancelled`, `SupplementReversed`, `ShipmentsRegistered`, `ShipmentHandedOver`, `ShipmentAdvanced`, `ShipmentFlagged`, `ReconciliationFileUploaded`, `MismatchExplained`, `DayClosed`, `DayReopened`.

**Bất biến bổ sung**: `INV-FUL-4` mã phiên là `ddMM-P<n>` với `n` tăng dần trong ngày, duy nhất theo `(business_date, sequence_no)`, Shopee và TikTok cùng một mã phiên; `INV-FUL-13` sản phẩm có `deductsStock=false` không sinh dòng sổ, sản phẩm có `countsInDailyStats=false` không vào thống kê ngày (hai cờ độc lập, như cốc); `INV-FUL-14` thống kê ngày, kết quả đối chiếu, số đơn khớp mã vận đơn đều là dẫn xuất, không lưu.

**Repository**: `PrintSessionRepository`, `SupplementaryExportRepository`, `ShipmentRepository` (có `addMany` để dán hàng loạt), `BusinessDayRepository`, `DayReconciliationRepository`.
**Cổng ra**: `SalesLedgerPort` (gọi `Ledger\Contracts\LedgerPosting` qua ACL), `ProductLookup`, `CarrierLookup`, `SpreadsheetReader` (đọc Excel Salework; **bản demo dùng `CannedExcelReader` đúng như SPEC quyết định 8, bản thật dùng `XlsxZipReader` dựa trên `ZipArchive` + `SimpleXML`, không cần gói**).

| Command | Đầu vào | Đầu ra | Quyền / ghi chú |
|---|---|---|---|
| `ReceiveSkillPayload` | payload `{ma_phien, ngay, kenh, phieu[]{ma, gio, so_don, dong{salework_code:qty}}, van_don[]{ma, don_vi}}` | `ReceiptSummary {sessionCode, newSlips, newShipments, duplicates[]}` | `fulfilment.sessions.receive`; idempotent theo `payloadHash`; gộp theo mã phiên (Shopee và TikTok chung mã phiên) |
| `BuildSessionFromFile` | date, ?fileRef | `SessionCode` | `fulfilment.sessions.receive` |
| `ConfirmPrintSession` | sessionCode, supplements[], key | `ConfirmationReceipt {units, entryCodes[], supplementCodes[]}` | `fulfilment.sessions.confirm`; `ConcernsBusinessDate`; một giao dịch với `Ledger` |
| `UndoSessionConfirmation` | sessionCode, reason | `reversedEntryCount` | `fulfilment.sessions.undo_confirmation` + step-up |
| `DraftSupplementaryExport` | date, lines[], ?sessionCode | `SupplementCode` | `fulfilment.sessions.confirm` |
| `PostSupplementaryExport` | supplementCode | `entryCodes[]` | `fulfilment.sessions.confirm` |
| `CancelSupplementaryDraft` | supplementCode, reason | void | `fulfilment.sessions.confirm` |
| `AddSupplementAfterConfirmation` | sessionCode, lines[], key | `SupplementCode` | gộp nháp + ghi sổ trong một bước (nút "Thêm hàng bổ sung", cả ở Vận đơn) |
| `UndoSupplementaryExport` | supplementCode, reason | void | `fulfilment.sessions.undo_confirmation` + step-up |
| `PasteTrackingCodes` | sessionCode?, channel?, block, key | `PasteResult {saved[], duplicates[], invalid[], unknownCarrier[]}` | `fulfilment.shipments.paste`; hai bước "kiểm" (`PreviewPastedCodes`) rồi "Lưu N mã hợp lệ" |
| `FlagShipment` / `UnflagShipment` | code, flag (`Cancelled`, `PrintFailed`), reason | void | `fulfilment.shipments.paste` |
| `ScanHandover` | codes[] | `HandoverResult {handedOver[], duplicates[], unknown[]}` | `fulfilment.shipments.handover` |
| `UploadReconciliationFile` | date, fileRef, scenario? | `ReconciliationId` | `fulfilment.reconciliation.run` |
| `ExplainMismatch` | date, slipCode, reasonKey, note? | void | `fulfilment.reconciliation.run` |
| `CorrectSlipFromExcel` | date, slipCode, reason | `correctedEntryCodes[]` | `fulfilment.reconciliation.correct_from_excel`, chỉ cho `skill_misread_quantity` và `skill_missed_slip` |
| `CloseDay` | date | void | `fulfilment.day.close` |
| `ReopenDay` | date, reason | void | `fulfilment.day.reopen` + step-up |
| `SimulateSkillSend` (chỉ demo) | (không) | `ReceiptSummary` | `platform.demo.reset`; thêm một lần phiên P2 bịa kèm JSON xem trước |

| Query | Đầu ra |
|---|---|
| `ListSessions(date)`, `GetSessionDetail(code)`, `PreviewConfirmation(code)` | phiên, phiếu, xem trước số dòng sổ (khu A, bỏ sản phẩm không trừ tồn) |
| `GetDailyStats(date)` | ma trận quyết định 19/20 và `SPEC` mục Phiên in đơn |
| `ListShipments(filter, page)`, `GetShipmentHistory(code)`, `CountShipmentsByCarrier(date)` | bộ lọc kênh/đơn vị/trạng thái |
| `GetReconciliation(date)` | kết quả so sánh dẫn xuất, theo phiếu và theo sản phẩm, lý do, trạng thái khoá |
| `GetDayStatus(date)`, `GetHandoverProgress(date)`, `ListSupplements(date)` | |

**Triển khai cổng của SharedKernel**: `EloquentBusinessDayLock implements BusinessDayLock` (xem 6.4).
**Presentation**: `FulfilmentFilamentPlugin`, các trang `PrintSessionsPage`, `ShipmentsPage`, `ReconciliationPage`, component Livewire `HandoverScanner` (alias `fulfilment.handover-scanner`), widget thống kê ngày.

### 2.7 `Returns`

| Aggregate root | Thành phần | Bất biến |
|---|---|---|
| `ReturnParcel` | `ParcelId`, `TrackingCode` (chuỗi), `CarrierKey`, `ReturnType` (`Bom`, `Cancelled`, `CustomerReturn`, `Unclassified`), `ParcelStatus` (`InTransit`, `AwaitingInspection`, `Inspected`, `Voided`), `shipmentMatched`, `originalBusinessDate?`, `stockWasDeducted`, danh sách `ExpectedItem`, `registeredBy/At`, `?voidReason` | `INV-RET-1` mã duy nhất, quét trùng bị chặn và chỉ ra dòng cũ; `INV-RET-8` huỷ dòng (`Voided`) cần lý do, không xoá |
| `Inspection` | `InspectionId`, `InspectionCode` (KH0001), danh sách `ParcelId`, danh sách `InspectionLine(ProductKey, good, broken, used, swapped, missing)`, `restockArea` (mặc định A), `inspectedBy/At`, `note`, `ledgerPosted` | `INV-RET-2` mọi số nguyên ≥ 0, ít nhất một số > 0; một kiện chỉ thuộc một phiếu kiểm (duy nhất `inspection_parcels.parcel_id`); `INV-RET-3` **chỉ số lượng `good` sinh dòng sổ "Hàng hoàn"** vào `restockArea`, các cột bể, đã dùng, tráo, thiếu không bao giờ cộng và không trừ thêm; ghi sổ đúng một lần (khoá nguồn `return_inspection/KH…/sản phẩm`); `INV-RET-4` nếu đơn chưa từng bị tính xuất (huỷ trước khi xác nhận) thì không sinh dòng nào, tránh cộng kho hai lần; sửa sau xác nhận không sửa đè mà tạo đề xuất điều chỉnh |
| `ComplaintCase` | `CaseId`, `CaseCode` (HS0001), `Platform` (`TikTok`, `Shopee`, `Unknown`), `ShopName`, `platformOrderCode`, `?TrackingCode`, danh sách `CaseItem`, `ItemCondition` (`Intact`, `Broken`, `PartiallyUsed`, `Swapped`, `Missing`), `CaseStatus` (`AwaitingVideo → InDispute → Won | Lost`, `Done`), `deadlineAt` (mặc định +3 ngày, cảnh báo dưới 48 giờ), `evidenceRef`, lịch sử trạng thái, `?openedFromInspectionId` | `INV-RET-5` kiểm có vấn đề (bể, đã dùng, tráo, thiếu) thì tự mở đúng một hồ sơ; nguyên vẹn thì không mở (hoặc `Done`); `INV-RET-6` máy trạng thái và hạn thật ("còn x ngày" tính, quá hạn thì đỏ), chỉ Admin sửa tay (hồ sơ tự tạo từ kiểm hàng do hệ thống mở thay người kiểm, không đòi quyền sửa); `INV-RET-7` **cấu trúc không có trường khách**: không `customer_*`, `buyer_*`, `phone`, `address`, `name` của khách (test kiến trúc quét cột migration và thuộc tính) |

**Domain service**: `InspectionPolicy` (số liệu, xác định cái gì cộng kho, `PostingPlan`), `ComplaintOpeningPolicy` (hồ sơ nào cần mở, tình trạng tổng hợp), `ParcelTypeClassifier`.

**Domain event**: `ReturnParcelRegistered`, `ReturnParcelTypeChanged`, `ReturnParcelVoided`, `ParcelsInspected`, `ComplaintCaseOpened`, `ComplaintCaseEdited`, `ComplaintCaseAdvanced`.

**Bất biến bổ sung**: `INV-RET-9` chuỗi trạng thái vận đơn là của `Fulfilment`; `Returns` chỉ đẩy qua `ShipmentTracking::advance` (báo đang hoàn, nhận kiện về, đã kiểm) và chấp nhận từ chối của nó, không tự giữ bản sao trạng thái vận đơn.

**Repository**: `ReturnParcelRepository`, `InspectionRepository`, `ComplaintCaseRepository`.
**Cổng ra**: `ShipmentPort` (ACL sang `Fulfilment\Contracts\ShipmentTracking`), `StockPostingPort` (ACL sang `Ledger\Contracts\LedgerPosting`), `ProductLookup`, `AreaLookup`.

| Command | Đầu vào | Đầu ra | Quyền |
|---|---|---|---|
| `RegisterReturningShipments` ("báo đang hoàn") | codes[], type, expectedItems?, note | `RegistrationResult` | `returns.parcels.handle`; gọi `ShipmentTracking::advance(…, Returning)` |
| `ReceiveReturnedParcels` ("quét kiện về") | block, type | `{added[], duplicates[], invalid[], unmatched[]}` | `returns.parcels.handle`; mã không có trong danh sách vận đơn vẫn nhận, gắn cờ "Chưa khớp đơn" |
| `ChangeParcelType` | parcelId, type | void | `returns.parcels.handle` |
| `VoidParcel` | parcelId, reason | void | `returns.parcels.handle` |
| `InspectParcels` | parcelIds[], lines[], restockArea, note, key | `InspectionReceipt {code, restockedUnits, notRestockedUnits, ledgerEntryCodes[], openedCaseCode?}` | `returns.parcels.handle`; một giao dịch với `Ledger` |
| `OpenComplaintCase` / `EditComplaintCase` | trường hồ sơ, reason | `CaseCode` | `returns.cases.manage` |
| `AdvanceComplaintCase` | caseId, toStatus, note | void | `returns.cases.manage` |

| Query | Đầu ra |
|---|---|
| `ListParcels(filter)`, `GetReturnStats` | 4 ô số: kiện về hôm nay, chờ kiểm, hồ sơ cần xử lý, số chai đã nhập lại trong tháng |
| `PreviewInspection(parcelIds, lines)` | "Sẽ cộng kho X chai, Y chai không cộng" |
| `ListComplaintCases(tab)`, `GetComplaintCase` | tab Cần làm/Đang khiếu nại/Đã đóng/Tất cả, xếp theo hạn |

**Presentation**: `ReturnsFilamentPlugin`, trang `ReturnsPage` (ba tab; tab 1 nhúng `<livewire:fulfilment.handover-scanner />` bằng alias, không import PHP chéo module), widget `ReturnStatsWidget`.

### 2.8 `StockTake`

| Aggregate root | Thành phần | Bất biến |
|---|---|---|
| `StockTakeRound` | `RoundId`, `RoundCode`, `name`, `BusinessDate`, `cutoffAt` (mốc), `RoundStatus` (`Open`, `Closed`), tập `AreaCode`, `BookSnapshot` (map sản phẩm→số sổ tại mốc, chụp một lần), thực thể `AreaSubmission(area, attemptNo, countedBy, countedAt, submittedAt, origin Online/PaperBackfill, lines map ProductKey→CountLine(cartonsExpression, cartonsTotal, loose, total), comboSets map ComboKey→int)`, thực thể `RecountRequest(product, areas, assignee, status, results)`, thực thể `StockFlow(area, product, signed, at, by, ?counterpartArea|?externalReason, groupId, voided)`, thực thể `VarianceNote(product, category, note, by, at)`, `?closedBy/At` | `INV-STK-1` chỉ một đợt mở (kiểm miền + chỉ mục duy nhất một phần `status='open'`). `INV-STK-2` ảnh chụp tồn sổ không đổi; duyệt điều chỉnh làm đổi tồn hiện tại nhưng không đổi ảnh chụp (quyết định 14). `INV-STK-3` nộp chỉ thêm lần mới, lần mới nhất của khu có hiệu lực, đếm lại ghi đè **ô** (sản phẩm + khu). `INV-STK-4` khu phải thuộc đợt, số đếm nguyên không âm, biểu thức thùng như `3x224+1x462` do `CartonExpression` phân tích an toàn (không `eval`). `INV-STK-6` chênh là dẫn xuất (xem dưới). `INV-STK-7` ra/vào: chuyển giữa hai khu tự ghi hai đầu nếu khu kia cũng đếm trong đợt, bỏ một đầu thì bỏ cả hai; ra ngoài/vào từ ngoài bắt buộc lý do; **không ghi sổ kho**. `INV-STK-8` yêu cầu đếm lại chỉ giao cho người dùng đang hoạt động có `stocktake.count`, chỉ hiện cho người nhận (mù), kết quả đổi đúng dòng chênh. `INV-STK-9` không chốt khi còn khu chưa nộp, còn đếm lại mở, còn phiếu xuất nháp hay phiên chưa xác nhận của ngày đó (hỏi `Fulfilment`), còn chuyển khu thiếu đầu (hỏi `Ledger`); đợt đã chốt bị đóng băng. `INV-STK-10` combo tách theo `Catalog`; combo chưa xác nhận không tách và cảnh báo. `INV-STK-11` mở đợt cần ít nhất một khu |
| `CountDraft` | `userId`, `roundId`, `area`, `payload` (form thô), `updatedAt` | `INV-STK-5` bản nháp chỉ chủ nhân đọc được; không nạp sẵn số cũ cho người đếm mù (sửa lỗi "D hiện số 17:11" của nháp) |

**Chênh lệch (dẫn xuất, không lưu)**: `VarianceCalculator::compute(round, snapshot, combos, flows)` cho mỗi sản phẩm: `counted = Σ_khu(số lần nộp mới nhất, bị ô đếm lại ghi đè) + combo tách + Σ ra/vào sau giờ đếm của khu đó`; `variance = counted − bookSnapshot`; trạng thái (`khop`, `cho_xu_ly`, `co_ly_do`, `cho_duyet`, `da_dieu_chinh`...) lấy thêm từ `Ledger\Contracts\AdjustmentProposals::byOrigin('stock_take_round', roundId)`. "Thay đổi so với lần trước" lấy từ đợt đã chốt gần nhất.

**Domain service**: `CartonExpression`, `VarianceCalculator`, `CloseReadiness` (nhận `ReadinessFacts` do Application dựng từ cổng, domain vẫn thuần), `RoundNumbering`.

**Domain event**: `StockTakeRoundOpened`, `AreaCountSubmitted`, `RecountRequested`, `RecountSubmitted`, `StockFlowRecorded`, `StockFlowRemoved`, `VarianceReasonNoted`, `StockTakeRoundClosed`.

**Repository**: `StockTakeRoundRepository`, `CountDraftRepository`.
**Cổng ra**: `BookStockPort` (ACL `Ledger\Contracts\StockQuery` để chụp), `ComboPort` (`Catalog`), `AreaPort`, `UserPort` (`Identity\UserDirectory`), `PendingExportsPort` (`Fulfilment`), `TransferGapPort` (`Ledger\AreaMovements`), `AdjustmentPort` (`Ledger\AdjustmentProposals`).

**Triển khai điểm mở rộng của Ledger**: `StockTakeVisibilityPolicy implements Ledger\Contracts\Extension\LedgerVisibilityPolicy`: dòng điều chỉnh và đề xuất có nguồn là đợt đang mở bị ẩn với người không có `stocktake.variance.view` (quyết định 13).

| Command | Đầu vào | Đầu ra | Quyền |
|---|---|---|---|
| `OpenStockTakeRound` | name, cutoffAt, areas[] | `RoundId` | `stocktake.rounds.manage` |
| `SaveCountDraft` | roundId, area, payload | void | `stocktake.count` (chỉ bản của mình) |
| `SubmitAreaCount` | roundId, area, countedAt, lines[(product, cartonsExpr, loose)], combos[(comboKey, sets)], origin | `attemptNo` | `stocktake.count` |
| `RecordStockFlow` | roundId, area, product, units, at, counterpartArea? \| externalReason? | `FlowId[]` | `stocktake.count` |
| `RemoveStockFlow` | roundId, flowId | void | `stocktake.count` |
| `RequestRecount` | roundId, product, areas[], assigneeId | `RecountId` | `stocktake.rounds.manage` |
| `CancelRecount` | roundId, recountId | void | `stocktake.rounds.manage` |
| `SubmitRecount` | roundId, recountId, area results | void | `stocktake.count` (chỉ người được giao) |
| `NoteVarianceReason` | roundId, product, category, note | void | `stocktake.rounds.manage` |
| `ProposeAdjustmentForVariance` | roundId, product, area?, delta?, reason | `ProposalCode` | `ledger.proposals.create` (qua `AdjustmentProposals`, điền sẵn nguồn đợt) |
| `CloseStockTakeRound` | roundId | void | `stocktake.rounds.manage` + step-up |
| `FillDemoCounts` (chỉ demo) | roundId | void | `platform.demo.reset` |

| Query | Đầu ra | Quyền |
|---|---|---|
| `GetCountSheet(roundId, area)` | `CountSheetView` **không có trường tồn sổ, chênh hay số của người khác** (quyết định 13; test kiến trúc kiểm tên thuộc tính) | `stocktake.count` |
| `ListMyRecounts` | đếm lại của tôi (mù) | `stocktake.count` |
| `GetRoundProgress` | tiến độ an toàn cho nhân viên (khu nào đã nộp, không có số) | `stocktake.count` |
| `ListRounds` | bộ chọn đợt cũ | `stocktake.count` |
| `GetVarianceTable(roundId)`, `GetVarianceDetail(roundId, product)`, `GetCloseReadiness(roundId)` | bảng chênh có hành động Chi tiết/Yêu cầu đếm lại/Ghi lý do/Đề xuất điều chỉnh; điều kiện chốt, mỗi điều kiện có liên kết tới nơi sửa | `stocktake.variance.view` |

**Presentation**: `StockTakeFilamentPlugin`, trang `CountPage` (mobile first: mỗi sản phẩm một dòng Thùng · Lẻ · Tổng, thanh tiến độ và nút Nộp dính đầu), `VariancePage`, widget `VarianceSummaryWidget`.

### 2.9 `Reporting`

Không có aggregate, không có bảng nghiệp vụ. Phía đọc (CQRS đọc) thuần.

**Domain (thuần)**: `PeriodMath`, `MonthlyReportAssembler` (nhận DTO đã lấy từ `Contracts` và lắp bảng), `DailyMatrix` (hàng sản phẩm × cột ngày, dòng tổng, cột tổng), `ReconciliationCheck` (so "tồn cuối" với `StockQuery`, hiện "Lệch n" nếu khác, không bao giờ im lặng).

**Bất biến**: `INV-REP-1` không con số nào được lưu hay gõ tay, mọi số tính từ `Contracts` lúc truy vấn; `INV-REP-2` tồn cuối kỳ của báo cáo bằng `StockQuery::stockOf` (sai khác phải hiện ra); `INV-REP-3` tệp CSV là UTF-8 có BOM, cùng truy vấn với màn hình nên số liệu giống hệt; `INV-REP-4` "Giao theo đơn vị" chỉ đếm từ mã vận đơn (gồm cả đơn sau đó bị huỷ, ghi chú rõ), không lẫn với số chai; `INV-REP-5` mục việc trong Hôm nay được lọc theo quyền của người xem.

| Query | Đầu vào | Đầu ra | Quyền |
|---|---|---|---|
| `GetTodayBoard` | (người dùng hiện tại) | ô số liệu và danh sách việc, mỗi việc một dòng tiêu đề và một dòng chi tiết (quyết định 19) | `reporting.today.view` |
| `GetMonthlyReportSummary` | month (`2026-11`, "tính đến 27/11") | 4 đến 6 ô số | `reporting.monthly.view` |
| `GetDailyExportMatrix` | month, types[] (bộ lọc loại sổ) | sản phẩm × ngày, tổng; ô bấm được | `reporting.monthly.view` |
| `GetLedgerLinesForCell` | month, product, day, types | dòng sổ tạo ra con số đó (qua `Ledger\LedgerStatistics::lines`) | `reporting.monthly.view` |
| `GetInOutStockTable` | month | tồn đầu, nhập theo loại, xuất theo loại, điều chỉnh, tồn cuối = `stockOf` | `reporting.monthly.view` |
| `GetCarrierDailyMatrix` | month | đơn vị × ngày từ `Fulfilment\ShipmentStatistics` | `reporting.monthly.view` |
| `GetReturnsReport` | month | theo loại, đơn vị, tình trạng sản phẩm, kết quả hồ sơ (`Returns\ReturnsStatistics`) | `reporting.monthly.view` |
| `ExportMonthlyReportCsv` | month, tab | CSV UTF-8 BOM thật, sinh từ cùng truy vấn | `reporting.monthly.export` |

`TodayContributor` (cổng SharedKernel): mỗi module đóng góp mục việc của mình, `Reporting` chỉ gom, sắp theo độ ưu tiên và lọc theo quyền người xem:

| Module đóng góp | Ví dụ mục |
|---|---|
| `Fulfilment` | số phiên chưa xác nhận (kèm số đơn), đối chiếu chưa khớp, ngày chưa chốt, phiếu bổ sung nháp |
| `Ledger` | đề xuất điều chỉnh tôi có thể duyệt, tồn âm |
| `StockTake` | tiến độ đợt đang mở, đếm lại giao cho tôi (mù) |
| `Returns` | kiện chờ kiểm, hồ sơ sắp quá hạn |
| `Identity` | Admin chưa bật 2FA, tài khoản bị khoá |
| `Catalog` | combo chưa xác nhận thành phần |
| `Audit` | chuỗi audit lệch, kiểm tra sức khoẻ lỗi |

**Presentation**: `ReportingFilamentPlugin`, trang `TodayPage`, `MonthlyReportPage`, widget `TodayStatsWidget`, `TodayTasksWidget`.

### 2.10 Bảng sự kiện miền và cách tiêu thụ

| Sự kiện (nhà phát) | Người nghe | Cách | Việc làm |
|---|---|---|---|
| `ProductRenamed`, `ComboRedefined`, `CatalogChanged` (Catalog) | ACL của Ledger, Fulfilment, Returns, StockTake, Reporting | async sau commit (outbox) | xoá cache DTO danh mục |
| `UserLocked`, `UserRolesChanged` (Identity) | StockTake | async | đánh dấu yêu cầu đếm lại đang giao cho người bị khoá là "cần giao lại" (hiện trên Hôm nay của Admin) |
| `PrintSessionConfirmed`, `ConfirmationUndone`, `DayClosed`, `DayReopened` (Fulfilment) | Reporting | async | làm mất hiệu lực cache báo cáo tháng |
| `LedgerEntryPosted`, `AdjustmentApproved` (Ledger) | Reporting | async | cache báo cáo |
| `StockTakeRoundClosed` (StockTake) | Reporting | async | cache, bảng việc |
| `ParcelsInspected` (Returns) | ComplaintOpeningPolicy trong cùng module | **đồng bộ trong giao dịch** | mở hồ sơ khi có vấn đề |
| `NegativeStockDetected` (Ledger) | Audit health, Today | async | cảnh báo |
| `AuditChainBroken` (Audit) | HealthCheck | async | đỏ trên trang sức khoẻ |

Nguyên tắc: **hành động cần nhất quán mạnh gọi `Contracts` đồng bộ trong một giao dịch** (xác nhận xuất ghi sổ, kiểm hàng ghi sổ, đẩy trạng thái vận đơn); **hiệu ứng phụ tách biệt đi bằng sự kiện qua outbox** (cache, thông báo, bảng việc).

---

## 3. Hợp đồng công khai, đồ thị phụ thuộc, đồng bộ hay sự kiện

### 3.1 Đồ thị phụ thuộc (không chu trình)

Mũi tên `A → B` nghĩa là "A được phép dùng `Contracts` của B". Chỉ ở `Infrastructure\Acl`, `Infrastructure\Contract` hoặc `Presentation` của A. Mọi module đều phụ thuộc `SharedKernel` (không vẽ hết trong hình).

```mermaid
graph BT
  CAT[Catalog] --> SK[SharedKernel]
  AUD[Audit] --> SK
  IDN[Identity] --> SK
  IDN --> AUD
  LED[Ledger] --> SK
  LED --> CAT
  LED --> IDN
  FUL[Fulfilment] --> SK
  FUL --> CAT
  FUL --> IDN
  FUL --> LED
  RET[Returns] --> FUL
  RET --> LED
  RET --> CAT
  RET --> IDN
  STK[StockTake] --> FUL
  STK --> LED
  STK --> CAT
  STK --> IDN
  REP[Reporting] --> RET
  REP --> STK
  REP --> FUL
  REP --> LED
  REP --> CAT
  REP --> IDN
```

Phân tầng: tầng 0 `SharedKernel`; tầng 1 `Catalog`, `Audit`; tầng 2 `Identity`; tầng 3 `Ledger`; tầng 4 `Fulfilment`; tầng 5 `Returns`, `StockTake`; tầng 6 `Reporting`. Module chỉ được phụ thuộc module ở tầng thấp hơn.

Bảng dạng máy đọc được (nguồn duy nhất cho test kiến trúc, đặt ở `tests/Support/ModuleGraph.php`):

| Module | Tầng | Được phụ thuộc vào (qua `Contracts`, ngoài SharedKernel) |
|---|---|---|
| `SharedKernel` | 0 | (không) |
| `Catalog` | 1 | (không) |
| `Audit` | 1 | (không) |
| `Identity` | 2 | `Audit` (lấy "hoạt động gần nhất") |
| `Ledger` | 3 | `Catalog`, `Identity` (tên hiển thị người ghi) |
| `Fulfilment` | 4 | `Catalog`, `Identity`, `Ledger` |
| `Returns` | 5 | `Catalog`, `Identity`, `Ledger`, `Fulfilment` |
| `StockTake` | 5 | `Catalog`, `Identity`, `Ledger`, `Fulfilment` |
| `Reporting` | 6 | `Catalog`, `Identity`, `Ledger`, `Fulfilment`, `Returns`, `StockTake` |

```php
// tests/Support/ModuleGraph.php
final class ModuleGraph
{
    public const ALLOWED = [
        'SharedKernel' => [],
        'Catalog'      => [],
        'Audit'        => [],
        'Identity'     => ['Audit'],
        'Ledger'       => ['Catalog', 'Identity'],
        'Fulfilment'   => ['Catalog', 'Identity', 'Ledger'],
        'Returns'      => ['Catalog', 'Identity', 'Ledger', 'Fulfilment'],
        'StockTake'    => ['Catalog', 'Identity', 'Ledger', 'Fulfilment'],
        'Reporting'    => ['Catalog', 'Identity', 'Ledger', 'Fulfilment', 'Returns', 'StockTake'],
    ];
}
```

Ba chỗ tưởng như cần cạnh "đi ngược" được giải bằng đảo phụ thuộc, không phải bằng cạnh mới:

1. `Ledger` cần biết ngày nào đã chốt, mà ngày chốt thuộc `Fulfilment` ở tầng trên. Giải: cổng `BusinessDayLock` nằm ở `SharedKernel`, `Fulfilment` triển khai và đăng ký vào container.
2. `Ledger` cần ẩn dòng điều chỉnh của đợt kiểm đang mở với nhân viên, mà đợt kiểm thuộc `StockTake` ở tầng trên. Giải: `Ledger\Contracts\Extension\LedgerVisibilityPolicy`, `StockTake` triển khai và gắn nhãn container `ledger.visibility_policies`.
3. "Hôm nay" cần dữ liệu của mọi module mà không phụ thuộc ngược: cổng `TodayContributor` (SharedKernel), mỗi module tự đóng góp.

### 3.2 Đồng bộ (Contracts) hay sự kiện

| # | Tương tác | Hình thức | Lý do |
|---|---|---|---|
| 1 | `Fulfilment.ConfirmPrintSession` → `Ledger.LedgerPosting::post` | **đồng bộ, cùng giao dịch** | xác nhận và ghi sổ phải cùng thành công hoặc cùng thất bại (122 đơn vị trừ đúng một lần) |
| 2 | `Fulfilment.UndoSessionConfirmation` → `LedgerPosting::reverse` | đồng bộ, cùng giao dịch | như trên |
| 3 | `Fulfilment.PostSupplementaryExport` → `LedgerPosting::post` | đồng bộ | |
| 4 | `Returns.InspectParcels` → `LedgerPosting::post` | đồng bộ | chỉ chai đạt cộng kho, đúng một lần |
| 5 | `Returns.*` → `Fulfilment.ShipmentTracking::advance/find` | đồng bộ | chuỗi trạng thái vận đơn nhất quán |
| 6 | `StockTake.OpenStockTakeRound` → `Ledger.StockQuery::allStocks` | đồng bộ | chụp ảnh tồn sổ tại mốc |
| 7 | `StockTake.GetVarianceTable` → `Ledger.AreaMovements`, `AdjustmentProposals::byOrigin` | đồng bộ (đọc) | |
| 8 | `StockTake.CloseStockTakeRound` → `Fulfilment.PendingExports`, `Ledger.AreaMovements::oneEndedTransfers` | đồng bộ (đọc) | điều kiện chốt đợt thật, không giả lập |
| 9 | `StockTake.ProposeAdjustmentForVariance` → `Ledger.AdjustmentProposals::propose` | đồng bộ | điền sẵn nguồn đợt |
| 10 | `Ledger.*` → `BusinessDayLock` (cổng SharedKernel, `Fulfilment` triển khai) | đồng bộ, đảo phụ thuộc | khoá ngày |
| 11 | `Ledger.ListLedgerEntries` ← `StockTake.StockTakeVisibilityPolicy` | đồng bộ, điểm mở rộng | đếm mù |
| 12 | mọi module → `Catalog.*Catalog` | đồng bộ (đọc, có cache) | |
| 13 | mọi module → `Audit` qua `AuditRecorder` | đồng bộ, cùng giao dịch | `INV-AUD-3` |
| 14 | `Catalog.CatalogChanged` → cache của các ACL | **sự kiện** (outbox) | không cần nhất quán mạnh |
| 15 | `Identity.UserLocked` → `StockTake` đánh dấu đếm lại cần giao lại | sự kiện | |
| 16 | `Fulfilment/Ledger/StockTake` → `Reporting` cache | sự kiện | |
| 17 | `Returns.ParcelsInspected` → mở hồ sơ | sự kiện nội bộ đồng bộ trong giao dịch | cùng module |
| 18 | Hôm nay ← `TodayContributor` của mọi module | đồng bộ (đọc), qua nhãn container | không phụ thuộc ngược |

### 3.3 Contract công khai (chữ ký PHP chính xác)

Kiểu dùng chung: `ProductKey`, `AreaCode`, `BusinessDate`, `Instant`, `UserId`, `Units`, `Reason`, `Actor`, `Permission`, `SalesChannel` từ `App\Modules\SharedKernel\Domain\...`. DTO đều `final readonly class`, không có logic, không import Illuminate.

#### 3.3.1 `SharedKernel` (cổng và marker)

```php
namespace App\Modules\SharedKernel\Application\Port;

interface Clock
{
    public function now(): Instant;
    public function today(): BusinessDate;           // theo giờ Việt Nam
}

interface IdGenerator
{
    public function ulid(): string;
    public function uuid(): string;
}

interface Authorizer
{
    /** @throws NotAuthenticated */
    public function actor(): Actor;
    public function can(Permission $permission, ?Actor $actor = null): bool;
    /** @throws PermissionDenied */
    public function authorize(Permission $permission): void;
    public function hasRecentStepUp(int $minutes = 10): bool;
}

interface CommandBus { public function dispatch(Command $command): mixed; }
interface QueryBus   { public function ask(Query $query): mixed; }

interface UnitOfWork
{
    public function run(callable $work): mixed;            // lồng nhau thì tham gia giao dịch hiện có
    public function afterCommit(callable $callback): void;
}

interface AuditRecorder { public function record(AuditRecord $record): void; }

final readonly class AuditRecord
{
    /** @param list<AuditChange> $changes */
    public function __construct(
        public string $module, public string $action,
        public string $subjectType, public string $subjectId, public string $subjectLabel,
        public array $changes = [], public ?Reason $reason = null,
        public string $category = 'data',
    ) {}
}

final readonly class AuditChange { public function __construct(public string $field, public ?string $old, public ?string $new) {} }

interface BusinessDayLock
{
    /** Ném DayClosed khi ngày đã chốt và người ghi không được phép ghi sau chốt hoặc thiếu lý do.
     *  Đồng thời "chạm" dòng ngày để tuần tự hoá với CloseDay. */
    public function admit(BusinessDate $day, bool $mayWriteAfterClose, ?Reason $afterCloseReason): WriteAdmission;
    public function isClosed(BusinessDate $day): bool;
}
final readonly class WriteAdmission { public function __construct(public BusinessDate $day, public bool $afterClose, public ?Reason $reason) {} }

interface SequenceGenerator { public function next(string $name): int; }          // `ledger.entry`, `ledger.proposal`, ...
interface IdempotencyStore  { public function begin(string $scope, IdempotencyKey $key, string $requestHash): IdempotencyState; public function complete(string $scope, IdempotencyKey $key, mixed $result): void; }
interface Outbox            { public function append(DomainEvent $event): void; }
interface SecretCipher      { public function encrypt(string $plain): string; public function decrypt(string $cipher): string; }
interface PasswordHasher    { public function hash(string $plain): string; public function verify(string $plain, string $hash): bool; public function needsRehash(string $hash): bool; }

interface PermissionProvider
{
    /** @return list<PermissionDefinition> */
    public function permissions(): array;
    /** @return array<string, list<string>> roleKey => danh sách khoá quyền mặc định (admin và warehouse_staff) */
    public function defaultGrants(): array;
}
final readonly class PermissionDefinition { public function __construct(public Permission $permission, public string $group, public string $labelKey, public bool $sensitive = false) {} }

interface TodayContributor
{
    /** @return list<TodayItem> */
    public function contribute(TodayContext $context): array;      // $context: Actor + BusinessDate + Authorizer chỉ đọc
}
final readonly class TodayItem
{
    public function __construct(
        public string $kind,            // 'tile' | 'task'
        public int $priority,           // nhỏ hơn thì lên trước
        public string $titleKey, public array $titleParams = [],
        public ?string $detailKey = null, public array $detailParams = [],   // dòng chi tiết thứ hai, luôn hiện (quyết định 19)
        public ?string $routeName = null, public string $severity = 'info',
    ) {}
}

interface HealthCheck    { public function name(): string; public function run(): HealthResult; }
interface DemoSeederStep { public function order(): int; /** @return list<string> bảng sẽ bị xoá khi reset */ public function tables(): array; public function seed(DemoContext $context): void; }
```

Thuộc tính và marker:

```php
namespace App\Modules\SharedKernel\Application\Attribute;

#[Attribute(Attribute::TARGET_CLASS)] final class RequiresPermission { public function __construct(public string $permission) {} }
#[Attribute(Attribute::TARGET_CLASS)] final class RequiresStepUp     { public function __construct(public int $minutes = 10) {} }
#[Attribute(Attribute::TARGET_CLASS)] final class PublicUseCase      { public function __construct(public string $reason) {} }
#[Attribute(Attribute::TARGET_CLASS)] final class NotAudited         { public function __construct(public string $reason) {} }
#[Attribute(Attribute::TARGET_CLASS)] final class NotDateBound       { public function __construct(public string $reason) {} }
#[Attribute(Attribute::TARGET_CLASS)] final class Idempotent         {}
#[Attribute(Attribute::TARGET_CLASS)] final class WritesBusinessDate { public function __construct(public ?string $afterClosePermission = null) {} }

namespace App\Modules\SharedKernel\Application\Bus;
interface Command {}
interface Query {}
interface ConcernsBusinessDate { public function businessDate(): BusinessDate; }
```

#### 3.3.2 `Identity\Contracts`

```php
namespace App\Modules\Identity\Contracts;

final readonly class UserSummary
{
    /** @param list<string> $roleKeys */
    public function __construct(public UserId $id, public string $username, public string $displayName, public array $roleKeys, public bool $active) {}
}

interface UserDirectory
{
    public function find(UserId $id): ?UserSummary;
    /** @return list<UserSummary> chỉ tài khoản đang dùng, cho ô chọn người nhận việc */
    public function activeUsers(): array;
    /** @return list<UserSummary> */
    public function activeUsersWith(Permission $permission): array;
    /** @param list<UserId> $ids @return array<string,string> id => tên hiển thị (kể cả đã khoá) */
    public function displayNames(array $ids): array;
}

namespace App\Modules\Identity\Contracts\Event;
final readonly class UserLocked implements DomainEvent { public function __construct(public UserId $userId, public Instant $at) {} }
final readonly class UserRolesChanged implements DomainEvent { /** @param list<string> $roleKeys */ public function __construct(public UserId $userId, public array $roleKeys, public Instant $at) {} }
```

(Các event còn phải cài thêm `eventId()`, `occurredAt()`, `name()`, `aggregateId()` của `DomainEvent`; rút gọn trong tài liệu.)

#### 3.3.3 `Catalog\Contracts`

```php
namespace App\Modules\Catalog\Contracts;

final readonly class ProductView
{
    public function __construct(
        public ProductKey $key, public string $name, public string $shortName, public string $barcode,
        public ?string $saleworkCode, public bool $countsInDailyStats, public bool $deductsStock,
        public bool $active, public int $sortOrder,
    ) {}
}
final readonly class ComboView  { /** @param array<string,int> $composition productKey => qty */ public function __construct(public string $key, public string $name, public array $composition, public bool $confirmed) {} }
final readonly class ComboSplit { /** @param array<string,int> $byProduct @param array<string,int> $unsplit comboKey => số bộ chưa tách được */ public function __construct(public array $byProduct, public array $unsplit) {} }
final readonly class AreaView   { /** @param list<ProductKey> $products theo thứ tự phiếu đếm */ public function __construct(public AreaCode $code, public string $name, public string $description, public array $products) {} }
final readonly class CarrierView { public function __construct(public string $key, public string $name, public ?SalesChannel $channel, public ?string $formatPattern, public bool $system) {} }

interface ProductCatalog
{
    /** @throws UnknownProduct */ public function get(ProductKey $key): ProductView;
    public function find(ProductKey $key): ?ProductView;
    /** @return list<ProductView> theo sortOrder */ public function all(bool $includeInactive = false): array;
    public function findBySaleworkCode(string $code): ?ProductView;   // đã chuẩn hoá chữ hoa, bỏ khoảng trắng thừa
    public function findByBarcode(string $barcode): ?ProductView;
}

interface ComboCatalog
{
    /** @return list<ComboView> */ public function all(): array;
    /** @param array<string,int> $setsByCombo comboKey => số bộ */
    public function split(array $setsByCombo): ComboSplit;
}

interface AreaCatalog
{
    /** @return list<AreaView> */ public function all(): array;
    /** @throws UnknownArea */ public function get(AreaCode $code): AreaView;
    /** @return list<AreaCode> */ public function areasOf(ProductKey $product): array;
}

interface CarrierCatalog
{
    /** @return list<CarrierView> */ public function all(): array;
    public function identify(string $trackingCode): CarrierView;       // không khớp định dạng nào thì trả carrier `unknown`
}

namespace App\Modules\Catalog\Contracts\Event;
final readonly class CatalogChanged implements DomainEvent { /** @param list<string> $keys */ public function __construct(public string $kind, public array $keys, public Instant $at) {} }
```

#### 3.3.4 `Audit\Contracts`

```php
namespace App\Modules\Audit\Contracts;

final readonly class AuditRowView { public function __construct(public Instant $at, public string $actorName, public string $module, public string $subjectType, public string $subjectLabel, public ?string $field, public ?string $old, public ?string $new, public ?string $reason) {} }

interface AuditQuery
{
    /** @return list<AuditRowView> lịch sử một đối tượng (nút "Lịch sử" ở các trang khác) */
    public function forObject(string $subjectType, string $subjectId, int $limit = 100): array;
    public function lastActivityOf(UserId $user): ?Instant;
}
```

#### 3.3.5 `Ledger\Contracts`

```php
namespace App\Modules\Ledger\Contracts;

enum PostingType: string          // chỉ tập con mà module khác được yêu cầu ghi
{
    case OrderExport    = 'order_export';     // dấu âm, khu mặc định A
    case Gift           = 'gift';             // loại sổ "Quà bổ sung", dấu âm
    case Replacement    = 'replacement';      // loại sổ "Bù hàng", dấu âm
    case CustomerReturn = 'customer_return';  // loại sổ "Hàng hoàn", dấu dương
}

final readonly class PostingSource { public function __construct(public string $type, public string $id) {} }   // ('print_session','2711-P1')
final readonly class PostingLine   { public function __construct(public string $lineKey, public ProductKey $product, public PostingType $type, public Units $units, public ?AreaCode $area = null, public ?Reason $reason = null) {} }
final readonly class PostingReceipt { /** @param list<string> $entryCodes @param list<string> $warnings ví dụ tồn âm */ public function __construct(public array $entryCodes, public array $warnings = []) {} }

interface LedgerPosting
{
    /** Idempotent theo (source, lineKey): gọi lại không sinh dòng mới. Tham gia giao dịch hiện tại.
     *  @param list<PostingLine> $lines
     *  @throws DayClosed @throws UnknownProduct */
    public function post(PostingSource $source, BusinessDate $date, array $lines): PostingReceipt;

    /** Sinh dòng đảo cho mọi dòng (hoặc các lineKeys) của nguồn; mỗi dòng gốc chỉ đảo được một lần.
     *  @param list<string>|null $lineKeys */
    public function reverse(PostingSource $source, Reason $reason, ?array $lineKeys = null): PostingReceipt;
}

interface StockQuery
{
    public function stockOf(ProductKey $product, ?Instant $at = null): int;
    /** @return array<string,int> productKey => số lượng; tồn tại thời điểm $at (mặc định bây giờ) */
    public function allStocks(?Instant $at = null): array;
}

final readonly class AreaMovementView { public function __construct(public string $entryCode, public AreaCode $area, public ProductKey $product, public int $signedUnits, public Instant $effectiveAt, public string $type, public ?string $transferGroupId) {} }
final readonly class TransferGapView  { public function __construct(public string $transferGroupId, public ProductKey $product, public int $units, public ?AreaCode $recordedFrom, public ?AreaCode $recordedTo, public BusinessDate $date) {} }

interface AreaMovements
{
    /** @return list<AreaMovementView> chuyển động chạm khu $area, giờ hiệu lực trong (from, to] */
    public function between(AreaCode $area, Instant $from, Instant $to): array;
    /** @return list<TransferGapView> */
    public function oneEndedTransfers(): array;
}

final readonly class ProposeAdjustmentRequest { public function __construct(public ProductKey $product, public ?AreaCode $area, public int $delta, public Reason $reason, public ?string $originType = null, public ?string $originId = null, public ?string $correctsEntryId = null) {} }
final readonly class ProposalRef { public function __construct(public string $id, public string $code) {} }
final readonly class ProposalSummary { public function __construct(public string $code, public ProductKey $product, public ?AreaCode $area, public int $delta, public string $status, public UserId $proposedBy) {} }

interface AdjustmentProposals
{
    public function propose(ProposeAdjustmentRequest $request): ProposalRef;
    /** @return list<ProposalSummary> */
    public function byOrigin(string $originType, string $originId): array;
}

final readonly class ProductPeriodSummary { /** @param array<string,int> $inByType @param array<string,int> $outByType */ public function __construct(public ProductKey $product, public int $opening, public array $inByType, public array $outByType, public int $adjustments, public int $closing) {} }
final readonly class LedgerLineFilter { /** @param list<string>|null $types */ public function __construct(public BusinessDate $from, public BusinessDate $to, public ?ProductKey $product = null, public ?array $types = null) {} }
final readonly class LedgerLineView { public function __construct(public string $code, public BusinessDate $date, public string $type, public ProductKey $product, public int $signedUnits, public ?string $reason, public bool $afterClose) {} }

interface LedgerStatistics
{
    /** @return list<ProductPeriodSummary> closing luôn bằng StockQuery::stockOf(product, hết ngày $to) (INV-REP-2) */
    public function periodSummary(BusinessDate $from, BusinessDate $to): array;
    /** @param list<string>|null $types @return array<string,array<string,int>> productKey => [Y-m-d => số lượng xuất dương] ("Chuyển khu" không tính là xuất) */
    public function dailyOutflow(BusinessDate $from, BusinessDate $to, ?array $types = null): array;
    /** @return list<LedgerLineView> */
    public function lines(LedgerLineFilter $filter, int $limit = 200): array;
}

namespace App\Modules\Ledger\Contracts\Extension;
final readonly class EntryOrigin { public function __construct(public ?string $sourceType, public ?string $sourceId, public string $entryType) {} }
interface LedgerVisibilityPolicy
{
    /** true: người xem này không được thấy dòng/đề xuất có nguồn như vậy (đếm mù) */
    public function hides(Actor $viewer, EntryOrigin $origin): bool;
}

namespace App\Modules\Ledger\Contracts\Event;
final readonly class LedgerEntryPosted implements DomainEvent { public function __construct(public string $entryCode, public ProductKey $product, public int $signedUnits, public BusinessDate $date, public Instant $at) {} }
final readonly class AdjustmentApproved implements DomainEvent { public function __construct(public string $proposalCode, public string $entryCode, public Instant $at) {} }
```

Lưu ý thiết kế: **không có** `stockOfArea` ở bất kỳ contract nào (quyết định 12: không tồn sổ theo khu); khu chỉ xuất hiện ở chuyển động (`AreaMovements`).

#### 3.3.6 `Fulfilment\Contracts`

```php
namespace App\Modules\Fulfilment\Contracts;

enum ShipmentStage: string { case Printed = 'printed'; case HandedOver = 'handed_over'; case Returning = 'returning'; case ReturnReceived = 'return_received'; case Inspected = 'inspected'; case Cancelled = 'cancelled'; case PrintFailed = 'print_failed'; }

final readonly class ShipmentView
{
    public function __construct(
        public string $trackingCode, public string $carrierKey, public ?SalesChannel $channel,
        public ?string $sessionCode, public BusinessDate $businessDate, public ShipmentStage $stage,
        public ?Instant $handedOverAt, public bool $stockDeducted,       // phiên của mã đã xác nhận xuất chưa
    ) {}
}

interface ShipmentTracking
{
    public function find(string $trackingCode): ?ShipmentView;
    /** @throws IllegalShipmentTransition */
    public function advance(string $trackingCode, ShipmentStage $to, ?Reason $note = null): ShipmentView;
}

final readonly class PendingExportView { public function __construct(public string $kind /* 'session'|'supplement_draft' */, public string $code, public BusinessDate $date, public int $units, public string $createdAtLabel) {} }

interface PendingExports
{
    /** Phiên chưa xác nhận và phiếu hàng bổ sung nháp của ngày (điều kiện chốt đợt kiểm) @return list<PendingExportView> */
    public function openOn(BusinessDate $day): array;
}

final readonly class HandoverProgress { public function __construct(public int $printed, public int $handedOver, public int $cancelled) {} }

interface ShipmentStatistics
{
    /** @return array<string,array<string,int>> carrierKey => [Y-m-d => số mã] (gồm cả đơn sau đó bị huỷ, như sheet cũ) */
    public function countsByCarrierPerDay(BusinessDate $from, BusinessDate $to): array;
    public function unidentifiedCount(BusinessDate $from, BusinessDate $to): int;
    public function handoverProgress(BusinessDate $day): HandoverProgress;
}

interface SessionStatistics
{
    /** @return list<SessionSummary> */ public function sessionsOn(BusinessDate $day): array;
    public function unconfirmedCount(?BusinessDate $day = null): int;
}

namespace App\Modules\Fulfilment\Contracts\Event;
final readonly class PrintSessionConfirmed implements DomainEvent { public function __construct(public string $sessionCode, public BusinessDate $date, public int $units, public Instant $at) {} }
final readonly class DayClosed   implements DomainEvent { public function __construct(public BusinessDate $date, public Instant $at) {} }
final readonly class DayReopened implements DomainEvent { public function __construct(public BusinessDate $date, public Instant $at) {} }

namespace App\Modules\Fulfilment\Contracts;
final class UiExtensions { public const HANDOVER_SCANNER = 'fulfilment.handover-scanner'; }   // alias Livewire để module khác nhúng
```

`BusinessDayLock` (SharedKernel) được `Fulfilment\Infrastructure\EloquentBusinessDayLock` triển khai; không phải `Contracts` của Fulfilment.

#### 3.3.7 `Returns\Contracts`

```php
namespace App\Modules\Returns\Contracts;

final readonly class ReturnsPeriodStats
{
    /** @param array<string,int> $parcelsByType @param array<string,int> $parcelsByCarrier
     *  @param array<string,array<string,int>> $unitsByProductAndCondition productKey => [good|broken|used|swapped|missing => n]
     *  @param array<string,int> $casesByOutcome */
    public function __construct(public array $parcelsByType, public array $parcelsByCarrier, public array $unitsByProductAndCondition, public array $casesByOutcome, public int $awaitingInspection) {}
}
interface ReturnsStatistics { public function forPeriod(BusinessDate $from, BusinessDate $to): ReturnsPeriodStats; }
```

#### 3.3.8 `StockTake\Contracts`

```php
namespace App\Modules\StockTake\Contracts;

final readonly class RoundSummary { /** @param list<AreaCode> $areas */ public function __construct(public string $roundId, public string $code, public string $name, public BusinessDate $date, public string $status, public array $areas, public int $submittedAreas) {} }
interface RoundSummaries
{
    public function open(): ?RoundSummary;
    /** @return list<RoundSummary> */ public function closedBetween(BusinessDate $from, BusinessDate $to): array;
}

namespace App\Modules\StockTake\Contracts\Event;
final readonly class StockTakeRoundClosed implements DomainEvent { public function __construct(public string $roundId, public Instant $at) {} }
```

`Reporting` không công bố `Contracts` (lá của đồ thị).

### 3.4 Dây nối trong container (ai bind cái gì)

| Interface | Triển khai | Nơi bind |
|---|---|---|
| `Clock` | `SystemClock` (production), `DemoClock` (khi `sf.demo.enabled`) | `SharedKernelServiceProvider` |
| `Authorizer` | `Identity\Infrastructure\SessionAuthorizer` | `IdentityServiceProvider` |
| `AuditRecorder` | `Audit\Infrastructure\DbAuditRecorder` | `AuditServiceProvider` |
| `BusinessDayLock` | `Fulfilment\Infrastructure\EloquentBusinessDayLock` | `FulfilmentServiceProvider` |
| `LedgerPosting`, `StockQuery`, `AreaMovements`, `AdjustmentProposals`, `LedgerStatistics` | `Ledger\Infrastructure\Contract\*Service` (gọi use case của chính Ledger qua `CommandBus`/`QueryBus`, nên chạy qua cùng chuỗi middleware) | `LedgerServiceProvider` |
| `ShipmentTracking`, `PendingExports`, `ShipmentStatistics`, `SessionStatistics` | `Fulfilment\Infrastructure\Contract\*Service` | `FulfilmentServiceProvider` |
| `LedgerVisibilityPolicy` | `StockTakeVisibilityPolicy` (gắn nhãn `ledger.visibility_policies`) | `StockTakeServiceProvider` |
| `PermissionProvider`, `TodayContributor`, `HealthCheck`, `DemoSeederStep` | mỗi module một cái | nhãn container `sf.permissions`, `sf.today`, `sf.health`, `sf.demo_steps` |
| Cổng riêng của từng module (`ProductLookup`, `AreaLookup`, `ShipmentPort`...) | `Infrastructure\Acl\*Adapter` gọi `Contracts` của module khác và dịch DTO sang mô hình của mình | provider của module sở hữu cổng |

---

## 4. Thiết kế cơ sở dữ liệu

### 4.1 Nguyên tắc

| Chủ đề | Quyết định |
|---|---|
| Một cơ sở dữ liệu | SQLite (dev, test, demo cục bộ) và PostgreSQL 16 (production). Một lược đồ, tên bảng có tiền tố module (`identity_`, `catalog_`, `audit_`, `ledger_`, `fulfilment_`, `returns_`, `stocktake_`, `shared_`). `Reporting` không có bảng |
| **Khoá ngoại chéo module** | **Cấm.** FK chỉ trong cùng module (`ON DELETE RESTRICT`, không CASCADE trên sổ kho/audit). Tham chiếu chéo là khoá mềm kiểu chuỗi: `product_key`, `area_code`, `carrier_key`, `user_id`, `session_code`... Tính toàn vẹn do ACL (lúc ghi) và `sf:integrity:check` (hằng đêm, và trong CI trên DB demo) bảo đảm: mỗi module khai báo `SoftReferences` (bảng.cột → module.bảng.cột) để lệnh tự dựng truy vấn anti-join. Lý do: giữ khả năng tách module, tránh khoá chéo khi di trú; chi phí là nguy cơ bản ghi mồ côi, giảm bằng quy ước "không bao giờ xoá thực thể được tham chiếu" (Catalog ngừng dùng, Identity khoá). Test kiến trúc quét migration: `foreignId(...)->constrained('x')` hay `->references()->on('x')` chỉ được trỏ tới bảng cùng tiền tố |
| Khoá chính | `char(26)` ULID cho thực thể; `bigIncrements` tên `seq` cho bảng chỉ thêm (sổ kho, audit, outbox) để có thứ tự tuyệt đối và phân trang con trỏ; khoá tự nhiên chuỗi cho tham chiếu ổn định (`catalog_products.key`) |
| Thời gian | cột `timestamp` lưu **UTC**, hiển thị đổi sang `Asia/Ho_Chi_Minh`; ngày nghiệp vụ là cột `date` riêng (`business_date`), không suy từ timestamp |
| Phiên bản | cột `version` int cho aggregate sửa được (khoá lạc quan: `UPDATE ... WHERE id=? AND version=?`, 0 dòng bị ảnh hưởng thì `ConcurrencyConflict`) |
| JSON | kiểu `jsonb()` của Laravel (PostgreSQL: jsonb; SQLite: text). Chỉ dùng cho payload không truy vấn (bản nháp, payload outbox, snapshot đã chuẩn hoá). Dữ liệu cần lọc/tính thì dùng cột thật |
| Số | `integer`/`bigInteger`, không số thực, không tiền tệ (hệ thống không xử lý tiền) |
| Chữ hoa thường | chuẩn hoá ở value object (username viết thường, mã vận đơn viết hoa) rồi dùng ràng buộc duy nhất thường; tìm kiếm không phân biệt hoa thường dùng `SqlDialect::ilike()` (`lower(col) LIKE lower(?)`), không dùng `ILIKE` |
| Thứ tự | tie-break luôn theo `seq`, không theo timestamp (độ phân giải khác nhau giữa hai CSDL) |
| Gom nhóm theo ngày | dùng cột `business_date` và `GROUP BY` trên cột, **cấm** `strftime`, `date_trunc`, `to_char` trong truy vấn; nếu bắt buộc, đi qua `SqlDialect` với hai cài đặt |
| Trigger chỉ thêm | `AppendOnlyGuard::install($table)` sinh trigger `BEFORE UPDATE/DELETE` ném lỗi: SQLite `RAISE(ABORT, ...)`, PostgreSQL hàm `plpgsql` + trigger. Dùng cho `ledger_entries`, `audit_entries`, `audit_chain_checkpoints`, `stocktake_book_snapshot_lines`, `fulfilment_slip_revisions`, `fulfilment_day_lock_events`, `fulfilment_shipment_events`, `returns_case_status_history`. Reset demo gỡ rồi cài lại trigger (chỉ khi `sf.demo.enabled`) |
| Chỉ mục duy nhất một phần | `CREATE UNIQUE INDEX ... WHERE status='open'` (cú pháp giống nhau ở cả hai CSDL, đặt trong migration bằng một câu raw dùng chung): `ledger_baselines` (một mốc hoạt động), `stocktake_rounds` (một đợt mở) |
| Giao dịch | SQLite: WAL, `busy_timeout=5000`, `BEGIN IMMEDIATE` cho command ghi. PostgreSQL: `READ COMMITTED` + khoá dòng tường minh ở hai chỗ (dòng ngày, bộ sinh số) |
| Kiểm thử | toàn bộ bộ Feature chạy trên SQLite trong bộ nhớ ở máy và trên **cả SQLite và PostgreSQL 16 trong CI** (máy dev hiện không có `pdo_pgsql`, nên CI là nơi duy nhất bắt lỗi dị biệt) |
| Mã hiển thị | `shared_sequences` cấp số (`SK0001`, `DC-006`, thành phần số của `2711-P1`), cấp trong cùng giao dịch, có thể có khoảng trống nếu rollback, không bao giờ trùng |

### 4.2 Bảng theo module

Ký hiệu: PK khoá chính, UQ ràng buộc duy nhất, IX chỉ mục, FK (cùng module). `ts` = timestamp UTC.

**`shared_*` (SharedKernel)**

| Bảng | Cột | Ràng buộc / chỉ mục |
|---|---|---|
| `shared_outbox_events` | `seq` bigint PK, `id` char26 UQ, `event_name` string(120), `aggregate_type` string(60), `aggregate_id` string(40), `payload` jsonb, `occurred_at` ts, `processed_at` ts null, `attempts` smallint, `last_error` text null | IX(`processed_at`,`seq`) |
| `shared_idempotency_keys` | `id` PK, `scope` string(120), `key` char36, `actor_id` char26, `request_hash` char64, `status` string(10) (`started`,`done`), `result` jsonb null, `created_at` ts, `expires_at` ts | UQ(`scope`,`key`), IX(`expires_at`) |
| `shared_sequences` | `name` string(60) PK, `next_value` bigint | cập nhật tuần tự trong giao dịch (PostgreSQL: `UPDATE ... RETURNING`; SQLite: trong `BEGIN IMMEDIATE`) |
| `shared_demo_clock` | `id` smallint PK (=1), `last_event_at` ts | chỉ tồn tại khi demo |

**`identity_*`**

| Bảng | Cột | Ràng buộc / chỉ mục |
|---|---|---|
| `identity_users` | `id` char26 PK, `username` string(40), `display_name` string(80), `password_hash` string(255), `status` string(10), `locked_reason` text null, `locked_at` ts null, `must_change_password` bool, `failed_login_count` smallint, `auto_locked_until` ts null, `password_changed_at` ts null, `version` int, `created_at`, `updated_at` | UQ(`username`) (đã viết thường), IX(`status`). **Không có cột "last_login" làm nguồn sự thật**; hoạt động gần nhất lấy từ audit |
| `identity_roles` | `key` string(40) PK, `name` string(80), `is_system` bool, `version`, timestamps | |
| `identity_role_permissions` | `role_key` FK, `permission_key` string(80) | PK(`role_key`,`permission_key`), IX(`permission_key`) |
| `identity_user_roles` | `user_id` FK, `role_key` FK, `assigned_by` char26, `assigned_at` ts | PK(`user_id`,`role_key`) |
| `identity_two_factor` | `user_id` FK PK, `secret_ciphertext` text, `confirmed_at` ts null, `last_used_step` bigint null, `created_at` | |
| `identity_recovery_codes` | `id` PK, `user_id` FK, `code_hash` string(255), `used_at` ts null | IX(`user_id`) |
| `identity_password_histories` | `id` PK, `user_id` FK, `password_hash` string(255), `created_at` | IX(`user_id`,`created_at`) |

Bảng `sessions` của Laravel (driver `database`) là hạ tầng chung, không thuộc module nào, cột `user_id` là khoá mềm.

**`catalog_*`**

| Bảng | Cột | Ràng buộc / chỉ mục |
|---|---|---|
| `catalog_products` | `key` string(24) PK, `name` string(120), `short_name` string(16), `barcode` string(14), `salework_code` string(80) null, `counts_in_daily_stats` bool, `deducts_stock` bool, `active` bool, `sort_order` smallint, `pack_size` int null, `version`, timestamps | UQ(`name`), UQ(`short_name`), UQ(`barcode`), UQ(`salework_code`) (null được lặp), IX(`active`,`sort_order`) |
| `catalog_combos` | `key` string(24) PK, `name` string(80), `confirmed` bool, `version`, timestamps | UQ(`name`) |
| `catalog_combo_items` | `combo_key` FK, `product_key` FK, `quantity` smallint | PK(`combo_key`,`product_key`) |
| `catalog_areas` | `code` string(4) PK, `name` string(60), `description` string(120), `sort_order` smallint, `version` | |
| `catalog_area_products` | `area_code` FK, `product_key` FK, `position` smallint | PK(`area_code`,`product_key`), UQ(`area_code`,`position`) |
| `catalog_carriers` | `key` string(24) PK, `name` string(60), `channel` string(12) null, `format_pattern` string(200) null, `color` string(16), `is_system` bool, `active` bool, `sort_order` smallint, `version` | |

**`audit_*`**

| Bảng | Cột | Ràng buộc / chỉ mục |
|---|---|---|
| `audit_entries` | `seq` bigint PK, `id` char26 UQ, `occurred_at` ts, `business_date` date, `actor_id` char26 null, `actor_username` string(40), `actor_name` string(80), `actor_roles` string(120), `impersonated_by` char26 null, `ip_address` string(45) null, `request_id` char26, `correlation_id` char26, `change_set_id` char26, `category` string(10), `module` string(20), `subject_type` string(40), `subject_id` string(40), `subject_label` string(160), `action` string(40), `field` string(60) null, `old_value` text null, `new_value` text null, `reason` text null, `after_close` bool, `prev_hash` char64, `row_hash` char64 | UQ(`id`), UQ(`row_hash`), IX(`occurred_at`), IX(`subject_type`,`subject_id`), IX(`actor_id`,`occurred_at`), IX(`module`,`occurred_at`), IX(`category`,`occurred_at`), trigger chỉ thêm |
| `audit_chain_checkpoints` | `id` PK, `up_to_seq` bigint, `head_hash` char64, `hmac` char64, `created_at` ts | trigger chỉ thêm |

**`ledger_*`**

| Bảng | Cột | Ràng buộc / chỉ mục |
|---|---|---|
| `ledger_entries` | `seq` bigint PK, `id` char26 UQ, `code` string(12) UQ, `type` string(24), `product_key` string(24), `quantity` int (≠0), `area_from` string(4) null, `area_to` string(4) null, `business_date` date, `recorded_at` ts, `effective_at` ts, `reason` text null, `actor_id` char26, `source_type` string(30) null, `source_id` string(40) null, `source_line` string(40) null, `transfer_group_id` char26 null, `transfer_side` string(3) null (`out`,`in`), `reverses_entry_id` char26 null, `is_reversal` bool, `is_history` bool, `posted_after_close` bool, `after_close_reason` text null, `created_at` | **UQ(`source_type`,`source_id`,`source_line`)** (chống ghi hai lần, null được lặp), **UQ(`reverses_entry_id`)** (đảo tối đa một lần), IX(`product_key`,`effective_at`), IX(`business_date`,`type`), IX(`type`,`business_date`), IX(`area_from`,`effective_at`), IX(`area_to`,`effective_at`), IX(`transfer_group_id`), trigger chỉ thêm |
| `ledger_baselines` | `id` char26 PK, `effective_at` ts, `business_date` date, `established_by` char26, `reason` text, `is_active` bool, `created_at` | **UQ một phần** trên `is_active` khi `is_active = true` |
| `ledger_baseline_lines` | `baseline_id` FK, `product_key` string(24), `quantity` int | PK(`baseline_id`,`product_key`) |
| `ledger_adjustment_proposals` | `id` char26 PK, `code` string(12) UQ, `product_key`, `area` string(4) null, `delta` int, `reason` text, `origin_type` string(30) null, `origin_id` string(40) null, `corrects_entry_id` char26 null FK(`ledger_entries.id`), `status` string(12), `proposed_by` char26, `proposed_at` ts, `resolved_by` char26 null, `resolved_at` ts null, `resolution_note` text null, `resulting_entry_id` char26 null UQ FK, `version` | IX(`status`,`proposed_by`), IX(`origin_type`,`origin_id`) |

Tồn kho không có bảng: `stock(product, at) = baseline_active.qty + SUM(quantity) WHERE type <> 'area_transfer' AND effective_at > baseline.effective_at AND effective_at <= at`; với `at` trước mốc: trừ ngược các dòng giữa `at` và mốc. Chỉ mục `(product_key, effective_at)` đủ cho cỡ dữ liệu này (khoảng 10^3 dòng/ngày).

**`fulfilment_*`**

| Bảng | Cột | Ràng buộc / chỉ mục |
|---|---|---|
| `fulfilment_print_sessions` | `id` char26 PK, `code` string(16) UQ, `business_date` date, `sequence_no` smallint, `source` string(8), `status` string(12), `received_at` ts, `confirmed_by` char26 null, `confirmed_at` ts null, `version` | UQ(`business_date`,`sequence_no`), IX(`business_date`) |
| `fulfilment_session_transmissions` | `id` PK, `session_id` FK, `channel` string(12), `received_at` ts, `slip_count` int, `order_count` int, `shipment_count` int, `payload_hash` char64 | UQ(`session_id`,`payload_hash`) |
| `fulfilment_session_slips` | `id` char26 PK, `session_id` FK, `code` string(40), `channel` string(12), `slip_time` ts, `order_count` int, `revision` int | **UQ(`code`)** toàn hệ thống, IX(`session_id`) |
| `fulfilment_slip_lines` | `slip_id` FK, `product_key` string(24), `quantity` int | PK(`slip_id`,`product_key`) |
| `fulfilment_slip_revisions` | `id` PK, `slip_id` FK, `revision` int, `lines` jsonb, `changed_by` char26, `changed_at` ts, `reason` text, `origin` string(20) | UQ(`slip_id`,`revision`), trigger chỉ thêm |
| `fulfilment_supplementary_exports` | `id` char26 PK, `code` string(12) UQ, `business_date` date, `session_id` FK null, `status` string(10), `created_by` char26, `created_at` ts, `posted_by` char26 null, `posted_at` ts null, `cancel_reason` text null, `version` | IX(`business_date`,`status`) |
| `fulfilment_supplement_lines` | `id` PK, `supplement_id` FK, `line_no` smallint, `product_key` string(24), `quantity` int, `reason_key` string(16), `tracking_code` string(40) null | UQ(`supplement_id`,`line_no`) |
| `fulfilment_shipments` | `id` char26 PK, `tracking_code` string(40), `carrier_key` string(24), `channel` string(12) null, `session_id` FK null, `business_date` date, `origin` string(8), `manual_reason` string(16) null, `stage` string(16), `handed_over_at` ts null, `version`, `created_at` | **UQ(`tracking_code`)**, IX(`business_date`,`carrier_key`), IX(`stage`), IX(`session_id`) |
| `fulfilment_shipment_events` | `seq` bigint PK, `shipment_id` FK, `from_stage` string(16) null, `to_stage` string(16), `at` ts, `actor_id` char26, `note` text null | IX(`shipment_id`), trigger chỉ thêm |
| `fulfilment_business_days` | `business_date` date PK, `status` string(8), `closed_by` char26 null, `closed_at` ts null, `lock_version` bigint, `version` | dòng được tạo lười; bị khoá ghi khi "chạm" (xem 6.4) |
| `fulfilment_day_lock_events` | `seq` bigint PK, `business_date` FK, `action` string(8) (`closed`,`reopened`), `by` char26, `at` ts, `reason` text null | trigger chỉ thêm |
| `fulfilment_reconciliation_files` | `id` char26 PK, `business_date` date, `file_name` string(160), `file_hash` char64, `scenario` string(12) null, `parsed_slips` jsonb, `uploaded_by` char26, `uploaded_at` ts, `is_current` bool | UQ(`business_date`,`file_hash`), IX(`business_date`,`is_current`) |
| `fulfilment_mismatch_explanations` | `id` PK, `business_date` date, `slip_code` string(40), `reason_key` string(32), `note` text null, `by` char26, `at` ts | UQ(`business_date`,`slip_code`) |

**`returns_*`**

| Bảng | Cột | Ràng buộc / chỉ mục |
|---|---|---|
| `returns_parcels` | `id` char26 PK, `tracking_code` string(40), `carrier_key` string(24), `type` string(16), `status` string(20), `shipment_matched` bool, `original_business_date` date null, `stock_was_deducted` bool, `registered_by` char26, `registered_at` ts, `void_reason` text null, `version` | **UQ(`tracking_code`)**, IX(`status`,`registered_at`) |
| `returns_parcel_expected_items` | `parcel_id` FK, `product_key` string(24), `quantity` int | PK(`parcel_id`,`product_key`) |
| `returns_inspections` | `id` char26 PK, `code` string(12) UQ, `restock_area` string(4), `inspected_by` char26, `inspected_at` ts, `note` text null, `ledger_posted` bool | |
| `returns_inspection_parcels` | `inspection_id` FK, `parcel_id` FK | PK(`inspection_id`,`parcel_id`), **UQ(`parcel_id`)** |
| `returns_inspection_lines` | `inspection_id` FK, `product_key` string(24), `good` smallint, `broken` smallint, `used` smallint, `swapped` smallint, `missing` smallint | PK(`inspection_id`,`product_key`) |
| `returns_complaint_cases` | `id` char26 PK, `code` string(12) UQ, `platform` string(10), `shop` string(60), `platform_order_code` string(60), `tracking_code` string(40) null, `opened_from_inspection_id` FK null, `condition` string(16), `status` string(18), `deadline_at` ts, `evidence_ref` string(200) null, `created_by` char26, `created_at` ts, `version` | IX(`status`,`deadline_at`). **Không có cột tên khách, điện thoại, địa chỉ** |
| `returns_case_items` | `case_id` FK, `product_key` string(24), `quantity` int | PK(`case_id`,`product_key`) |
| `returns_case_status_history` | `seq` bigint PK, `case_id` FK, `from_status` string(18) null, `to_status` string(18), `at` ts, `by` char26, `note` text null | trigger chỉ thêm |

**`stocktake_*`**

| Bảng | Cột | Ràng buộc / chỉ mục |
|---|---|---|
| `stocktake_rounds` | `id` char26 PK, `code` string(12) UQ, `name` string(80), `business_date` date, `cutoff_at` ts, `status` string(8), `closed_by` char26 null, `closed_at` ts null, `version` | **UQ một phần** trên `status` khi `status = 'open'` |
| `stocktake_round_areas` | `round_id` FK, `area_code` string(4) | PK |
| `stocktake_book_snapshot_lines` | `round_id` FK, `product_key` string(24), `quantity` int | PK, trigger chỉ thêm (ảnh chụp không đổi) |
| `stocktake_submissions` | `id` char26 PK, `round_id` FK, `area_code` string(4), `attempt_no` int, `counted_by` char26, `counted_at` ts, `submitted_at` ts, `origin` string(14) | UQ(`round_id`,`area_code`,`attempt_no`) |
| `stocktake_submission_lines` | `submission_id` FK, `product_key` string(24), `cartons_expression` string(80) null, `cartons_total` int, `loose` int, `total` int | PK |
| `stocktake_submission_combos` | `submission_id` FK, `combo_key` string(24), `sets` int | PK |
| `stocktake_recount_requests` | `id` char26 PK, `round_id` FK, `product_key` string(24), `assignee_id` char26, `requested_by` char26, `requested_at` ts, `status` string(10) | IX(`assignee_id`,`status`) |
| `stocktake_recount_results` | `request_id` FK, `area_code` string(4), `cartons_total` int, `loose` int, `total` int, `counted_at` ts, `submitted_at` ts | PK(`request_id`,`area_code`) |
| `stocktake_flows` | `id` char26 PK, `round_id` FK, `area_code` string(4), `product_key` string(24), `quantity` int, `flow_at` ts, `recorded_by` char26, `group_id` char26 null, `counterpart_area` string(4) null, `external_reason` string(24) null, `voided_at` ts null | IX(`round_id`,`area_code`) |
| `stocktake_variance_notes` | `round_id` FK, `product_key` string(24), `category` string(60), `note` text null, `by` char26, `at` ts | PK(`round_id`,`product_key`) |
| `stocktake_count_drafts` | `id` char26 PK, `round_id` FK, `area_code` string(4), `user_id` char26, `payload` jsonb, `updated_at` ts | UQ(`round_id`,`area_code`,`user_id`) |

### 4.3 Khoá mềm cần kiểm (đầu vào cho `sf:integrity:check`)

`ledger_entries.product_key`, `ledger_entries.actor_id`, `ledger_entries.area_from/to` sang `catalog_*`/`identity_users`; `fulfilment_*.product_key` sang `catalog_products`; `fulfilment_shipments.carrier_key` sang `catalog_carriers`; `returns_parcels.tracking_code` sang `fulfilment_shipments.tracking_code` (cho phép lệch có cờ `shipment_matched=false`); `stocktake_*.area_code`, `product_key`, `assignee_id`; mọi `*_by`/`actor_id` sang `identity_users`. Ngoại lệ hợp lệ khai báo tường minh (mã trả hàng không khớp đơn).

---

## 5. Vai trò và danh mục quyền

### 5.1 Vai trò

Vai trò là **dữ liệu** (bảng `identity_roles`), không phải `if` trong code. Hệ thống có hai vai trò hệ thống không xoá được và được mở rộng bằng cách thêm vai trò mới.

| Vai trò (`RoleKey`) | Tên hiển thị | Quy tắc cấp quyền | Tài khoản demo (quyết định 1) |
|---|---|---|---|
| `admin` | Admin | Mọi quyền đã đăng ký **trừ** hai quyền "không ai có": `ledger.proposals.approve_own` và `ledger.entries.overwrite`. Quyền mới do module thêm vào tự thuộc Admin ở lần seed sau (cấp qua `defaultGrants()`) | `admin`, `admin2` |
| `warehouse_staff` | NV Kho | Danh sách tường minh bên dưới | `nvkho1`, `nvkho2` |
| (mở rộng) ví dụ `warehouse_lead`, `accountant` | tuỳ định nghĩa | `CreateRole` + `UpdateRolePermissions` (Admin, step-up), mỗi thay đổi ghi audit từng quyền thêm/bớt | không |

Mỗi người dùng có tập vai (bảng nối `identity_user_roles`); quyền hiệu lực là hợp của các vai. Giao diện v1 chỉ cho chọn một vai, nhưng mô hình dữ liệu đã đa vai để khỏi phải di trú.

### 5.2 Danh mục quyền (đủ 45 quyền, mỗi module khai báo bằng `PermissionProvider`)

`A` = Admin có, `N` = NV Kho có, `x` = không ai có. Cột cuối là khoá của nháp cũ (`Quyen::BANG`) để truy vết.

| Khoá quyền | Module | Cho phép | A | N | Use case dùng | Khoá cũ |
|---|---|---|---|---|---|---|
| `identity.users.view` | Identity | xem danh sách tài khoản | A | | `ListUsers`, `GetUser` | `tai_khoan` |
| `identity.users.manage` | Identity | thêm, sửa, khoá, mở khoá, gán vai | A | | `RegisterUser`, `EditUser`, `AssignRoles`, `LockUser`, `UnlockUser` | `tai_khoan` |
| `identity.users.reset_credentials` | Identity | đặt lại mật khẩu, gỡ 2FA người khác | A | | `AdminResetPassword`, `ResetTwoFactor` | mới |
| `identity.roles.manage` | Identity | tạo vai trò, sửa quyền của vai | A | | `CreateRole`, `UpdateRolePermissions` | mới |
| `identity.matrix.view` | Identity | xem ma trận quyền | A | | `GetPermissionMatrix` | `tai_khoan` |
| `identity.profile.manage_own` | Identity | đổi mật khẩu, bật tắt 2FA của chính mình | A | N | `ChangeOwnPassword`, `BeginTwoFactorEnrollment`... | mới |
| `identity.demo.impersonate` | Identity | chuyển vai khi demo (chỉ khi `sf.demo.enabled`) | A | | `StartImpersonation` | mới (thay bộ chuyển 4 người dùng) |
| `catalog.view` | Catalog | xem danh mục | A | N | mọi query của Catalog | (không cần quyền) |
| `catalog.products.manage` | Catalog | thêm, sửa, ngừng dùng sản phẩm | A | | `AddProduct`, `EditProduct`, `Deactivate/ReactivateProduct` | `san_pham` |
| `catalog.combos.manage` | Catalog | sửa combo | A | | `DefineCombo`, `EditCombo` | `san_pham` |
| `catalog.areas.manage` | Catalog | sửa bố cục khu | A | | `SetAreaLayout` | `san_pham` |
| `catalog.carriers.manage` | Catalog | sửa định dạng mã đơn vị vận chuyển | A | | `EditCarrier` | mới |
| `audit.log.view` | Audit | xem lịch sử sửa | A | | `SearchAuditLog`, `GetObjectHistory` | `xem_lich_su` |
| `audit.log.export` | Audit | xuất nhật ký | A | | `ExportAuditLog` | mới |
| `audit.chain.verify` | Audit | kiểm chuỗi hash | A | | `VerifyAuditChain` | mới |
| `audit.health.view` | Audit | xem sức khoẻ hệ thống | A | | `RunHealthChecks` | mới |
| `ledger.entries.view` | Ledger | xem sổ kho (nhân viên bị lọc theo chính sách mù) | A | N | `ListLedgerEntries`, `ListAdjustmentProposals` | (không cần quyền) |
| `ledger.entries.post` | Ledger | ghi dòng sổ tay, chuyển khu | A | N | `PostLedgerEntry`, `PostAreaTransfer`, `CompleteOneEndedTransfer` | `ghi_so` |
| `ledger.entries.post_after_close` | Ledger | ghi dòng vào ngày đã chốt, kèm lý do, gắn cờ "ghi sau chốt" | A | | (cùng các command trên) | `ghi_sau_chot` |
| `ledger.entries.overwrite` | Ledger | sửa đè hoặc xoá dòng sổ | x | x | **không có use case nào**, quyền tồn tại để ma trận minh bạch | `sua_de_so` |
| `ledger.stock.view` | Ledger | xem tồn kho (đếm mù: nhân viên không thấy) | A | | `GetStockOverview` | `xem_ton` |
| `ledger.proposals.create` | Ledger | đề xuất điều chỉnh tồn | A | N | `ProposeAdjustment`, `WithdrawAdjustment` | `de_xuat` |
| `ledger.proposals.approve` | Ledger | duyệt hoặc từ chối đề xuất của người khác | A | | `ApproveAdjustment`, `RejectAdjustment` | `duyet_de_xuat` |
| `ledger.proposals.approve_own` | Ledger | duyệt đề xuất của chính mình | x | x | **bị chặn cứng bởi bất biến** `INV-LED-13`, quyền chỉ để hiện trong ma trận | `tu_duyet` |
| `ledger.baseline.establish` | Ledger | lập mốc tồn mới | A | | `EstablishBaseline` | mới |
| `fulfilment.orders.view` | Fulfilment | xem phiên in, vận đơn, thống kê ngày | A | N | query của Fulfilment | `xem_don` |
| `fulfilment.sessions.receive` | Fulfilment | nhận phiên từ skill, lập từ file | A | N | `ReceiveSkillPayload`, `BuildSessionFromFile` | `nhan_phien` |
| `fulfilment.sessions.confirm` | Fulfilment | xác nhận phiếu xuất, hàng bổ sung | A | N | `ConfirmPrintSession`, `Draft/Post/Cancel Supplement`, `AddSupplementAfterConfirmation` | `xac_nhan_xuat` |
| `fulfilment.sessions.undo_confirmation` | Fulfilment | huỷ xác nhận, huỷ hàng bổ sung | A | | `UndoSessionConfirmation`, `UndoSupplementaryExport` | `huy_xac_nhan` |
| `fulfilment.shipments.paste` | Fulfilment | dán mã, đánh dấu huỷ hoặc in lỗi | A | N | `PasteTrackingCodes`, `FlagShipment`, `UnflagShipment` | `dan_ma` |
| `fulfilment.shipments.handover` | Fulfilment | quét bàn giao | A | N | `ScanHandover` | `hang_hoan` |
| `fulfilment.reconciliation.run` | Fulfilment | nạp Excel, ghi lý do lệch | A | N | `UploadReconciliationFile`, `ExplainMismatch` | `doi_chieu` |
| `fulfilment.reconciliation.correct_from_excel` | Fulfilment | sửa phiếu theo file Excel | A | | `CorrectSlipFromExcel` | `sua_theo_excel` |
| `fulfilment.day.close` | Fulfilment | chốt ngày | A | | `CloseDay` | `chot_ngay` |
| `fulfilment.day.reopen` | Fulfilment | mở khoá ngày (bắt buộc lý do) | A | | `ReopenDay` | `mo_khoa_ngay` |
| `returns.parcels.handle` | Returns | báo đang hoàn, quét kiện về, kiểm hàng | A | N | `RegisterReturningShipments`, `ReceiveReturnedParcels`, `InspectParcels`... | `hang_hoan` |
| `returns.cases.manage` | Returns | tạo, sửa, chuyển bước hồ sơ trả hàng | A | | `OpenComplaintCase`, `EditComplaintCase`, `AdvanceComplaintCase` | `sua_ho_so` |
| `returns.cases.view` | Returns | xem hồ sơ | A | N | `ListComplaintCases` | (không cần quyền) |
| `stocktake.count` | StockTake | đếm kho mù, ghi ra/vào, nộp đếm lại được giao | A | N | `SaveCountDraft`, `SubmitAreaCount`, `RecordStockFlow`, `SubmitRecount`, `GetCountSheet` | `dem_kho` |
| `stocktake.variance.view` | StockTake | xem bảng chênh, chi tiết chênh | A | | `GetVarianceTable`, `GetVarianceDetail`, `GetCloseReadiness` | `xem_chenh` |
| `stocktake.rounds.manage` | StockTake | mở đợt, yêu cầu đếm lại, ghi lý do chênh, chốt đợt | A | | `OpenStockTakeRound`, `RequestRecount`, `NoteVarianceReason`, `CloseStockTakeRound` | `quan_ly_dot` |
| `reporting.today.view` | Reporting | xem bảng việc Hôm nay | A | N | `GetTodayBoard` | (không cần quyền) |
| `reporting.monthly.view` | Reporting | xem báo cáo tháng | A | | các query báo cáo | `xem_bao_cao` |
| `reporting.monthly.export` | Reporting | xuất CSV báo cáo | A | | `ExportMonthlyReportCsv` | mới |
| `platform.demo.reset` | SharedKernel | làm lại dữ liệu mẫu, giả lập skill, điền số mẫu (chỉ demo) | A | | `ResetDemoWorld`, `SimulateSkillSend`, `FillDemoCounts` | (nút reset từng trang cũ) |

(Phần "Admin có hết" không có nghĩa Admin được bỏ qua quy tắc: ví dụ Admin vẫn bị chặn tự duyệt và bị buộc lý do khi ghi sau chốt.)

Nhân viên **không** có: sửa danh mục, tài khoản, chốt/mở khoá ngày, huỷ xác nhận, sửa theo Excel, xem tồn kho/bảng chênh/báo cáo/lịch sử sửa, duyệt điều chỉnh, quản lý đợt kiểm, sửa hồ sơ khiếu nại.

### 5.3 Phân quyền được thực thi ở đâu

| Lớp | Cơ chế | Ví dụ | Bị bỏ qua được không |
|---|---|---|---|
| 1. Middleware command/query bus | `AuthorizationMiddleware` đọc `#[RequiresPermission('…')]` hoặc `#[PublicUseCase('lý do')]` trên lớp command/query; thiếu cả hai là lỗi cấu hình (test kiến trúc bắt) | `ApproveAdjustment` đòi `ledger.proposals.approve` | Không: mọi đường vào (Filament, Livewire, CLI, Contracts) đều đi qua bus |
| 2. Step-up | `#[RequiresStepUp]` (10 phút kể từ lần nhập lại mật khẩu hoặc mã TOTP) cho các việc nhạy cảm: `UndoSessionConfirmation`, `ReopenDay`, `ApproveAdjustment`, `CloseStockTakeRound`, `EstablishBaseline`, `RegisterUser`, `AssignRoles`, `AdminResetPassword`, `ResetTwoFactor`, `UpdateRolePermissions`, `ExportAuditLog`, `ResetDemoWorld` | | Không |
| 3. Bất biến trong aggregate | luật không phụ thuộc quyền: `AdjustmentProposal::approve` so `UserId`; `BusinessDay::reopen` đòi `Reason`; `User::lock` kiểm tự khoá và Admin cuối | Admin cũng không tự duyệt được | Không: nằm trong domain |
| 4. Chính sách đọc | `ProposalVisibility` (Ledger) + `LedgerVisibilityPolicy` (do StockTake triển khai) lọc kết quả truy vấn; query của nhân viên trả DTO không có trường nhạy cảm (`CountSheetView`) | nhân viên chỉ thấy đề xuất của mình và dòng điều chỉnh của đợt đã chốt | Không: lọc ở truy vấn, không ở giao diện |
| 5. Giao diện | cùng `Authorizer::can` quyết định ẩn nút và `canAccess()` của trang (menu không hiện, URL trực tiếp trả 403) | | Có thể, nhưng lớp 1 vẫn chặn |
| 6. Lớp mạng | middleware `EnsureAdminHasTwoFactor`, `EnsureUserIsActive`, throttle đăng nhập, `SecureHeaders` | | Không |

### 5.4 Luật "không tự duyệt" và "khoá"

1. **Không tự duyệt**: `AdjustmentProposal::approve(Actor $approver, Instant $at)` ném `ErrorCode::CannotApproveOwnProposal` khi `$approver->id->equals($this->proposedBy)`. Không có tham số bỏ qua và không có quyền nào đảo được. Khi demo đóng vai (impersonation), so sánh dùng id của người **đang đóng vai**, không phải người thật đứng sau, để demo `admin` và `admin2` hoạt động đúng như hai người (quyết định 1).
2. **Khoá ngày** (mục 6.4): nhân viên không bao giờ gỡ được khoá; chỉ `fulfilment.day.reopen` + lý do + step-up. Ghi sổ sau chốt: chỉ `ledger.entries.post_after_close` + lý do, dòng mang cờ `posted_after_close`.
3. **Khoá tài khoản**: không khoá chính mình, không khoá hay gỡ vai Admin hoạt động cuối cùng (`LastAdminPolicy`), mở khoá đòi lý do, khoá thu hồi mọi phiên (`SessionRevoker` nghe `UserLocked`), người bị khoá không đăng nhập được kể cả với mật khẩu đúng.
4. **Đếm mù**: người không có `stocktake.variance.view` không bao giờ nhận được tồn sổ, chênh hay số của người khác (mục 5.3 lớp 4; `INV-STK-5`, `INV-LED-15`).

---

## 6. Audit, sổ kho append-only, khoá ngày, idempotency, đồng thời, giao dịch

### 6.1 Chuỗi middleware của command bus (thứ tự cố định)

| # | Middleware | Việc |
|---|---|---|
| 1 | `RequestContext` | gán `request_id`, `correlation_id` (ULID), IP, user agent băm |
| 2 | `AuthorizationMiddleware` | `#[RequiresPermission]` / `#[PublicUseCase]` |
| 3 | `StepUpMiddleware` | `#[RequiresStepUp]` |
| 4 | `IdempotencyMiddleware` | `#[Idempotent]` hoặc command có `IdempotencyKey`: `begin(scope=FQCN+actor, key, hash)`; đã xong thì trả kết quả cũ; đang chạy thì `409` thân thiện |
| 5 | `TransactionMiddleware` | `UnitOfWork::run`, thử lại tối đa 3 lần với deadlock/`SQLITE_BUSY`/`ConcurrencyConflict` (command không idempotent về bản chất thì không thử lại) |
| 6 | `BusinessDayMiddleware` | nếu command `implements ConcernsBusinessDate`: `BusinessDayLock::admit(ngày, $authorizer->can(afterClosePermission), $lyDoSauChot)` **trong** giao dịch |
| 7 | handler | gọi aggregate, repository, `AuditRecorder`, `LedgerPosting`... |
| 8 | `DomainEventMiddleware` | gom sự kiện từ các aggregate đã `save` (repository đăng ký vào `EventCollector`); gọi người nghe đồng bộ **trong** giao dịch; ghi `Outbox` cho người nghe bất đồng bộ; `afterCommit` đẩy việc ra |
| 9 | `AuditCompletenessMiddleware` (chỉ `APP_ENV=testing/local`) | nếu repository đã `save` mà handler không gọi `AuditRecorder` và command không có `#[NotAudited]` thì ném lỗi, để test bắt sớm |

Truy vấn đi qua `QueryBus` với chuỗi ngắn: `RequestContext`, `AuthorizationMiddleware`, `ReadOnlyGuard` (đặt kết nối ở chế độ chỉ đọc khi có thể; test kiểm không có `INSERT/UPDATE`).

### 6.2 Chiến lược audit (ai, lúc nào, đối tượng, trường, cũ, mới, lý do)

| Câu hỏi | Cơ chế |
|---|---|
| Ai | `Actor` ảnh chụp lúc ghi: id, username, tên hiển thị, vai, `impersonated_by`, IP, `request_id`. Tên được chụp để lịch sử không đổi khi đổi tên người |
| Lúc nào | `occurred_at` từ `Clock` (UTC) + `business_date`; demo dùng `DemoClock` nên giờ mẫu khớp ngày 27/11 |
| Đối tượng | `subject_type` (ví dụ `LedgerEntry`, `PrintSession`, `Product`), `subject_id`, `subject_label` (mã đọc được như `2711-P1`) |
| Trường, cũ, mới | handler lấy `$before = $aggregate->auditSnapshot()`, thao tác, `$after = $aggregate->auditSnapshot()`, `AuditDiff::between($before, $after)` cho ra `AuditChange[]`; một lần sửa nhiều trường dùng chung `change_set_id` và mỗi trường một dòng. Aggregate triển khai `Auditable { auditType(); auditLabel(); auditSnapshot(): array }`; thuộc tính nhạy cảm không đưa vào snapshot hoặc ghi `***` |
| Lý do | `Reason` là tham số **bắt buộc theo kiểu** trong command nào cần lý do (sửa danh mục, huỷ xác nhận, mở khoá, khoá tài khoản, từ chối, ghi sau chốt, huỷ dòng, chênh lệch). Không thể gọi mà quên lý do |
| Cùng giao dịch | `DbAuditRecorder` ghi vào `audit_entries` bằng chính kết nối của giao dịch: rollback thì audit cũng mất, commit thì cả hai có (`INV-AUD-3`) |
| Chống sửa lén | `row_hash = sha256(canonical_json(row không gồm row_hash) || prev_hash)`; chèn tuần tự bằng `seq`, khoá khi tính hash (PostgreSQL: `pg_advisory_xact_lock`, SQLite: khoá ghi của giao dịch). `CheckpointAuditChain` (hằng ngày, scheduler) lưu đầu chuỗi kèm HMAC bằng `APP_KEY`. `VerifyAuditChain` duyệt lại từ checkpoint gần nhất. Trigger cấm UPDATE/DELETE |
| Sự kiện bảo mật | `category=security`: đăng nhập thành công/thất bại, khoá tự động, 2FA bật/gỡ/thất bại, step-up, từ chối quyền, đổi vai, impersonation. Hiển thị ở tab "Bảo mật" của Lịch sử sửa |
| Giữ lâu | không xoá; về sau chia partition theo tháng trên PostgreSQL (đã nhắc ở mục rủi ro) |
| Dữ liệu nhạy cảm | `old/new` của mật khẩu, secret TOTP, mã khôi phục luôn `***`; log ứng dụng có bộ che (`RedactingProcessor`) |

### 6.3 Sổ kho append-only

Ba lớp phòng thủ, mỗi lớp có test riêng:

1. **Domain**: `LedgerEntry` không có setter hay phương thức đổi; `LedgerEntryRepository` chỉ có `append`, `find*` (test kiến trúc cấm các tên `update`, `delete`, `remove`, `save` trên interface này).
2. **Cơ sở dữ liệu**: trigger `BEFORE UPDATE`/`BEFORE DELETE` trên `ledger_entries`; migration test chạy `UPDATE`/`DELETE` thô và mong đợi lỗi; thêm `UQ(reverses_entry_id)` và `UQ(source_type, source_id, source_line)`.
3. **Quy trình sửa sai**: dòng đảo (`ReversalFactory`) rồi dòng mới nếu cần; đề xuất điều chỉnh cho chênh kiểm kho; dòng "ghi sau chốt" luôn gắn cờ và lý do. Không có đường nào khác.

Tồn kho luôn là hàm của sổ: `stockOf(product, at)` (xem 4.2). **Không có bảng số dư**, nên không có số dư lệch với sổ. Hiệu năng: chỉ mục `(product_key, effective_at)`, khoảng 14 sản phẩm, cỡ dữ liệu nhỏ; nếu sau này chậm, thêm bảng chụp số dư tháng được dựng lại từ sổ (có thể vứt đi, không phải nguồn sự thật).

### 6.4 Chiến lược khoá ngày

| Điểm | Thiết kế |
|---|---|
| Dữ liệu | `fulfilment_business_days` (một dòng mỗi ngày, tạo lười) + `fulfilment_day_lock_events` (chỉ thêm: chốt, mở khoá, ai, lúc nào, lý do) |
| Thực thi | `BusinessDayMiddleware` (bước 6) cho mọi command `ConcernsBusinessDate`. Danh sách bắt buộc đánh dấu (test kiến trúc): mọi command của Fulfilment (trừ `CloseDay`/`ReopenDay` tự xử lý và `SimulateSkillSend`), `PostLedgerEntry`, `PostAreaTransfer`, `CompleteOneEndedTransfer`, và mọi `PostFromSource` qua `LedgerPosting`. Lệnh chuyển trạng thái vận đơn (bàn giao, hoàn) tính theo **ngày hôm nay của đồng hồ**, không theo ngày in của mã |
| Thuật toán `admit()` | (1) `SELECT` hoặc tạo dòng ngày; (2) nếu `Closed`: nếu `mayWriteAfterClose` và có lý do thì cho phép với `afterClose=true`, ngược lại ném `DayClosed` (thông báo tiếng Việt nêu ai chốt lúc nào); (3) nếu `Open`: `UPDATE ... SET lock_version = lock_version + 1 WHERE business_date = ? AND status = 'open'`, mong đợi 1 dòng, thất bại nghĩa là có người vừa chốt xen giữa nên giao dịch này huỷ |
| Tuần tự hoá với `CloseDay` | `CloseDay` làm `UPDATE ... SET status='closed' WHERE status='open'` trong giao dịch; PostgreSQL khoá dòng, giao dịch ghi và giao dịch chốt không thể đan xen; SQLite tuần tự theo khoá ghi toàn CSDL. Cách này **không cần** khoá advisory hay `SELECT FOR UPDATE` đặc thù từng CSDL |
| Nhân viên | luôn bị từ chối trên ngày chốt (`mayWriteAfterClose=false`) |
| Admin | chỉ **ghi dòng sổ kho mới** khi có quyền `ledger.entries.post_after_close` và kèm lý do; các thao tác khác (xác nhận, dán mã, đối chiếu) vẫn bị chặn: muốn sửa phải `ReopenDay` có lý do, thao tác, rồi `CloseDay` lại. Mọi bước ghi audit |
| Bất biến | `INV-FUL-9`, `INV-FUL-10`, `INV-LED-8` |

### 6.5 Idempotency

| Tình huống | Chống trùng bằng |
|---|---|
| Bấm "Xác nhận" hai lần, hai tab | trạng thái `PrintSession` + `UQ(source_type, source_id, source_line)` ở `ledger_entries` (tầng dữ liệu, `INV-LED-5`) + khoá `IdempotencyKey` của form |
| Skill gửi lại cùng payload | `UQ(session_id, payload_hash)`; mã phiếu trùng cùng nội dung thì no-op, khác nội dung thì báo lệch |
| Nạp lại cùng file Excel | `UQ(business_date, file_hash)` |
| Dán lại danh sách mã | `UQ(tracking_code)`; kết quả liệt kê mã trùng thay vì lỗi |
| Quét kiện về trùng | `UQ(tracking_code)` ở `returns_parcels`, chỉ ra dòng cũ |
| Kiểm hàng hai lần cùng kiện | `UQ(parcel_id)` ở `returns_inspection_parcels` + nguồn sổ `return_inspection/KH…/sp` |
| Duyệt đề xuất hai lần | máy trạng thái + `UQ(resulting_entry_id)` + phiên bản |
| Nộp khu hai lần cùng lúc | `UQ(round_id, area_code, attempt_no)`; bên thua tính lại `attempt_no` rồi lưu (không mất dữ liệu) |
| Mọi form ghi | `IdempotencyKey` UUID sinh khi dựng form, lưu `shared_idempotency_keys` (hết hạn sau 24 giờ) |

### 6.6 Đồng thời (concurrency)

| Cơ chế | Dùng ở |
|---|---|
| Khoá lạc quan `version` | mọi aggregate sửa được: User, Role, Product, Combo, PrintSession, Shipment, BusinessDay, StockTakeRound, ReturnParcel, ComplaintCase, AdjustmentProposal. Vi phạm: `ConcurrencyConflict` → thông báo "Dữ liệu vừa được người khác thay đổi, tải lại" |
| Chỉ mục duy nhất làm trọng tài | một đợt kiểm mở, một mốc hoạt động, mã vận đơn, mã phiếu, nguồn sổ (xem 6.5) |
| Hàng khoá ghi tường minh | `fulfilment_business_days` (6.4), `shared_sequences`, tiêu đề chuỗi audit |
| Thử lại | `TransactionMiddleware`: tối đa 3 lần, lùi ngẫu nhiên 20 đến 120 ms, chỉ cho command khai `#[Idempotent]` hoặc có khoá tự nhiên |
| Đọc nhất quán | báo cáo và bảng chênh đọc trong một giao dịch đọc (`REPEATABLE READ` trên PostgreSQL cho truy vấn báo cáo; SQLite snapshot mặc định) để ba con số trên một màn hình cùng một thời điểm |
| Giao diện | Livewire gửi kèm `version` khi mở form sửa; mất đồng bộ thì báo thay vì ghi đè |

### 6.7 Giao dịch

- **Ranh giới = một command**. Mọi tác động (aggregate, sổ kho, audit, outbox) trong một giao dịch CSDL.
- **Quy tắc "một aggregate mỗi giao dịch" được áp dụng ở mức module**: command ghi tối đa một aggregate của module mình, hệ quả ở module khác đi qua `Contracts` đồng bộ trong **cùng giao dịch** (modular monolith, một CSDL nên được phép) hoặc qua sự kiện. Ngoại lệ có chủ đích và được ghi nhận: `ConfirmPrintSession` ghi `PrintSession`, tạo các `SupplementaryExport` đi kèm và nhiều `LedgerEntry`; `InspectParcels` ghi `Inspection`, các `ReturnParcel`, có thể `ComplaintCase`, và dòng sổ. Cả hai là điều phối ở Application, không phải aggregate gọi aggregate.
- Gọi `Contracts` từ module khác **không** mở giao dịch mới (`UnitOfWork::run` lồng nhau tham gia giao dịch hiện có); lỗi ở bên gọi hay bên bị gọi đều rollback toàn bộ.
- Người nghe sự kiện bất đồng bộ chạy sau commit (`outbox:dispatch` mỗi phút ở production, `QUEUE_CONNECTION=sync` ở test để xác định), mỗi người nghe idempotent theo `event_id`.

### 6.8 Gia cố bảo mật (chị khách đòi bảo mật mạnh)

| Hạng mục | Quyết định |
|---|---|
| Mật khẩu | argon2id (`HASH_DRIVER=argon2id`), tối thiểu 12 ký tự, lịch sử 5, không có đặt lại qua email (tránh kênh phụ); Admin đặt lại và bắt đổi |
| 2FA | TOTP bắt buộc cho vai `admin` (cấu hình `sf.security.require_2fa_roles`), tuỳ chọn có nhắc cho vai khác; mã khôi phục băm; chống phát lại bằng `last_used_step` |
| Phiên | cookie `Secure`, `HttpOnly`, `SameSite=Lax`, `session.regenerate` sau đăng nhập và sau step-up, hết hạn nhàn rỗi 30 phút (Admin 15), tuyệt đối 12 giờ, đăng xuất thu hồi |
| Brute force | RateLimiter 5 lần/phút theo IP + username, khoá tài khoản tự động 15 phút sau 5 lần sai, thông báo lỗi chung không lộ tài khoản có tồn tại |
| Header | `SecureHeaders` middleware: CSP (không `unsafe-inline` cho script ngoài phần Livewire/Filament yêu cầu, kiểm bằng nonce), HSTS, `X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy` |
| Dữ liệu | không lưu dữ liệu cá nhân khách ở bất kỳ bảng nào (test kiến trúc quét tên cột và thuộc tính); upload Excel kiểm loại/dung lượng/hash, lưu ngoài thư mục công khai, không thực thi nội dung |
| CSDL | tài khoản ứng dụng ở production không có quyền DDL (migration chạy bằng tài khoản riêng); trigger chỉ thêm; sao lưu `pg_dump` hằng đêm mã hoá, kiểm khôi phục định kỳ |
| Bí mật | chỉ qua biến môi trường/secret store; `APP_DEBUG=false` ở production (kiểm bằng `HealthCheck`) |
| Tính năng demo | `sf.demo.enabled=false` mặc định; nếu bật cùng `APP_ENV=production` thì ứng dụng **từ chối khởi động** (`DemoGuard` trong `SharedKernelServiceProvider::boot`); impersonation, reset, simulate đều cần quyền + step-up + ghi audit |
| Chuỗi cung ứng | CI chạy `composer audit` và kiểm giấy phép, khoá phiên bản trong `composer.lock`; không thêm gói mới khi chưa được duyệt (không `composer require` trong WP nào của kế hoạch này) |
| Quan sát | log JSON có `request_id`, `actor_id`, không chứa mật khẩu/secret; `/health/ready` tối giản |

---

## 7. Cấu trúc thư mục, namespace, nạp module

### 7.1 Cây thư mục (trong `src/`, nằm hoàn toàn dưới gốc PSR-4 `App\` sẵn có, không đổi `composer.json`)

```
src/
├─ app/
│  ├─ Modules/
│  │  ├─ ModulesServiceProvider.php        # tự đăng ký các module (mục 7.3)
│  │  ├─ ModuleRegistry.php                # danh sách module, tầng, plugin Filament
│  │  ├─ SharedKernel/
│  │  │  ├─ Domain/{ValueObject,Event,Exception,Model}/
│  │  │  ├─ Application/{Port,Attribute,Bus}/
│  │  │  ├─ Infrastructure/{Bus,Persistence,Clock,Demo,Sql,Security}/
│  │  │  ├─ Presentation/{Filament,View}/
│  │  │  ├─ Database/Migrations/
│  │  │  ├─ Resources/{lang/vi,views}/
│  │  │  ├─ Testing/                       # FakeClock, InMemory*, ObjectMother dùng chung
│  │  │  └─ SharedKernelServiceProvider.php
│  │  └─ <Module>/                          # Identity, Catalog, Audit, Ledger, Fulfilment, Returns, StockTake, Reporting
│  │     ├─ Domain/
│  │     │  ├─ Model/                        # aggregate, entity
│  │     │  ├─ ValueObject/
│  │     │  ├─ Event/                        # sự kiện nội bộ module
│  │     │  ├─ Repository/                   # interface repository (chỉ aggregate root)
│  │     │  ├─ Service/                      # domain service thuần
│  │     │  └─ Exception/<Module>Error.php   # enum ErrorCode
│  │     ├─ Application/
│  │     │  ├─ Command/                      # XCommand + XHandler cạnh nhau
│  │     │  ├─ Query/                        # XQuery + XHandler, DTO kết quả
│  │     │  ├─ Port/                         # cổng ra (ProductLookup, ShipmentPort...), cổng đọc
│  │     │  └─ Security/<Module>Permissions.php   # implements PermissionProvider
│  │     ├─ Contracts/                       # CÔNG KHAI: interface, DTO, Event, Extension
│  │     ├─ Infrastructure/
│  │     │  ├─ Persistence/{Eloquent,Mapper,Reader}/   # *Record, repository thật, SqlReader
│  │     │  ├─ Acl/                          # adapter gọi Contracts của module khác, listener sự kiện ngoài
│  │     │  ├─ Contract/                     # cài đặt Contracts của chính module
│  │     │  └─ Service/                      # SpreadsheetReader, TOTP, ...
│  │     ├─ Presentation/
│  │     │  ├─ Filament/{Pages,Widgets,Resources,Clusters}/
│  │     │  ├─ Livewire/                     # component nhúng được (alias <module>.<ten>)
│  │     │  ├─ Http/{Controllers,Middleware}/
│  │     │  └─ <Module>FilamentPlugin.php
│  │     ├─ Database/
│  │     │  ├─ Migrations/                   # chỉ bảng của module (tiền tố module)
│  │     │  ├─ Seeders/                      # <Module>DemoSeeder implements DemoSeederStep
│  │     │  └─ Factories/                    # nếu cần cho test
│  │     ├─ Resources/{lang/vi,views}/
│  │     ├─ Testing/                         # InMemory repository + fake Contracts của module
│  │     └─ <Module>ServiceProvider.php
│  ├─ Providers/                              # AppServiceProvider, Filament/AdminPanelProvider (chỉ ráp plugin)
│  ├─ Models/User.php                         # XOÁ khi WP-IDENTITY xong (thay bằng UserRecord)
│  └─ Support/                                # BẢN NHÁP CŨ (Kho, DuLieuMau, VaiTro): đóng băng, xoá ở WP-Z
├─ bootstrap/providers.php                    # AppServiceProvider, ModulesServiceProvider, AdminPanelProvider
├─ config/{sf.php, modules.php}               # cờ demo/bảo mật; danh sách module + thứ tự tầng
├─ database/{migrations/ (cốt lõi Laravel: sessions, cache, jobs), seeders/DatabaseSeeder.php}
├─ lang/vi/{validation.php, auth.php, pagination.php, passwords.php}   # quyết định 20
├─ resources/{css,js}/                        # theme Filament dùng chung (WP-UI)
└─ tests/
   ├─ Unit/Modules/<Module>/Domain|Application/   # PHPUnit thuần, KHÔNG nạp Laravel
   ├─ Feature/Modules/<Module>/                   # nạp Laravel + CSDL
   ├─ Feature/Cross/                              # kịch bản nhiều module (Xác nhận P1 → tồn đổi)
   ├─ Architecture/                               # test kiến trúc (mục 8)
   └─ Support/                                    # ModuleGraph, SourceIndex, TestClock, Scenario builders
```

Quy ước nạp lớp: PSR-4 của `App\` ánh xạ `app/` nên `App\Modules\Ledger\Domain\Model\LedgerEntry` ở `app/Modules/Ledger/Domain/Model/LedgerEntry.php`. Migration dùng lớp ẩn danh (`return new class extends Migration`) nên không cần namespace; seeder trong module có namespace `App\Modules\<Module>\Database\Seeders`.

### 7.2 Đặt tên

| Loại | Quy tắc | Ví dụ |
|---|---|---|
| Aggregate root, entity | danh từ miền, `final class` | `PrintSession`, `LedgerEntry` |
| Value object | `final readonly class` | `ProductKey`, `Reason` |
| Domain event | quá khứ, `final readonly class implements DomainEvent` | `PrintSessionConfirmed` |
| Repository interface | `<Aggregate>Repository` ở `Domain\Repository` | `ShipmentRepository` |
| Repository thật | `Eloquent<Aggregate>Repository` ở `Infrastructure\Persistence` | `EloquentShipmentRepository` |
| Bản ghi Eloquent | `<Bảng>Record` (không bao giờ ra khỏi Infrastructure) | `LedgerEntryRecord` |
| Command / Query | động từ + đối tượng; handler cùng thư mục | `ConfirmPrintSession` / `ConfirmPrintSessionHandler` |
| Cổng ra | tên theo nhu cầu của module | `ProductLookup`, `StockPostingPort` |
| Adapter ACL | `<Tên cổng>Adapter` ở `Infrastructure\Acl` | `CatalogProductLookupAdapter` |
| Lỗi | `enum <Module>Error: string implements ErrorCode` | `LedgerError::DayClosed` |
| Khoá dịch | `<module>::errors.<snake>` , `<module>::ui.<...>` | `ledger::errors.day_closed` |

### 7.3 Provider module và tự đăng ký

1. `config/modules.php` liệt kê module theo thứ tự tầng (nguồn duy nhất của thứ tự khởi động). Test kiến trúc kiểm danh sách này khớp thư mục `app/Modules/*` và khớp `ModuleGraph::ALLOWED` (không có phụ thuộc "đi lên").
2. `bootstrap/providers.php` chỉ thêm `App\Modules\ModulesServiceProvider`. Provider này đọc `config/modules.php`, đăng ký `{Module}ServiceProvider` theo thứ tự, và ở production đọc bản tạo sẵn `bootstrap/cache/modules.php` (lệnh `sf:modules:cache`) để khỏi quét đĩa.
3. Mỗi `{Module}ServiceProvider` (kế thừa `ModuleServiceProvider` của SharedKernel) làm đúng các việc sau trong `register()`/`boot()`:
   - bind interface repository và cổng ra sang cài đặt Eloquent/ACL; bind `Contracts` sang `Infrastructure\Contract\*`;
   - đăng ký command/query handler vào bus theo quy ước tên (không cần bản đồ thủ công);
   - `loadMigrationsFrom(__DIR__.'/Database/Migrations')`, `loadTranslationsFrom(__DIR__.'/Resources/lang', '<module>')`, `loadViewsFrom(__DIR__.'/Resources/views', '<module>')`;
   - gắn nhãn container `sf.permissions` (`<Module>Permissions`), `sf.today` (`TodayContributor`), `sf.health`, `sf.demo_steps` (seeder demo), `sf.soft_references`;
   - đăng ký người nghe sự kiện (`Event::listen`) cho sự kiện của module khác chỉ qua lớp `Infrastructure\Acl\Listener\*`;
   - đăng ký component Livewire với alias `<module>.<ten-component>` (`Livewire::component`).
4. Thứ tự `register` theo tầng để binding của tầng thấp có sẵn; `boot` chạy sau cùng nên ACL có thể giải interface của module khác.

### 7.4 Filament: một panel duy nhất, mỗi module cắm một plugin

```php
// app/Providers/Filament/AdminPanelProvider.php (rút gọn)
return $panel->default()->id('admin')->path('admin')
    ->brandName('StockForest')
    ->colors(['primary' => Color::Amber])
    ->navigationGroups(['Đơn hàng', 'Kho và kiểm kho', 'Quản trị'])
    ->plugins(ModuleRegistry::filamentPlugins())      // IdentityFilamentPlugin, CatalogFilamentPlugin, ...
    ->middleware([/* Laravel mặc định + SecureHeaders */])
    ->authMiddleware([Authenticate::class, EnsureUserIsActive::class, EnsureAdminHasTwoFactor::class]);

// app/Modules/Ledger/Presentation/LedgerFilamentPlugin.php
final class LedgerFilamentPlugin implements \Filament\Contracts\Plugin
{
    public function getId(): string { return 'ledger'; }
    public function register(Panel $panel): void
    {
        $panel->discoverPages(in: __DIR__.'/Filament/Pages', for: 'App\\Modules\\Ledger\\Presentation\\Filament\\Pages')
              ->discoverWidgets(in: __DIR__.'/Filament/Widgets', for: 'App\\Modules\\Ledger\\Presentation\\Filament\\Widgets')
              ->discoverResources(in: __DIR__.'/Filament/Resources', for: 'App\\Modules\\Ledger\\Presentation\\Filament\\Resources');
    }
    public function boot(Panel $panel): void {}
}
```

- Chỉ `IdentityFilamentPlugin` chạm cấu hình xác thực của panel (`->login()`, `->profile()`, `->authGuard()`, `->multiFactorAuthentication()`, phương thức đã xác minh có trong `vendor/filament/filament/src/Panel/Concerns/HasAuth.php`).
- Mỗi trang đặt `protected static ?string $navigationGroup`, `$navigationSort`, `$navigationIcon` và `canAccess()` dựa trên `Authorizer::can(Permission)`. Nhãn menu lấy từ dịch của module.
- Trang không bao giờ đụng Eloquent hay repository: chỉ `CommandBus`/`QueryBus` của module mình, và `Contracts` (đọc) của module khác. Trang bắt `DomainException` bằng trait `HandlesDomainErrors`.
- **Nhúng giao diện chéo module bằng alias Livewire, không import PHP**: trang Returns dùng `<livewire:fulfilment.handover-scanner />`. Alias là chuỗi nên không tạo phụ thuộc mã nguồn; alias được liệt kê trong `Fulfilment\Contracts\UiExtensions` (hằng số) coi như một phần hợp đồng.

---

## 8. Quy tắc phân lớp và kiểm tra tự động bằng PHPUnit (không cần gói composer)

### 8.1 Quy tắc

| # | Quy tắc | Phạm vi |
|---|---|---|
| L1 | `Domain/` và `Contracts/` không `use` hay dùng FQCN thuộc `Illuminate\`, `Filament\`, `Livewire\`, `Carbon\`, `Symfony\`, `Psr\Log`, `App\Models`, hay `App\Support` (nháp cũ). Chỉ PHP chuẩn + `SharedKernel\Domain` + chính module | mọi module |
| L2 | `Application/` không dùng Illuminate/Filament/Livewire/Carbon; chỉ `Domain` của mình, `SharedKernel\{Domain,Application}`, và cổng của mình | mọi module |
| L3 | `Domain/` không dùng `Application\`, `Infrastructure\`, `Presentation\` của bất kỳ module nào | |
| L4 | `Application/` không dùng `Infrastructure\`, `Presentation\` | |
| L5 | Module X chỉ được import `App\Modules\Y\...` khi: Y = `SharedKernel` (chỉ `Domain`, `Application`), hoặc Y ∈ `ModuleGraph::ALLOWED[X]` **và** namespace con là `Contracts\...` **và** file nguồn nằm ở `Infrastructure\Acl\`, `Infrastructure\Contract\` hoặc `Presentation\` của X. `Testing/` được dùng bản giả của Contracts | |
| L6 | Đồ thị phụ thuộc thực (suy từ mã nguồn) là con của `ModuleGraph::ALLOWED` và không có chu trình (Tarjan) | |
| L7 | Không dùng hàm toàn cục/trạng thái ẩn trong `Domain/` và `Application/`: `now(`, `today(`, `date(`, `time(`, `strtotime(`, `rand(`, `mt_rand(`, `random_int(`, `uniqid(`, `app(`, `auth(`, `config(`, `request(`, `session(`, `cache(`, `logger(`, `env(`, `DB::`, `Auth::`, `Cache::`, `new DateTime`/`new DateTimeImmutable` không tham số, `static` property có thể đổi | |
| L8 | `Presentation/` không dùng `Domain\Repository`, `Infrastructure\Persistence`, `*Record`; chỉ `Application\Command/Query`, `Contracts` | |
| L9 | Aggregate/Entity/VO/Event là `final` (hoặc `abstract` nếu cơ sở); VO và Event và DTO `readonly`; tên Event kết thúc bằng thì quá khứ (kiểm bằng danh sách hậu tố được phép `ed`, `Undone`, `Flagged`, `Locked`...) và `implements DomainEvent` | |
| L10 | Mỗi interface trong `Domain\Repository` có đúng một aggregate root, tên `…Repository`, và có cài đặt trong `Infrastructure\Persistence`; không có repository cho thực thể con | |
| L11 | Mỗi `…Command` có `#[RequiresPermission]` hoặc `#[PublicUseCase]`; mỗi command ghi có `AuditRecorder` trong constructor của handler hoặc `#[NotAudited]`; command đụng ngày nghiệp vụ `implements ConcernsBusinessDate` hoặc có `#[NotDateBound]`; mọi `…Handler` có đúng một command/query tương ứng | |
| L12 | Migration: tên bảng có tiền tố module; mọi `foreign`/`constrained`/`references` chỉ trỏ tới bảng cùng tiền tố; không có cột có tên trong danh sách cấm riêng tư (`customer_name`, `buyer_name`, `phone`, `address`, `email` của khách...); bảng chỉ thêm có gọi `AppendOnlyGuard::install` | |
| L13 | Mọi `ErrorCode` có khoá dịch trong `lang/vi` của module; mọi khoá `__()` dùng trong `Presentation` tồn tại; mọi `attribute` trong `validation.php` đủ | |
| L14 | `tests/Unit/Modules/*/Domain` và `Application` không extend `Tests\TestCase` (chạy mà không nạp Laravel) | |
| L15 | `App\Modules` không import `App\Support\Kho\*` (nháp cũ); khi WP-Z xong thư mục này bị xoá và test chuyển thành "thư mục không còn tồn tại" | |
| L16 | Dữ liệu mẫu: `Database/Seeders` không dùng `rand`, `faker`, `fake(`, `Str::random`, `now(`, `Carbon::now`; chỉ `DeterministicIds` và `DemoClock` | |
| L17 | `CountSheetView` và mọi DTO trong `StockTake\Application\Query\CountSheet*` không có thuộc tính tên khớp `/book|ton_so|variance|chenh|expected/i` (bảo vệ đếm mù tại mức kiểu) | |
| L18 | Định danh trong code là tiếng Anh ASCII, không dấu; cấm các từ nháp cũ (`SoCai`, `PhienIn`, `VanDon`, `DotKiem`, `HoanHang`, `DoiChieu`, `ChotNgay`, `KhoTam`, `DeXuat`...) trong `app/Modules`; chuỗi hiển thị chỉ nằm trong `lang/vi` | mọi module |

### 8.2 Cách cài đặt (token scanning, không gói)

```php
// tests/Support/SourceIndex.php: xây một lần cho cả bộ test (static cache)
final class SourceIndex
{
    /** @return list<SourceFile> mọi .php dưới app/Modules */
    public static function files(): array { /* RecursiveDirectoryIterator + token_get_all */ }
}
final readonly class SourceFile
{
    public function __construct(
        public string $path, public string $module, public string $layer,     // Domain|Application|Contracts|Infrastructure|Presentation|Testing|Database
        public string $namespace, public ?string $class, public array $imports, // FQCN từ câu lệnh use (kể cả group use và alias)
        public array $referencedNames,                                           // FQCN trong thân (T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED)
        public array $calledFunctions, public array $staticCalls, public array $attributes,
    ) {}
}
```

Phân tích dựa trên token PHP 8 (`T_NAME_QUALIFIED`, `T_NAME_FULLY_QUALIFIED` đã gom tên có namespace thành một token nên phép quét ngắn gọn và chính xác): lấy `namespace`, các `use`, các lệnh gọi hàm (`T_STRING` theo sau là `(` và không phải sau `->`/`::`/`function`), gọi tĩnh (`T_STRING` + `T_DOUBLE_COLON`). Các test:

| Tệp test | Kiểm |
|---|---|
| `tests/Architecture/LayerDependencyTest.php` | L1 đến L4, L8 |
| `tests/Architecture/ModuleBoundaryTest.php` | L5, L6, L15 (đồ thị thực và chu trình), danh sách trong `config/modules.php` |
| `tests/Architecture/PurityTest.php` | L7 (hàm và gọi tĩnh bị cấm), `final`/`readonly` (L9) bằng reflection |
| `tests/Architecture/CommandConventionTest.php` | L11 bằng reflection trên attribute và constructor handler |
| `tests/Architecture/RepositoryConventionTest.php` | L10, không có `update`/`delete` trên `LedgerEntryRepository` |
| `tests/Architecture/EventConventionTest.php` | L9 phần Event, sự kiện nằm đúng thư mục (`Contracts\Event` nếu có người nghe ngoài module) |
| `tests/Architecture/MigrationConventionTest.php` | L12: quét token trong `Database/Migrations` |
| `tests/Architecture/TranslationCoverageTest.php` | L13 |
| `tests/Architecture/PrivacyByDesignTest.php` | L12 phần cột cấm + thuộc tính DTO/aggregate có tên cấm, và L17 |
| `tests/Architecture/DemoSeederDeterminismTest.php` | L16 |
| `tests/Architecture/TestIsolationTest.php` | L14 |
| `tests/Architecture/IdentifierLanguageTest.php` | L18 |
| `tests/Architecture/PermissionCatalogTest.php` | mỗi khoá trong `#[RequiresPermission]` có trong một `PermissionProvider`; mỗi quyền trong catalog được dùng ít nhất một lần (trừ hai quyền "không ai có" khai báo `unused: true`); `defaultGrants` của `admin` phủ hết |

Mỗi test in danh sách vi phạm kèm đường dẫn và dòng để người sửa biết ngay. Chạy nhanh (token scan khoảng vài trăm tệp, dưới 2 giây), nằm trong suite `Architecture` của `phpunit.xml` và chạy đầu tiên trong CI (fail fast).

---

## 9. Bảng truy vết: mỗi quyết định (1 đến 20) và mỗi bất biến trong SPEC.md được bảo đảm thế nào

Quy ước test: `U` = `tests/Unit/Modules/<Module>/…` (thuần PHP, không nạp Laravel), `F` = `tests/Feature/Modules/<Module>/…`, `X` = `tests/Feature/Cross/…`, `A` = `tests/Architecture/…`.

### 9.1 Mười chín quyết định sản phẩm cố định (và quyết định 20)

| # | Quyết định (SPEC) | Cách bảo đảm trong thiết kế | Test chứng minh |
|---|---|---|---|
| 1 | Bốn người dùng mẫu; bộ chuyển người dùng; giữ `vai_tro`; không tự duyệt (so id) | `Identity` seed 4 tài khoản (2 `admin`, 2 `warehouse_staff`). Đăng nhập thật thay cho phiên giả; bộ chuyển trở thành `StartImpersonation` (chỉ demo, có biểu ngữ, audit, cần `identity.demo.impersonate`). Khoá phiên `vai_tro` **bị bỏ có chủ đích** (thay bằng `Authorizer`), đây là điểm khác biệt có lý do với SPEC. `INV-LED-13` so `UserId` của người đang hành động | F `Identity/DemoPersonasTest`, F `Ledger/ApproveAdjustmentTest::admin_cannot_approve_own`, X `ImpersonationApprovalTest` (admin duyệt đề xuất của admin2: được; admin duyệt của chính admin: bị từ chối) |
| 2 | Một công cụ toàn cục "Làm lại dữ liệu mẫu", bỏ nút reset từng trang | `ResetDemoWorld` (SharedKernel) chỉ ở thanh trên cùng, Admin + step-up + xác nhận gõ chữ + `sf.demo.enabled`; `DemoWorldResetter` chạy từng `DemoSeederStep::tables()` theo thứ tự ngược rồi seed lại. Không trang nào có hành động reset | F `SharedKernel/ResetDemoWorldTest`, A `NoPerPageResetTest` (quét Presentation, chỉ SharedKernel được gọi `ResetDemoWorld`), F `DemoGuardTest` (production + demo bật thì khởi động thất bại) |
| 3 | Đồng hồ mẫu 27/11/2026, giờ không lùi | `DemoClock`: `now = max(giờ thật trong ngày VN gắn vào 27/11, sự kiện mẫu muộn nhất + 1 phút)`, lưu `shared_demo_clock`; seeder dùng `travelTo` | U `DemoClockTest::never_earlier_than_latest_event`, F `Demo/ClockRolloverTest` |
| 4 | Xác nhận xuất theo từng phiên, sinh dòng sổ; lý do sang loại sổ; khu A; bỏ `tru_ton=false` | `ExportPlanner` + `SupplementReasonMapper` (Quà→Quà bổ sung; Bù hàng→Bù hàng; Hỏa tốc, Ngoài sàn→Xuất đơn) + `LedgerPosting::post` khu mặc định A; `INV-FUL-2`, `INV-FUL-7`, `INV-FUL-13` | U `Fulfilment/ExportPlannerTest`, U `SupplementReasonMapperTest`, F `Fulfilment/ConfirmPrintSessionTest`, X `ConfirmThenStockTest` |
| 5 | Thêm hàng bổ sung bất kỳ lúc nào khi ngày chưa khoá (cả ở Vận đơn); "Huỷ xác nhận" chỉ Admin, có lý do, đảo dòng, không xoá | `AddSupplementAfterConfirmation` (hai trang cùng gọi), `UndoSessionConfirmation` (`fulfilment.sessions.undo_confirmation` + `Reason` kiểu bắt buộc + step-up) tạo dòng đảo qua `LedgerPosting::reverse`; `INV-FUL-6`, `INV-LED-6` | F `Fulfilment/SupplementAfterConfirmationTest`, F `UndoConfirmationTest` (nhân viên bị từ chối, thiếu lý do không biên dịch/ném, dòng gốc còn nguyên), U `ReversalFactoryTest` |
| 6 | Khoá ngày thực thi trong kho cho mọi ghi liên quan ngày; mở khoá chỉ Admin có lý do; ghi lùi ngày: nhân viên bị từ chối, Admin có lý do + cờ "ghi sau chốt" | `BusinessDayMiddleware` + marker `ConcernsBusinessDate` + `BusinessDayLock` (6.4); danh sách command bắt buộc được test kiến trúc kiểm; `INV-FUL-9/10`, `INV-LED-8` | **F `Cross/DayLockEnforcementTest`**: sinh bằng reflection danh sách mọi command `ConcernsBusinessDate`, chạy từng cái trên ngày đã chốt cho cả hai vai và khẳng định bị từ chối (trừ ghi sổ Admin có lý do), A `CommandConventionTest` |
| 7 | Phiên 27/11 chỉ P1 (94 đơn, 122 chai, 94 mã, nhận 09:30/09:31, chưa xác nhận); nút "Giả lập skill gửi" thêm P2 một lần với JSON xem trước; 26/11 hai phiên đã xác nhận, khớp, đã khoá; chọn ngày | `Fulfilment` demo seeder (mục 10); `SimulateSkillSend` idempotent theo `payloadHash`; `ListSessions(date)` | F `Demo/FridayWorldTest` (đếm 94/122/94, giờ nhận), F `SimulateSkillSendTest` (hai lần chỉ một P2) |
| 8 | Excel dựng sẵn = phiếu hiện có của ngày; kịch bản `lech` ba loại sai; giải thích lệch; "Sửa theo file Excel"; số đơn khớp mã vận đơn theo kênh | `CannedExcelReader` (demo) sau cổng `SpreadsheetReader`; `SlipComparator` thuần; `CorrectSlipFromExcel` (revision cũ giữ trong `fulfilment_slip_revisions`, dòng sổ bù khi đã xác nhận); `INV-FUL-5/11/12` | U `SlipComparatorTest` (ba kiểu sai `EX180465447` u30 7→8, `EX116042921` thiếu, `EXMINHHOA01` thừa), F `CorrectSlipFromExcelTest`, F `OrderCodeMatchTest` (18/18 và 76/76, đỏ khi lệch) |
| 9 | Chuỗi trạng thái mã vận đơn; dán mã: kiểm rồi "Lưu N mã hợp lệ"; mẫu định dạng giả kèm GHN | `Shipment` máy trạng thái (`INV-FUL-8`), `PastedCodeAnalyzer`, `PreviewPastedCodes` rồi `PasteTrackingCodes`, `Carrier` có `GHNVN\d{7}M` | U `ShipmentStageMachineTest`, U `PastedCodeAnalyzerTest`, F `PasteTrackingCodesTest` (mã lưu lại sau tải lại) |
| 10 | Màn Hàng bom/huỷ/hoàn: 3 tab, kiểm hàng theo sản phẩm (đạt/bể/đã dùng/tráo/thiếu), **chỉ đạt sinh sổ**, hồ sơ tự tạo, hạn "còn x ngày", hai vai quét và kiểm, chỉ Admin sửa hồ sơ, không có tab "Đơn gói sai" | module `Returns` (mục 2.7); `INV-RET-1..9`; quyền `returns.parcels.handle` (cả hai vai) và `returns.cases.manage` (Admin); không mô hình hoá "Đơn gói sai" | U `InspectionPolicyTest`, F `Returns/InspectParcelsTest` (+ chai đạt, không dòng nào khác), F `ComplaintOpeningTest`, F `ReturnsPermissionsTest`, A `PrivacyByDesignTest` |
| 11 | Báo cáo tháng (Admin): chọn tháng, 4 tab, mọi số tính từ kho, CSV BOM, lịch sử mẫu 01-25/11 | `Reporting` không lưu số (`INV-REP-1`); `LedgerStatistics`, `ShipmentStatistics`, `ReturnsStatistics`; `ExportMonthlyReportCsv`; seeder lịch sử (mục 10) | F `Reporting/MonthlyReportTest`, X `ReportClosingEqualsStockTest`, F `ExportCsvTest` (BOM `EF BB BF`, UTF-8) |
| 12 | Tab "Tồn kho" chỉ Admin (đếm mù); tồn âm cảnh báo không chặn; không tồn sổ theo khu | `GetStockOverview` + `ledger.stock.view`; `NegativeStockPolicy` (`INV-LED-11`); **không có** cổng đọc tồn theo khu (A `ContractSurfaceTest` khẳng định `StockQuery` không có tham số khu) | F `Ledger/StockOverviewPermissionTest`, U `NegativeStockPolicyTest` |
| 13 | Đếm mù: nhân viên chỉ thấy đề xuất của mình (mọi trạng thái) cộng dòng điều chỉnh đã duyệt của đợt đã chốt; không thấy tồn sổ hay chênh; trang đếm không chứa tồn sổ | `ProposalVisibility`, `LedgerVisibilityPolicy` (StockTake), `CountSheetView` không có trường tồn/chênh (kiểm ở mức kiểu), bản nháp riêng từng người; `INV-STK-5`, `INV-LED-15` | F `Ledger/BlindVisibilityTest`, F `StockTake/CountPageDoesNotContainBookStockTest` (render HTML và tìm mọi số tồn sổ đã biết), A `PrivacyByDesignTest` (L17) |
| 14 | Đợt kiểm: một đợt mở; 25/11 mở sẵn 6 khu nộp khớp tổng + hai vướng; bảng chênh tính từ phiếu nộp; yêu cầu đếm lại; duyệt không đổi ảnh chụp; mở đợt thật; đóng băng khi chốt; điều kiện chốt thật, mỗi điều kiện có liên kết sửa | aggregate `StockTakeRound` (`INV-STK-1..11`); `VarianceCalculator`; `CloseReadiness` dùng `PendingExports` và `AreaMovements::oneEndedTransfers`; điều kiện chốt trả về `ReadinessItem{message, fixRoute}`; không có "giả lập đủ điều kiện" | U `VarianceCalculatorTest`, U `CloseReadinessTest`, F `StockTake/SubmitAreaCountChangesVarianceTest`, F `RecountTest`, X `ApprovalDoesNotChangeSnapshotTest`, F `OpenRoundUniquenessTest` (hai tiến trình cùng mở), F `CloseRoundTest` |
| 15 | Combo: Cặp gội xả = gy+xy; Xả+Oil = xy+oil; Kem ủ+Oil = ku+oil (giả định); Combo 3 chưa rõ thì không tách và cảnh báo; sửa được (Admin) và dùng chung với Đếm kho; Mineoki thuộc khu A | `Catalog.Combo` + `ComboSplitter` + `ComboCatalog::split` (một nguồn cho Đếm kho, bảng chênh); `INV-CAT-4`; seed `confirmed=false` cho hai combo giả định | U `ComboSplitterTest`, F `Catalog/EditComboTest`, F `StockTake/ComboSplitInVarianceTest` |
| 16 | Sản phẩm: sửa, thêm, ngừng dùng (không xoá); mọi màn dùng danh mục; đổi tên hiện ở mọi nơi; cốc `tru_ton=true` | `Product` (`INV-CAT-1..3`), mọi bản ghi lưu `product_key`, tên giải ở lúc hiển thị qua `ProductCatalog`, sự kiện `CatalogChanged` xoá cache | X `RenameVisibleEverywhereTest` (đổi tên rồi mở sổ kho, phiên in, đếm kho, báo cáo), U `ProductTest` |
| 17 | Tài khoản: thêm, sửa, khoá/mở (không chính mình, không Admin cuối); cấp cho bộ chuyển, ô chọn người nhận, bộ lọc lịch sử; ma trận quyền sinh từ một bảng quyền trong code mà kho cũng thực thi | `User` (`INV-IDN-1..9`); `PermissionProvider` của mọi module là nguồn duy nhất cho ma trận (`GetPermissionMatrix`) và cho `AuthorizationMiddleware`; `UserDirectory` | U `UserTest` (`LastAdminPolicy`), F `Identity/PermissionMatrixTest`, A `PermissionCatalogTest` (mọi khoá được thực thi và có trong ma trận) |
| 18 | Lịch sử: mỗi lần ghi log giờ, người, loại đối tượng, đối tượng, trường, cũ, mới, lý do; seed khớp bản ghi | `AuditRecorder` ghi cùng giao dịch, `AuditCompletenessMiddleware` + A `CommandConventionTest` (L11); seed chạy qua use case thật với `DemoClock` nên có audit tương ứng | F `Audit/AuditCoverageTest` (mọi command ghi tạo ít nhất một dòng audit), F `Demo/AuditMatchesSeedTest`, F `AuditChainTest` |
| 19 | Hôm nay: mọi thứ tính từ kho; dòng chi tiết thứ hai luôn hiện | `TodayContributor` từng module (mục 2.9); `TodayItem.detailKey`; không số nào gõ tay | F `Reporting/TodayBoardTest` (đổi dữ liệu thì bảng việc đổi), F mỗi module `TodayContributorTest` |
| 20 | Thông báo kiểm tra hợp lệ bằng tiếng Việt, có tên thuộc tính | `lang/vi/validation.php` (có `attributes`), mỗi module `lang/vi/errors.php` cho `ErrorCode`; `HandlesDomainErrors` dịch; `APP_LOCALE=vi` | A `TranslationCoverageTest`, F `ValidationMessagesAreVietnameseTest` |

### 9.2 Bất biến trong SPEC.md ("Invariants that tests must cover")

| Bất biến SPEC | Bảo đảm | Test |
|---|---|---|
| Xác nhận P1 ghi đúng −122 đơn vị "Xuất đơn" và đổi tồn; hai lần là bất khả | `INV-FUL-1/2`, `INV-LED-5` (khoá duy nhất nguồn), `IdempotencyMiddleware` | X `ConfirmP1Test::writes_exactly_minus_122_and_second_confirm_is_impossible` (cả hai đường: gọi lại command và INSERT thô trùng khoá bị CSDL từ chối) |
| Ngày đã chốt từ chối mọi ghi, cho cả hai vai | `BusinessDayMiddleware` (6.4), `INV-FUL-9`, `INV-LED-8` | X `DayLockEnforcementTest` (sinh theo reflection) |
| Mã dán được lưu bền | `Shipment` lưu trong `fulfilment_shipments`; `PasteTrackingCodes` | F `PasteTrackingCodesTest::codes_survive_reload` |
| Nộp số đếm làm đổi bảng chênh | `VarianceCalculator` đọc `AreaSubmission` mới nhất | F `SubmitAreaCountChangesVarianceTest` |
| Đếm lại hiện cho người được giao và kết quả đổi dòng | `RecountRequest`, `GetCountSheet`/`ListMyRecounts` theo assignee, `INV-STK-8` | F `RecountTest` |
| Duyệt đổi tồn hiện tại nhưng không đổi ảnh chụp tồn sổ của đợt | `StockBaseline` + dòng `Adjustment` đổi `stockOf`; `stocktake_book_snapshot_lines` bất biến (trigger) | X `ApprovalDoesNotChangeSnapshotTest` |
| Đổi tên hiện ở nơi khác | khoá `product_key` + `ProductCatalog` | X `RenameVisibleEverywhereTest` |
| Nhân viên không thấy đề xuất đang chờ của người khác | `ProposalVisibility` ở truy vấn | F `BlindVisibilityTest` |
| HTML trang đếm không chứa tồn sổ | `CountSheetView` không có trường; không có truy vấn tồn nào trong `Presentation\CountPage` (A `LayerDependencyTest`: trang đếm không import `Ledger\Contracts\StockQuery`) | F `CountPageDoesNotContainBookStockTest` |
| Kiểm hàng hoàn chỉ ghi dòng sổ cho chai đạt | `INV-RET-3`, `InspectionPolicy::postingPlan` | F `InspectParcelsTest::only_good_units_create_ledger_lines` |
| Báo cáo: tồn cuối bằng `SoCai::ton` | `INV-REP-2` (`closing` lấy từ `StockQuery`, kèm `ReconciliationCheck`) | X `ReportClosingEqualsStockTest` |
| Không giá trị phiên nào là đối tượng PHP | không còn kho dữ liệu bằng phiên; phiên chỉ giữ id người dùng và mốc step-up (số/chuỗi); không có `KhoTam` | F `SharedKernel/SessionHoldsOnlyScalarsTest` (tuần tự hoá toàn bộ phiên và kiểm kiểu), A `NoLegacyStoreTest` (L15) |

### 9.3 Các điều khác của SPEC

| Điều khoản | Bảo đảm |
|---|---|
| "Không trường tên khách" / bảo mật dữ liệu riêng tư | `INV-RET-7`, L12, L17, test `PrivacyByDesignTest` quét cột migration và thuộc tính |
| Ledger: mốc 25/11 = tồn sổ `kiem2511`, tồn đầu 01/11 tính ngược không âm | seeder `LedgerDemoSeeder` + `HistoryGenerator` khẳng định; test `DemoWorldConsistencyTest::opening_never_negative` |
| Bỏ dòng "Xuất đơn" cũ của 27/11, giữ dòng hàng hoàn 26/11 (+8 u50, +1 oil) khớp kiện mẫu | dữ liệu 27/11 chỉ sinh khi xác nhận; dòng hoàn 26/11 sinh bằng `InspectParcels` thật |
| Giá trị kiểm sau khi xác nhận P1 (oil 964, u50 1941, u30 4295) | **không cứng hoá**: test khẳng định `tồn_sau = tồn_trước − số lượng phiếu` từng sản phẩm và `tồn_trước = mốc + Σ dòng 26/11`; ba con số chỉ in ra để người đọc đối chiếu |
| Lỗi nghiệp vụ tiếng Việt, trang bắt lỗi, hiện thông báo danger rồi dừng | `DomainException` + `HandlesDomainErrors`; một trait cho mọi trang |
| Cấm `composer`, mạng; không cài gói | thiết kế chỉ dùng PHP chuẩn, Laravel, Filament, Livewire đã có; TOTP, phân tích xlsx, hash chain tự viết bằng hàm chuẩn |
| UI tiếng Việt, tài liệu tiếng Việt, định danh code tiếng Anh | A `IdentifierLanguageTest`: định danh ASCII, cấm danh sách từ cũ (`SoCai`, `PhienIn`, `VanDon`, `DotKiem`, `HoanHang`, `DoiChieu`, `ChotNgay`, `KhoTam`...) trong `app/Modules` |

---

## 10. Chiến lược dữ liệu mẫu (để buổi demo thứ Sáu đầy đủ)

### 10.1 Nguyên tắc

1. **Xác định hoàn toàn**: không `rand`, không faker, không `now()`. ID sinh bằng `DeterministicIds::ulid('<loại>', <khoá>)` (băm SHA-1 khoá ra phần ngẫu nhiên của ULID, phần thời gian lấy từ `DemoClock`), nên hai lần seed cho cùng nội dung (`DemoWorldDeterminismTest` so băm dump). Mật khẩu và secret 2FA demo **không nằm trong repo**: đọc từ `DEMO_PASSWORD` và `DEMO_ADMIN_TOTP_SECRET` trong `.env` (seeder từ chối chạy nếu thiếu và `APP_ENV` khác `local`).
2. **Bịa và không dữ liệu khách**: mã phiếu, mã vận đơn, mã hồ sơ, tên shop đều là giá trị bịa. Không đọc `Resources/` ngoài tài liệu phân tích; các con số tổng đã có trong SPEC, `sheets.json`, phân tích (tổng tháng 11, 18/18, 76/76...) chỉ dùng làm đích tính.
3. **Qua use case thật nếu khối lượng nhỏ** (phiên, xác nhận, kiểm hàng, đợt kiểm, đề xuất, tài khoản, danh mục), với `DemoClock::travelTo()` đặt đúng giờ lịch sử: nhờ đó audit, sự kiện, khoá duy nhất, bất biến đều thật. **Nhập khối** chỉ cho lịch sử lớn (dòng sổ 01-25/11, mã vận đơn lịch sử) qua lệnh hệ thống `ImportHistoricalEntries` / `ImportHistoricalShipments` (một dòng audit tổng, đánh dấu `is_history`), và `DemoWorldConsistencyTest` bù lại phần kiểm bất biến mà đường nhập khối bỏ qua.
4. **Mỗi module sở hữu seeder của nó** (`<Module>DemoSeeder implements DemoSeederStep`), `DemoWorldSeeder` chỉ xếp theo `order()` và chạy.
5. **Hai profile** (`config('sf.demo.profile')`): `friday` (mặc định) và `spec`. Khác biệt duy nhất: đợt kiểm 25/11. SPEC quyết định 14 nói 6 khu đã nộp; `DANG_DO.md` bước 3 (làm sau, theo ý người dùng) để E và F trống cho sếp thử đếm trực tiếp. `friday` làm theo `DANG_DO` (A đến D đã nộp, E và F trống, nộp nốt thì tổng khớp phiếu giấy), `spec` seed đủ 6 khu. **Đây là điểm cần chủ dự án chọn**.

### 10.2 `DemoClock`

`now() = max(giờ thật của ngày VN (HH:MM) đặt vào ngày 27/11/2026, sự kiện đã ghi muộn nhất + 1 phút)`, lưu `shared_demo_clock.last_event_at` mỗi lần có ghi; `today() = 27/11/2026`. `travelTo(Instant)` chỉ dùng trong seeder. Test dùng `FakeClock`. Production dùng `SystemClock`, `DemoGuard` cấm bật `DemoClock` khi `APP_ENV=production`.

### 10.3 Thứ tự seed

| `order()` | Module | Nội dung | Cách |
|---|---|---|---|
| 10 | `Identity` | vai trò `admin`, `warehouse_staff` với quyền theo `defaultGrants()`; 4 tài khoản (`admin` bật 2FA bằng secret từ env, `admin2`, `nvkho1`, `nvkho2` chưa bật 2FA) | use case |
| 20 | `Catalog` | 15 sản phẩm (`gy, xy, ku, oil, u50, u30, u10, x120, x40, g330, x330, g100, x100, mineoki, coc`, cốc `deducts_stock=true, counts_in_daily_stats=false`), 4 combo (`goi_xa`, `xa_oil` xác nhận; `kem_u_oil` giả định; `combo_3` chưa rõ thành phần), khu A đến F (Mineoki vào A), 7 đơn vị vận chuyển (có mẫu GHN) | use case |
| 30 | `Ledger` | mốc `2026-11-25 23:59` với tồn sổ `kiem2511`: `u30 4326, u50 1970, x40 1544, x120 1018, g100 2744, x100 1505, gy 468, xy 567, oil 964, x330 0, u10 1488, g330 1914, ku 11995` (mineoki: một số bịa nhỏ). Lịch sử dòng sổ 01 đến 25/11 (`HistoryGenerator`: tách tổng từng sản phẩm của tháng 11 cho từng ngày bằng chia theo trọng số cố định theo thứ trong tuần, phần dư giao theo "largest remainder", Chủ nhật thấp, **không bỏ ngày 22 và 24/11**, kèm nhập hàng và hàng hoàn để tồn đầu 01/11 tính ngược luôn ≥ 0; riêng `g330` có ít nhất 84 xuất trong 19 đến 26/11 như audit đã chỉ ra) | nhập khối |
| 40 | `Fulfilment` (phần 1) | ngày 25/11: một phiếu hàng bổ sung **nháp** lúc 18:41 (chưa xác nhận, chưa chạm sổ). Ngày 26/11: `2611-P1` (3 phiếu `EX126110011..13`) và `2611-P2` (2 phiếu `EX126110021..22`), tổng 144 đơn và 339 chai (port từ `DonHangMau`), do `nvkho1` 10:05 và `nvkho2` 15:10 xác nhận; hàng bổ sung 26/11 (quà); mã vận đơn của hai phiên | use case + nhập khối cho mã lịch sử |
| 50 | `Returns` | 21 kiện (14 đã kiểm, 4 chờ kiểm, 3 đang về), 8 hồ sơ (phủ 5 tình trạng, một sắp hết hạn, một quá hạn); hai kiện kiểm ngày 26/11 sinh đúng **+8 u50 và +1 oil**; mã bịa; không trường khách | use case |
| 60 | `Fulfilment` (phần 2) | đối chiếu 26/11 (kịch bản `khop`) và **chốt ngày 26/11** bởi `admin`; ngày 27/11: `2711-P1` (3 phiếu: Shopee `EX180465447` 18 đơn, TikTok `EX116042921` 20 đơn và một phiếu thứ ba 56 đơn mã bịa cố định; 94 đơn, 122 chai: `oil 1, u50 37, u30 31, u10 4, x120 6, x40 10, g330 9, g100 12, x100 12`; 94 mã vận đơn: 18 SPX + 71 J&T + 5 BEST; nhận 09:30 và 09:31; **chưa xác nhận**); `SimulateSkillSend` sẵn sàng (P2 chỉ khi bấm) | use case |
| 70 | `StockTake` | đợt `2511` (mốc 25/11 23:59, khu A đến F, ảnh chụp tồn = `kiem2511`) mở; nộp khu theo profile; hai vướng thật: phiếu nháp 18:41 (từ bước 40) và dòng chuyển Xịt 40ml 40 chai D→A chỉ có một đầu (nhập bằng `ImportHistoricalEntries` loại `AreaTransfer` đầu `out`, **không ảnh hưởng tồn tổng nên không đổi ảnh chụp**); số đếm khớp tổng phiếu giấy 25/11 | use case |
| 80 | `Ledger` (phần 2) | `DC-001` đến `DC-005` như nháp cũ (DC-005 nằm trước mốc nên dòng điều chỉnh sinh ra là lịch sử, không tính hai lần); đề xuất có nguồn đợt 2511 | use case |
| 90 | `Audit` | `CheckpointAuditChain`; không seed riêng (log đã sinh từ các bước trên); kiểm chuỗi hợp lệ | use case |

### 10.4 Bất biến kiểm cho dữ liệu mẫu (`DemoWorldConsistencyTest`, chạy trong CI)

1. Tồn đầu 01/11 của mọi sản phẩm không âm.
2. `tồn(27/11 trước xác nhận) = mốc + Σ dòng sau mốc`; sau `ConfirmPrintSession(2711-P1)` mỗi sản phẩm giảm đúng số lượng phiếu và tổng giảm 122.
3. Số đơn khớp mã vận đơn: Shopee 18/18, TikTok 76/76 (71 J&T + 5 BEST).
4. Bảng chênh đợt 2511 tính từ phiếu nộp (đủ 6 khu) bằng phiếu giấy 25/11: `3/13 khớp`, `7 dư +54`, `3 thiếu −98`, ba chênh lớn (`u10 +5`, `g330 −96`, `ku +40`); ở profile `friday`, nộp thêm E và F thì ra đúng số đó.
5. Hai vướng của đợt 2511 có mặt và **chặn** `CloseStockTakeRound`, mỗi vướng có liên kết sửa; xử lý xong thì chốt được.
6. Mọi con số trong tab Báo cáo tháng cộng đúng (cột ngày cộng ra tổng; tồn cuối = `stockOf`).
7. Chuỗi audit hợp lệ, `sf:integrity:check` sạch, `DemoWorldDeterminismTest`: hai lần seed cho cùng băm dữ liệu.
8. Kịch bản demo (kịch bản bấm của sếp): đăng nhập `nvkho1` (không 2FA), xác nhận P1; bấm "Giả lập skill gửi"; nạp Excel kịch bản `lech`, giải thích lệch, "Sửa theo file Excel" (Admin); chốt ngày 27/11; thử ghi vào 26/11 bị từ chối cho cả hai vai; đếm nốt E, F; xem bảng chênh; đề xuất điều chỉnh bằng `nvkho1`, duyệt bằng `admin` (tự duyệt bị chặn). Được viết thành một test đầu-cuối `X/FridayDemoScriptTest`.

### 10.5 Làm lại dữ liệu mẫu

`ResetDemoWorld` (quyết định 2): kiểm `sf.demo.enabled` và `APP_ENV != production`, step-up, rồi trong một giao dịch: gỡ trigger chỉ thêm tạm thời (chỉ khi demo), xoá bảng theo `tables()` ngược thứ tự tầng, cài lại trigger, seed lại, đặt `DemoClock` về 27/11 sáng. Vì audit bị xoá cùng, phép reset tự ghi một dòng "genesis" mới có ghi người bấm. Không chạy được ở production dưới mọi cấu hình.

---

## 11. Kế hoạch xây dựng: gói việc (WP) cho agent song song

### 11.1 Nguyên tắc chia việc

1. **Mỗi tệp có đúng một chủ**. Chủ sở hữu theo thư mục con; tệp cắt ngang (provider, `bootstrap/providers.php`, `config/*`, `phpunit.xml`, `lang/vi/validation.php`) có chủ cố định và các WP khác chỉ yêu cầu qua chủ đó.
2. **Contract-first**: WP-00 viết toàn bộ `Contracts/` (mục 3.3) và bản giả `InMemory*` trong `Testing/` của từng module **trong buổi đầu**, rồi đóng băng. Sau đó các module xây song song với nhau dựa trên Contracts và bản giả; ghép thật ở bước tích hợp.
3. **Đặc tả đặc trưng trước, code sau**: mỗi WP bắt đầu bằng việc chuyển các luật và test của nháp cũ tương ứng (bảng phụ lục A) sang test Unit/Feature mới (viết test, thấy đỏ, rồi code).
4. **Định nghĩa hoàn thành chung** (mọi WP): test Unit và Feature của module xanh; `tests/Architecture` xanh; `pint` sạch; mọi `ErrorCode` có dịch; mọi command ghi có audit và quyền; trang chạy ở cỡ điện thoại 390px (với các trang có liên quan); README ngắn của module (mục đích, aggregate, Contracts, quyền) bằng tiếng Việt.
5. **Không có `composer require`, không dùng mạng, không khởi động hay dừng server** trong mọi WP (luật cứng của dự án). Kiểm thử bằng `php artisan test` và `vendor/bin/pint` cục bộ.

### 11.2 Danh sách gói việc

| WP | Tên | Sở hữu (thư mục/tệp) | Phụ thuộc | Sản phẩm chính | Ước lượng |
|---|---|---|---|---|---|
| **WP-00** | Khung và đóng băng Contracts | `app/Modules/*/Contracts/**`, `app/Modules/*/Testing/**` (khung), `ModulesServiceProvider`, `ModuleRegistry`, `config/modules.php`, `config/sf.php`, `bootstrap/providers.php`, `phpunit.xml`, `tests/Support/ModuleGraph.php`, provider rỗng của 9 module | không | cây thư mục đúng mục 7.1, mọi interface/DTO/event ở mục 3.3 biên dịch được, bản giả `InMemory*` chạy, 9 provider đăng ký được | 0,5 ngày |
| **WP-01** | SharedKernel | `app/Modules/SharedKernel/{Domain,Application,Infrastructure,Database,Resources,Testing}/**`, `lang/vi/validation.php`, `lang/vi/auth.php` | WP-00 | VO, ID, `Clock`/`DemoClock`, bus + 9 middleware, `UnitOfWork`, outbox, idempotency, sequences, `AppendOnlyGuard`, `SqlDialect`, `DemoWorldSeeder/Resetter`, `DeterministicIds`, trait lỗi | 1 ngày |
| **WP-02** | Test kiến trúc | `tests/Architecture/**`, `tests/Support/{SourceIndex,SourceFile}.php` | WP-00 (chỉ cần cây thư mục) | 12 tệp test mục 8.2, chạy được trên module rỗng và càng nhiều mã càng chặt | 0,5 ngày, rồi theo dõi |
| **WP-03** | Identity | `app/Modules/Identity/**`, `config/auth.php`, `app/Models/User.php` (xoá), `database/migrations/0001_01_01_000000_create_users_table.php` (sửa), `tests/**/Identity/**` | WP-00, WP-01 (bus) | đăng nhập, 2FA (thích ứng Filament `HasAppAuthentication`), hồ sơ, RBAC, step-up, tài khoản/vai trò/ma trận, impersonation demo | 1,5 ngày |
| **WP-04** | Catalog | `app/Modules/Catalog/**`, `tests/**/Catalog/**` | WP-00, WP-01 | sản phẩm, combo, khu, đơn vị vận chuyển; trang Sản phẩm và combo; `ProductCatalog`... thật | 1 ngày |
| **WP-05** | Audit và sức khoẻ | `app/Modules/Audit/**`, route `/health/ready`, `tests/**/Audit/**` | WP-00, WP-01 | `DbAuditRecorder` + hash chain + checkpoint, Lịch sử sửa, Nhật ký bảo mật, Sức khoẻ hệ thống, `HealthCheck` khung | 1 ngày |
| **WP-06** | Ledger | `app/Modules/Ledger/**`, `tests/**/Ledger/**` | WP-00, WP-01 (đọc Catalog qua bản giả trước) | sổ kho append-only + trigger, mốc, chuyển khu, đề xuất và duyệt, tồn, thống kê, `LedgerVisibilityPolicy`; trang Sổ kho (+ Tồn kho), Duyệt điều chỉnh | 2 ngày |
| **WP-07** | Fulfilment A: phiên, hàng bổ sung, vận đơn | `app/Modules/Fulfilment/**/{Session,Supplement,Shipment}/**`, `FulfilmentServiceProvider` (chỉ gọi `SessionBindings`, `DayBindings`), trang Phiên in đơn và Vận đơn, `tests/**/Fulfilment/{Session,Supplement,Shipment}/**` | WP-00, WP-01, WP-06 (bản giả `LedgerPosting` trước) | `PrintSession`, `SupplementaryExport`, `Shipment`, nhận skill, xác nhận, hoàn tác, thống kê ngày, dán mã | 2 ngày |
| **WP-08** | Fulfilment B: ngày, đối chiếu, bàn giao | `app/Modules/Fulfilment/**/{Day,Reconciliation,Handover}/**`, `EloquentBusinessDayLock`, trang Đối chiếu Salework, component `HandoverScanner`, `tests/**/Fulfilment/{Day,Reconciliation,Handover}/**` | WP-00, WP-01; ưu tiên làm `BusinessDay` + `BusinessDayLock` **trước** vì Ledger và bus cần | `BusinessDay`, khoá ngày, `DayReconciliation`, `SlipComparator`, `CannedExcelReader`, `XlsxZipReader` (không bật ở demo), bàn giao | 1,5 ngày |
| **WP-09** | Returns | `app/Modules/Returns/**`, `tests/**/Returns/**` | WP-00, WP-01, WP-06, WP-07 (qua bản giả) | kiện về, kiểm hàng, hồ sơ trả hàng, trang ba tab | 1,5 ngày |
| **WP-10** | StockTake | `app/Modules/StockTake/**`, `tests/**/StockTake/**` | WP-00, WP-01, WP-04, WP-06, WP-07 (bản giả) | đợt kiểm, đếm mù (mobile first), đếm lại, ra/vào, bảng chênh, điều kiện chốt, `StockTakeVisibilityPolicy`; trang Đếm kho và Bảng chênh tồn | 2 ngày |
| **WP-11** | Reporting | `app/Modules/Reporting/**`, `tests/**/Reporting/**` | WP-00, WP-01; tích hợp sau WP-06/07/09/10 | Hôm nay (gom `TodayContributor`), Báo cáo tháng 4 tab, CSV | 1,5 ngày |
| **WP-12** | Dữ liệu mẫu và kịch bản demo | mọi `app/Modules/*/Database/Seeders/**` được **mỗi WP module** viết phần của mình; WP-12 sở hữu `DemoWorldSeeder` (bố trí), `HistoryGenerator`, `tests/Feature/Demo/**`, `tests/Feature/Cross/FridayDemoScriptTest.php`, `docs/DEMO.md` | WP-03 đến WP-11 | thế giới 26/11 và 27/11 đầy đủ, kiểm nhất quán, kịch bản demo chạy bằng test | 1 ngày (rải rác, chốt cuối) |
| **WP-13** | Giao diện, theme, di động | `app/Modules/SharedKernel/Presentation/**`, `resources/css/**`, `resources/js/**`, `resources/views/**` chung, tài sản theme Filament | WP-01; thiết kế dùng chung cho mọi trang | theme Filament (Amber), component ô số liệu, nhãn trạng thái, bảng gọn, hướng dẫn "ít chữ"; **máy này không có Node nên CSS chỉ biên dịch trong Docker/CI**, cục bộ dùng CSS nội tuyến như `sf-custom` hiện nay | 1 ngày, rải rác |
| **WP-14** | Docker, CI/CD, vận hành | `docker/**`, `Dockerfile`, `compose.yaml`, `.github/workflows/**`, `.env.example` (phần khoá mới), `scripts/**` (sao lưu, khôi phục), không đụng `composer.json` | WP-00 | image PHP 8.4 (php-fpm + nginx), PostgreSQL 16, tiến trình scheduler/queue; CI: `pint`, suite Architecture, Unit, Feature trên SQLite **và PostgreSQL 16**, `composer audit`, build theme (Node trong CI), artefact | 1 ngày |
| **WP-15** | Tài liệu | `docs/**` trừ `docs/_design/` và `docs/DEMO.md`: `ARCHITECTURE.md`, `MODULES.md`, `GLOSSARY.md`, `adr/*.md`, `SECURITY.md`, `RUNBOOK.md`, `API.md` (tham chiếu Contracts), `USER_GUIDE.md` | WP-00; hoàn thiện theo các WP | tài liệu tiếng Việt, ADR cho các quyết định mục 0.1 | 1 ngày, rải rác |
| **WP-Z** | Chuyển đổi và dọn nháp cũ | `app/Support/**`, `app/Filament/**` (trang và widget cũ), `tests/Feature/{BanPhacThao,DemKho,HangHoan,Kho,Example}Test.php`, `routes/web.php` phần `/vai-tro`, `resources/views/filament/{chuyen-vai-tro,dem-kho,phien-in-don}` | tất cả WP | xoá nháp cũ, chạy hồi quy cuối, khẳng định `A NoLegacyStoreTest` | 0,5 ngày, **sau khi đủ tính năng** |

### 11.3 Thứ tự và làn song song

```
Ngày T0 (thứ Hai 30/11)   WP-00 ──► (đóng băng Contracts)
                          WP-01 (bus, VO, ports)   WP-02 (arch tests)   WP-14 (Docker/CI)   WP-15 (docs khung)
Ngày T1 (thứ Ba 01/12)    WP-03 Identity │ WP-04 Catalog │ WP-05 Audit │ WP-06 Ledger │ WP-08a BusinessDay │ WP-13 theme
                          (bắt đầu WP-07, WP-09, WP-10 bằng bản giả Contracts)
Ngày T2 (thứ Tư 02/12)    WP-07 Fulfilment A │ WP-08 b/c │ WP-09 Returns │ WP-10 StockTake │ (ghép thật Ledger↔Fulfilment)
Ngày T3 (thứ Năm 03/12)   WP-11 Reporting │ WP-12 demo seed + kịch bản │ ghép Returns/StockTake │ rà bảo mật │ rà giao diện di động
                          12:00 đóng băng tính năng, 18:00 bắt đầu WP-Z nếu hồi quy xanh
Ngày T4 (thứ Sáu 04/12)   diễn tập kịch bản, chỉ sửa lỗi, không thêm tính năng
```

**Đường găng** (nếu chậm là chậm cả dự án): WP-00 → WP-01 (bus + giao dịch + audit port) → WP-06 Ledger (`LedgerPosting`) → WP-07 (xác nhận P1) → WP-12 (kịch bản 27/11). Mọi thứ còn lại có thể cắt hay chạy song song.

### 11.4 Đường cắt cho thứ Sáu (phạm vi tối thiểu có giá trị)

| Mức | Nội dung | Ghi chú |
|---|---|---|
| **P0 (phải có để demo)** | SharedKernel; Identity (đăng nhập, 2FA, RBAC, tài khoản); Catalog; Audit (Lịch sử sửa); Ledger (Sổ kho, Tồn kho, đề xuất và duyệt, trigger); Fulfilment (phiên, xác nhận, hoàn tác, bổ sung, vận đơn, đối chiếu, chốt ngày); StockTake (đếm mù, bảng chênh, điều kiện chốt); Hôm nay; thế giới 26/11, 27/11, đợt 25/11; test kiến trúc; kịch bản demo | bám sát yêu cầu "bảo mật mạnh" và mọi thứ trên SPEC |
| **P1 (nên có)** | Returns đủ ba tab; Báo cáo tháng bốn tab và CSV; Sức khoẻ hệ thống; Docker + CI chạy | nếu thiếu, màn tương ứng hiện bản nháp cũ (xem phương án lui) |
| **P2 (sau thứ Sáu)** | CI ma trận PostgreSQL hoàn chỉnh, chia partition audit, `XlsxZipReader` bật thật, outbox worker production, đếm offline và QR thùng, mốc 9h/13h | đã thiết kế chỗ cắm nhưng chưa làm |

**Phương án lui**: nháp session cũ (`App\Support\Kho` và các trang cũ) được giữ nguyên, đăng ký qua một `LegacyPlugin` ẩn sau `config('sf.legacy_ui')` đến WP-Z. Nếu một module chưa kịp, trang cũ tương ứng vẫn dùng được (nhãn "Dữ liệu mẫu"), nhưng lưu ý hai kho dữ liệu khác nhau nên không trộn màn mới và màn cũ trong cùng một kịch bản demo.

---

## 12. Rủi ro và câu hỏi mở

### 12.1 Rủi ro (đã đánh dấu, có biện pháp)

| # | Rủi ro | Mức | Biện pháp |
|---|---|---|---|
| R1 | **Thời gian**: 5 ngày làm việc để chuyển từ nháp 10 nghìn dòng không có CSDL sang 9 module có xác thực, 2FA, audit, kiểm thử kiến trúc | **Rất cao** | contract-first và song song, đường cắt P0/P1/P2, phương án lui giữ nháp cũ, đóng băng tính năng 12:00 thứ Năm |
| R2 | **Chi phí nghi thức của DDD thuần** (nhiều lớp, DTO, cổng, adapter) so với ứng dụng nhỏ: khoảng +25 đến 35% số dòng mã so với kiến trúc "service + Eloquent". Tôi vẫn đề xuất vì khách đòi bảo mật mạnh, cần truy vết, cần mở rộng vai trò, và vì luật khoá ngày/không tự duyệt/đếm mù là *luật miền* nên nên nằm ở domain | Cao | nếu trễ, nới **L2** (cho phép Collection trong Application) hoặc gộp `Query` thành lớp đọc SQL, **không bao giờ nới L1, L5, L11** |
| R3 | Nhiều agent song song làm tệp chung (provider, lang, config) gây xung đột | Cao | bảng sở hữu ở 11.2; `lang` theo module; chủ duy nhất cho `config/*`, `bootstrap/providers.php`, `phpunit.xml`, `lang/vi/validation.php` |
| R4 | Thích ứng 2FA của Filament 5.12: `saveAppAuthenticationSecret` ghi thẳng qua model, có thể lách domain/audit nếu không bọc | Trung bình | spike 1 giờ đầu WP-03; `UserRecord` chỉ ủy quyền cho command; nếu không khả thi thì tự viết trang thử thách TOTP (đã có `TotpVerifier`) |
| R5 | `discoverPages` theo plugin cho từng module, alias Livewire chéo module, nhãn nhóm menu: hành vi cụ thể của Filament 5/Livewire 4 chưa kiểm | Trung bình | spike ở WP-00 với hai module giả; dự phòng: một `PanelProvider` liệt kê tường minh lớp trang |
| R6 | Máy dev không có `pdo_pgsql` và không có Node: lỗi dị biệt PostgreSQL và CSS theme chỉ phát hiện ở CI/Docker | Trung bình | `SqlDialect`, lệnh cấm SQL thô ngoài `Infrastructure\Sql` (test kiến trúc), CI chạy cả hai CSDL ngay từ WP-14; theme có phương án CSS nội tuyến |
| R7 | Nhập khối bỏ qua bất biến (lịch sử sổ kho, mã vận đơn) | Trung bình | `DemoWorldConsistencyTest` thay thế, lệnh nhập khối đi qua cùng `PostingPolicy` ở chế độ kiểm không ghi |
| R8 | "Chạm" dòng ngày làm mọi ghi trong ngày xếp hàng trên một khoá dòng ở PostgreSQL | Thấp | giao dịch ngắn (xác nhận 100 dòng vẫn dưới vài chục ms), chỉ vài người dùng đồng thời; nếu cần đổi sang khoá chia sẻ/khoá advisory theo ngày |
| R9 | Chuỗi hash audit nối tiếp là điểm nghẽn ghi (tuần tự hoá) | Thấp | chỉ ghi vài trăm dòng/ngày; nhập khối ghi một dòng tổng; có thể chuyển sang băm theo lô nếu cần |
| R10 | Sự kiện đồng bộ trong giao dịch tạo ràng buộc ngầm | Trung bình | giới hạn người nghe đồng bộ ở nội bộ module (`ParcelsInspected` mở hồ sơ), còn lại bất đồng bộ qua outbox |
| R11 | `ledger_entries` không có bảng số dư: báo cáo nặng khi dữ liệu lớn | Thấp | cỡ dữ liệu nhỏ, chỉ mục phù hợp; có thể thêm bảng chụp số dư tháng dựng lại được |
| R12 | Các quyết định mặc định của SPEC **chưa được chủ dự án xác nhận từng mục** (4 người dùng mẫu, loại sổ cho hàng ngoài file, chỉ hàng đạt cộng kho, thành phần combo, chuỗi trạng thái vận đơn) | Trung bình | liệt kê ở 12.2 để duyệt; thiết kế cô lập từng quyết định thành một chỗ sửa (ví dụ `SupplementReasonMapper` một bảng, `InspectionPolicy` một lớp) |
| R13 | Chế độ chuyển vai (impersonation) có thể gây ấn tượng xấu trước khách đòi bảo mật mạnh | Trung bình | chỉ khi demo, biểu ngữ đỏ cố định, audit hai ID, cần quyền + step-up, từ chối khởi động nếu bật ở production; có thể thay bằng hai trình duyệt đăng nhập riêng |
| R14 | Hạng mục chưa kiểm: đọc xlsx thật (Excel Salework), hàng nghìn mã dán, offline | Trung bình | `SpreadsheetReader` là cổng; demo dùng bản dựng sẵn; bản thật dựa trên `ZipArchive` + `SimpleXML` (hai extension đã có) cần test với file giả lập, không dùng file khách |
| R15 | Quên mất quy tắc cũ ẩn trong 10 nghìn dòng nháp | Cao | bước "đặc tả đặc trưng" trước khi code (11.1.3), phụ lục A dẫn đường, mỗi WP phải trích luật cũ thành test |
| R16 | Danh sách quyền 45 mục có thể quá mịn cho nhóm nhỏ | Thấp | mô hình vai trò cho phép gộp quyền bằng vai trò mới, không đổi code |
| R17 | Lệch nhỏ giữa SPEC và DANG_DO (đợt 25/11: 6 khu nộp hay 4) | Thấp | hai profile (10.1) và test cho cả hai |

### 12.2 Câu hỏi mở cho chủ dự án (cần duyệt, ngoài danh sách giả định của SPEC)

1. **2FA bắt buộc cho ai?** Đề xuất: bắt buộc `admin`, khuyến nghị `warehouse_staff` (không chặn).
2. **Không đặt lại mật khẩu qua email**: Admin đặt lại và buộc đổi. Chấp nhận không?
3. **Thời hạn phiên**: 30 phút nhàn rỗi (Admin 15), tối đa 12 giờ. Có hợp với ca làm việc kho không?
4. **Giữ nhật ký audit bao lâu**: đề xuất vô thời hạn (nhỏ), chia partition về sau.
5. **Chuyển vai khi demo** (impersonation) hay hai trình duyệt đăng nhập riêng?
6. **Huỷ xác nhận có đảo luôn hàng bổ sung của phiên không?** Thiết kế chọn: **không** (hàng bổ sung là phiếu riêng, huỷ riêng), khác cách hiểu cũ.
7. **Dữ liệu đợt 25/11** ở bản demo: `friday` (E, F trống để thử đếm) hay `spec` (đủ 6 khu)?
8. **Thao tác chuyển trạng thái vận đơn (bàn giao, hoàn)** tính theo ngày hiện tại của đồng hồ, không theo ngày in. Có đồng ý rằng ngày đã chốt không chặn hoàn hàng về từ mã in ở ngày đó?
9. **Bảng quyền 45 mục**: có cần gộp bớt cho chị khách dễ duyệt không?
10. **Mục tiêu PostgreSQL 16 ở production**: máy chủ nào, ai giữ sao lưu?

---

## Phụ lục A. Bản đồ từ nháp cũ sang module mới

| Nháp cũ (`src/app`) | Đi đâu | Ghi chú khi chuyển |
|---|---|---|
| `Support/Kho/KhoTam` | **xoá** | thay bằng CSDL; "một phiên một khoá `sf`" không còn |
| `Support/Kho/DongHo` | `SharedKernel` `Clock`, `DemoClock` | |
| `Support/Kho/LoiNghiepVu` | `SharedKernel` `DomainException` + `ErrorCode` | thông báo chuyển sang `lang/vi` |
| `Support/Kho/NguoiDung`, `Quyen` | `Identity` (`User`, `Role`, `PermissionProvider`) | `Quyen::BANG` tách thành `PermissionProvider` của từng module |
| `Support/VaiTro`, `routes/web.php /vai-tro` | **xoá** | thay bằng `Authorizer` + `StartImpersonation` (demo) |
| `Support/Kho/NhatKy` | `Audit` | thêm trường bắt buộc, hash chain |
| `Support/Kho/DanhMuc` | `Catalog` (`Product`, `Combo`, `WarehouseArea`, `Carrier`) | |
| `Support/Kho/SoCai` | `Ledger` (`LedgerEntry`, `StockBaseline`, `StockCalculator`) | `kiemTraKhoa` thành middleware |
| `Support/Kho/DeXuat` (+ `DeXuatMau`) | `Ledger` (`AdjustmentProposal`) | |
| `Support/Kho/PhienIn` | `Fulfilment` (`PrintSession`, `SupplementaryExport`, `DailyStatsBuilder`) | `phieuNhap` thành `SupplementaryExport` nháp |
| `Support/Kho/VanDonKho` | `Fulfilment` (`Shipment`, `PastedCodeAnalyzer`) | |
| `Support/Kho/DoiChieuNgay` | `Fulfilment` (`DayReconciliation`, `BusinessDay`, `SlipComparator`) | `daKhoa` thành `BusinessDayLock` |
| `Support/Kho/DotKiem` | `StockTake` (`StockTakeRound`, `VarianceCalculator`, `CartonExpression`) | `tinhThung`, `tinhSoLe` thành `CartonExpression` |
| `Support/Kho/HoanHang` | `Returns` (`ReturnParcel`, `Inspection`, `ComplaintCase`) + bàn giao sang `Fulfilment` | `quetBanGiao`, `tienDoBanGiao` về `Fulfilment` |
| `Support/Kho/Mau/*`, `Support/DuLieuMau` | `Database/Seeders` của từng module | đổi khoá tiếng Việt sang tiếng Anh, giữ số liệu |
| `Filament/Pages/HomNay`, `BaoCaoThang` + widgets `HomNay*` | `Reporting` | |
| `Filament/Pages/PhienInDon`, `VanDon`, `DoiChieuSalework` + `PhienInDonThongKeNgay` | `Fulfilment` | |
| `Filament/Pages/SoKho`, `DuyetDieuChinh` | `Ledger` | |
| `Filament/Pages/BangChenhTon`, `DemKho` + `TomTatBangChenh` | `StockTake` | |
| `Filament/Pages/HangHoan` + `HangHoanSoLieu` | `Returns` | |
| `Filament/Pages/SanPhamVaCombo` + `BangCombo` | `Catalog` | |
| `Filament/Pages/TaiKhoanVaQuyen` + `MaTranQuyen` | `Identity` | |
| `Filament/Pages/LichSuSua` | `Audit` | |
| `Filament/Widgets/BangCampaign` | **xoá** | không còn dùng (mã thừa của khung mẫu) |
| `resources/views/filament/{chuyen-vai-tro,dem-kho,phien-in-don}` | view của module tương ứng, `chuyen-vai-tro` về SharedKernel (demo) | |
| `tests/Feature/KhoTest` (14 test + 5 bổ sung) | tách thành test Unit/Feature/Cross của `Ledger`, `Fulfilment`, `StockTake`, `Returns` theo bảng 9.2 | giữ nguyên ý nghĩa từng khẳng định |
| `tests/Feature/{DemKhoTest, HangHoanTest, BanPhacThaoTest}` | tương ứng `StockTake`, `Returns`, và kiểm HTTP 200 từng trang trong `X/PagesSmokeTest` | `ExampleTest` (302) bỏ |
| `tests/Feature/KhoTest` các test về nhật ký/ghi hai đầu khi đếm | `StockTake/RecordStockFlowTest` | |

## Phụ lục B. Quy ước ErrorCode và thông báo (ví dụ)

| Enum case | Khoá dịch | Thông báo (vi) mẫu |
|---|---|---|
| `LedgerError::DayClosed` | `ledger::errors.day_closed` | "Ngày :date đã chốt bởi :by lúc :at. Nhân viên không ghi được vào ngày này." |
| `LedgerError::CannotApproveOwnProposal` | `ledger::errors.cannot_approve_own` | "Không thể tự duyệt đề xuất của chính mình." |
| `FulfilmentError::SessionAlreadyConfirmed` | `fulfilment::errors.already_confirmed` | "Phiên :code đã xác nhận, không xác nhận lại." |
| `StockTakeError::RoundAlreadyOpen` | `stocktake::errors.round_already_open` | "Đang có một đợt kiểm mở. Chốt đợt đó trước khi mở đợt mới." |
| `IdentityError::LastAdmin` | `identity::errors.last_admin` | "Đây là Admin hoạt động cuối cùng, không thể khoá hoặc gỡ vai." |
