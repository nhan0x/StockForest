# StockForest: Gói việc song song (WORK-PACKAGES)

| | |
|---|---|
| Trạng thái | RÀNG BUỘC, đi kèm `CONTRACT.md` v1.0 (30/11/2026) |
| Mốc | Hôm nay thứ Hai 30/11/2026. **Demo thứ Sáu 04/12/2026.** Còn 4 ngày làm việc + sáng thứ Sáu để diễn tập |
| Đối tượng đọc | Lead điều phối và mọi agent/lập trình viên nhận gói |
| Nguyên tắc | **Hợp đồng trước, mã sau.** Mỗi tệp có đúng một chủ. Mỗi gói có tiền đề, sản phẩm, nghiệm thu đo được |

---

## 1. Giao thức làm việc song song (mọi gói PHẢI tuân thủ)

1. **Đọc trước**: `docs/architecture/CONTRACT.md` (toàn bộ mục liên quan gói), `MODULE-MAP.md`, `_sao_luu/ke_hoach_chot_chuc_nang/SPEC.md`. Rồi đọc mã nháp tương ứng ở `src/app/Support/Kho`, `src/app/Filament`, `src/tests` để **thu hoạch luật nghiệp vụ đã mã hoá**.
2. **Quyền sở hữu tệp là tuyệt đối.** Chỉ ghi vào đường dẫn ở cột "Sở hữu" của gói mình. Cần sửa tệp của gói khác (kể cả `Contracts/`) thì tạo yêu cầu `docs/architecture/change-requests/<yyyymmdd>-<tên>.md` (nội dung: tệp, lý do, đề xuất diff) và dừng ở phần phụ thuộc đó, làm phần khác. Chủ tệp xử lý trong vòng một nửa ngày.
3. **Tệp cắt ngang có chủ cố định** (gói khác chỉ yêu cầu):

| Tệp | Chủ |
|---|---|
| `composer.json`, `composer.lock`, `package*.json` | **không ai** (luật dự án: không composer) |
| `phpunit.xml`, `config/sf.php`, `config/modules.php`, `config/database.php`, `config/session.php`, `config/auth.php`, `config/app.php`, `bootstrap/providers.php`, `.env.example`, `app/Providers/**`, `routes/**`, `lang/vi/validation.php`, `lang/vi/auth.php`, `app/Modules/ModulesServiceProvider.php`, `app/Modules/ModuleRegistry.php` | WP-K2 (riêng `config/modules.php` và `ModuleRegistry` do WP-K1) |
| `app/Modules/*/Contracts/**`, `app/Modules/*/Testing/**` (khung), `app/Modules/*/*Module.php`, `app/Modules/*/Resources/lang/vi/permissions.php` | WP-C (đóng băng sau thứ Hai; sửa qua yêu cầu thay đổi) |
| `tests/Support/**` (trừ `SourceIndex*`, `ModuleGraphFixture`) | WP-K2 |
| `tests/Architecture/**`, `tests/Support/{SourceIndex,SourceFile,ModuleGraphFixture}.php` | WP-ARCH |
| `docs/architecture/CONTRACT.md`, `MODULE-MAP.md`, `WORK-PACKAGES.md`, `adr/**`, `change-requests/**` (người duyệt) | lead (kiến trúc sư) |

4. **Quy ước tệp song song trong cùng module** (để hai gói cùng module không đụng nhau):
   - Cổng/binding: `Infrastructure/Bindings/<Slice>Bindings.php` trả `['bind'=>[Interface::class=>Impl::class], 'singleton'=>[...], 'tag'=>['sf.today'=>[...]]]`. `ModuleServiceProvider` (WP-K2) tự đọc `glob`. **Không sửa `<Module>ServiceProvider.php`** (do WP-K2 sinh một lần cho mỗi module; WP-C tạo khung rỗng).
   - Dịch: `Resources/lang/vi/{errors,ui,enums}.php` là **bộ gộp** do gói lõi của module sở hữu (`return array_merge(require __DIR__.'/errors/entry.php', …)`); mỗi lát cắt viết `Resources/lang/vi/<nhóm>/<slice>.php` của mình.
   - Migration: thư mục `Database/Migrations` của module; **tên tệp** `2026_12_01_<NN><NNNN>_<module>_<mô_tả>.php` với `<NN>` = số module (SharedKernel 00, Identity 01, Audit 02, Catalog 03, Ledger 04, Fulfillment 05, Returns 06, StockTake 07, Reporting 08), `<NNNN>` tăng trong module; mỗi gói chỉ tạo migration cho **bảng của lát cắt mình**. Thứ tự giữa module không quan trọng vì không có FK chéo.
   - Seeder demo: `Database/Seeders/<Slice>DemoSeeder.php` (`implements DemoSeederStep`, đăng ký bằng tag `sf.demo_steps` trong Bindings).
   - Trang Filament: một lớp một tệp trong `Presentation/Filament/Pages`; plugin discover tự thấy, không sửa plugin.
5. **Không** `composer`, **không** mạng, **không** khởi động/dừng server, **không** `git commit/push`, **không** mở `Resources/` (trừ `Phan_tich_chuc_nang_app.md`), **không** sửa `Video/`, `Resources/`, `_sao_luu/`. Dữ liệu mẫu bịa, xác định, không trường khách.
6. **PHP**: `C:\Users\nhan\AppData\Local\Microsoft\WinGet\Packages\PHP.PHP.8.4_Microsoft.Winget.Source_8wekyb3d8bbwe\php.exe` (PowerShell, toán tử `&`). Test: `APP_ENV=testing SESSION_DRIVER=array php artisan test <tệp>`; style: `vendor/bin/pint <tệp mình sửa>`. Máy dev không có Node (CSS viết tay), không có `pdo_pgsql` (PG kiểm ở CI/Docker).
7. **Chạy song song an toàn**: dùng bản giả `Testing/InMemory*` của module chưa xong; ghép thật ở tích hợp (mục 4). Không agent nào chờ gói khác ngoài tiền đề đã ghi.
8. **DoD chung** = mục 15.2 của `CONTRACT.md` (test xanh, Architecture xanh, pint, dịch, audit/quyền, 390 px + `data-testid`, README module, chỉ sửa vùng sở hữu).
9. **Khối chỉ thị dán vào đầu mỗi prompt agent** (lead sao chép): "Bạn nhận gói WP-xx. Đọc CONTRACT.md các mục [..]. Chỉ ghi vào [..]. Tiền đề đã xong: [..]. Nghiệm thu: [..]. Cấm: composer, mạng, server, commit, mở Resources/. Định danh tiếng Anh, giao diện tiếng Việt ít chữ."

---

## 2. Tổng quan gói

| Gói | Tên | Ưu tiên | Ngày | Làn song song |
|---|---|:-:|---|---|
| WP-K1 | Hợp đồng kernel (VO, cổng, thuộc tính, ngoại lệ, descriptor) | P0 | T2 sáng | **đường găng** (một agent) |
| WP-C | Đóng băng `Contracts/` mọi module + bản giả + khung module | P0 | T2 | sau K1 |
| WP-K2 | Kernel runtime (bus, pipeline, UoW, Clock, sequence, idempotency, guard, panel, config) | P0 | T2 đến T3 sáng | sau K1, song song C |
| WP-ARCH | Test kiến trúc A01..A26 | P0 | T2, theo dõi | sau K1 |
| WP-OPS | Docker, CI/CD, sao lưu, lệnh vận hành | P1 (CI khung P0) | T2 đến T5 | độc lập |
| WP-UI | Theme, thanh trên, bộ chuyển người dùng, bố cục di động, `testids.md` | P0 | T3 đến T5 | sau K2 |
| WP-I1 | Identity: đăng nhập, 2FA, step-up, Authorizer, tài khoản | P0 | T3 đến T4 | sau C, K2 |
| WP-I2 | Identity: vai trò, ma trận, trang Tài khoản và quyền, Hồ sơ, token API (P1) | P0/P1 | T3 đến T4 | sau I1 phần miền |
| WP-A1 | Audit: ghi, chuỗi băm, tra cứu, Lịch sử sửa | P0 | T3 | sau K2 |
| WP-A2 | Audit: sức khoẻ, integrity, `/health/ready` | P1 | T4 | sau A1 |
| WP-CAT | Catalog: sản phẩm, combo, khu, đơn vị + trang | P0 | T3 | sau C, K2 |
| WP-L1 | Ledger lõi: sổ chỉ-thêm, mốc, tồn, chuyển khu, `LedgerPosting`, trang Sổ kho | P0 | T3 | sau C, K2 |
| WP-L2 | Ledger: đề xuất và duyệt, `LedgerVisibilityPolicy`, trang Duyệt điều chỉnh | P0 | T3 đến T4 | sau L1 miền |
| WP-F1 | Fulfillment: Day (khoá ngày) | P0 | T3 sáng | **ưu tiên cao**, sau C, K2 |
| WP-F2 | Fulfillment: PrintSession + Supplement + trang Phiên in đơn | P0 | T3 đến T4 | sau F1, L1 (bản giả trước) |
| WP-F3 | Fulfillment: Shipment + handover + trang Vận đơn | P0 | T3 đến T4 | sau C, K2 |
| WP-F4 | Fulfillment: Reconciliation + `CannedScenarioReader` + trang Đối chiếu + chốt ngày UI | P0 | T4 | sau F1, F2 |
| WP-F5 | Fulfillment: `SafeXlsxReader` + API skill + token | P1 | T4 đến T5 | sau F2, I2 |
| WP-R1 | Returns: kiện, kiểm hàng, hồ sơ + trang 3 tab | P0 (màn) / P1 (hồ sơ nâng cao) | T3 đến T4 | sau C; ghép F3, L1 |
| WP-S1 | StockTake lõi: đợt, nộp, đếm lại, ra/vào, chênh, điều kiện chốt | P0 | T3 đến T4 | sau C; ghép L1, F2 |
| WP-S2 | StockTake giao diện: Đếm kho (mù, di động) + Bảng chênh tồn | P0 | T3 đến T4 | song song S1 bằng DTO đóng băng |
| WP-P1 | Reporting: Hôm nay + Báo cáo tháng + CSV | P0 (Hôm nay) / P1 (Báo cáo tháng) | T4 | ghép cuối |
| WP-DEMO | Thế giới dữ liệu mẫu, đồng hồ giả, kịch bản, kiểm nhất quán | P0 | T3 đến T5 | khung T3, đầy đủ T4 |
| WP-QA | Test Cross, Security, `FridayDemoScriptTest`, `E2eScenarioDayTest`, rà bảo mật | P0 | T4 đến T5 | sau ghép |
| WP-DOC | Tài liệu: USER_GUIDE, SECURITY, RUNBOOK, DEMO, API, MODULES, GLOSSARY | P1 | T3 đến T5 | độc lập |
| WP-X | Bóc nháp cũ: `app/Support/**`, `app/Filament/**` cũ, test cũ | P1, **cuối** | T5 | sau mọi màn |

Ngày: T2 = thứ Hai 30/11, T3 = thứ Ba 01/12, T4 = thứ Tư 02/12, T5 = thứ Năm 03/12, T6 = thứ Sáu 04/12.

---

## 3. Chi tiết từng gói

Ký hiệu đường dẫn gốc: `M/` = `src/app/Modules/`, `T/` = `src/tests/`.

### WP-K1: Hợp đồng kernel (P0, T2 sáng, ~3 giờ, một agent)
- **Sở hữu**: `M/SharedKernel/Domain/**`, `M/SharedKernel/Application/**` (chỉ interface, VO, thuộc tính, ngoại lệ, `ErrorCode`, marker `Command/Query/ConcernsBusinessDate`, `AuditDiff`, DTO kernel), `M/SharedKernel/SharedKernelModule.php`, `M/SharedKernel/Contracts/ModuleDescriptor.php`, `config/modules.php`, `M/ModuleRegistry.php`.
- **Tiền đề**: không.
- **Sản phẩm**: đúng mục 4 `CONTRACT.md` (VO `Instant, BusinessDate, ProductKey, AreaCode, UserId, Units, Reason, Note, TrackingCode, SalesChannel, Actor, IdempotencyKey, Permission`; mọi cổng; 9 thuộc tính; `DomainException` + con; `DomainEvent`, `AggregateRoot`, `Auditable`, `Page/PageRequest`). VO có test Unit đầy đủ (biên: `Reason` chặn SĐT/email, `BusinessDate::fromInstant` ở 16:59/17:00 UTC, `TrackingCode` chuẩn hoá).
- **Nghiệm thu**: `tests/Unit/Modules/SharedKernel/**` xanh; `php -l` mọi tệp; lead gắn nhãn "K1 xong" để mở C, K2, ARCH.

### WP-C: Đóng băng Contracts + bản giả + khung module (P0, T2, ~4 giờ)
- **Sở hữu**: `M/*/Contracts/**` (8 module), `M/*/Testing/**` (khung + bản giả mức cơ bản), `M/*/*Module.php`, khung rỗng `M/*/*ServiceProvider.php` và `M/*/Presentation/*FilamentPlugin.php`, `M/*/Resources/lang/vi/permissions.php`, `M/*/README.md` (khung), thư mục rỗng đúng cây 3.1 (`.gitkeep`).
- **Tiền đề**: WP-K1.
- **Sản phẩm**: toàn bộ chữ ký ở mục 6 (interface, DTO `final readonly`, enum, `Event/`, `Extension/`, enum quyền theo mục 9) **đúng nguyên văn**; `InMemory*`/`Fake*` cho mọi interface Contracts (ví dụ `FakeLedgerPosting` ghi vào mảng, `InMemoryProductCatalog` nạp 15 sản phẩm demo); `XModule::dependsOn()` đúng 2.2.
- **Nghiệm thu**: mọi lớp nạp được (`php -l` + một test `ContractsLoadTest` tải từng lớp); A04 xanh; lead khoá nhánh `Contracts/` (mọi thay đổi sau đó qua yêu cầu thay đổi). **Từ thời điểm này các gói module chạy song song bằng bản giả.**

### WP-K2: Kernel runtime (P0, T2 đến T3 sáng)
- **Sở hữu**: `M/SharedKernel/Infrastructure/{Bus,Time,Persistence,Security,Console}/**`, `M/SharedKernel/Presentation/Support/**` (`HandlesDomainErrors`, `TableRecordsAdapter`, `StepUpModal` khung), `M/SharedKernel/Database/Migrations/**` (`shared_*`, bảng hạ tầng, `sessions` thêm `absolute_expires_at`), `M/SharedKernel/SharedKernelServiceProvider.php`, `M/SharedKernel/Resources/lang/vi/**` (`shared::errors`), `M/ModulesServiceProvider.php`, `M/*/*ServiceProvider.php` (sinh từ lớp nền `ModuleServiceProvider`), `app/Providers/**` (gồm `AdminPanelProvider` ráp plugin), `bootstrap/providers.php`, `config/{sf,database,session,auth,app}.php`, `phpunit.xml`, `.env.example`, `lang/vi/{validation,auth,pagination,passwords}.php`, `routes/**`, `T/Support/**` (trừ phần của ARCH).
- **Tiền đề**: WP-K1.
- **Sản phẩm**: `LaravelCommandBus`/`QueryBus` với **đúng 12 bước** (mục 4.5); `TransactionalUnitOfWork` (lồng nhau tham gia, thử lại 3 lần), `EventCollector` + `DomainEventDispatcher` sau commit, `SystemClock`, `DemoClock`, `UlidGenerator` + `DeterministicIds`, `DatabaseSequenceGenerator`, `DatabaseIdempotencyStore`, `AppendOnlyGuard` + `AppendOnlyRecord` + `DbGuardRegistry` + lệnh `sf:db:verify-guards`, `SecureHeaders`, `ProductionSafetyGuard`, bộ lọc log, `ModuleServiceProvider` (đọc `Bindings/*.php`, nạp migrations/lang/views, thẻ), lệnh `sf:modules:check`; `config/database.php` sqlite `transaction_mode=IMMEDIATE`, WAL, `busy_timeout=5000`; `phpunit.xml` 5 suite; `AdminPanelProvider` vòng plugin + `->strictAuthorization()` + `legacy_ui`; bản giả `Authorizer`, `CurrentActor`, `AuditRecorder` cho test (`T/Support/ActAs`, `FrozenClock`).
- **Nghiệm thu**: `PipelineFailClosedTest` (command thiếu thuộc tính quyền bị từ chối), `TransactionNestedJoinTest`, `AuditCompletenessRollbackTest`, `AppendOnlyTriggerTest` (SQLite), `ProductionSafetyGuardTest`, `IdempotencyReplayTest`, `DemoClockMonotonicTest`; một command mẫu chạy đủ 12 bước.

### WP-ARCH: Test kiến trúc (P0, T2, theo dõi đến T5)
- **Sở hữu**: `T/Architecture/**`, `T/Support/{SourceIndex,SourceFile,ModuleGraphFixture}.php`.
- **Tiền đề**: WP-K1 (cây thư mục).
- **Sản phẩm**: A01 đến A26 (mục 16.2), `SourceIndex` bằng `token_get_all`. Chạy xanh trên cây rỗng; càng nhiều mã càng chặt. In vi phạm kèm `đường-dẫn:dòng`.
- **Nghiệm thu**: suite `Architecture` < 2 giây; mỗi luật L01 đến L18 có một mã nguồn mẫu vi phạm trong `T/Architecture/Fixtures/` và test khẳng định bị bắt (test của test).

### WP-OPS: Docker, CI/CD, vận hành (P1; khung CI P0, T2 đến T5)
- **Sở hữu**: `docker/**`, `Dockerfile`, `compose.yaml`, `compose.demo.yaml`, `compose.prod.yaml`, `.github/workflows/**`, `scripts/**` (sao lưu/khôi phục, `db/grants.sql`), `Makefile`, `docs/ops/**`.
- **Tiền đề**: không (CI dùng `phpunit.xml` của K2 khi có).
- **Sản phẩm**: image PHP 8.4 (php-fpm + nginx), PostgreSQL 16, tiến trình scheduler/queue; CI: `pint`, suite Architecture → Unit → Feature (SQLite) → Integration (PG 16, nhóm `pgsql`), `composer audit`, quét bí mật, `sf:modules:check`, `sf:db:verify-guards`; `scripts/db/grants.sql` (4 vai trò DB, mục 8.1); sao lưu `pg_dump` mã hoá + khôi phục + `sf:audit:verify`; `compose.demo.yaml` chạy thế giới `spec27`.
- **Nghiệm thu**: workflow YAML hợp lệ; `docs/ops/RUNBOOK.md` có bước xoay `APP_KEY`, khôi phục + xác minh chuỗi băm; (không chạy được Docker cục bộ: kiểm bằng đọc lại và lint YAML).

### WP-UI: Theme, thanh trên, di động (P0, T3 đến T5)
- **Sở hữu**: `M/SharedKernel/Presentation/Ui/**` (thanh trên, bộ chuyển người dùng, nút "Làm lại dữ liệu mẫu", component Blade ô số liệu/nhãn trạng thái/tiêu đề gọn), `M/SharedKernel/Resources/views/**`, `src/public/css/stockforest.css`, `src/resources/views/stockforest/**`, `docs/architecture/testids.md`.
- **Tiền đề**: WP-K2 (panel). Bộ chuyển người dùng cần `SwitchDemoUserCommand` (WP-I1); dùng bản giả đến khi có.
- **Sản phẩm**: F-07 đến F-14 (thanh trên, nhãn "Dữ liệu mẫu", dropdown người dùng tên + vai, biểu tượng reset có xác nhận + step-up, ẩn nhãn trên 390 px); component dùng chung; kiểm 390 px mọi trang đã có.
- **Nghiệm thu**: ảnh chụp 390 px và desktop khi được phép chạy trình duyệt (nếu không: kiểm HTTP 200 + test render Blade); `testids.md` liệt kê mọi `data-testid`.

### WP-I1: Identity lõi (P0, T3 đến T4)
- **Sở hữu**: `M/Identity/{Domain,Application,Infrastructure,Presentation}/Account/**`, `M/Identity/Infrastructure/Auth/**` (`UserRecord`, `IdentityUserProvider`, `SessionAuthorizer`, `SessionCurrentActor`, `ThrottleLogins`, `StepUpStore`, `LaravelSecretCipher`), `M/Identity/Database/Migrations/*identity_users*`, `*identity_password_histories*`, `*identity_login_attempts*`, `M/Identity/Presentation/Filament/Pages/{Login,TwoFactor,Profile}*.php`, `M/Identity/Presentation/Http/Middleware/**`, `M/Identity/Resources/lang/vi/**` (bộ gộp), `T/{Unit,Feature}/Modules/Identity/Account/**`. **Không** sở hữu `IdentityServiceProvider.php` (K2) và `config/auth.php` (yêu cầu qua K2).
- **Tiền đề**: WP-C, WP-K2.
- **Sản phẩm**: mục 6.1: `Authenticate`, `CompleteTwoFactorChallenge`, `ConfirmStepUp`, `Logout`, `ChangeOwnPassword`, `Begin/ConfirmTwoFactorEnrollment`, `RegenerateRecoveryCodes`, `RegisterUser`, `EditUser`, `AssignRole`, `Lock/UnlockUser`, `AdminResetPassword`, `ResetTwoFactor`, `SwitchDemoUser`; `INV-IDN-1..10`; `UserRecord` ngoại lệ Filament MFA; `Authorizer` đọc quyền từ DB, cache theo `roles.version`; **spike 1 giờ đầu**: xác nhận `AppAuthentication` + `isRequired` theo vai (đọc `vendor/filament/filament/src/Panel/Concerns/HasAuth.php:690` và `Auth/MultiFactor/App`); nếu không khả thi dùng phương án dự phòng (CONTRACT 6.1).
- **Nghiệm thu**: `LoginThrottleAndLockoutTest`, `TwoFactorReplayRejectedTest`, `AdminMustEnrollTwoFactorTest`, `StepUpRequiredTest`, `LastAdminGuardTest`, `PasswordPolicyTest`, `SelfLockForbiddenTest`, `SessionAbsoluteExpiryTest`, `DemoUserSwitchTest`, `GuestRedirectedToLoginTest` (thay `ExampleTest`).

### WP-I2: Identity vai trò và giao diện (P0 trang; P1 token)
- **Sở hữu**: `M/Identity/{Domain,Application,Infrastructure,Presentation}/{Role,Token}/**`, `M/Identity/Presentation/Filament/Pages/UsersAndRolesPage.php` + `Widgets/PermissionMatrix.php`, migrations `*identity_roles*`, `*identity_role_permissions*`, `*identity_api_tokens*`, `M/Identity/Database/Seeders/IdentityDemoSeeder.php`, `PermissionCatalog`, lệnh `sf:permissions:sync`.
- **Tiền đề**: WP-C; ghép thật với I1.
- **Sản phẩm**: `CreateRole`, `UpdateRolePermissions`, `GetPermissionMatrix` (cộng hai hàng bất biến), `ListUsers`, `ListRoles`; trang `tai-khoan`; `IssueApiToken`/`RevokeApiToken` (P1); `TodayContributor` của Identity.
- **Nghiệm thu**: `PermissionMatrixTest`, `RolePermissionChangeAuditedTest`, `AdminCoreGrantsProtectedTest`, A24 xanh (`PermissionCatalogTest`), `ApiTokenScopeTest` (P1).

### WP-A1: Audit lõi (P0, T3)
- **Sở hữu**: `M/Audit/{Domain,Application,Infrastructure,Presentation}/Trail/**`, `M/Audit/Database/Migrations/*audit_*`, `M/Audit/Presentation/Filament/Pages/AuditTrailPage.php`, `M/Audit/Resources/**`, `T/**/Modules/Audit/Trail/**`.
- **Tiền đề**: WP-C, WP-K2.
- **Sản phẩm**: `DbAuditRecorder` (chuỗi băm CAS, `recordSecurityEvent` ngoài giao dịch, `countInCurrentTransaction`), `audit_chain_head`, `CheckpointAuditChain` + lệnh `sf:audit:checkpoint`/`sf:audit:verify`, `SearchAuditTrail`, `GetObjectHistory`, `ExportAuditCsv`, `VerifyAuditChain`; trang Lịch sử sửa với bộ lọc SPEC 18 (người, đối tượng, trường, khoảng ngày, tab Bảo mật); `AuditQuery` Contract.
- **Nghiệm thu**: `AuditChainTamperDetectedTest` (sửa DB thủ công bị phát hiện), `AuditSameTransactionRollbackTest`, `SensitiveValuesMaskedTest`, `AuditNoBlindCountLeakTest`, `AuditAppendOnlyTriggerTest`.

### WP-A2: Audit sức khoẻ (P1, T4)
- **Sở hữu**: `M/Audit/**/Health/**`, trang `SystemHealthPage`, route `/health/ready`, `M/Audit/Database/Seeders/**`.
- **Sản phẩm**: `RunHealthChecks`, `RunIntegrityChecks` (gom `HealthCheck`, `IntegrityCheck` của mọi module), lệnh `sf:integrity:check`.
- **Nghiệm thu**: `HealthReadyMinimalTest` (không lộ chi tiết), `IntegrityDetectsOrphanProductKeyTest`.

### WP-CAT: Catalog (P0, T3)
- **Sở hữu**: `M/Catalog/**` (mọi tầng, lát `Product, Combo, Area, Carrier`), `T/**/Modules/Catalog/**`.
- **Tiền đề**: WP-C, WP-K2.
- **Sản phẩm**: mục 6.3 đầy đủ; `ComboSplitter`, `CarrierIdentifier` (định dạng + GHN mẫu), `CatalogDeactivationCheck` tập hợp; trang `san-pham` (sản phẩm, combo `BangCombo`, khu, đơn vị); seeder `CatalogDemoSeeder` (15 sản phẩm, 4 combo, 6 khu, 7 đơn vị vận chuyển, mã Salework **khớp `e2e/scenario/day.py`**).
- **Nghiệm thu**: `ComboSplitTest` (Cặp gội xả, Xả+Oil, Kem ủ+Oil, Combo 3 không tách + cảnh báo), `RenameShowsEverywhereTest` (phần Catalog), `ProductKeyImmutableTest`, `NoDeleteTest`, `CarrierFormatTest`, `CupFlagsIndependentTest`.

### WP-L1: Ledger lõi (P0, T3, quan trọng)
- **Sở hữu**: `M/Ledger/{Domain,Application,Infrastructure,Presentation}/{Entry,Baseline}/**`, migrations `*ledger_entries*`, `*ledger_baselines*`, `*ledger_baseline_lines*`, `M/Ledger/Presentation/Filament/Pages/LedgerPage.php`, `M/Ledger/Database/Seeders/Ledger{Baseline,History}DemoSeeder.php`, `M/Ledger/Resources/lang/vi/**` (gói lõi: bộ gộp), `T/**/Modules/Ledger/{Entry,Baseline}/**`.
- **Tiền đề**: WP-C, WP-K2 (và bản giả `BusinessDayLock`).
- **Sản phẩm**: `LedgerWriter` (đường ghi duy nhất, gọi `BusinessDayLock::admit` từng dòng), `LedgerPostingService`, `StockCalculator` (mục 10.3), `StockQuery`, `AreaMovements`, `LedgerStatistics`, `PostManualEntry`, `PostAreaTransfer`, `CompleteOneEndedTransfer`, `PostFromSource`, `ReverseSource`, `EstablishBaseline`, `ImportHistoricalEntries`, `ListLedgerEntries`, `GetStockOverview`, `ListOneEndedTransfers`; trigger + `AppendOnlyRecord`; trang Sổ kho (tab Sổ + tab Tồn kho chỉ Admin, tồn âm cảnh báo, ghi dòng, chuyển khu); `HistoryGenerator` + mốc `kiem2511`.
- **Nghiệm thu**: `LedgerAppendOnlyIntegrationTest`, `SourceUniqueTest`, `ReversalOnceTest`, `StockFormulaTest` (mốc, lịch sử, quá khứ, chuyển khu không tính), `ReportClosingEqualsLiveStockTest` (phần Ledger), `NegativeStockWarnsTest`, `NoManualBeforeBaselineTest`, `PostAfterCloseRequiresPermissionAndReasonTest`, `HistoryStartsNonNegativeTest`.

### WP-L2: Ledger đề xuất và duyệt (P0, T3 đến T4)
- **Sở hữu**: `M/Ledger/**/Proposal/**`, migration `*ledger_adjustment_proposals*`, `M/Ledger/Presentation/Filament/Pages/AdjustmentApprovalPage.php`, `M/Ledger/Infrastructure/Acl/**` (tiêu thụ `LedgerVisibilityPolicy` đã đăng ký), `M/Ledger/Database/Seeders/ProposalDemoSeeder.php`, `T/**/Modules/Ledger/Proposal/**`.
- **Tiền đề**: WP-L1 (miền `Entry` để ghi dòng `adjustment`); bản giả `LedgerPosting` trước đó.
- **Sản phẩm**: `ProposeAdjustment`, `ApproveAdjustment` (+ step-up + `INV-LED-13` + `CHECK` DB), `RejectAdjustment`, `WithdrawAdjustment`, `ListAdjustmentProposals` (lọc `ProposalVisibility` + `LedgerVisibilityPolicy`), `GetProposalPreview`; trang Duyệt điều chỉnh; seed `DC-001..DC-005`.
- **Nghiệm thu**: `SelfApprovalForbiddenTest` (cả Admin), `Admin2CanApproveAdminProposalTest`, `StaffSeesOnlyOwnProposalsTest`, `ApprovalChangesLiveStockNotSnapshotTest` (phần Ledger, ghép với S1), `ApproveOnceTest`, `ProposalStateMachineTest`.

### WP-F1: Fulfillment Day (khoá ngày) (P0, **T3 sáng, ưu tiên cao nhất sau K2**)
- **Sở hữu**: `M/Fulfillment/**/Day/**`, migrations `*fulfillment_business_days*`, `*fulfillment_day_lock_events*`, `M/Fulfillment/Infrastructure/Bindings/DayBindings.php` (bind `BusinessDayLock`), bộ gộp dịch của module (`M/Fulfillment/Resources/lang/vi/{errors,ui,enums}.php`, gói lõi đầu tiên của module sở hữu), `T/**/Modules/Fulfillment/Day/**`.
- **Tiền đề**: WP-C, WP-K2.
- **Sản phẩm**: `EloquentBusinessDayLock` (mục 10.5), `CloseDay`, `ReopenDay`, `DayCloseChecklist` (nhận dữ kiện qua cổng, nối thật khi F2/F4 xong), `GetDayStatus`, `GetDayCloseChecklist`; `FailClosedBusinessDayLock` làm mặc định nếu binding thiếu.
- **Nghiệm thu**: `DayLockAdmitTest` (open, closed, after-close), `CloseDayRaceTest` (SQLite tuần tự), `StaffNeverReopensDayTest`, `ReopenRequiresReasonAndStepUpTest`, `DayLockEventsAppendOnlyTest`.

### WP-F2: Fulfillment PrintSession + Supplement (P0, T3 đến T4)
- **Sở hữu**: `M/Fulfillment/**/{PrintSession,Supplement}/**`, migrations `*fulfillment_print_sessions*`, `*session_transmissions*`, `*session_slips*`, `*slip_lines*`, `*slip_revisions*`, `*supplements*`, `*supplement_lines*`, `M/Fulfillment/Presentation/Filament/{Pages/PrintSessionsPage.php,Widgets/DailyStatsWidget.php}`, `M/Fulfillment/Infrastructure/Acl/{SalesLedgerPortAdapter,ProductLookupAdapter}.php`, seeder `PrintSessionDemoSeeder`, `SupplementDemoSeeder`, `T/**/Modules/Fulfillment/{PrintSession,Supplement}/**`.
- **Tiền đề**: WP-F1 (khoá ngày), WP-C (Contracts `LedgerPosting`; bản giả đến khi L1 xong).
- **Sản phẩm**: `ReceiveSkillPayload` (Salework → `ProductKey`, gộp theo mã phiên, idempotent `payloadHash`), `BuildSessionFromFile`, `SimulateSkillSend` (+ JSON xem trước), `ConfirmPrintSession` (−122 một lần; `confirmation_revision`), `UndoSessionConfirmation` (đảo cả bổ sung), `Draft/Post/CancelSupplement`, `AddSupplementAfterConfirmation`, `UndoSupplement`, `CorrectSlipFromExcel` (phần miền; trang do F4), `GetDailyStats`, `ListSessions`, `PreviewConfirmation`, `PendingExports` Contract, `SessionStatistics`; trang Phiên in đơn (chọn ngày, nút "Thêm hàng bổ sung", "Giả lập skill gửi phiên mới", thống kê ngày sản phẩm × phiên × kênh + HT + NS).
- **Nghiệm thu**: `ConfirmWritesMinus122OnceTest`, `ConfirmTwiceImpossibleTest`, `SupplementMappingTest` (quà→`gift`, bù→`replacement`, hỏa tốc/ngoài sàn→`order_export`, `tru_ton=false` bỏ), `UndoConfirmationTest` (đảo cả bổ sung, xác nhận lại lần 2 dùng nguồn `~2`), `SimulateSkillSendOnceTest`, `SlipConflictNotOverwrittenTest`, `ReceiveRejectsUnknownSaleworkCodeTest`, `DailyStatsRespectsFlagsTest`.

### WP-F3: Fulfillment Shipment + Handover (P0, T3 đến T4)
- **Sở hữu**: `M/Fulfillment/**/Shipment/**`, migrations `*fulfillment_shipments*`, `*shipment_events*`, `M/Fulfillment/Presentation/Filament/Pages/ShipmentsPage.php`, `M/Fulfillment/Infrastructure/Contract/{ShipmentTrackingService,ShipmentHandoverService,ShipmentStatisticsService}.php`, seeder `ShipmentDemoSeeder` (94 mã P1 + mã 26/11), `T/**/Modules/Fulfillment/Shipment/**`.
- **Tiền đề**: WP-C (Contracts), WP-K2; `CarrierCatalog` bản giả đến khi CAT xong.
- **Sản phẩm**: `PreviewPastedCodes`, `RegisterTrackingCodes` ("Lưu N mã hợp lệ"), `FlagShipment`/`Unflag`, `ScanHandover`, `AdvanceShipment`, `ListShipments`, `GetShipmentHistory`, `CountShipmentsByCarrier`; `ShipmentTransitionPolicy`; trang Vận đơn (đếm theo đơn vị, nút "Thêm hàng bổ sung", cảnh báo trùng/lạ).
- **Nghiệm thu**: `PastedCodesPersistTest`, `ShipmentTransitionTest` (chuỗi 5 bước + nhánh phụ), `HandoverDuplicatesAndUnknownWarnTest`, `ShipmentCodeUniqueGloballyTest`, `PasteBoundToDayLockTest`, `HandoverNotDateBoundTest`.

### WP-F4: Fulfillment Reconciliation + chốt ngày UI (P0, T4)
- **Sở hữu**: `M/Fulfillment/**/Reconciliation/**`, migrations `*reconciliation_files*`, `*mismatch_explanations*`, `M/Fulfillment/Infrastructure/Service/CannedScenarioReader.php`, `M/Fulfillment/Presentation/Filament/Pages/ReconciliationPage.php`, seeder `ReconciliationDemoSeeder`, `T/**/Modules/Fulfillment/Reconciliation/**`.
- **Tiền đề**: WP-F1, WP-F2 (phiếu), WP-F3 (số mã theo kênh).
- **Sản phẩm**: `UploadReconciliationFile`, `ExplainMismatch`, `GetReconciliation`, `SlipComparator`, `OrderCountMatcher` (Shopee 18/18, TikTok 76/76, đỏ kèm chênh), `CannedScenarioReader` (`khop`, `lech`: u30 7→8 `EX180465447`, thiếu `EX116042921`, thừa `EXMINHHOA01`), nút "Sửa theo file Excel" (gọi `CorrectSlipFromExcel` của F2), nút Chốt/Mở khoá ngày (gọi `CloseDay`/`ReopenDay` của F1), selector ngày.
- **Nghiệm thu**: `ReconciliationScenarioTest`, `OrderCountMatcherTest`, `CloseDayChecklistRealTest` (thiếu file/chưa giải thích lệch thì không chốt), `DuplicateFileRejectedTest`, `CorrectFromExcelAppendsLedgerAndKeepsHistoryTest`, `LockedDayRefusesCompareReasonUndoPasteTest`.

### WP-F5: Fulfillment SafeXlsxReader + API skill (P1, T4 đến T5)
- **Sở hữu**: `M/Fulfillment/**/Skill/**`, `M/Fulfillment/Infrastructure/Service/SafeXlsxReader.php`, `M/Fulfillment/Presentation/Http/**` (route `/api/v1/skill/sessions` và bí danh `/api/v1/skill/phien`), migration `*fulfillment_api_receipts*`, `T/Security/{SafeXlsxReaderTest,ApiTokenScopeTest,SkillApiIdempotencyTest}.php`.
- **Tiền đề**: WP-F2; token do WP-I2.
- **Sản phẩm**: mục 13.4 và 6.5 (API). Nạp `e2e/fixtures/salework_2026-11-30_*.xlsx` đọc đúng cột cho phép; JSON `e2e/fixtures/skill_*.json` nhận được.
- **Nghiệm thu**: `SafeXlsxReaderTest` (zip bomb, XXE, `.xlsm`, công thức, cột lạ, > 5000 dòng), `SkillApiIdempotencyTest` (cùng khoá cùng payload trả lại; cùng khoá khác payload 422), `E2eFixturesAcceptedTest`.

### WP-R1: Returns (P0 màn, P1 hoàn thiện, T3 đến T4)
- **Sở hữu**: `M/Returns/**` (mọi tầng, lát `Parcel, Inspection, Case`), `T/**/Modules/Returns/**`.
- **Tiền đề**: WP-C; ghép với F3 (`ShipmentTracking`, `ShipmentHandover`) và L1 (`LedgerPosting`) bằng bản giả trước.
- **Sản phẩm**: mục 6.6 đầy đủ; trang `hang-hoan` 3 tab (Quét bàn giao gọi `ShipmentHandover`, Kiện về, Hồ sơ trả hàng) + 4 ô số liệu; kiểm một hoặc gộp nhiều kiện; hồ sơ tự mở; hạn "còn x ngày/quá hạn"; seeder 21 kiện, 8 hồ sơ.
- **Nghiệm thu**: `InspectionPostsGoodUnitsOnlyTest`, `InspectOnceTest`, `NoLedgerWhenOrderNeverDeductedTest`, `ComplaintAutoOpenTest`, `ReturnCaseAdminOnlyTest`, `ComplaintHasNoCustomerFieldsTest` (A14), `HandoverTabUsesFulfillmentContractTest`, `DuplicateParcelScanWarnsTest`.

### WP-S1: StockTake lõi (P0, T3 đến T4)
- **Sở hữu**: `M/StockTake/{Domain,Application,Infrastructure}/**` (lát `Round, Count, Recount, Flow, Variance`), migrations `stocktake_*`, `M/StockTake/Infrastructure/Acl/StockTakeVisibilityPolicy.php`, `M/StockTake/Database/Seeders/**`, `T/**/Modules/StockTake/{Round,Count,Recount,Flow,Variance}/**`.
- **Tiền đề**: WP-C; ghép L1 (`StockQuery`, `AreaMovements`, `AdjustmentProposals`) và F2 (`PendingExports`) bằng bản giả trước.
- **Sản phẩm**: mục 6.7: `OpenStockTakeRound` (ảnh chụp đóng băng), `SaveCountDraft`, `SubmitAreaCount` (server tự tính tổng, `CartonExpression` không `eval`), `RecordStockFlow`/`Remove` (hai đầu, không ghi sổ), `RequestRecount`, `SubmitRecount`, `NoteVarianceReason`, `ProposeAdjustmentForVariance`, `CloseStockTakeRound` (điều kiện chốt thật + liên kết sửa), `FillDemoCounts`; `VarianceCalculator`; `StockTakeVisibilityPolicy`; seeder đợt `DK-2511` hai profile; vướng PN001 và lượt chuyển 40 chai D→A một đầu.
- **Nghiệm thu**: `SubmissionChangesVarianceTest`, `RecountAppearsForAssigneeTest`, `ApprovalChangesLiveStockNotSnapshotTest`, `OneOpenRoundTest`, `CloseConditionsAreRealTest`, `FlowTwoEndsAndRemoveBothTest`, `ExternalFlowRequiresReasonTest`, `PaperTotalsMatchAfterEFSubmitTest` (cả hai profile), `ClosedRoundFrozenTest`, `CartonExpressionTest`.

### WP-S2: StockTake giao diện (P0, T3 đến T4, **Đếm kho rất quan trọng**)
- **Sở hữu**: `M/StockTake/Presentation/**` (trang `CountPage`, `VariancePage`, widget `VarianceSummary`, views `stocktake::count.*` kể cả `tinh-thung`), `M/StockTake/Application/Count/Dto/**` (DTO màn đếm: `CountSheetView`... **do S2 và S1 thống nhất ở ngày T3 sáng rồi đóng băng**), `T/Feature/Modules/StockTake/Ui/**`.
- **Tiền đề**: WP-C; DTO truy vấn đóng băng; dùng `Fake` của S1 trước khi ghép.
- **Sản phẩm**: F-11, F-17: mỗi sản phẩm một dòng Thùng · Lẻ · Tổng (tự tính khi gõ, server tính lại), thanh tiến độ + giờ đếm + nút Nộp dính khi cuộn, chọn khu bằng nút, bản nháp tự lưu, combo khu A, ra/vào gom một mục ("Lấy đi đâu/Lấy từ đâu", lý do khi ra ngoài), yêu cầu đếm lại ở đầu, Admin "Mở đợt kiểm"; Bảng chênh tồn (Chi tiết, Yêu cầu đếm lại, Ghi/Sửa lý do, Đề xuất điều chỉnh điền sẵn, chọn đợt cũ, điều kiện chốt với liên kết).
- **Nghiệm thu**: `CountPageNeverContainsBookStockTest` (HTML + `wire:snapshot`, dùng tồn nhận dạng được 4326), A17, A18, A19, `CountPageMobileLayoutTest` (render 390 px: một dòng mỗi sản phẩm), `DraftKeptOnReloadTest`, `PageAccessMatrixTest` (Đếm kho: cả hai vai; Bảng chênh: chỉ Admin).

### WP-P1: Reporting (P0 Hôm nay, P1 Báo cáo tháng, T4)
- **Sở hữu**: `M/Reporting/**`, `T/**/Modules/Reporting/**`.
- **Tiền đề**: WP-C; ghép thật sau L1, F2, F3, R1, S1.
- **Sản phẩm**: mục 6.8: `GetTodayBoard` + trang Hôm nay (ô số + việc có dòng chi tiết thứ hai, lọc theo quyền), `GetMonthlyReportSummary`, 4 tab (Xuất theo ngày, Nhập xuất tồn, Giao theo đơn vị, Hàng hoàn), `ExportMonthlyReportCsv` (BOM, chống công thức), `TodayContributor` của mọi module do **mỗi WP module viết**, Reporting chỉ gom.
- **Nghiệm thu**: `TodayBoardComputedTest`, `TodayHidesSensitiveForStaffTest`, `ReportClosingEqualsLiveStockTest`, `DailyMatrixColumnsSumToTotalTest`, `CsvBomAndFormulaEscapeTest`, `ReportClickThroughShowsLedgerLinesTest`.

### WP-DEMO: Thế giới dữ liệu mẫu (P0, T3 khung, T4 đầy đủ, T5 kiểm)
- **Sở hữu**: `M/SharedKernel/Infrastructure/Demo/**` + `M/SharedKernel/Console/DemoCommands/**` (lệnh `sf:demo:*`), `database/seeders/**`, `T/Feature/Demo/**`, `docs/DEMO.md`. Seeder của từng module do WP module viết (cột "Sở hữu" của họ).
- **Tiền đề**: WP-K2; các seeder module tới dần.
- **Sản phẩm**: `DemoWorldSeeder` (xếp theo `order()`), `DemoWorldResetter` (`migrate:fresh`, từ chối production), `DeterministicIds`, thế giới `spec27` (mục 14.2) và `e2e30` (`sf:demo:advance`), hai profile đợt 25/11, `HistoryGenerator` (chung với L1: L1 viết thuật toán, DEMO gọi), `docs/DEMO.md` (kịch bản bấm 10 phút).
- **Nghiệm thu**: `DemoWorldConsistencyTest`, `DemoWorldDeterminismTest`, `DemoResetTest`, `E2eScenarioDayTest` (số liệu mục 3 của E2E), seed < 10 giây.

### WP-QA: Kiểm thử tích hợp và bảo mật (P0, T4 đến T5)
- **Sở hữu**: `T/Feature/Cross/**`, `T/Security/**` (trừ phần F5), `T/Feature/Demo/FridayDemoScriptTest.php`, `docs/SECURITY-TEST.md`.
- **Tiền đề**: ghép các module (mục 4).
- **Sản phẩm**: kịch bản 14.3.8 thành test đầu-cuối; test Cross: xác nhận P1 → tồn đổi → báo cáo; ngày chốt chặn mọi command `ConcernsBusinessDate` (sinh tự động); mọi test 15.5; `PageAccessMatrixTest`; `NoObjectInSessionOrLivewireStateTest`; `PiiNotStoredTest`; rà `SecureHeaders`, CSP Report-Only.
- **Nghiệm thu**: toàn bộ test 15.4 và 15.5 xanh; danh sách rủi ro còn lại ghi vào `docs/SECURITY-TEST.md`.

### WP-DOC: Tài liệu (P1, T3 đến T5)
- **Sở hữu**: `docs/**` **trừ** `docs/architecture/**`, `docs/_design/**`, `docs/requirements/**`, `docs/ops/**`, `docs/DEMO.md`, `docs/SECURITY-TEST.md`; gồm `docs/USER_GUIDE.md`, `docs/SECURITY.md`, `docs/RUNBOOK.md` (tham chiếu `docs/ops`), `docs/API.md` (Contracts + API skill), `docs/MODULES.md`, `docs/GLOSSARY.md`, `src/README.md` (cài, chạy, test, demo).
- **Sản phẩm**: tiếng Việt, ngắn, đúng hợp đồng; hướng dẫn người dùng theo màn (thay `config/huong_dan.php` khi màn mới xong).
- **Nghiệm thu**: mọi lệnh trong tài liệu chạy được trên máy dev; liên kết không gãy.

### WP-X: Bóc nháp cũ (P1, **cuối**, T5 chiều)
- **Sở hữu**: `src/app/Support/**`, `src/app/Filament/**`, `src/app/Models/User.php`, `src/tests/Feature/{KhoTest,HangHoanTest,DemKhoTest,BanPhacThaoTest,ExampleTest}.php`, `src/resources/views/filament/{chuyen-vai-tro,dem-kho,phien-in-don}/**`, `src/routes/web.php` phần `/vai-tro`, `config/huong_dan.php` cũ.
- **Tiền đề**: mọi màn đã có bản mới **và** mọi test cũ đã có tương đương (bảng mục 6); `tests/Architecture/LegacyRetiredTest` chuẩn bị sẵn.
- **Sản phẩm**: xoá nháp cũ, `sf.legacy_ui=false`, thêm `NoLegacyStoreTest` (không còn `App\Support\Kho`).
- **Nghiệm thu**: toàn bộ suite xanh; `A15`/L15 xanh.

---

## 4. Thứ tự, làn song song và tích hợp

### 4.1 Lịch

| Ngày | Làn A (nền) | Làn B (miền) | Làn C (màn) | Mốc ra |
|---|---|---|---|---|
| **T2 30/11** | K1 (sáng) → C, K2 song song; ARCH, OPS khung | (chờ C) | (chờ K2) | Kernel + Contracts đóng băng; CI dựng được; **ghi nhận mốc "Contracts frozen" lúc cuối ngày** |
| **T3 01/12** | K2 hoàn tất, UI bắt đầu, DEMO khung | CAT, L1, L2, F1 (sáng), F2, F3, S1, R1, A1, I1 (spike 2FA đầu ngày) song song bằng bản giả | S2, I2, DOC | mỗi lõi xanh với bản giả; **F1 (khoá ngày) và L1 (sổ) vào thật cuối ngày** |
| **T4 02/12** | DEMO đầy đủ, A2, F5 | F4, tích hợp thật các cạnh (F2↔L1, S1↔L1/F2, R1↔L1/F3, P1↔tất cả), I1/I2 hoàn tất | trang nối dịch vụ thật; WP-QA bắt đầu | **18:00 cắt phạm vi** (mục 4.3) |
| **T5 03/12** | QA, rà bảo mật, 390 px | sửa lỗi tích hợp | WP-X nếu hồi quy xanh; **12:00 đóng băng tính năng** | diễn tập lần 1 và 2 |
| **T6 04/12** | diễn tập sáng; chỉ sửa lỗi đã biết | | | demo |

### 4.2 Đường găng
`K1 → K2 (bus + giao dịch + audit port) → F1 (BusinessDayLock) + L1 (LedgerPosting) → F2 (xác nhận P1) → DEMO (27/11) → QA (FridayDemoScriptTest)`. Mọi thứ khác chạy song song hoặc cắt được. Lead theo dõi đường găng hằng ngày lúc 09:00 và 15:00.

### 4.3 Thang cắt phạm vi (chốt 18:00 thứ Tư nếu trễ)

| Mức | Nội dung | Hành động nếu trễ |
|---|---|---|
| **P0** (không cắt) | K1, C, K2, ARCH, I1 (đăng nhập, 2FA Admin, Authorizer, tài khoản), I2 (ma trận), A1, CAT, L1, L2, F1, F2, F3, F4 (Canned), S1, S2, P1 (Hôm nay), DEMO `spec27`, QA kịch bản Friday | giảm tính năng phụ trong màn, không bỏ màn |
| **P1** | R1 (hồ sơ nâng cao), P1 Báo cáo tháng + CSV, A2 sức khoẻ, F5, OPS đầy đủ, DEMO `e2e30`, DOC, UI hoàn thiện | màn tương ứng hiện **màn nháp cũ** (`sf.legacy_ui`), nhãn "Dữ liệu mẫu"; **không trộn** vào kịch bản demo |
| **P2** | token API UI, CSP chế độ chặn, four-eyes, outbox, chuỗi băm sổ kho | sau 04/12 |

Quy tắc cắt: thà bỏ P1/P2 hơn bỏ test bảo mật lõi (`SelfApprovalForbiddenTest`, `LedgerAppendOnlyIntegrationTest`, `LockedDayRefusesEveryWriteTest`, `CountPageNeverContainsBookStockTest`, `AuditChainTamperDetectedTest`).

### 4.4 Thứ tự ghép thật (mỗi mốc có test Cross xanh trước khi sang mốc sau)
1. **K2 ↔ A1 ↔ I1**: bus chạy với `Authorizer` và `AuditRecorder` thật (không còn bản giả). Test: `AuditCompletenessRollbackTest`, đăng nhập thật.
2. **F1 ↔ L1**: `BusinessDayLock` thật vào `LedgerWriter`. Test: ghi vào ngày chốt bị từ chối ở cả bus lẫn writer.
3. **F2 ↔ L1**: xác nhận P1 ghi −122. Test: `ConfirmWritesMinus122OnceTest` (thật).
4. **L2 ↔ S1**: duyệt đổi tồn không đổi ảnh chụp; `StockTakeVisibilityPolicy` vào `ListAdjustmentProposals`.
5. **S1 ↔ F2/L1**: điều kiện chốt đợt thật (`PendingExports`, `oneEndedTransfers`).
6. **F3 ↔ R1 ↔ L1**: báo hoàn, nhận kiện, kiểm hàng (chỉ chai đạt).
7. **P1 ↔ tất cả**: Hôm nay và báo cáo tính từ số thật; tồn cuối = `stockOf`.
8. **DEMO ↔ tất cả**: `sf:demo:seed` dựng đủ thế giới; `DemoWorldConsistencyTest`.

---

## 5. Ma trận sở hữu thư mục (tóm tắt; chi tiết ở mục 3)

| Đường dẫn | Chủ |
|---|---|
| `M/SharedKernel/{Domain,Application}` | K1 |
| `M/SharedKernel/Infrastructure/{Bus,Time,Persistence,Security,Console}`, `Presentation/Support`, `Database` | K2 |
| `M/SharedKernel/Presentation/Ui`, `Resources/views`, `public/css`, `resources/views/stockforest` | UI |
| `M/SharedKernel/Infrastructure/Demo`, `Console/DemoCommands`, `database/seeders` | DEMO |
| `M/*/Contracts`, `M/*/Testing`, `M/*/*Module.php` | C |
| `M/Identity/**/Account`, `M/Identity/Infrastructure/Auth` | I1 |
| `M/Identity/**/{Role,Token}` | I2 |
| `M/Audit/**/Trail` | A1 |
| `M/Audit/**/Health` | A2 |
| `M/Catalog/**` | CAT |
| `M/Ledger/**/{Entry,Baseline}`, `LedgerPage` | L1 |
| `M/Ledger/**/Proposal`, `AdjustmentApprovalPage` | L2 |
| `M/Fulfillment/**/Day` | F1 |
| `M/Fulfillment/**/{PrintSession,Supplement}` | F2 |
| `M/Fulfillment/**/Shipment` | F3 |
| `M/Fulfillment/**/Reconciliation` | F4 |
| `M/Fulfillment/**/Skill`, `SafeXlsxReader`, `Presentation/Http` | F5 |
| `M/Returns/**` | R1 |
| `M/StockTake/{Domain,Application,Infrastructure}/**` | S1 |
| `M/StockTake/Presentation/**`, `Application/Count/Dto` | S2 |
| `M/Reporting/**` | P1 |
| `tests/Architecture/**` | ARCH |
| `tests/Feature/Cross`, `tests/Security` (trừ F5) | QA |
| `docker/**`, `.github/**`, `scripts/**` | OPS |
| `docs/**` (ngoài vùng lead/OPS/DEMO/QA) | DOC |
| `app/Support/**`, `app/Filament/**` cũ, test cũ | X (cuối) |

---

## 6. Ánh xạ test cũ sang test mới (đặc tả chạy được; chuyển TRƯỚC khi xoá mã cũ)

| Test cũ (`src/tests/Feature`) | Test mới (module, WP) |
|---|---|
| `KhoTest::test_xac_nhan_phien_1_ghi_dung_122_san_pham_va_khong_xac_nhan_hai_lan` | `ConfirmWritesMinus122OnceTest` (Fulfillment, F2) |
| `KhoTest::test_ngay_da_chot_tu_choi_moi_ghi_cho_ca_hai_vai` | `LockedDayRefusesEveryWriteTest` (Cross, QA + F1) |
| `KhoTest::test_nhan_vien_khong_chot_va_khong_mo_khoa_ngay` | `StaffNeverReopensDayTest` (F1) |
| `KhoTest::test_ma_dan_vao_duoc_luu_lai` | `PastedCodesPersistTest` (F3) |
| `KhoTest::test_nop_so_dem_doi_bang_chenh_va_dem_mu` | `SubmissionChangesVarianceTest` + `CountPageNeverContainsBookStockTest` (S1, S2) |
| `KhoTest::test_yeu_cau_dem_lai_hien_cho_nguoi_duoc_giao_va_doi_dong_chenh` | `RecountAppearsForAssigneeTest` (S1) |
| `KhoTest::test_duyet_doi_ton_hien_tai_nhung_khong_doi_ton_so_da_chup` | `ApprovalChangesLiveStockNotSnapshotTest` (L2 + S1) |
| `KhoTest::test_khong_tu_duyet_de_xuat_cua_chinh_minh` và `BanPhacThaoTest::test_khong_tu_duyet_de_xuat_cua_minh` | `SelfApprovalForbiddenTest` (L2) |
| `KhoTest::test_nhan_vien_khong_thay_de_xuat_dang_cho_cua_nguoi_khac` | `StaffSeesOnlyOwnProposalsTest` (L2) |
| `KhoTest::test_doi_ten_san_pham_hien_o_noi_khac` | `RenameShowsEverywhereTest` (CAT + QA) |
| `KhoTest::test_kiem_hang_hoan_chi_cong_kho_so_chai_dat` và `HangHoanTest::test_kiem_hang_tu_dong_cua_kien_chi_cong_chai_dat` | `InspectionPostsGoodUnitsOnlyTest` (R1) |
| `KhoTest::test_bao_cao_ky_cuoi_bang_ton_hien_tai` | `ReportClosingEqualsLiveStockTest` (L1 + P1) |
| `KhoTest::test_khong_co_doi_tuong_php_trong_session` | `NoObjectInSessionOrLivewireStateTest` (QA) + A19 |
| `KhoTest::test_chuyen_khu_khi_dem_ghi_hai_dau_va_bu_dung_cho_khu_da_dem_truoc`, `test_hang_ra_khoi_kho_can_ly_do_va_chi_co_mot_dau`, `test_chuyen_khu_sai_bi_tu_choi`, `DemKhoTest::test_ghi_hang_chuyen_giua_hai_khu_tu_man_dem_kho`, `test_hang_ra_ngoai_kho_phai_co_ly_do` | `FlowTwoEndsAndRemoveBothTest`, `ExternalFlowRequiresReasonTest`, `InvalidTransferRejectedTest` (S1) |
| `KhoTest::test_nop_not_khu_e_va_f_thi_so_thuc_dem_trung_phieu_giay` | `PaperTotalsMatchAfterEFSubmitTest` (S1, hai profile) |
| `KhoTest::test_hai_viec_con_vuong_cua_dot_kiem_25_11` | `CloseConditionsAreRealTest` (S1) |
| `DemKhoTest::test_mot_dong_moi_san_pham_va_khong_lo_ton_so` | `CountPageNeverContainsBookStockTest` + `CountPageMobileLayoutTest` (S2) |
| `DemKhoTest::test_nhap_nop_khu_va_khoa_lai`, `test_thieu_gio_thi_khong_nop`, `test_ban_nhap_duoc_giu_khi_tai_lai`, `test_dem_lai_hien_cho_nguoi_duoc_giao` | `SubmitAreaCountTest`, `CountTimeRequiredTest`, `DraftKeptOnReloadTest`, `RecountShownOnCountPageTest` (S1/S2) |
| `HangHoanTest::test_ba_tab_hien_du_lieu_mau`, `test_quet_ban_giao_chuyen_trang_thai_ma`, `test_nhan_vien_khong_sua_ho_so_admin_thi_duoc` | `ReturnsPageThreeTabsTest`, `HandoverScanTest`, `ReturnCaseAdminOnlyTest` (R1, F3) |
| `BanPhacThaoTest::test_nhan_vien_de_xuat_admin_duyet_so_kho_cap_nhat` | `ProposeThenApproveUpdatesLedgerTest` (L2) |
| `BanPhacThaoTest::test_nhan_vien_khong_thay_muc_chenh_cua_dot_kiem_trong_so_kho` | `StaffCannotSeeOpenRoundAdjustmentsTest` (L2 + S1) |
| `BanPhacThaoTest::test_doi_chieu_*` (4 test) | `ReconciliationScenarioTest`, `CloseDayChecklistRealTest`, `ReconciliationNeedsConfirmedExportForLedgerTest` (F4) |
| `BanPhacThaoTest::test_ma_hoa_toc_va_ngoai_san_khai_tay_hien_o_van_don`, `test_ma_khai_tay_sai_thi_khong_cho_xac_nhan` | `ManualSupplementCreatesShipmentTest`, `InvalidManualCodeBlocksConfirmTest` (F2, F3) |
| `ExampleTest::test_the_application_returns_a_successful_response` (đang hỏng từ trước) | `GuestRedirectedToLoginTest` (I1) |

---

## 7. Danh sách kiểm tra cuối cho lead (cổng chuyển giai đoạn)

| Cổng | Điều kiện |
|---|---|
| Contracts frozen (T2 tối) | K1, C xong; A04 xanh; mọi interface có bản giả; `change-requests/` trống hoặc đã duyệt |
| Kernel live (T3 trưa) | K2 xong; command mẫu qua 12 bước; `PipelineFailClosedTest` xanh |
| Lõi xanh (T3 tối) | CAT, L1, F1, A1 vào thật; còn lại xanh với bản giả; Architecture xanh |
| Slice dọc "xác nhận P1" (T4 trưa) | K2+A1+I1+F1+F2+L1 thật: `ConfirmWritesMinus122OnceTest` xanh với audit thật và khoá ngày thật |
| Cắt phạm vi (T4 18:00) | theo mục 4.3 |
| Đóng băng (T5 12:00) | không thêm tính năng; chỉ sửa lỗi; WP-X chỉ chạy khi hồi quy xanh |
| Diễn tập (T5 tối, T6 sáng) | `FridayDemoScriptTest` xanh; `sf:demo:reset` + `sf:demo:seed` trong 10 giây; 390 px rà xong; `ProductionSafetyGuardTest` xanh |
