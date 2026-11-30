# StockForest: HỢP ĐỒNG KIẾN TRÚC (CONTRACT)

| | |
|---|---|
| Trạng thái | **RÀNG BUỘC (BINDING)**. Mọi agent và lập trình viên đọc tệp này đầu tiên và tuân thủ từng dòng |
| Phiên bản | 1.0, ngày 30/11/2026 (demo cho sếp: thứ Sáu 04/12/2026) |
| Tác giả | Kiến trúc sư trưởng kiêm giám khảo, sau khi chấm ba đề xuất trong `docs/_design/` |
| Nguồn nghiệp vụ | `_sao_luu/ke_hoach_chot_chuc_nang/SPEC.md` (thắng khi lệch), `gaps.json`, `sheets.json`, `DANG_DO.md`, `Resources/Phan_tich_chuc_nang_app.md`, `docs/requirements/E2E-SCENARIO.md` |
| Đọc kèm | `MODULE-MAP.md` (bản đồ), `WORK-PACKAGES.md` (gói việc, quyền sở hữu tệp), `adr/` (lý do quyết định) |
| Quy ước ngôn ngữ | Văn xuôi tiếng Việt. **Mọi định danh mã nguồn bằng tiếng Anh, ASCII**. Chuỗi hiển thị cho người dùng chỉ nằm trong `lang/vi` |

**Quy tắc thay đổi hợp đồng.** Phần `Contracts/`, bảng DB (mục 8), danh mục quyền (mục 9), danh mục lỗi (mục 11) và danh mục sự kiện (mục 7) bị **đóng băng** sau WP-00. Muốn đổi: mở một yêu cầu thay đổi trong `docs/architecture/change-requests/<ngày>-<tên>.md`, chủ dự án (lead) duyệt, người giữ WP-00 sửa tệp này và `Contracts/` **trước**, rồi mới sửa mã. Không ai được sửa lén `Contracts/` của module khác.

**Từ khoá.** "PHẢI", "CẤM", "ĐƯỢC PHÉP" mang nghĩa ràng buộc. Mọi PHẢI/CẤM có test kiến trúc hoặc test hành vi tương ứng (mục 16, mục 18).

---

## 1. Phán quyết: chấm ba đề xuất và các quyết định đã chốt

### 1.1 Bảng chấm (thang 1 đến 5)

| Tiêu chí | `ddd-purist` | `laravel-pragmatist` | `security-integrity` |
|---|:-:|:-:|:-:|
| Bám SPEC.md và bất biến | 5 | 4 (có bảng số dư lưu sẵn, trái "giá trị suy diễn không lưu") | 5 |
| Đúng DDD (ranh giới, aggregate, cổng) | 5 | 3 | 3 |
| Hợp Laravel 13 + Filament 5 | 3 (miền cấm cả Carbon, bus 9 tầng, outbox) | 5 | 4 |
| An toàn khi nhiều AI agent làm song song | 5 (Contracts đóng băng, bản giả `InMemory*`, bảng sở hữu) | 4 | 3 (WP-00 quá nặng) |
| Bảo mật | 4 | 3 | 5 |
| Khả thi cho demo 04/12 (còn 4 ngày làm việc) | 2 | 5 | 3 |
| **Tổng** | **24** | **24** | **23** |

Ba đề xuất ngang điểm và **cùng một xương sống** (9 module, không FK chéo module, sổ chỉ-thêm, audit chuỗi băm, Contracts + bản giả, Filament plugin theo module). Vì vậy hợp đồng này là **bản lai có chủ ý**:

- Từ `ddd-purist` lấy: ranh giới module, đồ thị tầng, `Contracts` kèm DTO, cổng ở SharedKernel đảo phụ thuộc, `InMemory*` đóng băng trước, lớp miền thuần PHP, bảng quyền chi tiết, tách test kiến trúc.
- Từ `laravel-pragmatist` lấy: **không outbox, không bus bên thứ ba** (chỉ một bus nội bộ nhỏ), cột đánh dấu nullable thay cho chỉ mục từng phần, `ModuleDescriptor`, chiến lược "bóc dần" (strangler) giữ màn cũ chạy đến khi thay xong, `Table::records()` với DTO, thang cắt phạm vi.
- Từ `security-integrity` lấy: pipeline **fail-closed** (thiếu quyền/khoá ngày/audit là từ chối), bước `AuditCompleteness` bắt buộc ở mọi môi trường, đếm mù bằng **kiểu dữ liệu**, step-up, `SafeXlsxReader`, `ProductionSafetyGuard`, vai trò DB tối thiểu, trigger chỉ-thêm, mô hình đe dọa làm bộ test bảo mật.

### 1.2 Giải quyết tường minh mọi bất đồng

| # | Chủ đề | `ddd` | `pragmatist` | `security` | **QUYẾT ĐỊNH (RÀNG BUỘC)** |
|---|---|---|---|---|---|
| D-01 | Tên module sổ kho | `Ledger` | `Inventory` | `Inventory` | **`Ledger`** (glossary của dự án: SoCai = Ledger) |
| D-02 | Tên module đơn hàng | `Fulfilment` | `Fulfillment` | `Orders` | **`Fulfillment`** (chính tả Mỹ, thống nhất toàn dự án) |
| D-03 | Chủ sở hữu khoá ngày | `Fulfilment` (cổng ở kernel) | `Inventory` | `Orders` + trigger đọc chéo bảng | **`Fulfillment` sở hữu `BusinessDay`**, cài cổng kernel `BusinessDayLock`. **CẤM trigger DB đọc bảng module khác.** Phòng thủ chiều sâu bằng cách `LedgerWriter` (đường ghi duy nhất của Ledger) **cũng** gọi `BusinessDayLock::admit` cho mọi dòng, không chỉ dựa vào middleware |
| D-04 | Công thức tồn | mốc + dòng theo `effective_at` | bảng `stock_balances` được cập nhật | mốc + `watermark` theo id | **Không lưu tồn.** `stock = baseline.qty + Σ dòng không-lịch-sử, không phải chuyển khu` (mục 10.3). Dòng lịch sử (`is_history`, `business_date ≤ ngày mốc`) chỉ dùng để tính ngược. Không dùng watermark id. Không bảng số dư |
| D-05 | Outbox / sự kiện bất đồng bộ | outbox | không outbox, sau commit | sau commit | **Không outbox.** Sự kiện miền phát **sau commit**, người nghe chạy đồng bộ, phải idempotent, lỗi người nghe chỉ ghi log. Nhất quán mạnh luôn qua `Contracts` đồng bộ trong cùng giao dịch. Outbox là việc sau 04/12 (ADR-0002) |
| D-06 | Số vai trò mỗi người | nhiều | một | một | **Một vai trò mỗi người** (`identity_users.role_key`). Quyền là hợp từ một vai. Đổi sang nhiều vai sau này không đổi `Permission` |
| D-07 | Nơi khai báo quyền | `PermissionProvider` mỗi module | enum mỗi module | một enum ở kernel | **Mỗi module một enum `Contracts\<Module>Permission`** + bảng chuẩn ở mục 9 (một nơi duy nhất để rà soát). Hai điều "không ai có" (tự duyệt, sửa đè sổ) là **bất biến, không phải quyền** |
| D-08 | Kiểu khoá chính | ULID + `seq` | `bigIncrements` | ULID + `seq` | Thực thể sửa được: **`id char(26)` ULID**. Bảng chỉ-thêm (sổ, audit, sự kiện lịch sử): **`seq bigIncrements` + mã đọc được `code`**. Mã hiển thị (`2711-P1`, `SK000123`, `DC-006`) là cột `code` riêng do `SequenceGenerator` cấp |
| D-09 | Kiểu handler | `__invoke` + bus 9 middleware | lớp nền `CommandHandler` | `UseCaseBus` 11 bước | **Bus nhỏ với pipeline cố định** (mục 4.5). Handler là `final class XHandler { __invoke(XCommand) }`, **không có lớp nền**. Pipeline làm các việc cắt ngang để không handler nào quên |
| D-10 | Độ thuần của miền | `Domain` và `Application` đều cấm Illuminate/Carbon | không rõ | miền thuần | **`Domain/` và `Contracts/` THUẦN** (PHP chuẩn + SharedKernel `Domain`). **`Application/` cấm Eloquent, DB, Facade, Filament, Livewire, Carbon**, nhưng ĐƯỢC dùng `Illuminate\Support\Collection/Arr/Str`. Thời gian chỉ qua `Clock` |
| D-11 | Nhúng giao diện chéo module | alias Livewire (`<livewire:fulfilment.handover-scanner/>`) | Returns gọi Contract sang Fulfillment | | **Gọi `Contracts` có kiểu**, không nhúng Livewire chéo module. Tab "Quét bàn giao" thuộc trang `Returns` và gọi `Fulfillment\Contracts\ShipmentHandover` |
| D-12 | Điều kiện chặn chốt đợt kiểm | `Fulfilment\Contracts\PendingExports` | `BlockerProvider` theo tag | | **`PendingExports` (Fulfillment) + `AreaMovements::oneEndedTransfers` (Ledger)**: có kiểu, dễ giả. Chấp nhận cạnh `StockTake → Fulfillment` |
| D-13 | Chỉ mục duy nhất từng phần | SQL thô | cột đánh dấu nullable | helper `Portable::partialUnique` | **Cột đánh dấu nullable + `UNIQUE`** (`open_marker`, `active_marker`). Không SQL thô cho việc này |
| D-14 | Chuỗi băm của sổ kho | không | không | có + neo | **v1: chỉ audit có chuỗi băm.** Sổ kho được bảo vệ bằng kiểu + Eloquent guard + trigger + grant + bước đối soát với audit. Chuỗi băm sổ kho là P2 (ADR-0004) |
| D-15 | Xác nhận lại sau huỷ | không nêu | không nêu | `confirmationRevision` | **Có `confirmation_revision`.** Mã nguồn sổ: `2711-P1` (lần 1), `2711-P1~2` (lần 2)... để khoá duy nhất không chặn xác nhận lại hợp lệ (mục 10.4) |
| D-16 | Huỷ xác nhận có đảo hàng bổ sung không | không đảo | | đảo | **Có**: đảo mọi dòng còn hiệu lực của phiên **và** của phiếu bổ sung đã ghi thuộc phiên (đúng nháp cũ `PhienIn::huyXacNhan`) |
| D-17 | Đợt kiểm 25/11 trong demo | profile `friday`/`spec` | theo DANG_DO | `full` | **Hai profile** `sf.demo.profile`: `friday` (mặc định, theo DANG_DO bước 3: A đến D đã nộp, E và F trống, nộp nốt thì số đếm trùng phiếu giấy) và `spec` (6 khu đã nộp đúng SPEC mục 14). Lý do: DANG_DO ghi yêu cầu **sau** của người dùng về màn Đếm kho; SPEC vẫn thắng ở mọi điểm khác. Test cho cả hai |
| D-18 | Đồng hồ demo | 27/11 | 27/11 | 27/11 | **`DemoClock` có ngày cấu hình theo "thế giới"**: `spec27` (mặc định, 27/11/2026, đúng SPEC) và `e2e30` (30/11/2026 08:30, theo `docs/requirements/E2E-SCENARIO.md`). Mục 14 |
| D-19 | Step-up | 10 phút | | 15 phút | **10 phút** (`sf.security.step_up_minutes`). Ở demo, `SwitchDemoUser` tính như vừa xác thực trong `sf.demo.step_up_grace_minutes` (mặc định 30, **ép về 0 ngoài demo**) |
| D-20 | Phiên đăng nhập | nhàn rỗi 30/15 phút | 120 phút | 120 phút | Nhàn rỗi **60 phút (NV Kho) / 30 phút (Admin)**, tuyệt đối 12 giờ. Bản nháp đếm tự lưu nên mất phiên không mất số liệu |
| D-21 | API cho skill và đọc xlsx thật | P2 | sau demo | P1 | Cả hai **đã được thiết kế đầy đủ** ở hợp đồng này (đúng yêu cầu E2E). Demo thứ Sáu dùng `SimulateSkillSend` + `CannedScenarioReader` (SPEC 7, 8). `POST /api/v1/skill/sessions` (bí danh `/api/v1/skill/phien`) và `SafeXlsxReader` là **P1** (WP-F3, WP-F4) |
| D-22 | Thư viện đọc xlsx | OpenSpout | OpenSpout sau demo | OpenSpout bọc | **`ZipArchive` + `XMLReader`** tự bọc (`SafeXlsxReader`), không phụ thuộc gián tiếp. CẤM import `OpenSpout\` |
| D-23 | Xoá nháp cũ | WP-Z cuối | WP-13 từng màn | WP-12 | **Bóc dần từng màn**: màn mới đăng ký plugin, màn cũ cùng chức năng bị xoá trong **cùng gói**. Hai kho dữ liệu (session cũ, DB mới) **không bao giờ trộn trong một kịch bản demo** |
| D-24 | Chuyển trạng thái vận đơn có bị khoá ngày | theo ngày đồng hồ | một phần | | `RegisterTrackingCodes` **bị** khoá theo ngày của mã. Bàn giao, báo hoàn, nhận kiện, kiểm hàng **không** gắn ngày in (tính theo hôm nay). Dòng sổ do kiểm hàng có `business_date = hôm nay`; nếu hôm nay đã chốt thì NV Kho bị từ chối, Admin mở khoá ngày (giả định A-07) |
| D-25 | Lý do nhập tay có chặn PII | có | có | có | **Có**: `Reason`/`Note` chặn số điện thoại và email (mục 4.2) |
| D-26 | Reset dữ liệu mẫu | xoá bảng theo thứ tự | | `migrate:fresh` bằng role migrator | **`sf:demo:reset` = `migrate:fresh` rồi seed**, chạy ở tiến trình riêng, **từ chối khi `APP_ENV=production`**. Nút trên thanh trên chỉ gọi lệnh đó (qua hàng đợi `sync`) |

---

## 2. Module, trách nhiệm, đồ thị phụ thuộc

### 2.1 Chín module

| # | Module | Tầng | Trách nhiệm (một câu) | Trang Filament sở hữu (slug giữ tiếng Việt như bản nháp) |
|---|---|:-:|---|---|
| 1 | `SharedKernel` | 0 | Kiểu giá trị, cổng hạ tầng, bus + pipeline, ngoại lệ, đồng hồ, giao dịch, khung dữ liệu mẫu, thanh trên cùng, lệnh vận hành | (không có trang riêng) thanh trên: nhãn "Dữ liệu mẫu", chuyển người dùng, "Làm lại dữ liệu mẫu" (chỉ demo) |
| 2 | `Identity` | 1 | Tài khoản, vai trò, quyền, đăng nhập, 2FA, phiên, step-up, token API | Đăng nhập, Xác thực 2 lớp, Hồ sơ cá nhân, `tai-khoan` (Tài khoản và quyền, kèm ma trận quyền) |
| 3 | `Audit` | 1 | Nhật ký sửa chỉ-thêm có chuỗi băm, nhật ký bảo mật, kiểm tra toàn vẹn, sức khoẻ hệ thống | `lich-su` (Lịch sử sửa, tab Bảo mật), `suc-khoe-he-thong` |
| 4 | `Catalog` | 1 | Sản phẩm, combo, khu kho (thứ tự phiếu đếm), đơn vị vận chuyển | `san-pham` (Sản phẩm và combo) |
| 5 | `Ledger` | 2 | Sự thật về tồn kho: sổ kho chỉ-thêm, mốc, chuyển khu, đề xuất và duyệt điều chỉnh | `so-kho` (tab Sổ, tab Tồn kho chỉ Admin), `duyet-dieu-chinh` |
| 6 | `Fulfillment` | 3 | Luồng đơn trong ngày: phiên in, phiếu Salework, hàng bổ sung, xác nhận xuất, vận đơn và bàn giao, đối chiếu Excel, **chốt/mở khoá ngày** | `phien-in-don`, `van-don`, `doi-chieu-salework` |
| 7 | `Returns` | 4 | Hàng về kho: kiện bom/huỷ/khách trả, kiểm hàng, hồ sơ trả hàng | `hang-hoan` (3 tab: Quét bàn giao, Kiện về, Hồ sơ trả hàng) |
| 8 | `StockTake` | 4 | Kiểm kho: đợt kiểm, đếm mù theo khu, đếm lại, ra/vào khi đếm, bảng chênh, điều kiện chốt | `dem-kho`, `bang-chenh` |
| 9 | `Reporting` | 5 | Phía đọc: "Hôm nay" và báo cáo tháng, CSV | `hom-nay` (trang chủ `/admin`), `bao-cao-thang` |

### 2.2 Đồ thị phụ thuộc (không chu trình, nguồn duy nhất cho test A02)

Mũi tên `A → B`: A được phép dùng **`Contracts` của B**, và chỉ trong `Infrastructure\Acl`, `Infrastructure\Contract` hoặc `Presentation` của A (xem luật L05). Mọi module phụ thuộc `SharedKernel` (không liệt kê).

| Module | Được phụ thuộc (ngoài SharedKernel) |
|---|---|
| `SharedKernel` | (không) |
| `Identity` | (không) |
| `Audit` | (không) |
| `Catalog` | (không) |
| `Ledger` | `Catalog`, `Identity` |
| `Fulfillment` | `Catalog`, `Identity`, `Ledger` |
| `Returns` | `Catalog`, `Identity`, `Ledger`, `Fulfillment` |
| `StockTake` | `Catalog`, `Identity`, `Ledger`, `Fulfillment` |
| `Reporting` | `Catalog`, `Identity`, `Ledger`, `Fulfillment`, `Returns`, `StockTake` |

```mermaid
graph BT
  SK[SharedKernel L0]
  ID[Identity L1] --> SK
  AU[Audit L1] --> SK
  CA[Catalog L1] --> SK
  LE[Ledger L2] --> CA
  LE --> ID
  FU[Fulfillment L3] --> LE
  FU --> CA
  FU --> ID
  RE[Returns L4] --> FU
  RE --> LE
  RE --> CA
  RE --> ID
  ST[StockTake L4] --> FU
  ST --> LE
  ST --> CA
  ST --> ID
  RP[Reporting L5] --> RE
  RP --> ST
  RP --> FU
  RP --> LE
  RP --> CA
  RP --> ID
```

Sáu "phụ thuộc ngược" được giải bằng **đảo phụ thuộc qua cổng ở SharedKernel** (không thêm cạnh):

| Cổng (SharedKernel) | Ai dùng | Ai cài đặt |
|---|---|---|
| `Authorizer`, `CurrentActor` | mọi module | `Identity` |
| `AuditRecorder` | mọi module | `Audit` |
| `BusinessDayLock` | pipeline bus, `Ledger` (`LedgerWriter`) | `Fulfillment` |
| `TodayContributor` | `Reporting` (gom), mọi module (đóng góp) | từng module |
| `HealthCheck`, `IntegrityCheck` | `Audit` (trang sức khoẻ) | từng module |
| `CatalogDeactivationCheck` | `Catalog` (hỏi trước khi ngừng dùng sản phẩm) | `Ledger` (cảnh báo tồn khác 0), `Fulfillment` (chặn khi còn phiếu chưa xác nhận) |
| `LedgerVisibilityPolicy` (ở `Ledger\Contracts\Extension`) | `Ledger` (lọc dòng/đề xuất cho NV) | `StockTake` |

### 2.3 Lát cắt (slice) bên trong module

Trong **mỗi tầng** (`Domain`, `Application`, `Infrastructure`, `Presentation`) mã được chia theo *slice* (một aggregate hoặc một tính năng). Slice là đơn vị phân quyền sở hữu tệp cho nhiều agent trong cùng module (mục WORK-PACKAGES).

| Module | Slice (tên thư mục) |
|---|---|
| `SharedKernel` | `Bus`, `Time`, `Persistence`, `Security`, `Demo`, `Ui`, `Console` |
| `Identity` | `Account` (người dùng, đăng nhập, 2FA, mật khẩu, khoá), `Role` (vai trò, ma trận), `Token` (token API, P1) |
| `Audit` | `Trail`, `Health` |
| `Catalog` | `Product`, `Combo`, `Area`, `Carrier` |
| `Ledger` | `Entry`, `Baseline`, `Proposal` |
| `Fulfillment` | `PrintSession`, `Supplement`, `Shipment`, `Day`, `Reconciliation`, `Skill` (API, P1) |
| `Returns` | `Parcel`, `Inspection`, `Case` |
| `StockTake` | `Round`, `Count`, `Recount`, `Flow`, `Variance` |
| `Reporting` | `Today`, `Monthly` |

---

## 3. Thư mục, namespace, nạp module

### 3.1 Cây thư mục (trong `src/`, nằm dưới PSR-4 `App\` sẵn có, KHÔNG đổi `composer.json`)

```
src/
├─ app/
│  ├─ Modules/
│  │  ├─ ModuleRegistry.php                      # đọc config/modules.php, trả danh sách ModuleDescriptor
│  │  ├─ ModulesServiceProvider.php              # đăng ký provider từng module theo thứ tự tầng
│  │  └─ <Module>/                               # SharedKernel, Identity, Audit, Catalog, Ledger, Fulfillment, Returns, StockTake, Reporting
│  │     ├─ <Module>Module.php                   # implements ModuleDescriptor (dependsOn, provider, plugin, permissions, seeder)
│  │     ├─ Contracts/                           # CÔNG KHAI duy nhất: interface, DTO readonly, enum, Event/, Extension/, <Module>Permission.php
│  │     ├─ Domain/<Slice>/                      # aggregate, entity, VO, domain service, Repository (interface), Event (nội bộ), Exception
│  │     ├─ Application/<Slice>/                 # XCommand + XHandler, XQuery + XQueryHandler, Port/ (cổng ra, cổng đọc), Dto/
│  │     ├─ Infrastructure/
│  │     │  ├─ Persistence/<Slice>/              # *Record (Eloquent), *Mapper, Eloquent*Repository, Sql*Reader
│  │     │  ├─ Acl/                              # adapter gọi Contracts module khác, Listener/ cho sự kiện module khác
│  │     │  ├─ Contract/                         # cài đặt Contracts của chính module (gọi bus của mình)
│  │     │  └─ Service/                          # TOTP, SafeXlsxReader, ...
│  │     ├─ Presentation/
│  │     │  ├─ Filament/{Pages,Widgets}/         # trang + widget (KHÔNG có Filament Resource)
│  │     │  ├─ Http/{Controllers,Middleware}/    # API, health, tải CSV
│  │     │  ├─ Livewire/                         # component dùng nội bộ module
│  │     │  └─ <Module>FilamentPlugin.php
│  │     ├─ Database/{Migrations,Seeders}/       # chỉ bảng của module; <Module>DemoSeeder implements DemoSeederStep
│  │     ├─ Resources/{lang/vi,views}/           # lang: ui.php, errors.php, enums.php, permissions.php; views: namespace '<module>::'
│  │     ├─ Testing/                             # InMemory* repository + Fake* của Contracts, ObjectMother
│  │     └─ <Module>ServiceProvider.php
│  ├─ Providers/{AppServiceProvider.php, Filament/AdminPanelProvider.php}   # chỉ ráp plugin, WP-00 sở hữu
│  ├─ Models/User.php        # XOÁ khi Identity xong
│  ├─ Support/               # NHÁP CŨ (Kho/*, DuLieuMau, VaiTro): đóng băng, xoá dần theo D-23
│  └─ Filament/              # NHÁP CŨ (Pages, Widgets): xoá dần theo D-23
├─ bootstrap/providers.php   # AppServiceProvider, ModulesServiceProvider, AdminPanelProvider
├─ config/{modules.php, sf.php}           # danh sách module (thứ tự tầng), cờ demo/bảo mật (mục 19)
├─ database/seeders/DatabaseSeeder.php
├─ lang/vi/{validation.php,auth.php,pagination.php,passwords.php}   # SPEC 20
├─ public/css/stockforest.css             # CSS viết tay (máy dev KHÔNG có Node)
└─ tests/
   ├─ Unit/Modules/<Module>/              # PHPUnit thuần, KHÔNG nạp Laravel
   ├─ Feature/Modules/<Module>/           # nạp Laravel + SQLite :memory:
   ├─ Feature/Cross/                      # kịch bản nhiều module
   ├─ Feature/Demo/                       # kiểm thế giới dữ liệu mẫu
   ├─ Architecture/                       # test kiến trúc (mục 16)
   ├─ Security/                           # test mô hình đe dọa (mục 15.5)
   └─ Support/                            # SourceIndex, ModuleGraphFixture, FrozenClock, ActAs, Scenario builders
```

### 3.2 Namespace và đặt tên

| Loại | Quy tắc | Ví dụ |
|---|---|---|
| Namespace | `App\Modules\<Module>\<Layer>\<Slice>\...`; `Contracts` phẳng | `App\Modules\Ledger\Domain\Entry\LedgerEntry` |
| Aggregate, entity | danh từ, `final class` | `PrintSession`, `LedgerEntry` |
| Value object, DTO, Event | `final readonly class` | `ProductKey`, `PrintSessionConfirmed` |
| Repository (interface) | `Domain/<Slice>/<Aggregate>Repository`, **một aggregate root một repository** | `ShipmentRepository` |
| Repository (cài) | `Infrastructure/Persistence/<Slice>/Eloquent<Aggregate>Repository` | `EloquentShipmentRepository` |
| Bản ghi Eloquent | `<Bảng>Record`, **không bao giờ ra khỏi `Infrastructure`** | `LedgerEntryRecord` |
| Cổng đọc | `Application/<Slice>/Port/<Tên>Reader` (interface), cài `Infrastructure/Persistence/<Slice>/Sql<Tên>Reader` bằng Query Builder, trả DTO | `LedgerEntryReader` |
| Command / Handler | `<Verb><Object>Command` + `<Verb><Object>Handler` cùng thư mục | `ConfirmPrintSessionCommand`, `ConfirmPrintSessionHandler` |
| Query / Handler | `<Verb><Object>Query` + `<Verb><Object>QueryHandler` | `GetVarianceTableQuery` |
| Domain event | quá khứ, `implements DomainEvent` | `AdjustmentApproved` |
| Lỗi | `enum <Module>Error: string implements ErrorCode` | `LedgerError::DayClosed` |
| Cổng ra của module | tên theo nhu cầu (`ProductLookup`, `StockPostingPort`) ở `Application/<Slice>/Port` | |
| Adapter ACL | `<Cổng>Adapter` ở `Infrastructure/Acl` | `CatalogProductLookupAdapter` |
| Khoá dịch | `<module>::ui.*`, `<module>::errors.*`, `<module>::enums.*`, `<module>::permissions.*` | `ledger::errors.day_closed` |
| Bảng | tiền tố module, snake_case số nhiều | `ledger_entries` |
| `data-testid` | `sf-<module>-<hành-động-kebab>` trên mọi nút/ô quan trọng (E2E dùng) | `sf-fulfillment-confirm-session` |

### 3.3 Nạp module

1. `config/modules.php` liệt kê **theo thứ tự tầng** các lớp `XModule` (nguồn duy nhất cho thứ tự khởi động). Test A01 kiểm khớp thư mục `app/Modules/*`.
2. `ModuleDescriptor` (SharedKernel): `key(): string`, `dependsOn(): list<string>`, `serviceProvider(): class-string`, `filamentPlugin(): ?class-string`, `permissions(): class-string<BackedEnum>`, `defaultGrants(): array<string, list<string>>` (roleKey → khoá quyền), `demoSeeder(): ?class-string`, `navigationGroup(): ?string`.
3. `bootstrap/providers.php` thêm đúng một dòng `App\Modules\ModulesServiceProvider::class`.
4. `<Module>ServiceProvider` (kế thừa `ModuleServiceProvider` của SharedKernel) PHẢI chỉ làm: bind repository/cổng/Contracts; đăng ký handler vào bus **theo quy ước tên** (không bản đồ tay); `loadMigrationsFrom`, `loadTranslationsFrom(...,'<module>')`, `loadViewsFrom(...,'<module>')`; gắn nhãn container `sf.today`, `sf.health`, `sf.integrity`, `sf.demo_steps`, `sf.deactivation_checks`, `ledger.visibility_policies`; đăng ký listener chỉ qua `Infrastructure/Acl/Listener`; đăng ký lệnh artisan.
5. Một panel Filament duy nhất; `AdminPanelProvider` lặp `ModuleRegistry` và gọi `->plugin(new <Module>FilamentPlugin)`. Mỗi plugin `discoverPages(in: __DIR__.'/Filament/Pages', for: 'App\\Modules\\<M>\\Presentation\\Filament\\Pages')` và widgets tương tự. **CẤM** `discoverPages(app_path('Filament/Pages'))` chung sau khi bóc dần xong; trong giai đoạn bóc dần, nháp cũ vẫn được discover **chỉ** khi `config('sf.legacy_ui') = true` (mặc định `true` cho đến khi gói cuối xoá).

---

## 4. SharedKernel: kiểu, cổng, bus, thuộc tính

Namespace gốc `App\Modules\SharedKernel`. Mọi chữ ký dưới đây là **đúng chữ ký** WP-00 phải tạo.

### 4.1 Kiểu giá trị (`Domain\Time`, `Domain\Value`)

| Kiểu | Quy tắc |
|---|---|
| `Instant` | `final readonly`, bọc `DateTimeImmutable` UTC. `static fromUtcString(string)`, `toUtcString(): string` (`Y-m-d H:i:s`), `toLocal(): DateTimeImmutable` (múi `Asia/Ho_Chi_Minh`), `isBefore/isAfter(Instant)`, `plusMinutes(int)`, `format(string $localFormat)` |
| `BusinessDate` | `Y-m-d` giờ Việt Nam. `fromString`, `fromInstant(Instant)` (**cách duy nhất** suy ngày từ thời điểm), `isBefore/isAfter`, `addDays(int)`, `monthKey(): string` (`2026-11`), `__toString()` |
| `ProductKey` | `^[a-z][a-z0-9_]{0,23}$`, bất biến sau khi tạo (`u30`, `oil`) |
| `AreaCode` | `^[A-Z]$` |
| `UserId` | ULID 26 ký tự |
| `Units` | số nguyên dương 1 đến 1.000.000. **Số lượng có dấu** dùng `int` trong trường tên `signedUnits`/`delta` |
| `Reason` | trim, 3 đến 500 ký tự, từ chối mẫu số điện thoại VN `(?<!\d)(?:\+?84\|0)\d{9,10}(?!\d)` và email (lỗi `ErrorCode::PersonalDataNotAllowed`). Thay mọi `?string $lyDo` bắt buộc |
| `Note` | như `Reason` nhưng 0 đến 500 ký tự (ghi chú tuỳ chọn) |
| `TrackingCode` | trim, bỏ khoảng trắng, in hoa, `^[A-Z0-9]{6,40}$` |
| `SalesChannel` | enum `Shopee`, `TikTok`, `OffPlatform` |
| `Actor` | `{UserId ?id, string username, string displayName, string roleKey, ActorType type, ?UserId impersonatedBy}`; `ActorType`: `User`, `System`, `ApiToken` |
| `IdempotencyKey` | UUID v4 |
| `Permission` | interface `key(): string` (cài bởi enum quyền từng module) |

### 4.2 Cổng (`Application\Port`)

```php
namespace App\Modules\SharedKernel\Application\Port;

interface Clock {
    public function now(): Instant;
    public function today(): BusinessDate;                       // theo giờ Việt Nam
}
interface IdGenerator { public function ulid(): string; public function uuid(): string; }
interface SequenceGenerator { public function next(string $name): int; }   // 'ledger.entry', 'ledger.proposal', 'fulfillment.supplement'...

interface CurrentActor {
    public function find(): ?Actor;
    /** @throws Unauthenticated */ public function require(): Actor;
}
interface Authorizer {
    public function can(Permission $permission, ?Actor $actor = null): bool;
    /** @throws AuthorizationDenied  (đồng thời ghi sự kiện bảo mật 'denied' ngoài giao dịch) */
    public function authorize(Permission $permission): void;
    public function hasRecentStepUp(int $minutes): bool;
}

interface Command {}
interface Query {}
interface CommandBus { public function dispatch(Command $command): mixed; }
interface QueryBus   { public function ask(Query $query): mixed; }

interface UnitOfWork {
    /** Lồng nhau thì tham gia giao dịch hiện có (không tạo giao dịch độc lập). Thử lại tối đa 3 lần với 40001/40P01/SQLITE_BUSY. */
    public function run(callable $work): mixed;
    public function afterCommit(callable $callback): void;
}

interface AuditRecorder {
    public function record(AuditRecord $record): void;
    /** Sự kiện bảo mật: tự mở giao dịch ngắn riêng, được gọi cả khi giao dịch nghiệp vụ đã rollback. */
    public function recordSecurityEvent(SecurityEvent $event): void;
    public function countInCurrentTransaction(): int;             // cho AuditCompleteness
}
final readonly class AuditRecord {
    /** @param list<AuditChange> $changes mỗi trường đổi một dòng */
    public function __construct(
        public string $module, public string $action,             // action snake_case: confirm_export, approve_adjustment...
        public string $subjectType, public string $subjectId, public string $subjectLabel,
        public array $changes = [], public ?Reason $reason = null,
        public string $category = 'data',                         // data | security | access | system
        public ?BusinessDate $businessDate = null, public bool $afterClose = false,
        public array $context = [],                               // id dòng sổ sinh ra, số dòng đảo...; KHÔNG số liệu nhạy cảm đếm mù
    ) {}
}
final readonly class AuditChange { public function __construct(public string $field, public ?string $old, public ?string $new) {} }

interface BusinessDayLock {
    /** Ném DayClosed khi ngày đã chốt và (không có quyền ghi sau chốt HOẶC thiếu lý do). Đồng thời "chạm" dòng ngày (tuần tự hoá với CloseDay). */
    public function admit(BusinessDate $day, bool $mayWriteAfterClose, ?Reason $afterCloseReason): WriteAdmission;
    public function isClosed(BusinessDate $day): bool;
}
final readonly class WriteAdmission { public function __construct(public BusinessDate $day, public bool $afterClose, public ?Reason $reason) {} }

interface IdempotencyStore {
    public function begin(string $scope, IdempotencyKey $key, string $requestHash): IdempotencyState;   // New | Replay(result) | InFlight | Reuse(khác hash)
    public function complete(string $scope, IdempotencyKey $key, mixed $result): void;
}

interface DomainEventDispatcher { public function dispatchAfterCommit(DomainEvent $event): void; }

interface TodayContributor {
    /** @return list<TodayItem> đã lọc theo quyền người xem */
    public function contribute(TodayContext $context): array;
}
final readonly class TodayItem {
    public function __construct(
        public string $kind,                 // 'tile' | 'task'
        public int $priority,                // nhỏ lên trước
        public string $title, public ?string $detail,       // detail: dòng thứ hai LUÔN hiện (SPEC 19). Đã dịch, không phải khoá
        public ?int $count = null, public string $severity = 'info',   // info|warning|danger|success
        public ?string $routeName = null, public array $routeParams = [],
    ) {}
}
interface HealthCheck { public function name(): string; public function run(): HealthResult; }          // HealthResult{name, status ok|warn|fail, detail}
interface IntegrityCheck { public function id(): string; public function module(): string; public function run(): IntegrityResult; }   // {ok, findings list<string>}
interface CatalogDeactivationCheck {
    /** @return list<DeactivationObjection> {severity: 'block'|'warn', message} */
    public function check(ProductKey $product): array;
}
interface DemoSeederStep {
    public function order(): int;                   // 10 Identity, 20 Catalog, 30 Ledger, ... (mục 14.3)
    public function seed(DemoContext $context): void;   // luôn đi qua use case thật, trừ nhập khối lịch sử
}
```

### 4.3 Thuộc tính điều khiển pipeline (`Application\Attribute`, đều `#[Attribute(TARGET_CLASS)]`)

| Thuộc tính | Dùng trên | Ý nghĩa |
|---|---|---|
| `#[RequiresPermission(Permission $p)]` | Command, Query | bắt buộc (hoặc một trong 3 thuộc tính dưới) |
| `#[Authenticated]` | Command, Query | chỉ cần đã đăng nhập (hồ sơ cá nhân, đổi mật khẩu) |
| `#[PublicUseCase(string $reason)]` | Command | cho khách chưa đăng nhập (`Authenticate`, skill API có token riêng) |
| `#[InternalUseCase(string $reason)]` | Command | chỉ gọi qua Contracts của chính module, **bỏ qua kiểm quyền** vì bên gọi đã kiểm; CẤM gọi từ `Presentation` |
| `#[RequiresStepUp(int $minutes = 10)]` | Command | bắt buộc nhập lại mật khẩu/mã 2FA trong N phút |
| `#[NotAudited(string $reason)]` | Command | miễn `AuditCompleteness` (chỉ `SaveCountDraft` và vài lệnh tự lưu) |
| `#[DemoOnly]` | Command | chỉ chạy khi `sf.demo.enabled`, ngược lại `NotFound` |
| `#[SensitiveRead(Permission $p)]` | Query | ghi audit `access` khi đọc (tab Tồn kho, Bảng chênh, xuất CSV) |
| `#[Idempotent]` | Command | command mang `IdempotencyKey $key`, pipeline bọc `IdempotencyStore` |

Marker: `interface ConcernsBusinessDate extends Command { businessDate(): BusinessDate; afterClosePermission(): ?Permission; afterCloseReason(): ?Reason; }`. Command có ngày nghiệp vụ PHẢI implement (mục 10.5 liệt kê bắt buộc). Command **không** có ngày nghiệp vụ mà đụng sổ/phiếu PHẢI khai `#[NotDateBound(reason)]` (test A11).

### 4.4 Ngoại lệ và lỗi

```php
interface ErrorCode { public function translationKey(): string; }          // 'ledger::errors.day_closed'
class DomainException extends \RuntimeException {                           // mọi lỗi nghiệp vụ
    public function __construct(public readonly ErrorCode $errorCode, public readonly array $params = []) {}
}
// con: AuthorizationDenied, Unauthenticated, StepUpRequired, DayClosed, ConcurrencyConflict, NotFound,
//      ValidationFailed, DuplicateOperation, IdempotencyKeyReuse, AuditMissing, InvalidValue
```

Presentation bắt `DomainException` bằng trait `HandlesDomainErrors` (SharedKernel `Presentation\Ui`), dịch qua `__($e->errorCode->translationKey(), $e->params)`, hiện thông báo `danger` tiếng Việt và dừng (SPEC mục Architecture). Danh mục lỗi ở mục 11.

### 4.5 Bus và pipeline cố định

`CommandBus::dispatch` chạy **đúng thứ tự** (không module nào tự thêm/bỏ bước). Nhánh "fail-closed": thiếu thuộc tính/binding là lỗi cấu hình và **từ chối**.

| # | Bước | Việc | Lỗi |
|---|---|---|---|
| 1 | `RequestContext` | gán `request_id`, `correlation_id` (ULID), IP, băm user agent | |
| 2 | `Authentication` | cần `Actor` trừ `#[PublicUseCase]`/`#[InternalUseCase]`; tài khoản `Active` | `Unauthenticated` |
| 3 | `Authorization` | `#[RequiresPermission]` qua `Authorizer::authorize`; thiếu mọi thuộc tính quyền thì **từ chối** | `AuthorizationDenied` + sự kiện bảo mật |
| 4 | `StepUp` | `#[RequiresStepUp]` kiểm mốc xác thực lại trong session | `StepUpRequired` (UI mở hộp nhập lại mật khẩu) |
| 5 | `DemoOnly` | `#[DemoOnly]` chỉ khi `sf.demo.enabled` | `NotFound` |
| 6 | `Idempotency` | `#[Idempotent]`: `begin(scope = FQCN + actorId, key, hash)`; đã xong trả kết quả cũ; đang chạy báo thân thiện; cùng khoá khác hash → `IdempotencyKeyReuse` | |
| 7 | `Transaction` | `UnitOfWork::run` (thử lại ≤ 3 lần chỉ cho command `#[Idempotent]`) | |
| 8 | `BusinessDay` | nếu `ConcernsBusinessDate`: `BusinessDayLock::admit(ngày, Authorizer::can(afterClosePermission), afterCloseReason)` **trong** giao dịch | `DayClosed` |
| 9 | Handler | gọi aggregate, repository, `AuditRecorder`, Contracts | mọi ngoại lệ → rollback |
| 10 | `EventCollection` | gom sự kiện miền từ aggregate đã `save` (repository đẩy vào `EventCollector`); xếp hàng `afterCommit` | |
| 11 | `AuditCompleteness` | command không `#[NotAudited]` mà `AuditRecorder::countInCurrentTransaction()` không tăng so với đầu command → **rollback + `AuditMissing`** (mọi môi trường, không chỉ test) | `AuditMissing` |
| 12 | Commit, `afterCommit` | phát sự kiện miền cho người nghe (idempotent, lỗi chỉ ghi log + dòng audit `system`) | |

`QueryBus::ask`: `RequestContext` → `Authentication` → `Authorization` → `SensitiveRead` (ghi audit `access`) → handler. Query CẤM ghi (test `ReadOnlyQueryTest` đếm `INSERT/UPDATE/DELETE`).

Gọi lồng nhau (handler gọi Contract của module khác, Contract gọi bus của module đó): các bước 1 đến 5 chạy lại cho command lồng; `#[InternalUseCase]` bỏ qua bước 3; bước 7 tham gia giao dịch ngoài; bước 11 so sánh bộ đếm với đầu **command lồng**.

### 4.6 Lớp nền miền (`Domain\Model`)

```php
interface DomainEvent { public function eventId(): string; public function occurredAt(): Instant; public function name(): string; }  // name(): 'ledger.adjustment_approved'
abstract class AggregateRoot {
    protected function record(DomainEvent $e): void;
    /** @return list<DomainEvent> */ public function releaseEvents(): array;
    abstract public function version(): int;
}
interface Auditable {                                        // mọi aggregate sửa được
    public function auditType(): string;                     // 'print_session'
    public function auditId(): string;
    public function auditLabel(): string;                    // '2711-P1' (đọc được, ảnh chụp)
    /** @return array<string,string|int|bool|null> phẳng, khoá tiếng Anh; giá trị nhạy cảm KHÔNG đưa vào hoặc là '***' */
    public function auditSnapshot(): array;
}
```

`AuditDiff::between(array $before, array $after): list<AuditChange>` ở SharedKernel; handler gọi `before = snapshot()`, thao tác, `after = snapshot()`.

---

## 5. Mẫu cài đặt bắt buộc (để mọi module trông giống nhau)

### 5.1 Command và handler

```php
namespace App\Modules\Fulfillment\Application\PrintSession;

#[RequiresPermission(FulfillmentPermission::ConfirmSessions)]
#[Idempotent]
final readonly class ConfirmPrintSessionCommand implements Command, ConcernsBusinessDate
{
    /** @param list<SupplementLineInput> $supplements */
    public function __construct(
        public string $sessionCode, public int $expectedVersion, public array $supplements,
        public IdempotencyKey $key, public BusinessDate $date,
        public ?Reason $afterCloseReason = null,
    ) {}
    public function businessDate(): BusinessDate { return $this->date; }
    public function afterClosePermission(): ?Permission { return null; }     // phiên in: Strict, Admin cũng bị chặn
    public function afterCloseReason(): ?Reason { return $this->afterCloseReason; }
}

final class ConfirmPrintSessionHandler
{
    public function __construct(
        private PrintSessionRepository $sessions, private LedgerPosting $ledger,      // Contracts của Ledger
        private ProductLookup $products, private Clock $clock, private CurrentActor $actor, private AuditRecorder $audit,
    ) {}
    public function __invoke(ConfirmPrintSessionCommand $c): ConfirmationReceipt { /* nạp, domain, ghi sổ, audit */ }
}
```

Quy tắc: handler **không** mở giao dịch, **không** kiểm quyền bằng `if` (đã ở pipeline), **không** gọi `now()`; mọi ghi đi qua aggregate rồi `Repository::save`; mọi thay đổi trường gọi `AuditRecorder` với `AuditDiff`. Một command ghi **tối đa một aggregate root của module mình**; hệ quả ở module khác đi qua `Contracts` đồng bộ trong cùng giao dịch. Hai ngoại lệ điều phối đã được duyệt: `ConfirmPrintSession` (phiên + phiếu bổ sung đi kèm + nhiều dòng sổ) và `InspectParcels` (phiếu kiểm + các kiện + hồ sơ + dòng sổ).

### 5.2 Aggregate, repository, bản ghi

- Aggregate `final class`, constructor `private`, tạo bằng `create(...)` (phát sự kiện) hoặc `reconstitute(...)` (từ DB, không phát sự kiện). Không `setX`. Mọi luật bất biến nằm ở đây (ném `DomainException`). Có `version(): int`.
- `Repository::save(Aggregate $a, int $expectedVersion)` làm `UPDATE ... WHERE id = ? AND version = ?`, 0 hàng thì `ConcurrencyConflict`. Repository đẩy `releaseEvents()` vào `EventCollector`.
- `*Record` (Eloquent): `$timestamps = false`, `$guarded = []`, `casts` rõ ràng; chỉ truy cập từ `Eloquent*Repository`/`Sql*Reader`/seeder nhập khối. Bảng chỉ-thêm kế thừa `AppendOnlyRecord` (ném `AppendOnlyViolation` ở `updating`, `deleting`, `saving` khi `exists`).
- Mapper chuyển `Record` ↔ aggregate trong `Infrastructure`. Aggregate không biết `Record`.

### 5.3 Đọc (query side)

Query handler gọi cổng đọc (`*Reader`, Query Builder, không Eloquent model) và trả DTO `final readonly` hoặc `Page<T>` (`PageRequest {page, perPage ≤ 100, sort, direction, search, filters}`). Luật nhìn thấy dữ liệu (đếm mù, đề xuất của người khác) áp **ở truy vấn SQL**, không ở giao diện. `find(id)` của đối tượng bị lọc cũng đi qua `visibleTo(Actor)` (chống IDOR).

### 5.4 Cài đặt Contracts

`Infrastructure/Contract/<Tên>Service implements <Contracts\Tên>`: dựng command/query rồi gọi **bus của chính module** (nên qua cùng pipeline). Contracts chỉ trả DTO của `Contracts`, không lộ aggregate/Record. Mỗi interface Contracts PHẢI có bản giả `Testing/InMemory<Tên>` hoặc `Fake<Tên>` (WP-00 viết, module chủ hoàn thiện).

### 5.5 Trang Filament

Trang = Livewire page chỉ giữ **scalar/mảng/DTO-mảng** trong thuộc tính public (INV-12: không object trong session/snapshot; id/phiên bản là `#[Locked]`). Bảng dùng `Table::records(fn ...)` với DTO từ `QueryBus` qua `TableRecordsAdapter`. Ghi chỉ qua `CommandBus`. Lỗi: `HandlesDomainErrors`. Xem mục 12.

---

## 6. Hợp đồng công khai và danh mục use case của từng module

Ký hiệu cột: **Q** quyền (`khoá quyền` ở mục 9, `auth` = chỉ đăng nhập, `internal`, `public`); **S** step-up; **D** ngày nghiệp vụ (`strict` = cả Admin bị chặn khi ngày chốt, `ac:<quyền>` = Admin có quyền đó được ghi sau chốt kèm lý do, `-` = không bị chặn); **I** idempotent; **A** hành động audit (`NotAudited` nếu miễn). Mọi command ghi **PHẢI** có audit (mục 10.1).

### 6.1 Identity

**Aggregate**: `User` (`UserId`, `Username` chuẩn hoá chữ thường, `displayName`, `roleKey`, `status` `active|locked`, `PasswordHash`, `TwoFactorState` {`secretCiphertext`, `confirmedAt`, `lastUsedStep`, mã khôi phục băm}, `failedLoginCount`, `autoLockedUntil`, `mustChangePassword`, lịch sử 5 hash, `version`); `Role` (`RoleKey`, `name`, `isSystem`, `requireTwoFactor`, tập `Permission`, `version`); `ApiToken` (P1: `tokenPrefix`, `tokenHash` sha256, `abilities`, `expiresAt ≤ 365 ngày`, `revokedAt`).

**Bất biến**: `INV-IDN-1` username duy nhất (chuẩn hoá); `INV-IDN-2` không tự khoá mình, không tự đổi vai mình; `INV-IDN-3` không khoá/hạ vai Admin hoạt động cuối cùng (`LastAdminPolicy`, khoá hàng); `INV-IDN-4` tài khoản khoá không xác thực được và mọi phiên bị thu hồi; `INV-IDN-5` mật khẩu ≥ 12 ký tự, không chứa username, không thuộc 1000 mật khẩu thông dụng nhúng sẵn, không trùng 5 mật khẩu gần nhất, băm `argon2id` (`bcrypt` cost 12 nếu PHP thiếu); `INV-IDN-6` TOTP chỉ dùng một lần mỗi bước 30 giây (`last_used_step`), mã khôi phục dùng một lần; `INV-IDN-7` vai trò hệ thống `admin`, `warehouse_staff` không xoá, không đổi khoá; `admin` luôn giữ `identity.users.manage`, `identity.roles.manage`, `audit.log.view`; `INV-IDN-8` 5 lần sai liên tiếp → khoá tạm 15 phút, lần sau gấp đôi đến 24 giờ; thông báo lỗi chung không lộ "sai tên" hay "sai mật khẩu"; `INV-IDN-9` Admin bắt buộc 2FA trước khi dùng bất kỳ trang nào khác; `INV-IDN-10` không bao giờ lộ mật khẩu/secret/mã khôi phục trong DTO, log, audit (ghi `***`).

**Contracts** (`App\Modules\Identity\Contracts`):

```php
final readonly class UserSummary {
    public function __construct(public UserId $id, public string $username, public string $displayName, public string $roleKey, public bool $active) {}
}
interface UserDirectory {
    public function find(UserId $id): ?UserSummary;
    /** @return list<UserSummary> chỉ tài khoản đang dùng, sắp theo tên hiển thị (ô chọn người nhận việc, bộ lọc lịch sử) */
    public function activeUsers(): array;
    /** @return list<UserSummary> */
    public function activeUsersWith(Permission $permission): array;
    /** @param list<UserId> $ids @return array<string,string> id => tên hiển thị (kể cả đã khoá) */
    public function displayNames(array $ids): array;
}
enum IdentityPermission: string implements Permission { /* mục 9 */ }
// Event: UserLocked(UserId, Instant), UserRoleChanged(UserId, string $from, string $to, Instant), RolePermissionsChanged(string $roleKey, Instant)
```

Identity còn cài `Authorizer`, `CurrentActor`, `PermissionCatalog` (đọc `config/modules.php`, gom enum quyền mọi module).

| Use case | Loại | Input | Output | Q | S | D | I | A |
|---|---|---|---|---|:-:|:-:|:-:|---|
| `AuthenticateCommand` | C | username, password, ip, userAgent | `LoginOutcome` {`Success`,`TwoFactorRequired`,`Locked`,`Invalid`,`MustChangePassword`} | public | | - | | `login_succeeded`/`login_failed`/`account_auto_locked` (category `security`, ghi ngoài giao dịch) |
| `CompleteTwoFactorChallengeCommand` | C | code hoặc recoveryCode | `LoginOutcome` | public | | - | | `two_factor_verified`/`two_factor_failed` |
| `ConfirmStepUpCommand` | C | password hoặc code | `{validUntil}` | auth | | - | | `step_up_confirmed`/`step_up_failed` |
| `LogoutCommand` | C | - | void | auth | | - | | `logout` |
| `ChangeOwnPasswordCommand` | C | current, new | void | `identity.profile.manage_own` | | - | | `password_changed` (thu hồi phiên khác) |
| `BeginTwoFactorEnrollmentCommand` / `ConfirmTwoFactorEnrollmentCommand` | C | - / code | otpauth URI + secret hiện một lần / 8 mã khôi phục hiện một lần | `identity.profile.manage_own` | | - | | `two_factor_enrollment_started`/`two_factor_enabled` |
| `RegenerateRecoveryCodesCommand` | C | code | mã mới | `identity.profile.manage_own` | S | - | | `recovery_codes_regenerated` |
| `RegisterUserCommand` | C | username, displayName, roleKey, temporaryPassword, key | `UserId` | `identity.users.manage` | S | - | I | `register_user` (đặt `mustChangePassword`) |
| `EditUserCommand` | C | userId, displayName, expectedVersion, reason | void | `identity.users.manage` | | - | | `edit_user` |
| `AssignRoleCommand` | C | userId, roleKey, reason, expectedVersion | void | `identity.users.manage` | S | - | | `assign_role` (`LastAdminPolicy`) |
| `LockUserCommand` / `UnlockUserCommand` | C | userId, reason | void | `identity.users.manage` | | - | | `lock_user`/`unlock_user` (thu hồi phiên) |
| `AdminResetPasswordCommand` | C | userId, temporaryPassword, reason | void | `identity.users.reset_credentials` | S | - | | `admin_reset_password` |
| `ResetTwoFactorCommand` | C | userId, reason | void | `identity.users.reset_credentials` | S | - | | `reset_two_factor` |
| `CreateRoleCommand` / `UpdateRolePermissionsCommand` | C | roleKey, name, permissions[], reason, expectedVersion | void | `identity.roles.manage` | S | - | | `create_role`/`update_role_permissions` (audit từng quyền thêm/bớt; tăng `version` để vô hiệu cache quyền) |
| `IssueApiTokenCommand` / `RevokeApiTokenCommand` (P1) | C | name, abilities, expiresAt / tokenId, reason | `{tokenId, plainToken}` hiện một lần | `identity.tokens.manage` | S | - | | `issue_api_token`/`revoke_api_token` |
| `SwitchDemoUserCommand` | C | username | void | `identity.demo.switch` + `#[DemoOnly]` | | - | | `demo_switch_user` (category `security`) |
| `ListUsersQuery`, `GetUserQuery`, `ListRolesQuery`, `GetPermissionMatrixQuery`, `GetOwnProfileQuery`, `ListOwnSessionsQuery`, `ListApiTokensQuery` | Q | | DTO | `identity.users.manage` / `identity.matrix.view` / `auth` | | | | |

Ma trận quyền (`GetPermissionMatrixQuery`): hàng = quyền theo nhóm module, cột = vai, **cộng hai hàng cố định "bất biến"**: "Tự duyệt đề xuất của mình: không ai" và "Sửa đè/xoá dòng sổ: không ai" (SPEC 17: một bảng quyền duy nhất trong code, kho cũng thực thi).

**Hạ tầng đặc biệt (ngoại lệ có tên)**: `Infrastructure/Auth/UserRecord` là Eloquent model đồng thời `Authenticatable`, `Filament\Models\Contracts\FilamentUser`, `HasAppAuthentication`, `HasAppAuthenticationRecovery` (đã xác minh có trong Filament 5.12 `Auth\MultiFactor\App\Contracts`). Đây là nơi **duy nhất** `Infrastructure` được `use Filament\...`. Các phương thức ghi của Filament (`saveAppAuthenticationSecret`, ...) PHẢI uỷ quyền sang command (`StoreTwoFactorSecretCommand` nội bộ), không ghi thẳng cột. Panel: `->login(Login::class)` (lớp Identity gọi `AuthenticateCommand`), `->multiFactorAuthentication([AppAuthentication::make()->recoverable()->recoveryCodeCount(8)], isRequired: <closure: role.requireTwoFactor>)`, `->profile(ProfilePage::class)`, `->strictAuthorization()`. **Spike 1 giờ đầu WP-I1** xác nhận; phương án dự phòng: trang thử thách TOTP tự viết dùng `TotpVerifier` (RFC 6238, `hash_hmac`, cửa sổ ±1) và `pragmarx/google2fa` đã có trong vendor.

### 6.2 Audit

**Thực thể bất biến** `AuditEntry`: `seq`, `occurredAt`, `businessDate`, ảnh chụp actor (`actorId`, `actorUsername`, `actorName`, `actorRole`, `actorType`, `impersonatedBy`), `ip`, `requestId`, `correlationId`, `changeSetId`, `category` (`data|security|access|system`), `module`, `subjectType`, `subjectId`, `subjectLabel`, `action`, `field?`, `oldValue?`, `newValue?`, `reason?`, `afterClose`, `context` json, `prevHash`, `rowHash`.

**Bất biến**: `INV-AUD-1` chỉ thêm, chuỗi băm liên tục: `row_hash = sha256(prev_hash || canonical_json(row không gồm row_hash))`, JSON khoá sắp xếp `JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES`, thời gian `Y-m-d\TH:i:s.u\Z`; đầu chuỗi `audit_chain_head` cập nhật compare-and-swap trong giao dịch; `INV-AUD-2` mọi command ghi đi qua `AuditRecorder` hoặc `#[NotAudited]` (bước 11 pipeline + test A09); `INV-AUD-3` ghi **trong cùng giao dịch** với thay đổi; `INV-AUD-4` đủ ai/lúc nào/đối tượng/trường/cũ/mới/lý do (SPEC 18), một dòng một trường; `INV-AUD-5` giá trị nhạy cảm luôn `***`; `INV-AUD-6` audit **không chứa số đếm hay tồn sổ** của đợt kiểm đang mở (chỉ số sản phẩm, tổng đơn vị); `INV-AUD-7` `CheckpointAuditChain` hằng giờ ghi `(last_seq, head_hash, hmac = HMAC_SHA256(APP_KEY, ...))` vào `audit_checkpoints` và kênh log `anchor` (neo ra ngoài máy là P2).

**Contracts**:

```php
final readonly class AuditRowView { public function __construct(public Instant $at, public string $actorName, public string $module, public string $subjectType, public string $subjectLabel, public ?string $field, public ?string $old, public ?string $new, public ?string $reason) {} }
interface AuditQuery {
    /** @return list<AuditRowView> nút "Lịch sử" ở các trang khác */
    public function forObject(string $subjectType, string $subjectId, int $limit = 100): array;
}
```

| Use case | Loại | Q | S | A |
|---|---|---|:-:|---|
| `SearchAuditTrailQuery` (from,to,actorId,module,objectType,objectId,field,category,text,page) | Q | `audit.log.view` | | |
| `GetObjectHistoryQuery` | Q | `audit.log.view` | | |
| `ExportAuditCsvCommand` | C | `audit.log.export` | S | `export_audit` (category `access`) |
| `VerifyAuditChainQuery` (`fromSeq?`) → `{ok, checked, firstBadSeq?}` | Q | `audit.chain.verify` | | |
| `CheckpointAuditChainCommand` (lịch chạy, `InternalUseCase`) | C | internal | | `NotAudited` (tự là bản ghi neo) |
| `RunHealthChecksQuery` → `list<HealthResult>` | Q | `audit.health.view` | | |
| `RunIntegrityChecksQuery` | Q | `audit.health.view` | | |

Kiểm tra sức khoẻ mặc định: DB ping, migration chưa chạy, trigger chỉ-thêm còn đủ (`sf:db:verify-guards`), chuỗi audit hợp lệ, tồn âm, `APP_DEBUG` tắt ở production, `APP_KEY` đã đặt, `sf.demo.enabled` tắt ở production (đỏ nếu bật), thư mục ghi được, tuổi bản sao lưu gần nhất, nhịp scheduler, tỉ lệ tài khoản bật 2FA, số tài khoản khoá. `GET /health/ready` trả `{"status":"ok"}` tối giản (không lộ chi tiết).

### 6.3 Catalog

**Aggregate**: `Product` (`ProductKey` bất biến, `name`, `shortName`, `barcode` 8 đến 14 số, `?saleworkCode`, `countsInDailyStats`, `deductsStock`, `active`, `sortOrder`, `?unitsPerCarton`, `version`); `Combo` (`ComboKey`, `name`, `composition` map `ProductKey → qty`, `confirmed`, `version`); `WarehouseArea` (`AreaCode`, `name`, `description`, `countsCombos`, danh sách thứ tự `ProductKey`); `Carrier` (`CarrierKey`, `name`, `?SalesChannel`, `aliases` (tên skill gửi, vd "SHOPEE EX"), `?formatPattern` regex, `color`, `isSystem`, `active`).

**Bất biến**: `INV-CAT-1` khoá sản phẩm không đổi, không xoá (chỉ ngừng dùng/dùng lại, SPEC 16); `INV-CAT-2` tên, tên ngắn, barcode, mã Salework duy nhất sau chuẩn hoá; `INV-CAT-3` sửa kèm `Reason` và audit từng trường; `INV-CAT-4` combo chỉ chứa sản phẩm đang dùng; `confirmed=true` đòi thành phần không rỗng; combo **chưa xác nhận không bao giờ tách** (Combo 3 Yoneya) và kèm cảnh báo; `INV-CAT-5` một sản phẩm tối đa một lần trong khu, thứ tự khu = thứ tự phiếu đếm giấy; Mineoki thuộc khu A, khu A `countsCombos=true`; `INV-CAT-6` regex định dạng mã hợp lệ, ≤ 200 ký tự, kiểm chống backtracking thảm hoạ khi lưu; `INV-CAT-7` cốc: `deductsStock=true`, `countsInDailyStats=false` (hai cờ độc lập, SPEC 15/16); `INV-CAT-8` sản phẩm đã ngừng dùng vẫn hiện ở lịch sử, không nhận dòng mới.

**Contracts**:

```php
final readonly class ProductView {
    public function __construct(public ProductKey $key, public string $name, public string $shortName, public string $barcode, public ?string $saleworkCode,
        public bool $countsInDailyStats, public bool $deductsStock, public bool $active, public int $sortOrder, public ?int $unitsPerCarton) {}
}
final readonly class ComboView { /** @param array<string,int> $composition */ public function __construct(public string $key, public string $name, public array $composition, public bool $confirmed) {} }
final readonly class ComboSplit { /** @param array<string,int> $byProduct @param array<string,int> $unsplit comboKey => số bộ chưa tách được */ public function __construct(public array $byProduct, public array $unsplit) {} }
final readonly class AreaView { /** @param list<ProductKey> $products theo thứ tự phiếu đếm */ public function __construct(public AreaCode $code, public string $name, public string $description, public bool $countsCombos, public array $products) {} }
final readonly class CarrierView { /** @param list<string> $aliases */ public function __construct(public string $key, public string $name, public ?SalesChannel $channel, public array $aliases, public ?string $formatPattern, public bool $system) {} }

interface ProductCatalog {
    /** @throws UnknownProduct */ public function get(ProductKey $key): ProductView;
    public function find(ProductKey $key): ?ProductView;
    /** @return list<ProductView> theo sortOrder */ public function all(bool $includeInactive = false): array;
    public function findBySaleworkCode(string $code): ?ProductView;       // chuẩn hoá in hoa, bỏ khoảng trắng thừa
    public function findByBarcode(string $barcode): ?ProductView;
    public function nameOf(ProductKey $key): string;                      // đổi tên hiện ở mọi màn: không ai lưu tên (SPEC 16)
}
interface ComboCatalog {
    /** @return list<ComboView> */ public function all(): array;
    /** @param array<string,int> $setsByCombo */ public function split(array $setsByCombo): ComboSplit;
}
interface AreaCatalog {
    /** @return list<AreaView> */ public function all(): array;
    /** @throws UnknownArea */ public function get(AreaCode $code): AreaView;
    /** @return list<AreaCode> */ public function areasOf(ProductKey $product): array;
}
interface CarrierCatalog {
    /** @return list<CarrierView> */ public function all(): array;
    public function identify(TrackingCode $code): CarrierView;            // không khớp thì carrier 'unknown'
    public function findByAlias(string $skillName): ?CarrierView;        // "SHOPEE EX" -> spx
}
enum CatalogPermission: string implements Permission { /* mục 9 */ }
// Event: CatalogChanged(string $kind, list<string> $keys, Instant $at)    // kind: product|combo|area|carrier
```

| Use case | Loại | Q | S | A |
|---|---|---|:-:|---|
| `AddProductCommand` (key, name, shortName, barcode, saleworkCode?, countsInDailyStats, deductsStock, unitsPerCarton?, areaCodes[], key) | C | `catalog.products.manage` | | `add_product` |
| `EditProductCommand` (key, changes{field:value}, reason, expectedVersion) | C | `catalog.products.manage` | | `edit_product` |
| `DeactivateProductCommand` (key, reason, acknowledgeWarnings) / `ReactivateProductCommand` | C | `catalog.products.manage` | | `deactivate_product` (hỏi mọi `CatalogDeactivationCheck`: `block` thì từ chối, `warn` cần `acknowledgeWarnings`) |
| `DefineComboCommand`, `EditComboCommand`, `ConfirmComboCompositionCommand` | C | `catalog.combos.manage` | | `define_combo`... |
| `SetAreaLayoutCommand` (areaCode, orderedProductKeys[], countsCombos, reason) | C | `catalog.areas.manage` | | `set_area_layout` |
| `EditCarrierCommand` (key, name, aliases, formatPattern, reason) | C | `catalog.carriers.manage` | | `edit_carrier` |
| `ListProductsQuery`, `GetProductQuery`, `ListCombosQuery`, `ListAreasQuery`, `ListCarriersQuery`, `ProductOptionsQuery(activeOnly, keepKeys[])` | Q | `catalog.view` | | |

### 6.4 Ledger

**Aggregate**: `LedgerEntry` (bất biến, một dòng một aggregate nhỏ): `seq`, `code` (`SK000123`), `type`, `productKey`, `quantity` (≠ 0, có dấu), `?areaFrom`, `?areaTo`, `businessDate`, `recordedAt`, `?reason`, `actorId`, `?source {type, id, line}`, `?transferGroupId` + `transferSide` (`out|in`), `?reversesSeq`, `isReversal`, `isHistory`, `postedAfterClose`, `?afterCloseReason`. `StockBaseline`: `id`, `cutoffAt`, `businessDate`, `activeMarker` (1 hoặc NULL), `map ProductKey → int`. `AdjustmentProposal`: `id`, `code` (`DC-006`), `productKey`, `?area`, `delta` (≠ 0), `reason`, `?origin {type, id}` (ví dụ `stock_take_round`), `?correctsEntryCode` (dong_goc), `status` (`pending|approved|rejected|withdrawn`), `proposedBy/At`, `?resolvedBy/At/note`, `?resultingEntrySeq`, `version`.

**Loại dòng sổ** (`LedgerEntryType`, enum `string`; nhãn tiếng Việt ở `ledger::enums.type.*`):

| Giá trị | Nhãn | Dấu | Ghi tay | Lý do bắt buộc | Nguồn hợp lệ |
|---|---|:-:|:-:|:-:|---|
| `order_export` | Xuất đơn | − | không | không | `print_session`, `supplement` (hỏa tốc, ngoài sàn) |
| `receipt` | Nhập hàng | + | có | không | `manual` |
| `customer_return` | Hàng hoàn | + | có | không | `return_inspection`, `manual` |
| `area_transfer` | Chuyển khu | ± hai đầu | có | không | `manual` (hai dòng một nhóm) |
| `gift` | Quà bổ sung | − | có | **có** | `supplement`, `manual` |
| `replacement` | Bù hàng (loại mới, SPEC 4) | − | có | **có** | `supplement`, `manual` |
| `sample` | Mẫu / KOC / live | − | có | **có** | `manual` |
| `shopee_inbound` | Gửi kho Shopee | − | có | không | `manual` |
| `damage` | Hỏng / bể | − | có | **có** | `manual` |
| `adjustment` | Điều chỉnh | ± | **không** | **có** | **chỉ** `adjustment_proposal` đã duyệt |

Ánh xạ lý do hàng bổ sung → loại sổ (SPEC 4, `SupplementReasonMapper` là **một bảng duy nhất**): `Gift` ("Quà không hiện") → `gift`; `Replacement` ("Bù hàng") → `replacement`; `ExpressOrder` ("Đơn hỏa tốc") và `OffPlatformOrder` ("Đơn ngoài sàn") → `order_export`. Khu xuất mặc định **A**. Sản phẩm `deductsStock=false` bị bỏ qua (không sinh dòng).

**Bất biến**: `INV-LED-1` không sửa/xoá (kiểu + Eloquent guard + trigger); `INV-LED-2` `quantity ≠ 0`, dấu đúng loại; `INV-LED-3` lý do bắt buộc theo bảng; `INV-LED-4` chỉ nguồn hợp lệ theo bảng, `adjustment` chỉ từ đề xuất đã duyệt; `INV-LED-5` `UNIQUE(source_type, source_id, source_line)` ⇒ ghi một nguồn hai lần là bất khả ở tầng dữ liệu; `INV-LED-6` một dòng bị đảo tối đa một lần (`UNIQUE(reverses_seq)`), dòng đảo ngược dấu cùng sản phẩm/khu, không đảo một dòng đảo; dòng đảo mang nguồn `reversal/<mã dòng gốc>/1`; `INV-LED-7` chuyển khu là hai đầu cùng sản phẩm cùng số lượng, `from ≠ to`, cùng `transfer_group_id`; **không tính vào tổng tồn**; nhóm thiếu một đầu phát hiện được bằng `oneEndedTransfers()`; `INV-LED-8` ngày đã chốt: NV từ chối; Admin chỉ ghi dòng sổ mới khi có `ledger.entries.post_after_close` **và** lý do, dòng gắn `postedAfterClose` (SPEC 6, cờ "ghi sau chốt"); `INV-LED-9` không ghi tay/hệ thống vào `business_date ≤ ngày mốc` (chỉ `ImportHistoricalEntries`, `is_history=true`); `INV-LED-10` tồn là hàm thuần (mục 10.3), tồn đầu kỳ tính ngược không bao giờ âm (điều kiện dữ liệu mẫu); `INV-LED-11` tồn âm chỉ cảnh báo (`PostingReceipt::warnings`), không chặn (SPEC 12); `INV-LED-12` đề xuất chỉ `pending → approved|rejected|withdrawn`; `INV-LED-13` **không tự duyệt**: `approve(Actor)` ném `CannotApproveOwnProposal` khi `actor.id == proposedBy`, bất kể vai, kể cả Admin; khi demo đổi người dùng, so id của người đang được chuyển sang, không phải người thật (SPEC 1); `INV-LED-14` duyệt sinh **đúng một** dòng `adjustment` giờ duyệt, người ghi là người duyệt; `INV-LED-15` đếm mù: NV chỉ thấy đề xuất của mình (mọi trạng thái) + dòng điều chỉnh đã duyệt của đợt đã chốt (qua `ProposalVisibility` và mọi `LedgerVisibilityPolicy` đã đăng ký, tất cả đồng ý mới hiện); `INV-LED-16` duyệt đổi tồn hiện tại nhưng không đổi ảnh chụp tồn của đợt kiểm (ảnh chụp ở StockTake); `INV-LED-17` tối đa một mốc hoạt động (`active_marker UNIQUE`); mốc cũ giữ để tính tồn quá khứ; `INV-LED-18` mọi dòng qua **`LedgerWriter` duy nhất**, nó tự gọi `BusinessDayLock::admit` (D-03).

**Contracts** (`App\Modules\Ledger\Contracts`):

```php
enum PostingType: string {                  // tập con module khác được yêu cầu ghi
    case OrderExport = 'order_export'; case Gift = 'gift'; case Replacement = 'replacement'; case CustomerReturn = 'customer_return';
}
final readonly class PostingSource { public function __construct(public string $type, public string $id) {} }   // ('print_session','2711-P1'), ('supplement','XB0001'), ('return_inspection','KH0001')
final readonly class PostingLine { public function __construct(public string $lineKey, public ProductKey $product, public PostingType $type, public Units $units, public ?AreaCode $area = null, public ?Reason $reason = null) {} }
final readonly class PostingReceipt { /** @param list<string> $entryCodes @param list<string> $warnings */ public function __construct(public array $entryCodes, public array $warnings = []) {} }

interface LedgerPosting {
    /** Idempotent theo (source, lineKey). Tham gia giao dịch hiện tại. business_date của dòng = $date.
     *  @param list<PostingLine> $lines @throws DayClosed @throws UnknownProduct */
    public function post(PostingSource $source, BusinessDate $date, array $lines): PostingReceipt;
    /** Đảo mọi dòng còn hiệu lực của nguồn (hoặc các lineKey). Mỗi dòng gốc chỉ đảo một lần. @param list<string>|null $lineKeys */
    public function reverse(PostingSource $source, Reason $reason, ?array $lineKeys = null): PostingReceipt;
}
interface StockQuery {
    public function stockOf(ProductKey $product): int;                              // tồn hiện tại
    public function stockAt(ProductKey $product, Instant $at): int;                 // theo recorded_at (ảnh chụp mốc đợt kiểm)
    public function stockAtEndOfDay(ProductKey $product, BusinessDate $day): int;   // theo business_date (báo cáo kỳ)
    /** @return array<string,int> productKey => số lượng, tại $at (mặc định bây giờ) */
    public function allStocks(?Instant $at = null): array;
}
final readonly class AreaMovementView { public function __construct(public string $entryCode, public AreaCode $area, public ProductKey $product, public int $signedUnits, public Instant $recordedAt, public string $type, public ?string $transferGroupId) {} }
final readonly class TransferGapView { public function __construct(public string $transferGroupId, public ProductKey $product, public int $units, public ?AreaCode $recordedFrom, public ?AreaCode $recordedTo, public BusinessDate $date, public string $fixRoute) {} }
interface AreaMovements {
    /** @return list<AreaMovementView> chuyển động chạm khu $area có recordedAt trong (from, to] */
    public function between(AreaCode $area, Instant $from, Instant $to): array;
    /** @return list<TransferGapView> điều kiện chặn chốt đợt kiểm, mỗi mục có liên kết sửa */
    public function oneEndedTransfers(): array;
}
final readonly class ProposeAdjustmentRequest { public function __construct(public ProductKey $product, public ?AreaCode $area, public int $delta, public Reason $reason, public ?string $originType = null, public ?string $originId = null, public ?string $correctsEntryCode = null) {} }
final readonly class ProposalRef { public function __construct(public string $id, public string $code) {} }
final readonly class ProposalSummary { public function __construct(public string $code, public ProductKey $product, public ?AreaCode $area, public int $delta, public string $status, public UserId $proposedBy) {} }
interface AdjustmentProposals {
    public function propose(ProposeAdjustmentRequest $request): ProposalRef;      // quyền ledger.proposals.create do bus kiểm; điền sẵn nguồn đợt
    /** @return list<ProposalSummary> đã lọc theo người xem hiện tại */ public function byOrigin(string $originType, string $originId): array;
}
final readonly class ProductPeriodSummary { /** @param array<string,int> $inByType @param array<string,int> $outByType */ public function __construct(public ProductKey $product, public int $opening, public array $inByType, public array $outByType, public int $adjustments, public int $closing) {} }
final readonly class LedgerLineFilter { /** @param list<string>|null $types */ public function __construct(public BusinessDate $from, public BusinessDate $to, public ?ProductKey $product = null, public ?array $types = null) {} }
final readonly class LedgerLineView { public function __construct(public string $code, public BusinessDate $date, public string $type, public ProductKey $product, public int $signedUnits, public ?string $reason, public bool $afterClose) {} }
interface LedgerStatistics {
    /** @return list<ProductPeriodSummary> closing LUÔN bằng StockQuery::stockAtEndOfDay(product, $to) (INV-REP-2) */
    public function periodSummary(BusinessDate $from, BusinessDate $to): array;
    /** @param list<string>|null $types @return array<string,array<string,int>> productKey => [Y-m-d => số xuất dương]; 'Chuyển khu' không tính là xuất */
    public function dailyOutflow(BusinessDate $from, BusinessDate $to, ?array $types = null): array;
    /** @return list<LedgerLineView> bấm từ ô báo cáo xuống dòng sổ tạo ra con số đó */
    public function lines(LedgerLineFilter $filter, int $limit = 200): array;
}
namespace App\Modules\Ledger\Contracts\Extension;
final readonly class EntryOrigin { public function __construct(public ?string $sourceType, public ?string $sourceId, public string $entryType) {} }
interface LedgerVisibilityPolicy { public function hides(Actor $viewer, EntryOrigin $origin): bool; }   // StockTake cài (đếm mù)
// Event: LedgerEntryPosted(entryCode, ProductKey, signedUnits, BusinessDate, Instant), AdjustmentProposed, AdjustmentApproved(proposalCode, entryCode, Instant), StockWentNegative(ProductKey, int $onHand, Instant)
```

**Không có** `stockOfArea` ở bất kỳ contract nào (SPEC 12: không tồn sổ theo khu). Khu chỉ xuất hiện ở chuyển động.

| Use case | Loại | Input | Output | Q | S | D | I | A |
|---|---|---|---|---|:-:|---|:-:|---|
| `PostManualEntryCommand` | C | type, product, units>0, area (to/from), reason?, date, afterCloseReason?, key | `PostResult {entryCode, warnings}` | `ledger.entries.post` | | `ac:ledger.entries.post_after_close` | I | `post_entry` |
| `PostAreaTransferCommand` | C | product, units, fromArea, toArea, reason?, date, afterCloseReason?, key | `transferGroupId` | `ledger.entries.post` | | `ac:...` | I | `post_transfer` |
| `CompleteOneEndedTransferCommand` | C | transferGroupId, reason | entryCode | `ledger.entries.post` | | `ac:...` | I | `complete_transfer` |
| `PostFromSourceCommand` (qua `LedgerPosting::post`) | C | source, date, lines | `PostingReceipt` | internal | | `strict` (writer tự `admit`) | | `post_from_source` |
| `ReverseSourceCommand` (qua `LedgerPosting::reverse`) | C | source, reason, lineKeys? | `PostingReceipt` | internal | | `strict` | | `reverse_source` |
| `ProposeAdjustmentCommand` | C | product, area?, delta, reason, origin?, correctsEntryCode? | `ProposalRef` | `ledger.proposals.create` | | - | | `propose_adjustment` |
| `ApproveAdjustmentCommand` | C | proposalId, note?, expectedVersion, afterCloseReason? | entryCode | `ledger.proposals.approve` | S | `ac:ledger.entries.post_after_close` | I | `approve_adjustment` |
| `RejectAdjustmentCommand` | C | proposalId, reason | void | `ledger.proposals.approve` | | - | | `reject_adjustment` |
| `WithdrawAdjustmentCommand` | C | proposalId | void | `ledger.proposals.create` (chỉ người đề xuất, chỉ khi `pending`) | | - | | `withdraw_adjustment` |
| `EstablishBaselineCommand` | C | cutoffAt, counts{product:int}, reason | baselineId | `ledger.baseline.establish` | S | - | | `establish_baseline` |
| `ImportHistoricalEntriesCommand` | C | lines[] | count | internal (`System`, chỉ demo/chuyển đổi) | | - | | `import_history` (một dòng audit tổng) |
| `ListLedgerEntriesQuery` (filter, page) | Q | | `Page<LedgerLineRow>` NV bị lọc theo `LedgerVisibilityPolicy` | `ledger.entries.view` | | | | |
| `GetStockOverviewQuery` | Q | | bảng tồn theo sản phẩm + cảnh báo âm; **không chiều khu** | `ledger.stock.view` + `#[SensitiveRead]` | | | | |
| `ListAdjustmentProposalsQuery`, `GetProposalPreviewQuery` (tồn hiện tại → sau duyệt, tính từ sổ thật) | Q | | | `ledger.proposals.create` | | | | |
| `ListOneEndedTransfersQuery` | Q | | `list<TransferGapView>` | `ledger.entries.view` | | | | |

### 6.5 Fulfillment

Module lớn nhất; **năm aggregate độc lập** (mỗi cái một giao dịch):

| Aggregate | Thành phần | Bất biến |
|---|---|---|
| `PrintSession` (slice `PrintSession`) | `SessionCode` (`ddMM-P<n>`, `n` tăng dần trong ngày; Shopee và TikTok **cùng mã phiên**), `BusinessDate`, `source` (`skill|file`), `status` (`pending_confirmation|confirmed`), `receivedAt`, `confirmationRevision`, `?confirmation{by,at}`, thực thể `SalesSlip` (`SlipCode`, `channel`, `slipTime`, `orderCount`, `lines map ProductKey→int`, `revision`), `SlipRevision` (giá trị cũ), `Transmission` (`payloadHash`), `version` | `INV-FUL-1` xác nhận đúng một lần (máy trạng thái + khoá nguồn sổ). `INV-FUL-2` xác nhận ghi đúng tổng từng sản phẩm của các phiếu: P1 27/11 = −122 đơn vị `order_export` khu A, bỏ sản phẩm `deductsStock=false`. `INV-FUL-3` mã phiếu duy nhất toàn hệ thống; gửi lại cùng nội dung là no-op, khác nội dung trên phiếu đã có thì **không ghi đè** mà báo xung đột (xử lý bằng `CorrectSlipFromExcel`). `INV-FUL-4` mã phiên duy nhất theo `(business_date, sequence_no)`. `INV-FUL-5` phiếu của phiên đã xác nhận bất biến, trừ `CorrectSlipFromExcel` (Admin, lý do, giữ revision cũ, sinh dòng sổ bù chênh). `INV-FUL-6` huỷ xác nhận: Admin, lý do, đảo mọi dòng còn hiệu lực của phiên **và của phiếu bổ sung đã ghi thuộc phiên** (D-16), không xoá gì, phiên về `pending_confirmation`, `confirmationRevision + 1`, mã vận đơn khai tay do bổ sung thành `cancelled` |
| `SupplementaryExport` (slice `Supplement`) | `SupplementCode` (`XB0001`), `BusinessDate`, `?sessionCode`, `lines(ProductKey, Units, SupplementReason, ?TrackingCode)`, `status` (`draft|posted|cancelled|reversed`), tạo/ghi bởi ai lúc nào, `cancelReason` | `INV-FUL-7` bốn lý do cố định `Gift`, `Replacement`, `ExpressOrder`, `OffPlatformOrder` (ánh xạ ở 6.4); chỉ khi ngày còn mở; `draft` không chạm sổ; `posted` đúng một lần (nguồn `supplement/XB…`, `lineKey` = số dòng); sau xác nhận phiên được phép bất kỳ lúc nào khi ngày chưa chốt (SPEC 5); dòng hỏa tốc/ngoài sàn có mã tạo `Shipment` (`origin=manual`) nếu chưa có |
| `Shipment` (slice `Shipment`) | `TrackingCode` (duy nhất toàn hệ thống), `carrierKey` (nhận bằng `CarrierCatalog::identify`, sửa tay được), `?channel`, `?sessionCode`, `BusinessDate`, `origin` (`skill|pasted|manual|history`), `?manualReason`, `stage`, danh sách `ShipmentEvent(from,to,at,actor,note)`, `version` | `INV-FUL-8` chuỗi hợp lệ `printed → handed_over → returning → return_received → inspected`; nhánh phụ `cancelled`, `print_failed` chỉ từ `printed` (SPEC 9); bàn giao đúng một lần; chỉ `Returns` được đẩy sang `inspected` (qua `ShipmentTracking`) |
| `BusinessDay` (slice `Day`) | khoá `BusinessDate`, `status` (`open|closed`), `lockVersion`, danh sách `DayLockEvent(action closed|reopened, by, at, ?reason)` | `INV-FUL-9` ngày chưa có bản ghi mặc định `open` (tạo lười). `INV-FUL-10` chốt: Admin và `DayCloseChecklist` đạt (mọi phiên đã xác nhận; không còn phiếu bổ sung `draft`; có file đối chiếu và mọi dòng lệch đã có lý do hoặc đã sửa theo Excel; số đơn khớp mã vận đơn từng kênh hoặc có lý do; mỗi mục có liên kết sửa). Mở khoá: Admin, lý do bắt buộc, step-up. Cả hai ghi ai/lúc nào. **NV không bao giờ gỡ khoá** |
| `DayReconciliation` (slice `Reconciliation`) | `BusinessDate`, `ReconciliationFile(fileHash, name, scenario?, parsedSlips, uploadedBy/At, isCurrent)`, `MismatchExplanation(slipCode|productKey, reasonKey, note, by, at)` | `INV-FUL-11` cùng hash cùng ngày bị từ chối. Lý do thuộc danh sách cố định (`skill_misread_quantity` "Skill đọc sai số lượng", `skill_missed_slip` "Skill bỏ sót phiếu", `slip_outside_skill`, `shop_cancelled`, `other`). `INV-FUL-12` kết quả so sánh **luôn dẫn xuất** (`SlipComparator`), không lưu; "Số đơn khớp mã vận đơn" tính theo kênh từ dữ liệu thật (Shopee 18/18, TikTok 76/76) và đỏ kèm chênh khi lệch. `INV-FUL-13` chỉ phiếu `Xuất bán hàng` + `HOÀN THÀNH` được tính; `Nhập hàng hoàn` vào hàng chờ hoàn; `ĐANG XỬ LÝ` bỏ qua (E2E) |

Bất biến bổ sung: `INV-FUL-14` sản phẩm `deductsStock=false` không sinh dòng sổ; sản phẩm `countsInDailyStats=false` không vào thống kê ngày; `INV-FUL-15` thống kê ngày, kết quả đối chiếu, số đơn khớp mã đều dẫn xuất, không lưu.

**Dịch vụ miền**: `ExportPlanner`, `SupplementReasonMapper`, `SlipComparator` (3 loại sai lệch mẫu: `EX180465447` u30 7→8, thiếu `EX116042921`, thừa `EXMINHHOA01`), `PastedCodeAnalyzer` (hợp lệ/trùng/sai định dạng/đơn vị lạ), `DayCloseChecklist`, `DailyStatsBuilder` (sản phẩm × phiên × kênh + cột hỏa tốc `HT` + ngoài sàn `NS` + bổ sung + tổng).

**Cổng ra** (Application, ACL cài ở Infrastructure): `SalesLedgerPort` (→ `Ledger\LedgerPosting`), `ProductLookup`, `CarrierLookup`, `SpreadsheetReader` (**hai cài đặt**: `CannedScenarioReader` cho demo theo SPEC 8, scenario `khop|lech`; `SafeXlsxReader` P1 theo mục 13.4).

**Contracts** (`App\Modules\Fulfillment\Contracts`):

```php
enum ShipmentStage: string { case Printed='printed'; case HandedOver='handed_over'; case Returning='returning'; case ReturnReceived='return_received'; case Inspected='inspected'; case Cancelled='cancelled'; case PrintFailed='print_failed'; }
final readonly class ShipmentView { public function __construct(public string $trackingCode, public string $carrierKey, public ?SalesChannel $channel, public ?string $sessionCode, public BusinessDate $businessDate, public ShipmentStage $stage, public ?Instant $handedOverAt, public bool $stockDeducted) {} }
interface ShipmentTracking {
    public function find(TrackingCode $code): ?ShipmentView;
    /** Chỉ Returns được đẩy tới Inspected. @throws IllegalShipmentTransition */
    public function advance(TrackingCode $code, ShipmentStage $to, ?Note $note = null): ShipmentView;
}
final readonly class HandoverResult { /** @param list<string> $handedOver @param list<string> $duplicates @param list<string> $unknown */ public function __construct(public array $handedOver, public array $duplicates, public array $unknown, public HandoverProgress $progress) {} }
final readonly class HandoverProgress { public function __construct(public int $printed, public int $handedOver, public int $cancelled) {} }
interface ShipmentHandover {                         // tab "Quét bàn giao" của trang Returns gọi (D-11)
    /** @param list<string> $codes */ public function scan(array $codes): HandoverResult;
    public function progress(BusinessDate $day): HandoverProgress;
}
final readonly class PendingExportView { public function __construct(public string $kind /* 'session'|'supplement_draft' */, public string $code, public BusinessDate $date, public int $units, public string $createdAtLabel, public string $fixRoute) {} }
interface PendingExports { /** @return list<PendingExportView> phiên chưa xác nhận + phiếu bổ sung nháp của ngày (điều kiện chặn chốt đợt kiểm) */ public function openOn(BusinessDate $day): array; }
interface ShipmentStatistics {
    /** @return array<string,array<string,int>> carrierKey => [Y-m-d => số mã] (gồm cả đơn sau đó bị huỷ) */
    public function countsByCarrierPerDay(BusinessDate $from, BusinessDate $to): array;
    public function unidentifiedCount(BusinessDate $from, BusinessDate $to): int;
}
final readonly class SessionSummary { public function __construct(public string $code, public BusinessDate $date, public string $status, public int $slips, public int $orders, public int $units) {} }
interface SessionStatistics {
    /** @return list<SessionSummary> */ public function sessionsOn(BusinessDate $day): array;
    public function unconfirmedCount(?BusinessDate $day = null): int;
}
enum FulfillmentPermission: string implements Permission { /* mục 9 */ }
// Event: PrintSessionConfirmed(code, BusinessDate, units, Instant), ConfirmationUndone(code, revision), DayClosed(BusinessDate, Instant), DayReopened(BusinessDate, Instant), ShipmentMarkedReturning(trackingCode, Instant)
```

| Use case | Loại | Input | Output | Q | S | D | I | A |
|---|---|---|---|---|:-:|---|:-:|---|
| `ReceiveSkillPayloadCommand` | C | payload `{ma_phien, ngay, kenh, phieu[]{ma, gio, so_don, dong{salework_code:qty}}, van_don[]{ma, don_vi}}` + `gio_gui` | `ReceiptSummary {sessionCode, newSlips, duplicateSlips, newShipments, conflicts[]}` | `fulfillment.sessions.receive` | | `strict` | I (theo `payloadHash`) | `receive_skill_payload` (audit chỉ ghi sha256 + số lượng, không ghi nội dung) |
| `BuildSessionFromFileCommand` ("Lập từ file") | C | date, fileRef | sessionCode | `fulfillment.sessions.receive` | | `strict` | | `build_session_from_file` |
| `SimulateSkillSendCommand` | C | - | `ReceiptSummary` + JSON xem trước | `platform.demo.use` + `#[DemoOnly]` | | `strict` | | `demo_simulate_skill` (thêm P2 `2711-P2` đúng một lần) |
| `ConfirmPrintSessionCommand` | C | sessionCode, expectedVersion, supplements[], key | `ConfirmationReceipt {units, entryCodes[], supplementCodes[]}` | `fulfillment.sessions.confirm` | | `strict` | I | `confirm_export` |
| `UndoSessionConfirmationCommand` | C | sessionCode, reason | `reversedEntryCount` | `fulfillment.sessions.undo_confirmation` | S | `strict` | | `undo_confirmation` |
| `DraftSupplementCommand`, `PostSupplementCommand`, `CancelSupplementDraftCommand` | C | date, lines[], sessionCode? / supplementCode / supplementCode, reason | code / entryCodes / void | `fulfillment.sessions.confirm` | | `strict` | I | `draft_supplement`, `post_supplement`, `cancel_supplement` |
| `AddSupplementAfterConfirmationCommand` | C | sessionCode, lines[], key | supplementCode (nháp + ghi trong một bước; nút cả ở Vận đơn) | `fulfillment.sessions.confirm` | | `strict` | I | `add_supplement` |
| `UndoSupplementCommand` | C | supplementCode, reason | void | `fulfillment.sessions.undo_confirmation` | S | `strict` | | `undo_supplement` |
| `PreviewPastedCodesQuery` → `PasteAnalysis` | Q | block | hợp lệ/trùng/sai/đơn vị lạ | `fulfillment.shipments.paste` | | | | |
| `RegisterTrackingCodesCommand` ("Lưu N mã hợp lệ") | C | date, sessionCode?, channel?, block, key | `PasteResult {saved[], duplicates[], invalid[], unknownCarrier[]}` | `fulfillment.shipments.paste` | | `strict` | I | `register_tracking_codes` (một dòng tóm tắt) |
| `FlagShipmentCommand`/`UnflagShipmentCommand` (`cancelled`, `print_failed`) | C | code, flag, reason | void | `fulfillment.shipments.paste` | | `strict` | | `flag_shipment` |
| `ScanHandoverCommand` (qua `ShipmentHandover::scan`) | C | codes[] | `HandoverResult` | `fulfillment.shipments.handover` | | - (D-24) | I | `scan_handover` |
| `AdvanceShipmentCommand` (qua `ShipmentTracking::advance`) | C | code, to, note | `ShipmentView` | internal | | - | | `advance_shipment` |
| `UploadReconciliationFileCommand` | C | date, fileRef, scenario? | reconciliationId | `fulfillment.reconciliation.run` | | `strict` | I (theo `file_sha256`) | `upload_reconciliation` |
| `ExplainMismatchCommand` | C | date, subject, reasonKey, note? | void | `fulfillment.reconciliation.run` | | `strict` | | `explain_mismatch` |
| `CorrectSlipFromExcelCommand` | C | date, slipCode, reason | correctedEntryCodes[] | `fulfillment.reconciliation.correct_from_excel` | | `strict` | | `correct_slip` (chỉ cho `skill_misread_quantity`, `skill_missed_slip`) |
| `CloseDayCommand` | C | date | void | `fulfillment.day.close` | | tự xử lý | | `close_day` |
| `ReopenDayCommand` | C | date, reason | void | `fulfillment.day.reopen` | S | tự xử lý | | `reopen_day` |
| `ListSessionsQuery(date)`, `GetSessionDetailQuery`, `PreviewConfirmationQuery`, `GetDailyStatsQuery`, `ListShipmentsQuery`, `GetShipmentHistoryQuery`, `CountShipmentsByCarrierQuery`, `GetReconciliationQuery`, `GetDayStatusQuery`, `GetDayCloseChecklistQuery`, `ListSupplementsQuery`, `GetSkillPreviewQuery` | Q | | DTO | `fulfillment.orders.view` | | | | |

Hạ tầng đáng chú ý: `EloquentBusinessDayLock implements BusinessDayLock` (mục 10.5). **API cho skill** (P1, slice `Skill`): `POST /api/v1/skill/sessions` (bí danh `POST /api/v1/skill/phien`), nhóm route `api`, middleware `auth.token:fulfillment.sessions.receive`, `throttle:60,1`; header `Idempotency-Key` bắt buộc; thân JSON ≤ 1 MB; schema kiểm nghiêm (khoá lạ bị từ chối); `Actor` kiểu `ApiToken` để audit ghi "do token X gửi"; token băm sha256, hạn ≤ 365 ngày, thu hồi tức thời, danh sách IP cho phép tuỳ chọn; lỗi trả tiếng Việt. Dữ liệu `dong` dùng **mã Salework** (`FOREST_HAIR_50ML`), mã lạ thì từ chối cả gói.

### 6.6 Returns

| Aggregate | Thành phần | Bất biến |
|---|---|---|
| `ReturnParcel` (slice `Parcel`) | `ParcelId`, `TrackingCode`, `carrierKey`, `ReturnType` (`bom|cancelled|customer_return|unclassified`), `ParcelStatus` (`in_transit|awaiting_inspection|inspected|voided`), `shipmentMatched`, `?originalBusinessDate`, `stockWasDeducted`, `expectedItems`, `registeredBy/At`, `?voidReason`, `version` | `INV-RET-1` mã duy nhất, quét trùng bị chặn và chỉ ra dòng cũ; `INV-RET-2` mã không có trong vận đơn vẫn nhận, gắn cờ "Chưa khớp đơn" (`shipmentMatched=false`, ngoại lệ khoá mềm có khai báo); `INV-RET-3` huỷ dòng cần lý do, không xoá |
| `Inspection` (slice `Inspection`) | `InspectionCode` (`KH0001`), `parcelIds`, `lines(ProductKey, good, broken, used, swapped, missing)`, `restockArea` (mặc định A), `inspectedBy/At`, `note`, `ledgerPosted` | `INV-RET-4` mọi số nguyên ≥ 0, ít nhất một số > 0; một kiện chỉ thuộc một phiếu kiểm (`UNIQUE(parcel_id)`); `INV-RET-5` **chỉ `good` của sản phẩm `deductsStock` sinh dòng sổ `customer_return`** vào `restockArea`; bể/đã dùng/tráo/thiếu không bao giờ cộng; ghi sổ đúng một lần (nguồn `return_inspection/KH…`, lineKey = productKey); `INV-RET-6` đơn chưa từng bị tính xuất (huỷ trước khi xác nhận) thì không sinh dòng sổ, tránh cộng kho hai lần; sửa sau khi kiểm không sửa đè mà tạo đề xuất điều chỉnh |
| `ComplaintCase` (slice `Case`) | `CaseCode` (`HS0001`), `Platform` (`tiktok|shopee|unknown`), `shopName`, `platformOrderCode`, `?TrackingCode`, `items`, `ItemCondition` (`intact|broken|partly_used|swapped|missing`), `CaseStatus` (`awaiting_video → in_dispute → won|lost`, `done`), `deadlineAt` (mặc định +3 ngày), `evidenceRef`, lịch sử trạng thái, `?openedFromInspectionId`, `version` | `INV-RET-7` kiểm có số không đạt (bể, đã dùng, tráo, thiếu) thì **tự mở đúng một hồ sơ** (hệ thống mở thay người kiểm, không đòi quyền sửa hồ sơ); nguyên vẹn thì không mở; `INV-RET-8` hạn thật: "còn x ngày" tính khi đọc theo `Clock`, quá hạn đỏ; chỉ Admin sửa tay/chuyển bước; `INV-RET-9` **cấu trúc không có trường khách**: không `customer*`, `buyer*`, `recipient*`, `phone`, `address`, `name` của khách, test A14 quét migration + thuộc tính; `INV-RET-10` chuỗi trạng thái vận đơn là của `Fulfillment`; Returns chỉ đẩy qua `ShipmentTracking::advance` và chấp nhận từ chối của nó. Không có tab "Đơn gói sai" |

**Contracts**:

```php
final readonly class ReturnsPeriodStats {
    /** @param array<string,int> $parcelsByType @param array<string,int> $parcelsByCarrier
     *  @param array<string,array<string,int>> $unitsByProductAndCondition productKey => [good|broken|used|swapped|missing => n]
     *  @param array<string,int> $casesByOutcome */
    public function __construct(public array $parcelsByType, public array $parcelsByCarrier, public array $unitsByProductAndCondition, public array $casesByOutcome, public int $awaitingInspection) {}
}
interface ReturnsStatistics { public function forPeriod(BusinessDate $from, BusinessDate $to): ReturnsPeriodStats; }
enum ReturnsPermission: string implements Permission { /* mục 9 */ }
```

| Use case | Loại | Input | Output | Q | S | D | I | A |
|---|---|---|---|---|:-:|---|:-:|---|
| `ReportReturningCommand` ("Báo đang hoàn") | C | codes[], type, expectedItems?, note | `RegistrationResult` | `returns.parcels.handle` | | - | I | `report_returning` (gọi `advance(…, Returning)`) |
| `ReceiveReturnedParcelsCommand` ("Quét kiện về") | C | block, type | `{added[], duplicates[], invalid[], unmatched[]}` | `returns.parcels.handle` | | - | I | `receive_parcels` |
| `ChangeParcelTypeCommand`, `VoidParcelCommand` | C | parcelId, type / parcelId, reason | void | `returns.parcels.handle` | | - | | `change_parcel_type`, `void_parcel` |
| `InspectParcelsCommand` ("Kiểm hàng", một hoặc nhiều kiện) | C | parcelIds[], lines[], restockArea, note, key | `InspectionReceipt {code, restockedUnits, notRestockedUnits, ledgerEntryCodes[], ?openedCaseCode}` | `returns.parcels.handle` | | `ngày = hôm nay`; không có `ac:` (NV bị chặn nếu hôm nay đã chốt, A-07) | I | `inspect_parcels` |
| `OpenComplaintCaseCommand`, `EditComplaintCaseCommand`, `AdvanceComplaintCaseCommand` | C | các trường hồ sơ + reason / caseCode, toStatus, note | caseCode | `returns.cases.manage` | | - | | `open_case`, `edit_case`, `advance_case` |
| `ListParcelsQuery`, `GetReturnStatsQuery` (4 ô: kiện về hôm nay, chờ kiểm, hồ sơ cần xử lý, chai nhập lại trong tháng), `PreviewInspectionQuery` ("Sẽ cộng kho X chai, Y chai không cộng") | Q | | | `returns.parcels.handle` | | | | |
| `ListComplaintCasesQuery(tab)`, `GetComplaintCaseQuery` | Q | | | `returns.cases.view` | | | | |

Tab "Quét bàn giao" gọi `Fulfillment\Contracts\ShipmentHandover` (D-11); tiến độ "đã bàn giao / đã in" lấy từ `progress()`.

### 6.7 StockTake

| Aggregate | Thành phần | Bất biến |
|---|---|---|
| `StockTakeRound` (slice `Round`, giữ các thực thể con của `Count`, `Recount`, `Flow`) | `RoundId`, `code` (`DK-2511`), `name`, `BusinessDate`, `cutoffAt`, `status` (`open|closed`), `openMarker` (1 hoặc NULL), tập `AreaCode`, `BookSnapshot` (map sản phẩm → số sổ tại mốc, **chụp một lần, đóng băng**), `AreaSubmission(area, attemptNo, countedBy, countedAt, submittedAt, origin online|paper_backfill, lines{product, cartonsExpression, cartonsTotal, loose, total}, comboSets{comboKey→sets})`, `RecountRequest(product, areas, assignee, status requested|done|cancelled, results)`, `StockFlow(area, product, signedUnits, at, by, ?counterpartArea|?externalReason, groupId, voidedAt)`, `VarianceNote(product, category, note, by, at)`, `?closedBy/At`, `version` | `INV-STK-1` chỉ một đợt mở (`UNIQUE(open_marker)`). `INV-STK-2` ảnh chụp tồn sổ không đổi; duyệt điều chỉnh đổi tồn sống nhưng **không** đổi ảnh chụp (SPEC 14). `INV-STK-3` nộp chỉ thêm lần mới, lần mới nhất của khu có hiệu lực, đếm lại ghi đè **ô** (sản phẩm + khu); `UNIQUE(round, area, attempt)`; `client_submission_id` chống nộp trùng. `INV-STK-4` khu phải thuộc đợt; số đếm nguyên ≥ 0; **server tự tính** `total = cartons × unitsPerCarton + loose` và biểu thức thùng như `3x224+1x462` do `CartonExpression` phân tích an toàn (không `eval`); `countedAt` không ở tương lai (quá 5 phút) và không trước giờ mở đợt. `INV-STK-5` bản nháp (`CountDraft`) chỉ chủ nhân đọc; **không nạp sẵn số cũ cho người đếm mù**. `INV-STK-6` chênh là dẫn xuất (dưới). `INV-STK-7` ra/vào: chuyển giữa hai khu tự ghi hai đầu nếu khu kia cũng đếm trong đợt, bỏ một đầu thì bỏ cả hai; ra ngoài/vào từ ngoài bắt buộc lý do; **KHÔNG ghi Sổ kho**. `INV-STK-8` yêu cầu đếm lại chỉ giao cho người đang hoạt động có `stocktake.count`, chỉ hiện cho người nhận (mù), kết quả đổi đúng dòng chênh. `INV-STK-9` không chốt khi còn: khu chưa nộp, đếm lại mở, phiên/phiếu bổ sung nháp của ngày đợt (`PendingExports`), chuyển khu thiếu một đầu (`AreaMovements::oneEndedTransfers`); mỗi điều kiện kèm liên kết sửa; **không có "Giả lập đủ điều kiện chốt"**; đợt đã chốt đóng băng (nộp, đếm lại, ra/vào bị từ chối). `INV-STK-10` combo tách theo `ComboCatalog`; combo chưa xác nhận không tách + cảnh báo. `INV-STK-11` mở đợt cần ≥ 1 khu; ảnh chụp lấy từ `StockQuery::allStocks(cutoffAt)` |

**Chênh lệch (dẫn xuất, không lưu)** (`VarianceCalculator`): với mỗi sản phẩm `counted = Σ_khu(lần nộp mới nhất của khu, ô được đếm lại ghi đè) + combo tách (khu countsCombos) + Σ ra/vào của khu sau giờ đếm của khu đó`; `variance = counted − bookSnapshot`; trạng thái (`matched`, `pending`, `explained`, `proposal_pending`, `adjusted`) bổ sung từ `AdjustmentProposals::byOrigin('stock_take_round', roundId)`; "thay đổi so với lần trước" lấy từ đợt đã chốt gần nhất.

**Đếm mù ở kiểu dữ liệu (RÀNG BUỘC)**: `CountSheetView` và mọi DTO/Livewire property của trang Đếm kho **không có** thuộc tính khớp `/book|ton_so|variance|chenh|expected|snapshot/i`; trang Đếm kho **CẤM** import `Ledger\Contracts\StockQuery`, `BookSnapshot*`, `Variance*`, `Ledger\...\Proposal*` (test A17, A18); HTML + `wire:snapshot` của trang không chứa bất kỳ giá trị nào của ảnh chụp (test `CountPageNeverContainsBookStockTest`). Yêu cầu đếm lại chỉ hiện sản phẩm + khu, không hiện số.

**Điểm mở rộng Ledger**: `StockTakeVisibilityPolicy implements Ledger\Contracts\Extension\LedgerVisibilityPolicy`: ẩn dòng điều chỉnh/đề xuất có nguồn là đợt đang mở với người không có `stocktake.variance.view`.

**Contracts**:

```php
final readonly class RoundSummary { /** @param list<AreaCode> $areas */ public function __construct(public string $roundId, public string $code, public string $name, public BusinessDate $date, public string $status, public array $areas, public int $submittedAreas) {} }
interface RoundSummaries {
    public function open(): ?RoundSummary;
    /** @return list<RoundSummary> */ public function closedBetween(BusinessDate $from, BusinessDate $to): array;
}
enum StockTakePermission: string implements Permission { /* mục 9 */ }
// Event: StockTakeRoundClosed(roundId, Instant)
```

| Use case | Loại | Input | Output | Q | S | D | I | A |
|---|---|---|---|---|:-:|---|:-:|---|
| `OpenStockTakeRoundCommand` ("Mở đợt kiểm") | C | name, cutoffAt, areas[], key | roundId | `stocktake.rounds.manage` | | - | I | `open_round` |
| `SaveCountDraftCommand` | C | roundId, area, payload | void | `stocktake.count` (chỉ bản của mình) | | - | | `NotAudited('bản nháp riêng tư tự lưu')` |
| `SubmitAreaCountCommand` | C | roundId, area, countedAt, lines[(product, cartonsExpr, loose)], combos[(comboKey, sets)], clientSubmissionId | attemptNo | `stocktake.count` | | - | I | `submit_area_count` (audit chỉ số sản phẩm + tổng đơn vị, INV-AUD-6) |
| `RecordStockFlowCommand` / `RemoveStockFlowCommand` | C | roundId, area, product, units, at, counterpartArea?\|externalReason? / flowId | flowIds[] | `stocktake.count` | | - | I | `record_flow`, `remove_flow` |
| `RequestRecountCommand` / `CancelRecountCommand` | C | roundId, product, areas[], assigneeId / recountId | recountId | `stocktake.rounds.manage` | | - | | `request_recount` |
| `SubmitRecountCommand` | C | roundId, recountId, results[(area, cartons, loose)], countedAt | void | `stocktake.count` (chỉ người được giao) | | - | I | `submit_recount` |
| `NoteVarianceReasonCommand` | C | roundId, product, category, note | void | `stocktake.rounds.manage` | | - | | `note_variance_reason` |
| `ProposeAdjustmentForVarianceCommand` | C | roundId, product, area?, delta? (điền sẵn = −chênh), reason | proposalCode | `ledger.proposals.create` | | - | | `propose_for_variance` (gọi `AdjustmentProposals::propose`, nguồn đợt) |
| `CloseStockTakeRoundCommand` | C | roundId | void | `stocktake.rounds.manage` | S | - | | `close_round` (kiểm `CloseReadiness` thật) |
| `FillDemoCountsCommand` ("Điền số mẫu", chỉ đợt nháp) | C | roundId, area | void | `platform.demo.use` + `#[DemoOnly]` | | - | | `demo_fill_counts` |
| `GetCountSheetQuery(roundId, area)` → `CountSheetView` (sản phẩm theo thứ tự phiếu, quy cách thùng, bản nháp của chính người xem; **không** số sổ) | Q | | | `stocktake.count` | | | | |
| `ListMyRecountsQuery`, `GetRoundProgressQuery` (khu nào đã nộp, không số), `ListRoundsQuery` | Q | | | `stocktake.count` | | | | |
| `GetVarianceTableQuery`, `GetVarianceDetailQuery`, `GetCloseReadinessQuery` | Q | | bảng chênh có hành động Chi tiết / Yêu cầu đếm lại / Ghi-Sửa lý do / Đề xuất điều chỉnh | `stocktake.variance.view` + `#[SensitiveRead]` | | | | |

### 6.8 Reporting

Không aggregate, **không bảng**, **không lưu con số nào**. Mọi số tính từ `Contracts` lúc truy vấn.

Bất biến: `INV-REP-1` không con số nào lưu hay gõ tay; `INV-REP-2` tồn cuối kỳ của báo cáo bằng `StockQuery::stockAtEndOfDay`, nếu khác thì hiện "Lệch n" (không im lặng); `INV-REP-3` CSV UTF-8 có BOM, cùng truy vấn với màn hình, ô bắt đầu bằng `= + - @ \t \r` được thêm `'` (chống CSV injection), `Content-Disposition: attachment`, `X-Content-Type-Options: nosniff`, tối đa 50.000 dòng, mỗi lần xuất ghi audit `access`; `INV-REP-4` "Giao theo đơn vị" chỉ đếm từ mã vận đơn (gồm đơn sau đó bị huỷ, ghi chú rõ), không lẫn số chai; `INV-REP-5` mục việc của "Hôm nay" lọc theo quyền người xem; NV không thấy số tồn/chênh/đề xuất của người khác.

| Use case | Loại | Q | Ghi chú |
|---|---|---|---|
| `GetTodayBoardQuery` | Q | `reporting.today.view` | ô số + việc (mỗi việc một dòng tiêu đề và **một dòng chi tiết luôn hiện**, SPEC 19) gom từ mọi `TodayContributor` |
| `GetMonthlyReportSummaryQuery(month)` | Q | `reporting.monthly.view` | 4 đến 6 ô số, chọn tháng ("11/2026", "tính đến 27/11") |
| `GetDailyExportMatrixQuery(month, types[])` | Q | `reporting.monthly.view` | sản phẩm × ngày, dòng/cột tổng, bộ lọc loại sổ, ô bấm xuống `GetLedgerLinesForCellQuery` |
| `GetInOutStockTableQuery(month)` | Q | `reporting.monthly.view` | tồn đầu, nhập theo loại, xuất theo loại, điều chỉnh, tồn cuối = `stockAtEndOfDay` |
| `GetCarrierDailyMatrixQuery(month)` | Q | `reporting.monthly.view` | đơn vị × ngày từ `ShipmentStatistics` |
| `GetReturnsReportQuery(month)` | Q | `reporting.monthly.view` | theo loại, đơn vị, tình trạng sản phẩm, kết quả hồ sơ |
| `ExportMonthlyReportCsvCommand(month, tab)` | C | `reporting.monthly.export` | `export_report` (category `access`); "Xuất Excel" tải CSV thật |

Đóng góp `TodayContributor` của từng module: `Fulfillment` (phiên chưa xác nhận kèm số đơn, đối chiếu chưa khớp, ngày chưa chốt, phiếu bổ sung nháp); `Ledger` (đề xuất tôi duyệt được, tồn âm); `StockTake` (tiến độ đợt mở, đếm lại giao cho tôi — mù); `Returns` (kiện chờ kiểm, hồ sơ sắp quá hạn); `Identity` (Admin chưa bật 2FA, tài khoản khoá); `Catalog` (combo chưa xác nhận thành phần); `Audit` (chuỗi lệch, sức khoẻ lỗi).

---

## 7. Danh mục sự kiện miền

Quy tắc: sự kiện là `final readonly class` thì quá khứ, `implements DomainEvent`, tên máy `module.snake_case`. **Công khai** (có người nghe ngoài module) nằm trong `Contracts\Event`; còn lại ở `Domain\<Slice>\Event`. Phát **sau commit** (D-05). Người nghe module khác chỉ ở `Infrastructure/Acl/Listener`, phải idempotent theo `eventId`. Nhất quán mạnh **không** dùng sự kiện mà dùng Contracts đồng bộ.

| Sự kiện (tên máy) | Nhà phát | Công khai | Payload | Người nghe (hành động) |
|---|---|:-:|---|---|
| `identity.user_registered`, `identity.user_unlocked`, `identity.password_changed`, `identity.two_factor_enabled`, `identity.two_factor_reset`, `identity.login_succeeded`, `identity.login_failed`, `identity.account_auto_locked`, `identity.api_token_issued` | Identity | không | userId, at (không dữ liệu nhạy cảm) | nội bộ + audit `security` |
| `identity.user_locked` | Identity | **có** | `UserId`, `Instant` | Identity (thu hồi phiên); `StockTake` (đánh dấu đếm lại giao cho người bị khoá là "cần giao lại", hiện ở Hôm nay của Admin) |
| `identity.user_role_changed` | Identity | **có** | `UserId`, from, to, `Instant` | `StockTake` (như trên) |
| `identity.role_permissions_changed` | Identity | **có** | roleKey, `Instant` | Identity (xoá cache quyền) |
| `catalog.changed` (gộp `product_added/renamed/details_changed/deactivated/reactivated`, `combo_redefined`, `area_layout_changed`, `carrier_format_changed`) | Catalog | **có** | `kind`, `list<string> keys`, `Instant` | ACL của Ledger, Fulfillment, Returns, StockTake, Reporting (xoá cache DTO danh mục) |
| `ledger.entry_posted` | Ledger | **có** | entryCode, `ProductKey`, signedUnits, `BusinessDate`, `Instant` | `Reporting` (không cache v1: không làm gì) |
| `ledger.entries_reversed` | Ledger | không | source, count | audit |
| `ledger.area_transfer_posted`, `ledger.transfer_completed` | Ledger | không | groupId, product, units, from, to | audit |
| `ledger.stock_went_negative` | Ledger | **có** | `ProductKey`, onHand, `Instant` | `Audit` health, `Reporting` Today |
| `ledger.baseline_established` | Ledger | không | baselineId, cutoffAt | audit |
| `ledger.adjustment_proposed` | Ledger | **có** | proposalCode, product, delta, proposedBy | thông báo cho người duyệt (Filament database notification, cùng module) |
| `ledger.adjustment_approved` | Ledger | **có** | proposalCode, entryCode, `Instant` | `StockTake` (làm mới trạng thái bảng chênh: đọc khi mở, không cache) |
| `ledger.adjustment_rejected`, `ledger.adjustment_withdrawn` | Ledger | không | proposalCode | audit |
| `fulfillment.print_session_received`, `fulfillment.print_session_merged`, `fulfillment.slip_corrected_from_excel` | Fulfillment | không | sessionCode, slipCode | audit |
| `fulfillment.print_session_confirmed` | Fulfillment | **có** | sessionCode, `BusinessDate`, units, revision, `Instant` | `Reporting` (không cache v1) |
| `fulfillment.confirmation_undone` | Fulfillment | **có** | sessionCode, revision | `Reporting` |
| `fulfillment.supplement_drafted/posted/cancelled/reversed` | Fulfillment | không | supplementCode | audit |
| `fulfillment.shipments_registered`, `fulfillment.shipment_handed_over`, `fulfillment.shipment_advanced`, `fulfillment.shipment_flagged` | Fulfillment | không | trackingCode(s), stage | audit |
| `fulfillment.shipment_marked_returning` | Fulfillment | **có** | `TrackingCode`, `Instant` | `Returns` (tạo kiện `in_transit` nếu chưa có) |
| `fulfillment.reconciliation_file_uploaded`, `fulfillment.mismatch_explained` | Fulfillment | không | date, slipCode | audit |
| `fulfillment.day_closed` | Fulfillment | **có** | `BusinessDate`, `Instant` | `Reporting` |
| `fulfillment.day_reopened` | Fulfillment | **có** | `BusinessDate`, `Instant` | `Reporting` |
| `returns.parcel_registered`, `returns.parcel_type_changed`, `returns.parcel_voided` | Returns | không | parcelId | audit |
| `returns.parcels_inspected` | Returns | không (nội bộ, **đồng bộ trong giao dịch**) | inspectionCode, parcelIds, goodUnitsByProduct, hasProblem | `ComplaintOpeningPolicy` mở hồ sơ (cùng module) |
| `returns.complaint_case_opened/edited/advanced` | Returns | không | caseCode, status | audit |
| `stocktake.round_opened`, `stocktake.area_count_submitted`, `stocktake.recount_requested`, `stocktake.recount_submitted`, `stocktake.flow_recorded`, `stocktake.flow_removed`, `stocktake.variance_reason_noted` | StockTake | không | roundId, area (**không số đếm**) | audit |
| `stocktake.round_closed` | StockTake | **có** | roundId, `Instant` | `Reporting`; `Ledger` (nhả niêm phong hiển thị dòng điều chỉnh của đợt cho NV: `LedgerVisibilityPolicy` đọc trạng thái đợt, không cần sự kiện) |
| `audit.chain_broken` | Audit | không | fromSeq | `HealthCheck` đỏ |

---

## 8. Cơ sở dữ liệu

### 8.1 Luật chung (SQLite dev/test và PostgreSQL 16 production)

| Luật | Nội dung |
|---|---|
| Tiền tố | `shared_`, `identity_`, `audit_`, `catalog_`, `ledger_`, `fulfillment_`, `returns_`, `stocktake_`. `Reporting` **không có bảng**. Bảng hạ tầng Laravel (`sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `notifications`, `migrations`) giữ nguyên, thuộc `SharedKernel` |
| **FK chéo module** | **CẤM tuyệt đối** (cả `foreign()`, `constrained()`, `references()`, trigger đọc bảng module khác). FK thật chỉ trong cùng module, `ON DELETE RESTRICT ON UPDATE RESTRICT`. Tham chiếu chéo là khoá mềm: `product_key`, `area_code`, `carrier_key`, `user_id`/`*_by`, `session_code`, `tracking_code`. Toàn vẹn bảo đảm bởi: (1) kiểm lúc ghi qua Contracts, (2) **không bao giờ xoá** thực thể được tham chiếu (không có use case xoá; role runtime không có `DELETE` trừ danh sách trắng), (3) `IntegrityCheck` mỗi module quét mồ côi (`sf:integrity:check`, nightly, CI, trang sức khoẻ). Ngoại lệ khoá mềm hợp lệ được khai báo: `returns_parcels.tracking_code` có thể không có trong `fulfillment_shipments` (cờ `shipment_matched=false`) |
| Khoá chính | D-08: thực thể sửa được `id char(26)` ULID; bảng chỉ-thêm `seq bigIncrements` (+ `code`); khoá tự nhiên chuỗi cho danh mục (`catalog_products.key`) |
| Thời gian | cột `timestamp` lưu **UTC**; hiển thị đổi sang `Asia/Ho_Chi_Minh`; ngày nghiệp vụ là cột `date` riêng (`business_date`), **không suy từ timestamp** ở truy vấn; `app.timezone = UTC` |
| Số | `integer`/`bigInteger`; không số thực; không tiền tệ |
| Phiên bản | cột `version int` cho aggregate sửa được (khoá lạc quan) |
| JSON | `json()` (Laravel: `jsonb` ở PG, text ở SQLite). **Cấm** lọc/truy vấn theo nội dung JSON |
| Enum | không dùng `enum` của DB: `string(24)` + kiểm ở ứng dụng + `CHECK` đơn giản (`quantity <> 0`) |
| Hoa/thường | cột chuẩn hoá (username chữ thường, mã vận đơn in hoa) + `UNIQUE` thường. Tìm kiếm `LOWER(col) LIKE`; cấm `ILIKE`, `citext`, `unaccent` |
| Duy nhất có điều kiện | **cột đánh dấu nullable + `UNIQUE`** (D-13): `stocktake_rounds.open_marker`, `ledger_baselines.active_marker` (1 khi hoạt động, NULL khi không) |
| Gom theo ngày | `GROUP BY business_date`; **cấm** `strftime`, `date_trunc`, `to_char` trong truy vấn |
| Sắp xếp tiếng Việt | sắp theo `sort_order`/khoá; khi bắt buộc theo tên thì sắp trong PHP (`Collator('vi')`) |
| Khoá/đồng thời | SQLite: `transaction_mode=IMMEDIATE`, WAL, `busy_timeout=5000` (đổi trong `config/database.php`, WP-00). PG: `READ COMMITTED` + `lockForUpdate()` ở: dòng ngày, `shared_sequences`, `audit_chain_head`, các Admin hoạt động (`LastAdminPolicy`), hàng phiên khi xác nhận/huỷ. Luôn khoá theo thứ tự khoá tăng dần |
| Trigger chỉ-thêm | `AppendOnlyGuard::install($table)` (SharedKernel `Persistence`): SQLite `RAISE(ABORT,'APPEND_ONLY ...')`; PG hàm `plpgsql` + trigger `BEFORE UPDATE/DELETE` (+ `TRUNCATE`). Áp cho: `ledger_entries`, `audit_entries`, `audit_checkpoints`, `stocktake_book_snapshot_lines`, `fulfillment_slip_revisions`, `fulfillment_day_lock_events`, `fulfillment_shipment_events`, `returns_case_status_history`, `stocktake_submissions`, `stocktake_submission_lines`. `sf:db:verify-guards` đọc `sqlite_master`/`pg_trigger` so với `DbGuardRegistry` (CI, khởi động container, trang sức khoẻ) |
| Vai trò DB (PG production) | `stockforest_owner` (DDL, chỉ `sf:migrate` và `sf:demo:reset`); `stockforest_app` (`SELECT, INSERT, UPDATE` bảng thường; chỉ `SELECT, INSERT` bảng chỉ-thêm; `DELETE` chỉ trên `DELETE_ALLOWLIST` = `stocktake_count_drafts`, `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `notifications`); `stockforest_readonly`; `stockforest_backup`. Script `scripts/db/grants.sql` (WP-OPS) |
| Migration | mỗi module một thư mục `Database/Migrations`, tên `YYYY_MM_DD_HHMMSS_<module>_<mô_tả>.php`, lớp ẩn danh, chỉ thêm (không sửa migration đã chạy), tránh `dropColumn`/`change()` (SQLite). Chạy trên cả hai CSDL ở CI |
| Dữ liệu cấm | **không** cột tên khách: `customer*`, `buyer*`, `recipient*`, `consignee*`, `receiver*`, `phone`, `mobile`, `address`, `district`, `ward`, `province`, `cccd`, `cmnd`; ngoại lệ có tên duy nhất: `identity_users.email` (nhân viên, tuỳ chọn) |
| Mã hiển thị | `shared_sequences` cấp số (`SK000123`, `DC-006`, `XB0001`, `KH0001`, `HS0001`, `DK-2511`, thành phần số của `2711-P1`), trong cùng giao dịch, có thể thủng khi rollback, không bao giờ trùng |

Ký hiệu: PK, UQ, IX, FK (cùng module), `ts` timestamp UTC, `AO` bảng chỉ-thêm (trigger + `AppendOnlyRecord`).

### 8.2 `shared_*` và hạ tầng

| Bảng | Cột | Ràng buộc |
|---|---|---|
| `shared_sequences` | `name string(60)` PK, `next_value bigint` | cập nhật tuần tự trong giao dịch |
| `shared_idempotency_keys` | `id` PK, `scope string(160)`, `key char(36)`, `actor_id char(26) null`, `request_hash char(64)`, `status string(10)` (`started|done`), `result json null`, `created_at ts`, `expires_at ts` | UQ(`scope`,`key`), IX(`expires_at`) |
| `shared_demo_clock` | `id smallint` PK (=1), `world string(16)`, `last_event_at ts` | chỉ khi demo |
| `shared_demo_markers` | `name string(60)` PK, `at ts` | chống seed hai lần |

### 8.3 `identity_*`

| Bảng | Cột | Ràng buộc |
|---|---|---|
| `identity_users` | `id char26` PK, `username string(40)` (đã chữ thường), `display_name string(80)`, `email string(120) null`, `password_hash string(255)`, `role_key string(40)`, `status string(10)`, `locked_reason text null`, `locked_at ts null`, `must_change_password bool`, `failed_login_count smallint`, `auto_locked_until ts null`, `password_changed_at ts null`, `two_factor_secret text null` (mã hoá bằng `APP_KEY`), `two_factor_confirmed_at ts null`, `two_factor_last_step bigint null`, `two_factor_recovery_codes json null` (mảng băm), `remember_token` bỏ (không "ghi nhớ đăng nhập"), `version int`, `created_at`, `updated_at` | UQ(`username`), IX(`status`), IX(`role_key`) |
| `identity_roles` | `key string(40)` PK, `name string(80)`, `is_system bool`, `require_two_factor bool`, `version`, timestamps | |
| `identity_role_permissions` | `role_key` FK, `permission_key string(80)` | PK(`role_key`,`permission_key`), IX(`permission_key`) |
| `identity_password_histories` | `id` PK, `user_id` FK, `password_hash`, `created_at` | IX(`user_id`,`created_at`) |
| `identity_login_attempts` | `seq` PK, `username string(40)`, `ip string(45)`, `succeeded bool`, `at ts` | IX(`username`,`at`), IX(`ip`,`at`) (cho throttle/khoá luỹ tiến) |
| `identity_api_tokens` (P1) | `id char26` PK, `name`, `token_prefix string(12)`, `token_hash char(64)`, `abilities json`, `expires_at ts`, `revoked_at ts null`, `last_used_at ts null`, `created_by char26`, `created_at` | UQ(`token_hash`) |

`sessions` của Laravel (`SESSION_DRIVER=database`, `session.serialization=json` giữ nguyên) có cột thêm `absolute_expires_at ts` (hết hạn tuyệt đối 12 giờ). `users` cũ (`0001_01_01_000000_create_users_table`) được **thay** bởi migration Identity (WP-I1 sở hữu).

### 8.4 `audit_*`

| Bảng | Cột | Ràng buộc |
|---|---|---|
| `audit_entries` **AO** | `seq bigint` PK, `occurred_at ts`, `business_date date null`, `actor_id char26 null`, `actor_username string(40)`, `actor_name string(80)`, `actor_role string(40)`, `actor_type string(10)`, `impersonated_by char26 null`, `ip string(45) null`, `request_id char26`, `correlation_id char26`, `change_set_id char26`, `category string(10)`, `module string(20)`, `subject_type string(40)`, `subject_id string(40)`, `subject_label string(160)`, `action string(40)`, `field string(60) null`, `old_value text null`, `new_value text null`, `reason text null`, `after_close bool`, `context json null`, `prev_hash char(64)`, `row_hash char(64)` | UQ(`row_hash`), IX(`occurred_at`), IX(`subject_type`,`subject_id`), IX(`actor_id`,`occurred_at`), IX(`module`,`occurred_at`), IX(`category`,`occurred_at`), IX(`business_date`) |
| `audit_chain_head` | `id smallint` PK (=1), `last_seq bigint`, `last_hash char(64)` | cập nhật CAS: `UPDATE … WHERE last_seq = :expected` |
| `audit_checkpoints` **AO** | `seq` PK, `up_to_seq bigint`, `head_hash char(64)`, `hmac char(64)`, `created_at ts` | |

### 8.5 `catalog_*`

| Bảng | Cột | Ràng buộc |
|---|---|---|
| `catalog_products` | `key string(24)` PK, `name string(120)`, `short_name string(16)`, `barcode string(14)`, `salework_code string(80) null`, `counts_in_daily_stats bool`, `deducts_stock bool`, `active bool`, `sort_order smallint`, `units_per_carton int null`, `version`, timestamps | UQ(`name`), UQ(`short_name`), UQ(`barcode`), UQ(`salework_code`), IX(`active`,`sort_order`) |
| `catalog_combos` | `key string(24)` PK, `name string(80)`, `confirmed bool`, `version`, timestamps | UQ(`name`) |
| `catalog_combo_items` | `combo_key` FK, `product_key string(24)` (khoá mềm cùng module: FK được vì cùng module), `quantity smallint` | PK(`combo_key`,`product_key`) |
| `catalog_areas` | `code string(4)` PK, `name string(60)`, `description string(120)`, `counts_combos bool`, `sort_order smallint`, `version` | |
| `catalog_area_products` | `area_code` FK, `product_key` FK, `position smallint` | PK(`area_code`,`product_key`), UQ(`area_code`,`position`) |
| `catalog_carriers` | `key string(24)` PK, `name string(60)`, `channel string(12) null`, `aliases json`, `format_pattern string(200) null`, `color string(16)`, `is_system bool`, `active bool`, `sort_order smallint`, `version` | |

### 8.6 `ledger_*`

| Bảng | Cột | Ràng buộc |
|---|---|---|
| `ledger_entries` **AO** | `seq bigint` PK, `code string(12)` (`SK000123`), `type string(24)`, `product_key string(24)`, `quantity int` (≠ 0), `area_from string(4) null`, `area_to string(4) null`, `business_date date`, `recorded_at ts`, `reason text null`, `actor_id char26`, `source_type string(30) null`, `source_id string(40) null`, `source_line string(40) null`, `transfer_group_id char26 null`, `transfer_side string(3) null`, `reverses_seq bigint null`, `is_reversal bool`, `is_history bool`, `posted_after_close bool`, `after_close_reason text null` | UQ(`code`), **UQ(`source_type`,`source_id`,`source_line`)**, **UQ(`reverses_seq`)**, CHECK(`quantity <> 0`), IX(`product_key`,`recorded_at`), IX(`product_key`,`business_date`), IX(`business_date`,`type`), IX(`area_from`,`recorded_at`), IX(`area_to`,`recorded_at`), IX(`transfer_group_id`), IX(`is_history`,`business_date`) |
| `ledger_baselines` | `id char26` PK, `cutoff_at ts`, `business_date date`, `established_by char26`, `reason text`, `active_marker tinyint null`, `created_at` | **UQ(`active_marker`)** |
| `ledger_baseline_lines` | `baseline_id` FK, `product_key string(24)`, `quantity int` | PK(`baseline_id`,`product_key`) |
| `ledger_adjustment_proposals` | `id char26` PK, `code string(12)`, `product_key`, `area string(4) null`, `delta int`, `reason text`, `origin_type string(30) null`, `origin_id string(40) null`, `corrects_entry_code string(12) null`, `status string(12)`, `proposed_by char26`, `proposed_at ts`, `resolved_by char26 null`, `resolved_at ts null`, `resolution_note text null`, `resulting_entry_seq bigint null`, `version` | UQ(`code`), UQ(`resulting_entry_seq`), CHECK(`resolved_by IS NULL OR resolved_by <> proposed_by`), IX(`status`,`proposed_by`), IX(`origin_type`,`origin_id`) |

Tồn **không có bảng**; công thức ở 10.3.

### 8.7 `fulfillment_*`

| Bảng | Cột | Ràng buộc |
|---|---|---|
| `fulfillment_print_sessions` | `id char26` PK, `code string(16)`, `business_date date`, `sequence_no smallint`, `source string(8)`, `status string(24)`, `received_at ts`, `confirmed_by char26 null`, `confirmed_at ts null`, `confirmation_revision smallint`, `version` | UQ(`code`), UQ(`business_date`,`sequence_no`), IX(`business_date`,`status`) |
| `fulfillment_session_transmissions` | `id` PK, `session_id` FK, `channel string(12)`, `received_at ts`, `slip_count`, `order_count`, `shipment_count`, `payload_hash char(64)`, `source string(10)` (`skill|api|file`) | UQ(`session_id`,`payload_hash`) |
| `fulfillment_session_slips` | `id char26` PK, `session_id` FK, `code string(40)`, `channel string(12)`, `slip_time ts`, `order_count int`, `revision int` | **UQ(`code`)**, IX(`session_id`) |
| `fulfillment_slip_lines` | `slip_id` FK, `product_key string(24)`, `quantity int` | PK(`slip_id`,`product_key`) |
| `fulfillment_slip_revisions` **AO** | `seq` PK, `slip_id` FK, `revision int`, `lines json`, `changed_by char26`, `changed_at ts`, `reason text`, `origin string(20)` | UQ(`slip_id`,`revision`) |
| `fulfillment_supplements` | `id char26` PK, `code string(12)`, `business_date date`, `session_id` FK null, `status string(10)`, `created_by char26`, `created_at ts`, `posted_by char26 null`, `posted_at ts null`, `cancel_reason text null`, `version` | UQ(`code`), IX(`business_date`,`status`) |
| `fulfillment_supplement_lines` | `id` PK, `supplement_id` FK, `line_no smallint`, `product_key string(24)`, `quantity int`, `reason_key string(20)`, `tracking_code string(40) null` | UQ(`supplement_id`,`line_no`) |
| `fulfillment_shipments` | `id char26` PK, `tracking_code string(40)`, `carrier_key string(24)`, `channel string(12) null`, `session_id` FK null, `business_date date`, `origin string(8)`, `manual_reason string(20) null`, `stage string(16)`, `handed_over_at ts null`, `version`, `created_at` | **UQ(`tracking_code`)**, IX(`business_date`,`carrier_key`), IX(`stage`), IX(`session_id`) |
| `fulfillment_shipment_events` **AO** | `seq` PK, `shipment_id` FK, `from_stage string(16) null`, `to_stage string(16)`, `at ts`, `actor_id char26`, `note text null` | IX(`shipment_id`) |
| `fulfillment_business_days` | `business_date date` PK, `status string(8)`, `closed_by char26 null`, `closed_at ts null`, `lock_version bigint`, `version` | tạo lười |
| `fulfillment_day_lock_events` **AO** | `seq` PK, `business_date` FK, `action string(8)`, `by char26`, `at ts`, `reason text null` | |
| `fulfillment_reconciliation_files` | `id char26` PK, `business_date date`, `file_name string(160)`, `file_hash char(64)`, `scenario string(12) null`, `parsed_slips json`, `rejected_rows json null`, `uploaded_by char26`, `uploaded_at ts`, `is_current bool` | UQ(`business_date`,`file_hash`), IX(`business_date`,`is_current`) |
| `fulfillment_mismatch_explanations` | `id` PK, `business_date date`, `subject string(60)` (slipCode hoặc productKey), `reason_key string(32)`, `note text null`, `by char26`, `at ts` | UQ(`business_date`,`subject`) |
| `fulfillment_api_receipts` (P1) | `id` PK, `token_id char26`, `idempotency_key char(36)`, `payload_hash char(64)`, `result json`, `at ts` | UQ(`token_id`,`idempotency_key`) |

### 8.8 `returns_*`

| Bảng | Cột | Ràng buộc |
|---|---|---|
| `returns_parcels` | `id char26` PK, `tracking_code string(40)`, `carrier_key string(24)`, `type string(16)`, `status string(20)`, `shipment_matched bool`, `original_business_date date null`, `stock_was_deducted bool`, `registered_by char26`, `registered_at ts`, `void_reason text null`, `version` | **UQ(`tracking_code`)**, IX(`status`,`registered_at`) |
| `returns_parcel_expected_items` | `parcel_id` FK, `product_key string(24)`, `quantity int` | PK |
| `returns_inspections` | `id char26` PK, `code string(12)`, `restock_area string(4)`, `inspected_by char26`, `inspected_at ts`, `note text null`, `ledger_posted bool` | UQ(`code`) |
| `returns_inspection_parcels` | `inspection_id` FK, `parcel_id` FK | PK, **UQ(`parcel_id`)** |
| `returns_inspection_lines` | `inspection_id` FK, `product_key string(24)`, `good smallint`, `broken smallint`, `used smallint`, `swapped smallint`, `missing smallint` | PK(`inspection_id`,`product_key`) |
| `returns_complaint_cases` | `id char26` PK, `code string(12)`, `platform string(10)`, `shop_name string(60)`, `platform_order_code string(60)`, `tracking_code string(40) null`, `opened_from_inspection_id` FK null, `condition string(16)`, `status string(18)`, `deadline_at ts`, `evidence_ref string(200) null`, `created_by char26`, `created_at ts`, `version` | UQ(`code`), IX(`status`,`deadline_at`). **Không cột khách** |
| `returns_case_items` | `case_id` FK, `product_key string(24)`, `quantity int` | PK |
| `returns_case_status_history` **AO** | `seq` PK, `case_id` FK, `from_status string(18) null`, `to_status string(18)`, `at ts`, `by char26`, `note text null` | |

### 8.9 `stocktake_*`

| Bảng | Cột | Ràng buộc |
|---|---|---|
| `stocktake_rounds` | `id char26` PK, `code string(12)`, `name string(80)`, `business_date date`, `cutoff_at ts`, `status string(8)`, `open_marker tinyint null`, `closed_by char26 null`, `closed_at ts null`, `version` | UQ(`code`), **UQ(`open_marker`)** |
| `stocktake_round_areas` | `round_id` FK, `area_code string(4)` | PK |
| `stocktake_book_snapshot_lines` **AO** | `round_id` FK, `product_key string(24)`, `quantity int` | PK |
| `stocktake_submissions` **AO** | `id char26` PK, `round_id` FK, `area_code string(4)`, `attempt_no int`, `counted_by char26`, `counted_at ts`, `submitted_at ts`, `origin string(14)`, `client_submission_id char(36) null` | UQ(`round_id`,`area_code`,`attempt_no`), UQ(`client_submission_id`); trigger từ chối INSERT khi đợt `closed` |
| `stocktake_submission_lines` **AO** | `submission_id` FK, `product_key string(24)`, `cartons_expression string(80) null`, `cartons_total int`, `loose int`, `total int` | PK |
| `stocktake_submission_combos` **AO** | `submission_id` FK, `combo_key string(24)`, `sets int` | PK |
| `stocktake_recount_requests` | `id char26` PK, `round_id` FK, `product_key string(24)`, `assignee_id char26`, `requested_by char26`, `requested_at ts`, `status string(10)` | IX(`assignee_id`,`status`) |
| `stocktake_recount_areas` | `request_id` FK, `area_code string(4)` | PK |
| `stocktake_recount_results` | `request_id` FK, `area_code string(4)`, `cartons_total int`, `loose int`, `total int`, `counted_at ts`, `submitted_at ts` | PK(`request_id`,`area_code`) |
| `stocktake_flows` | `id char26` PK, `round_id` FK, `area_code string(4)`, `product_key string(24)`, `quantity int`, `flow_at ts`, `recorded_by char26`, `group_id char26 null`, `counterpart_area string(4) null`, `external_reason string(24) null`, `voided_at ts null` | IX(`round_id`,`area_code`) |
| `stocktake_variance_notes` | `round_id` FK, `product_key string(24)`, `category string(60)`, `note text null`, `by char26`, `at ts` | PK(`round_id`,`product_key`) |
| `stocktake_count_drafts` | `id char26` PK, `round_id` FK, `area_code string(4)`, `user_id char26`, `payload json`, `updated_at ts` | UQ(`round_id`,`area_code`,`user_id`); được phép `DELETE` |

---

## 9. Danh mục quyền (43 quyền) và vai trò

Mỗi module có **một enum** `Contracts\<Module>Permission: string implements Permission` (giá trị = khoá dưới đây). Nhãn tiếng Việt ở `<module>::permissions.<key>`. `A` = Admin có, `N` = NV Kho có, `S` = bắt buộc step-up khi dùng. Cột cuối: khoá cũ `Quyen::BANG` để truy vết.

| Khoá | Cho phép | A | N | S | Dùng ở | Khoá cũ |
|---|---|:-:|:-:|:-:|---|---|
| `identity.users.manage` | tạo, sửa, khoá, mở khoá, gán vai tài khoản; xem danh sách | A | | (S ở lệnh tạo/gán vai) | `RegisterUser`, `EditUser`, `AssignRole`, `Lock/UnlockUser`, `ListUsers` | `tai_khoan` |
| `identity.users.reset_credentials` | đặt lại mật khẩu, gỡ 2FA người khác | A | | S | `AdminResetPassword`, `ResetTwoFactor` | mới |
| `identity.roles.manage` | tạo vai, sửa quyền của vai | A | | S | `CreateRole`, `UpdateRolePermissions` | `tai_khoan` |
| `identity.matrix.view` | xem ma trận quyền | A | | | `GetPermissionMatrix` | `tai_khoan` |
| `identity.profile.manage_own` | đổi mật khẩu, bật/tắt 2FA của chính mình | A | N | | `ChangeOwnPassword`, `*TwoFactor*` | mới |
| `identity.tokens.manage` (P1) | cấp/thu hồi token API cho skill | A | | S | `IssueApiToken`, `RevokeApiToken` | mới |
| `identity.demo.switch` | chuyển người dùng khi demo (chỉ `sf.demo.enabled`) | A | | | `SwitchDemoUser` | thay bộ chuyển 4 người dùng |
| `catalog.view` | xem danh mục | A | N | | mọi query Catalog | (không cần) |
| `catalog.products.manage` | thêm, sửa, ngừng dùng sản phẩm | A | | | `AddProduct`... | `san_pham` |
| `catalog.combos.manage` | sửa combo | A | | | `DefineCombo`... | `san_pham` |
| `catalog.areas.manage` | sửa bố cục khu | A | | | `SetAreaLayout` | `san_pham` |
| `catalog.carriers.manage` | sửa định dạng/bí danh đơn vị vận chuyển | A | | | `EditCarrier` | mới |
| `audit.log.view` | xem Lịch sử sửa, Nhật ký bảo mật | A | | | `SearchAuditTrail`, `GetObjectHistory` | `xem_lich_su` |
| `audit.log.export` | xuất nhật ký CSV | A | | S | `ExportAuditCsv` | mới |
| `audit.chain.verify` | kiểm chuỗi băm | A | | | `VerifyAuditChain` | mới |
| `audit.health.view` | xem sức khoẻ hệ thống | A | | | `RunHealthChecks` | mới |
| `ledger.entries.view` | xem Sổ kho (NV bị lọc theo chính sách mù) | A | N | | `ListLedgerEntries` | (không cần) |
| `ledger.entries.post` | ghi dòng sổ tay, chuyển khu | A | N | | `PostManualEntry`, `PostAreaTransfer` | `ghi_so` |
| `ledger.entries.post_after_close` | ghi dòng vào ngày đã chốt kèm lý do, gắn cờ | A | | | (cùng các lệnh trên, qua `ConcernsBusinessDate`) | `ghi_sau_chot` |
| `ledger.stock.view` | xem tab Tồn kho (đếm mù: NV không thấy) | A | | | `GetStockOverview` | `xem_ton` |
| `ledger.proposals.create` | đề xuất, rút đề xuất điều chỉnh | A | N | | `ProposeAdjustment`, `WithdrawAdjustment` | `de_xuat` |
| `ledger.proposals.approve` | duyệt/từ chối đề xuất của người khác | A | | S (duyệt) | `ApproveAdjustment`, `RejectAdjustment` | `duyet_de_xuat` |
| `ledger.baseline.establish` | lập mốc tồn mới | A | | S | `EstablishBaseline` | mới |
| `fulfillment.orders.view` | xem phiên in, vận đơn, đối chiếu, thống kê ngày | A | N | | queries Fulfillment | `xem_don` |
| `fulfillment.sessions.receive` | nhận phiên từ skill, lập từ file | A | N | | `ReceiveSkillPayload`, `BuildSessionFromFile` | `nhan_phien` |
| `fulfillment.sessions.confirm` | xác nhận phiếu xuất, hàng bổ sung | A | N | | `ConfirmPrintSession`, `*Supplement*` | `xac_nhan_xuat` |
| `fulfillment.sessions.undo_confirmation` | huỷ xác nhận, huỷ hàng bổ sung | A | | S | `UndoSessionConfirmation`, `UndoSupplement` | `huy_xac_nhan` |
| `fulfillment.shipments.paste` | dán mã, đánh dấu huỷ/in lỗi | A | N | | `RegisterTrackingCodes`, `FlagShipment` | `dan_ma` |
| `fulfillment.shipments.handover` | quét bàn giao | A | N | | `ScanHandover` | `hang_hoan` |
| `fulfillment.reconciliation.run` | nạp Excel, ghi lý do lệch | A | N | | `UploadReconciliationFile`, `ExplainMismatch` | `doi_chieu` |
| `fulfillment.reconciliation.correct_from_excel` | sửa phiếu theo file Excel | A | | | `CorrectSlipFromExcel` | `sua_theo_excel` |
| `fulfillment.day.close` | chốt ngày | A | | | `CloseDay` | `chot_ngay` |
| `fulfillment.day.reopen` | mở khoá ngày (bắt buộc lý do) | A | | S | `ReopenDay` | `mo_khoa_ngay` |
| `returns.parcels.handle` | báo đang hoàn, quét kiện về, kiểm hàng | A | N | | `ReportReturning`, `ReceiveReturnedParcels`, `InspectParcels` | `hang_hoan` |
| `returns.cases.view` | xem hồ sơ trả hàng | A | N | | `ListComplaintCases` | (không cần) |
| `returns.cases.manage` | tạo, sửa, chuyển bước hồ sơ | A | | | `OpenComplaintCase`... | `sua_ho_so` |
| `stocktake.count` | đếm mù, ghi ra/vào, nộp đếm lại được giao | A | N | | `SubmitAreaCount`, `GetCountSheet`... | `dem_kho` |
| `stocktake.variance.view` | xem bảng chênh | A | | | `GetVarianceTable`... | `xem_chenh` |
| `stocktake.rounds.manage` | mở đợt, yêu cầu đếm lại, ghi lý do chênh, chốt đợt | A | | S (chốt) | `OpenStockTakeRound`, `RequestRecount`, `CloseStockTakeRound` | `quan_ly_dot` |
| `reporting.today.view` | xem "Hôm nay" | A | N | | `GetTodayBoard` | (không cần) |
| `reporting.monthly.view` | xem Báo cáo tháng | A | | | queries báo cáo | `xem_bao_cao` |
| `reporting.monthly.export` | xuất CSV báo cáo | A | | | `ExportMonthlyReportCsv` | mới |
| `platform.demo.use` | giả lập skill, điền số mẫu, làm lại dữ liệu mẫu (chỉ demo) | A | | S (reset) | `SimulateSkillSend`, `FillDemoCounts`, `sf:demo:reset` | nút reset từng trang cũ |

**Hai điều KHÔNG PHẢI quyền, là bất biến cứng** (hiện ở ma trận như hàng cố định "không ai có"): (1) **tự duyệt đề xuất của chính mình** (`INV-LED-13`); (2) **sửa đè/xoá dòng sổ** (`INV-LED-1`). Không có khoá quyền, không có use case; test A06 đảm bảo không bao giờ có.

**Vai trò** (dữ liệu trong `identity_roles`, không phải `if` trong mã):

| `role_key` | Hiển thị | Hệ thống | 2FA | Cấp quyền |
|---|---|:-:|---|---|
| `admin` | Admin | có | **bắt buộc** (`require_two_factor=true`) | **mọi** quyền đã đăng ký, cấp **tường minh** bằng `sf:permissions:sync` mỗi lần triển khai (không có "is_admin" ngầm) |
| `warehouse_staff` | NV Kho | có | tuỳ chọn; bắt buộc bằng `sf.security.require_2fa_all=true` ở production | `catalog.view`, `ledger.entries.view`, `ledger.entries.post`, `ledger.proposals.create`, `fulfillment.orders.view`, `fulfillment.sessions.receive`, `fulfillment.sessions.confirm`, `fulfillment.shipments.paste`, `fulfillment.shipments.handover`, `fulfillment.reconciliation.run`, `returns.parcels.handle`, `returns.cases.view`, `stocktake.count`, `reporting.today.view`, `identity.profile.manage_own` |
| (mở rộng) | tuỳ | không | tuỳ | Admin tạo vai mới từ danh mục trên màn "Tài khoản và quyền" (mỗi thay đổi audit từng quyền thêm/bớt, step-up) |

Admin vẫn bị chặn tự duyệt, bị buộc lý do khi ghi sau chốt, bị chặn ghi vào ngày chốt ở mọi thao tác `strict`. NV **không** có: sửa danh mục, tài khoản, chốt/mở khoá ngày, huỷ xác nhận, sửa theo Excel, xem tồn kho/bảng chênh/báo cáo/lịch sử sửa, duyệt điều chỉnh, quản lý đợt kiểm, sửa hồ sơ khiếu nại.

**Sáu lớp cưỡng chế quyền** (từ ngoài vào trong): (1) pipeline bus `#[RequiresPermission]` (**lớp chính**, mọi đường vào Filament/Livewire/CLI/API/Contracts đều qua); (2) step-up; (3) bất biến trong aggregate (không phụ thuộc quyền); (4) chính sách đọc ở truy vấn (`visibleTo`, `LedgerVisibilityPolicy`); (5) giao diện: `canAccess()` và `visible()` dùng **cùng** `Authorizer::can` (menu ẩn, URL trực tiếp 403) với `->strictAuthorization()`; (6) mạng: `EnsureUserIsActive`, `EnsureAdminHasTwoFactor`, throttle, `SecureHeaders`.

---

## 10. Quy tắc cắt ngang: audit, sổ kho, tồn, khoá ngày, idempotency, đồng thời, thời gian

### 10.1 Audit
1. Ghi **tường minh trong handler** bằng `AuditRecorder` + `AuditDiff` (không Eloquent observer), cùng giao dịch (`INV-AUD-3`). Một lệnh dùng **một** mốc `Clock::now()` cho mọi dòng audit của nó.
2. Một dòng audit cho **mỗi trường đổi** (`field`, `old`, `new`); hành động không có trường (ghi sổ, duyệt, đăng nhập) ghi một dòng `field = null` kèm `context`.
3. Lý do (`Reason`) là tham số **bắt buộc theo kiểu** ở: sửa danh mục, ngừng dùng, huỷ xác nhận, sửa theo Excel, mở khoá ngày, ghi sau chốt, từ chối đề xuất, huỷ dòng/kiện, khoá tài khoản, đặt lại 2FA/mật khẩu, sửa hồ sơ trả hàng chuyển trạng thái xong, chênh lệch.
4. Sự kiện bảo mật (`category=security`) ghi cả khi giao dịch nghiệp vụ rollback (`recordSecurityEvent`); từ chối miền giữa chừng (`DayClosed`) ghi `denied` **sau** rollback. Lần đọc nhạy cảm ghi `access`.
5. Danh mục bắt buộc có audit: mọi command ghi (trừ `#[NotAudited]` có lý do: hiện chỉ `SaveCountDraft`, `CheckpointAuditChain`); đăng nhập thành/bại, khoá tạm, 2FA, step-up, bị từ chối quyền, đổi vai/ma trận, cấp/thu hồi token, chuyển người dùng demo, xuất CSV, mở tab Tồn kho/Bảng chênh.
6. `audit.subject_label` chụp tên đọc được lúc ghi (đổi tên sản phẩm không sửa bản ghi cũ).
7. Seed dữ liệu mẫu đi qua use case thật nên audit của "thế giới" khớp bản ghi (SPEC 18).

### 10.2 Sổ kho chỉ-thêm: bảy lớp (mỗi lớp có test)
L1 kiểu `LedgerEntry` bất biến, chỉ `LedgerWriter` dựng được; L2 `LedgerEntryRepository` chỉ có `append` và `find*` (test A07 cấm `update`, `delete`, `save`, `remove` trên interface); L3 `LedgerEntryRecord extends AppendOnlyRecord`; L4 trigger DB; L5 `REVOKE UPDATE, DELETE, TRUNCATE` cho `stockforest_app`; L6 đối soát: mỗi lô ghi có một dòng audit tóm tắt (mã dòng + tổng đơn vị) và `IntegrityCheck ledger.audit_reconcile` so tổng; L7 (P2) chuỗi băm + neo ngoài (ADR-0004). Sửa sai = **dòng đảo** (`reverses_seq`) rồi dòng mới nếu cần, hoặc đề xuất điều chỉnh; không đường nào khác.

### 10.3 Công thức tồn (hàm duy nhất, `StockCalculator`, thuần)
Cho sản phẩm `p`, mốc hoạt động `B` (`cutoff_at`, `business_date`, `qty(p)`). **Chưa có mốc thì từ chối hiển thị số** ("Chưa có mốc tồn"). Dòng `area_transfer` **không bao giờ** vào tổng.

- `stockOf(p) = B.qty(p) + Σ quantity` với `is_history = false AND type ≠ area_transfer`.
- `stockAt(p, T)` với `T ≥ B.cutoff_at`: cộng thêm điều kiện `recorded_at ≤ T`. Với `T < B.cutoff_at`: `B.qty(p) − Σ quantity` của dòng `is_history = true AND type ≠ area_transfer AND recorded_at > T`.
- `stockAtEndOfDay(p, D)` với `D ≥ B.business_date`: `B.qty(p) + Σ quantity` với `is_history = false AND business_date ≤ D`. Với `D < B.business_date`: `B.qty(p) − Σ` dòng lịch sử có `business_date > D`.
- Lượt chuyển khu thiếu một đầu **không** đổi tồn (đúng SPEC 14) nhưng bị `oneEndedTransfers()` bắt và chặn chốt đợt.
- `stockOf` và `stockAtEndOfDay(today)` bằng nhau (test `ReportClosingEqualsLiveStockTest`).
- Mốc `moc` demo = tồn sổ cuối 25/11 (`kiem2511 ton_so`); dòng 01 đến 25/11 là lịch sử (`is_history`), tồn đầu 01/11 tính ngược **không âm**. Dòng lịch sử CHỈ nhập qua `ImportHistoricalEntries`; ngày hợp lệ sớm nhất ghi tay = ngày sau ngày mốc (`NGAY_GHI_SOM_NHAT` = 26/11 trong demo).

### 10.4 Khoá nguồn ghi sổ (idempotency tự nhiên)

| Nguồn | `source_type` / `source_id` / `source_line` | Ghi chú |
|---|---|---|
| Xác nhận phiên | `print_session` / `2711-P1` (lần 1), `2711-P1~2` (lần 2...) / `<productKey>` | `confirmation_revision` tăng khi huỷ rồi xác nhận lại (D-15) |
| Hàng bổ sung | `supplement` / `XB0001` / `L<line_no>` | |
| Sửa theo Excel | `slip_correction` / `<slipCode>~<revision>` / `<productKey>` | dòng sổ bù chênh khi phiên đã xác nhận |
| Kiểm hàng hoàn | `return_inspection` / `KH0001` / `<productKey>` | chỉ `good` |
| Duyệt đề xuất | `adjustment_proposal` / `DC-006` / `1` | |
| Dòng đảo | `reversal` / `<mã dòng gốc>` / `1` (+ `reverses_seq` UNIQUE) | |
| Ghi tay | `manual` / `<idempotencyKey>` / `1` | |
| Nhập lịch sử | `history` / `<đợt nhập>` / `<số dòng>` | `is_history=true` |

### 10.5 Khoá ngày (`BusinessDayLock`)
Cài đặt: `Fulfillment\Infrastructure\Day\EloquentBusinessDayLock`. Thuật toán `admit(day, mayWriteAfterClose, reason)`: (1) nạp hoặc tạo lười dòng ngày; (2) nếu `closed`: cho phép **chỉ khi** `mayWriteAfterClose` **và** có lý do (trả `WriteAdmission(afterClose: true)`), ngược lại ném `DayClosed` (thông báo nêu ai chốt lúc nào); (3) nếu `open`: `UPDATE … SET lock_version = lock_version + 1 WHERE business_date = ? AND status = 'open'`, 0 hàng nghĩa là có người vừa chốt xen giữa nên huỷ giao dịch này. `CloseDay` làm `UPDATE … SET status='closed' WHERE status='open'` trong giao dịch; PG khoá dòng, SQLite tuần tự theo khoá ghi.

**Command PHẢI `implements ConcernsBusinessDate`** (test A11 kiểm danh sách bằng quét + reflection):

| Nhóm | Command | Chế độ |
|---|---|---|
| Fulfillment | `ReceiveSkillPayload`, `BuildSessionFromFile`, `SimulateSkillSend`, `ConfirmPrintSession`, `UndoSessionConfirmation`, `DraftSupplement`, `PostSupplement`, `CancelSupplementDraft`, `AddSupplementAfterConfirmation`, `UndoSupplement`, `RegisterTrackingCodes`, `FlagShipment`, `UnflagShipment`, `UploadReconciliationFile`, `ExplainMismatch`, `CorrectSlipFromExcel` | `strict` (NV **và** Admin bị chặn; Admin phải mở khoá ngày) |
| Ledger | `PostManualEntry`, `PostAreaTransfer`, `CompleteOneEndedTransfer`, `ApproveAdjustment`, `PostFromSource`, `ReverseSource` | NV từ chối; Admin chỉ khi `ledger.entries.post_after_close` **và** lý do (dòng `posted_after_close`) cho 4 lệnh đầu; `PostFromSource/ReverseSource` theo ngày của lệnh gọi (`strict`) |
| Returns | `InspectParcels` (ngày dòng sổ = hôm nay) | NV từ chối nếu hôm nay đã chốt (A-07) |
| Tự xử lý | `CloseDay`, `ReopenDay` | |
| Không bị khoá (D-24) | `ScanHandover`, `AdvanceShipment`, `ReportReturning`, `ReceiveReturnedParcels` | `#[NotDateBound('chuyển trạng thái theo ngày đồng hồ')]` |
| Không có ngày | mọi lệnh Identity, Catalog, StockTake (kể cả `SubmitAreaCount`: ghi số đếm không ghi sổ), `ProposeAdjustment` | `#[NotDateBound]` |

Bảng hiệu lực khi ngày D `closed`: nhận phiên/xác nhận/bổ sung/huỷ xác nhận/dán mã/nạp Excel/ghi lý do/sửa theo Excel → NV và Admin đều từ chối; ghi dòng sổ ngày D → NV từ chối, Admin cần quyền + lý do + cờ; mở khoá → chỉ Admin, lý do, step-up; chốt → chỉ Admin, checklist đạt. **Staff không bao giờ gỡ khoá** (test A06b: chỉ `BusinessDayRepository` ghi `status='open'` và chỉ từ `ReopenDayHandler`).

### 10.6 Idempotency và đồng thời

| Tình huống | Chống trùng |
|---|---|
| Bấm "Xác nhận" hai lần/hai tab | máy trạng thái + `version` + `UQ(source…)` ở sổ + `IdempotencyKey` của form |
| Skill gửi lại | `UQ(session_id, payload_hash)`; mã phiếu trùng cùng nội dung no-op, khác nội dung báo xung đột; API: `Idempotency-Key` + `fulfillment_api_receipts` |
| Nạp lại cùng Excel | `UQ(business_date, file_hash)` |
| Dán lại danh sách mã | `UQ(tracking_code)`; trả danh sách trùng, không lỗi |
| Quét kiện về trùng | `UQ(returns_parcels.tracking_code)`; chỉ ra dòng cũ |
| Kiểm hàng hai lần | `UQ(returns_inspection_parcels.parcel_id)` + nguồn sổ `return_inspection/KH…/sp` |
| Duyệt hai lần | trạng thái + `UQ(resulting_entry_seq)` + `version` |
| Nộp khu hai lần cùng lúc | `UQ(round, area, attempt)` (bên thua tính lại `attempt_no`, không mất dữ liệu) + `client_submission_id` |
| Mọi form ghi | `IdempotencyKey` UUID sinh khi dựng form (Livewire `#[Locked]`), hết hạn 24 giờ |

Khoá lạc quan `version` cho mọi aggregate sửa được (`ConcurrencyConflict`: "Dữ liệu vừa được người khác thay đổi, hãy tải lại"); form giữ `expectedVersion` `#[Locked]`. Trọng tài duy nhất: một đợt mở, một mốc hoạt động, mã vận đơn, mã phiếu, nguồn sổ.

### 10.7 Thời gian
Mọi mốc từ `Clock`; DB lưu UTC; ngày nghiệp vụ từ `BusinessDate::fromInstant`. Test A05 cấm `now()`, `today()`, `Carbon::now`, `date(`, `time(`, `strtotime(`, `new DateTime(Immutable)` không tham số, `rand`, `mt_rand`, `random_int`, `uniqid`, `Str::random`, `env(` (ngoài `config/`) trong `Domain/` và `Application/`. `counted_at` do người đếm khai: không ở tương lai (> 5 phút), không trước giờ mở đợt; luôn lưu cả `submitted_at` của server. Test biên 23:59/00:01 giờ VN.

### 10.8 Giao dịch
Ranh giới = một command (D-09). Gọi `Contracts` module khác không mở giao dịch mới. Sự kiện miền phát sau commit; người nghe lỗi không phá giao dịch gốc (log + audit `system`). Hai ngoại lệ điều phối đã duyệt ở 5.1.

---

## 11. Xử lý lỗi: `ErrorCode` sang thông báo tiếng Việt

Mọi lỗi nghiệp vụ là `DomainException(ErrorCode, params)`. **Domain/Application không chứa chuỗi tiếng Việt.** Dịch ở `Presentation` bằng `HandlesDomainErrors` (hiện thông báo `danger`, dừng). Mỗi `ErrorCode` PHẢI có khoá trong `Resources/lang/vi/errors.php` của module (test A13). Giá trị `:tham_số` thay bằng `params`.

| `ErrorCode` | Khoá | Thông báo (vi) |
|---|---|---|
| `SharedError::Unauthenticated` | `shared::errors.unauthenticated` | Bạn cần đăng nhập để tiếp tục. |
| `SharedError::AuthorizationDenied` | `shared::errors.forbidden` | Bạn không có quyền thực hiện thao tác này. |
| `SharedError::StepUpRequired` | `shared::errors.step_up_required` | Nhập lại mật khẩu để xác nhận thao tác này. |
| `SharedError::ConcurrencyConflict` | `shared::errors.concurrency_conflict` | Dữ liệu vừa được người khác thay đổi. Hãy tải lại rồi làm lại. |
| `SharedError::DuplicateOperation` | `shared::errors.duplicate_operation` | Thao tác này đã được thực hiện trước đó. |
| `SharedError::IdempotencyKeyReuse` | `shared::errors.idempotency_key_reuse` | Khoá gửi lại bị dùng cho nội dung khác. |
| `SharedError::PersonalDataNotAllowed` | `shared::errors.personal_data` | Không nhập thông tin khách hàng (số điện thoại, email). |
| `SharedError::AuditMissing` | `shared::errors.audit_missing` | Thao tác bị huỷ vì thiếu bản ghi lịch sử. Báo quản trị viên. |
| `SharedError::NotFound` | `shared::errors.not_found` | Không tìm thấy dữ liệu. |
| `SharedError::DemoOnly` | `shared::errors.demo_only` | Chức năng chỉ có ở chế độ dữ liệu mẫu. |
| `IdentityError::InvalidCredentials` | `identity::errors.invalid_credentials` | Tên đăng nhập hoặc mật khẩu không đúng. |
| `IdentityError::AccountLocked` | `identity::errors.account_locked` | Tài khoản đang bị khoá. Liên hệ Admin. |
| `IdentityError::TooManyAttempts` | `identity::errors.too_many_attempts` | Sai quá nhiều lần. Thử lại sau :minutes phút. |
| `IdentityError::WeakPassword` | `identity::errors.weak_password` | Mật khẩu cần ít nhất 12 ký tự, không chứa tên đăng nhập và không thông dụng. |
| `IdentityError::PasswordReused` | `identity::errors.password_reused` | Không dùng lại 5 mật khẩu gần nhất. |
| `IdentityError::InvalidTwoFactorCode` | `identity::errors.invalid_two_factor_code` | Mã xác thực không đúng hoặc đã dùng. |
| `IdentityError::TwoFactorRequired` | `identity::errors.two_factor_required` | Tài khoản Admin phải bật xác thực hai lớp trước khi tiếp tục. |
| `IdentityError::LastAdmin` | `identity::errors.last_admin` | Đây là Admin hoạt động cuối cùng, không thể khoá hoặc gỡ vai. |
| `IdentityError::CannotLockSelf` | `identity::errors.cannot_lock_self` | Không thể tự khoá hoặc tự đổi vai của chính mình. |
| `IdentityError::UsernameTaken` | `identity::errors.username_taken` | Tên đăng nhập đã có người dùng. |
| `IdentityError::SystemRoleProtected` | `identity::errors.system_role_protected` | Vai trò hệ thống không được xoá hoặc bỏ quyền lõi. |
| `CatalogError::ProductKeyTaken` / `DuplicateBarcode` / `DuplicateSaleworkCode` / `DuplicateName` | `catalog::errors.*` | Mã sản phẩm / mã vạch / mã Salework / tên đã tồn tại. |
| `CatalogError::UnknownProduct` | `catalog::errors.unknown_product` | Sản phẩm :key không có trong danh mục. |
| `CatalogError::ProductInactive` | `catalog::errors.product_inactive` | Sản phẩm :name đã ngừng dùng. |
| `CatalogError::DeactivationBlocked` | `catalog::errors.deactivation_blocked` | Không ngừng dùng được: :reason |
| `CatalogError::ComboUnconfirmed` | `catalog::errors.combo_unconfirmed` | Combo :name chưa có thành phần xác nhận nên chưa tách được. |
| `CatalogError::InvalidFormatPattern` | `catalog::errors.invalid_pattern` | Định dạng mã không hợp lệ. |
| `LedgerError::DayClosed` | `ledger::errors.day_closed` | Ngày :date đã chốt bởi :by lúc :at. Chỉ Admin mở khoá được. |
| `LedgerError::AfterCloseReasonRequired` | `ledger::errors.after_close_reason_required` | Ngày đã chốt: Admin cần nhập lý do để ghi sau chốt. |
| `LedgerError::CannotApproveOwnProposal` | `ledger::errors.cannot_approve_own` | Không thể tự duyệt đề xuất của chính mình. |
| `LedgerError::ProposalNotPending` | `ledger::errors.proposal_not_pending` | Đề xuất này đã được xử lý. |
| `LedgerError::ReasonRequired` | `ledger::errors.reason_required` | Loại :type cần nhập lý do. |
| `LedgerError::InvalidSign` / `ZeroQuantity` | `ledger::errors.*` | Số lượng phải khác 0 và đúng chiều của loại :type. |
| `LedgerError::TypeNotManual` | `ledger::errors.type_not_manual` | Loại :type không ghi tay được. |
| `LedgerError::BeforeBaseline` | `ledger::errors.before_baseline` | Không ghi vào ngày trước hoặc bằng ngày mốc :date. |
| `LedgerError::SourceAlreadyPosted` | `ledger::errors.source_already_posted` | Nguồn :source đã ghi sổ, không ghi lại. |
| `LedgerError::AlreadyReversed` | `ledger::errors.already_reversed` | Dòng :code đã có dòng đảo. |
| `LedgerError::SameArea` | `ledger::errors.same_area` | Khu đi và khu đến phải khác nhau. |
| `LedgerError::NoBaseline` | `ledger::errors.no_baseline` | Chưa có mốc tồn nên chưa hiển thị tồn. |
| `FulfillmentError::SessionAlreadyConfirmed` | `fulfillment::errors.already_confirmed` | Phiên :code đã xác nhận, không xác nhận lại. |
| `FulfillmentError::SessionNotConfirmed` | `fulfillment::errors.not_confirmed` | Phiên :code chưa xác nhận. |
| `FulfillmentError::SlipConflict` | `fulfillment::errors.slip_conflict` | Phiếu :code đã có với nội dung khác. Dùng "Sửa theo file Excel". |
| `FulfillmentError::UnknownSaleworkCode` | `fulfillment::errors.unknown_salework_code` | Mã Salework :code chưa có trong danh mục. |
| `FulfillmentError::InvalidTransition` | `fulfillment::errors.invalid_transition` | Mã :code không chuyển được từ :from sang :to. |
| `FulfillmentError::CloseChecklistFailed` | `fulfillment::errors.close_checklist_failed` | Chưa chốt được ngày: :items |
| `FulfillmentError::DayAlreadyClosed` / `DayNotClosed` | `fulfillment::errors.*` | Ngày đã chốt / chưa chốt. |
| `FulfillmentError::DuplicateReconciliationFile` | `fulfillment::errors.duplicate_file` | File này đã nạp cho ngày :date. |
| `FulfillmentError::InvalidSpreadsheet` | `fulfillment::errors.invalid_spreadsheet` | File Excel không hợp lệ: :reason |
| `FulfillmentError::CorrectionNotAllowed` | `fulfillment::errors.correction_not_allowed` | Chỉ sửa theo Excel khi lý do là Skill đọc sai số lượng hoặc Skill bỏ sót phiếu. |
| `ReturnsError::DuplicateParcel` | `returns::errors.duplicate_parcel` | Mã :code đã quét lúc :at. |
| `ReturnsError::AlreadyInspected` | `returns::errors.already_inspected` | Kiện :code đã kiểm. |
| `ReturnsError::InvalidInspectionLine` | `returns::errors.invalid_inspection_line` | Số lượng kiểm không hợp lệ. |
| `ReturnsError::CaseTransitionInvalid` | `returns::errors.case_transition_invalid` | Hồ sơ không chuyển được sang bước này. |
| `StockTakeError::RoundAlreadyOpen` | `stocktake::errors.round_already_open` | Đang có một đợt kiểm mở. Chốt đợt đó trước khi mở đợt mới. |
| `StockTakeError::RoundClosed` | `stocktake::errors.round_closed` | Đợt kiểm đã chốt, không sửa được. |
| `StockTakeError::AreaNotInRound` | `stocktake::errors.area_not_in_round` | Khu :area không thuộc đợt kiểm này. |
| `StockTakeError::CountInFuture` | `stocktake::errors.count_in_future` | Giờ đếm không được ở tương lai hoặc trước giờ mở đợt. |
| `StockTakeError::InvalidCartonExpression` | `stocktake::errors.invalid_carton_expression` | Không hiểu cách ghi thùng :value. |
| `StockTakeError::CloseBlocked` | `stocktake::errors.close_blocked` | Chưa chốt được đợt: :items |
| `StockTakeError::NotAssignee` | `stocktake::errors.not_assignee` | Yêu cầu đếm lại này không giao cho bạn. |
| `StockTakeError::AssigneeInactive` | `stocktake::errors.assignee_inactive` | Người được giao đang bị khoá. |
| `ReportingError::InvalidMonth` | `reporting::errors.invalid_month` | Tháng không hợp lệ. |
| `AuditError::ChainBroken` | `audit::errors.chain_broken` | Chuỗi lịch sử bị lệch từ dòng :seq. |

Validation form dùng `lang/vi/validation.php` kèm bảng tên thuộc tính tiếng Việt (SPEC 20). Chuỗi `ui`, `enums` nằm cạnh `errors` trong từng module.

---

## 12. Tích hợp Filament

| # | Quy tắc (RÀNG BUỘC) |
|---|---|
| F-01 | **Một panel** `admin` (path `/admin`). `AdminPanelProvider` (WP-00 sở hữu) chỉ: id/path/brand/màu/nhóm điều hướng/hook render/middleware/`->login()`/`->multiFactorAuthentication()`/`->profile()`/`->strictAuthorization()`/`->databaseNotifications()` và vòng `->plugin()` theo `ModuleRegistry`. Không module nào sửa file này |
| F-02 | Mỗi module có đúng một `<Module>FilamentPlugin implements Filament\Contracts\Plugin` ở `Presentation/`. `register(Panel)` gọi `discoverPages/discoverWidgets` trỏ thư mục `Presentation/Filament/{Pages,Widgets}` và namespace tương ứng. **CẤM Filament Resource** gắn Eloquent |
| F-03 | **Trang chỉ gọi use case.** Ghi: `CommandBus::dispatch`. Đọc: `QueryBus::ask` rồi đổ vào `Table::records(fn …)` qua `TableRecordsAdapter` (SharedKernel `Ui`; đổi `$page/$recordsPerPage/$sortColumn/$sortDirection/$search/$filters` thành `PageRequest`, trả `LengthAwarePaginator` từ `Page<T>`). Trang CẤM `use` Repository, `*Record`, `Domain\*`, `Infrastructure\*`, `*Handler`; chỉ được `use` `Application\*Command/*Query` của chính module, `Contracts\*` của module được phép (đồ thị 2.2), và SharedKernel (test A08) |
| F-04 | Thuộc tính Livewire `public` chỉ là scalar/mảng/DTO-dạng-mảng (SPEC: "không giá trị nào trong session là object PHP"); id, phiên bản, `IdempotencyKey` là `#[Locked]`. Test phản chiếu quét mọi `Page`/`Livewire` (A19) |
| F-05 | Mọi trang bắt `DomainException` bằng trait `HandlesDomainErrors`, hiện thông báo đỏ tiếng Việt và **dừng**. Nút ẩn/hiện dùng **cùng** `Authorizer::can` + vị từ của use case (không lệch "ẩn nút" và "bị từ chối") |
| F-06 | `canAccess()` của trang dùng `Authorizer::can(<Permission>)`; trang không có quyền thì menu ẩn và URL trực tiếp trả 403 (test `PageAccessMatrixTest`: mỗi trang × mỗi vai) |
| F-07 | Điều hướng: ba nhóm **giữ như bản nháp**: `Làm việc hằng ngày`, `Kho và kiểm kho`, `Báo cáo và quản trị`. Thứ tự (`$navigationSort`) đặt sẵn để khỏi tranh chấp: Hôm nay = trang chủ `/admin` (0); Làm việc hằng ngày: Phiên in đơn 1, Vận đơn 2, Đối chiếu Salework 3, Hàng bom huỷ hoàn 4; Kho và kiểm kho: Sổ kho 1, Đếm kho 2, Bảng chênh tồn 3, Duyệt điều chỉnh 4; Báo cáo và quản trị: Báo cáo tháng 1, Sản phẩm và combo 2, Tài khoản và quyền 3, Lịch sử sửa 4, Sức khoẻ hệ thống 5. Slug URL tiếng Việt giữ như bản nháp (`$slug`) |
| F-08 | Chuỗi giao diện tiếng Việt, **tối thiểu chữ** (SPEC): nhãn ngắn, không đoạn giải thích, không "giai đoạn/GĐ/sắp có/chờ bạn xác nhận". Giữ nhãn "Dữ liệu mẫu" ở thanh trên khi demo. Ghi chú trung thực **chỉ** ở chỗ còn giả lập (file Excel không đọc ở chế độ canned, skill gửi giả lập) |
| F-09 | Thanh trên (`PanelsRenderHook::TOPBAR_END`, `SharedKernel\Presentation\Ui`): menu người dùng (tên + vai, đăng xuất, hồ sơ); **chỉ khi demo**: nhãn "Dữ liệu mẫu", bộ chuyển người dùng (dropdown 4 tài khoản, `SwitchDemoUser`), biểu tượng "Làm lại dữ liệu mẫu" (xác nhận, step-up, gọi `sf:demo:reset`); đổi người dùng đồng bộ vai (thay `vai_tro` cũ). Trên điện thoại ẩn nhãn và nút theme "theo hệ thống" cho đỡ tràn |
| F-10 | **Giao diện đẹp, không cần Node**: dùng API màu/biểu tượng/phông của Filament + `public/css/stockforest.css` viết tay (đăng ký bằng `FilamentAsset::register(Css::make(...))`). **CẤM** thêm lớp Tailwind tuỳ biến mới (không có bước build); biên dịch theme chỉ ở CI/Docker nếu sau này có Node |
| F-11 | Mọi trang dùng được ở **390 px** (điện thoại); trang Đếm kho là mobile-first: mỗi sản phẩm một dòng `Thùng · Lẻ · Tổng`, thanh tiến độ và nút Nộp dính đầu khi cuộn, chọn khu bằng nút, bản nháp tự lưu, combo khu A, hàng ra/vào gom một mục, yêu cầu đếm lại hiện ở đầu (DANG_DO bước 3) |
| F-12 | `data-testid="sf-<module>-<hành-động>"` trên nút/ô quan trọng (E2E Selenium). Danh sách chuẩn ở `docs/architecture/testids.md` do WP-UI duy trì; thiếu testid trên nút quan trọng là lỗi review |
| F-13 | Form ghi sinh `IdempotencyKey` (UUID) khi `mount()`; thao tác `#[RequiresStepUp]` bị `StepUpRequired` thì trang mở hộp "Nhập lại mật khẩu" (`ConfirmStepUpCommand`) rồi thử lại đúng lệnh |
| F-14 | Trạng thái rỗng thật (có dữ liệu mẫu nên không "placeholder"); thanh tiến độ, huy hiệu, số trên menu đều **tính** từ query, không lưu |
| F-15 | Cùng tồn tại màn cũ (`App\Filament\Pages\*`) và mới trong giai đoạn bóc dần: cùng slug thì màn cũ **bị xoá trong cùng gói** với màn mới (D-23). Không bao giờ hai màn cùng slug cùng bật |
| F-16 | **CẤM** `{!! !!}`, `->html()`, `HtmlString` từ dữ liệu người dùng (test A15); CSP có nonce (`Report-Only` trước demo, siết sau) |
| F-17 | Trang Đếm kho CHỈ import: `StockTake\Application\Count\*`, `Count*` DTO, `Catalog\Contracts\{AreaCatalog,ProductCatalog,ComboCatalog}`, SharedKernel. **CẤM** `Ledger\*`, `StockTake\Application\Variance\*`, `StockTake\Domain\Round\BookSnapshot*` (A17) |

---

## 13. Nền tảng bảo mật (chị khách đòi bảo mật mạnh)

### 13.1 Mô hình đe dọa và biện pháp (mỗi dòng có test ở mục 15.5)

| ID | Đe dọa | Biện pháp chính |
|---|---|---|
| T1 | NV sửa/xoá dòng sổ che thiếu hụt | mục 10.2 bảy lớp; audit; đối soát |
| T2 | NV đoán chênh tồn khi đếm | đếm mù ở kiểu dữ liệu (6.7); bảng ảnh chụp tách; lọc ở SQL |
| T3 | Tự duyệt điều chỉnh | `INV-LED-13` + `CHECK (resolved_by <> proposed_by)`; so id người dùng |
| T4 | Ghi vào ngày đã chốt | `BusinessDayLock` ở bus **và** `LedgerWriter`; cờ `posted_after_close` |
| T5 | Xác nhận hai lần/hai người cùng lúc | trạng thái + `version` + khoá nguồn sổ |
| T6 | Skill giả/gửi lại | token băm có phạm vi + hạn, `Idempotency-Key`, phiếu không ghi đè, đối chiếu Excel bắt lệch |
| T7 | Upload xlsx độc hại | `SafeXlsxReader` (13.4) |
| T8 | Brute force, lấy cắp tài khoản | throttle (username, IP), khoá luỹ tiến, 2FA, argon2id, `session()->regenerate()` |
| T9 | XSS qua văn bản tự do | Blade `{{ }}`, F-16, CSP nonce, `Reason`/`Note` giới hạn |
| T10 | CSRF | `PreventRequestForgery` của panel; API dùng Bearer, route ngoài nhóm web |
| T11 | IDOR | `visibleTo(Actor)` ở mọi truy vấn theo id; `#[Locked]`; handler kiểm lại quyền sở hữu (`SubmitRecount` kiểm assignee) |
| T12 | SQL injection | chỉ Query Builder/binding; SQL thô chỉ trong `Infrastructure\Persistence\Raw` có chú thích `#[AllowRawSql(reason)]` (trigger, migration) |
| T13 | Rò dữ liệu khách | schema không cột khách; xlsx chỉ giữ cột cho phép; `Reason/Note` chặn SĐT/email; log/audit không ghi nội dung dòng file |
| T14 | CSV injection | thêm `'` trước `= + - @ \t \r` (INV-REP-3) |
| T15 | Chiếm/cố định phiên | phiên DB, `secure`, `http_only`, `same_site=lax`, regenerate khi đăng nhập/step-up, hết hạn nhàn rỗi/tuyệt đối (D-20), thu hồi phiên khi khoá/đổi mật khẩu, không "ghi nhớ đăng nhập" |
| T16 | Lộ bí mật | `.env` ngoài git; `env()` chỉ trong `config/`; bộ lọc log (`password`, `token`, `otp`, `secret`, `authorization`, `cookie`); quét bí mật ở CI |
| T17 | Cấu hình demo lọt production | `ProductionSafetyGuard` (13.3) |
| T18 | Đồng hồ lệch, giờ đếm gian | giờ ghi luôn của server; `counted_at` bị chặn tương lai (10.7) |
| T19 | Nâng quyền bằng sửa ma trận | `identity.roles.manage` + step-up + audit từng quyền + không gỡ quyền lõi `admin` + `LastAdminPolicy` |
| T20 | DoS bằng upload/phân trang | 5 MB, 5000 dòng, `perPage ≤ 100`, rate limit |

### 13.2 Xác thực, phiên, header
- Mật khẩu: `HASH_DRIVER=argon2id` (bcrypt cost 12 nếu PHP thiếu), chính sách ở `INV-IDN-5`, **không đặt lại qua email** (Admin đặt lại và buộc đổi). 2FA TOTP (RFC 6238, ±1 bước, chống phát lại) + 8 mã khôi phục dùng một lần; Admin bắt buộc.
- Throttle: 5 lần/phút theo (username, IP) cho đăng nhập, 2FA, step-up; khoá tài khoản luỹ tiến (15 phút, gấp đôi, tối đa 24 giờ); thông báo lỗi chung.
- `SecureHeaders` middleware: `Strict-Transport-Security`, `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: no-referrer`, `Permissions-Policy` (tắt camera/micro/định vị), `Cache-Control: no-store` cho trang đã đăng nhập, **CSP có nonce** (`default-src 'self'; script-src 'self' 'nonce-…'; style-src 'self' 'unsafe-inline'; frame-ancestors 'none'; form-action 'self'`). Thử `livewire.csp_safe=true`; nếu Alpine/Livewire vỡ thì `Content-Security-Policy-Report-Only` trước 04/12 và ghi rủi ro.
- `TRUSTED_PROXIES` cụ thể, không `*` ở production.

### 13.3 `ProductionSafetyGuard` (khởi động HTTP và console, trừ `sf:demo:*`)
Nếu `APP_ENV=production` mà có **bất kỳ** điều sau thì **ném lỗi, không phục vụ**: `APP_DEBUG=true`; `sf.demo.enabled`; `sf.demo.user_switcher`; tồn tại `username IN ('admin','admin2','nvkho1','nvkho2')` với `must_change_password=false` và mật khẩu khớp mật khẩu demo; `session.secure=false`; `APP_URL` không `https`; `APP_KEY` rỗng. Mật khẩu demo đọc từ `SF_DEMO_PASSWORD` (seeder từ chối chạy nếu thiếu và `APP_ENV` khác `local`); secret TOTP demo từ `SF_DEMO_ADMIN_TOTP_SECRET`. Không seed tài khoản demo ở production.

### 13.4 Nhập xlsx an toàn (`SafeXlsxReader`, P1; demo thứ Sáu dùng `CannedScenarioReader`)
Cổng `SpreadsheetReader::read(UploadedPayload, SpreadsheetLimits, list<string> $allowedColumns): SpreadsheetRows`. Quy trình: (1) giới hạn 5 MB, một file/lần, 10 lần/phút/người; tên gốc chỉ để hiển thị; (2) lưu tạm đĩa riêng tư `storage/app/private/imports`, tên ULID, quyền `0600`, xoá ngay sau đọc (giữ `sha256`, tên hiển thị, số dòng); (3) byte đầu `PK\x03\x04`, đuôi `.xlsx`, **từ chối** `.xlsm .xlsb .xls .csv`; (4) tiền kiểm `ZipArchive` chỉ đọc: ≤ 200 entry, mỗi entry ≤ 20 MB, tổng giải nén ≤ 60 MB, tỉ lệ nén ≤ 100:1, tên entry không `..`/`/` đầu/ký tự điều khiển, không `xl/vbaProject.bin`, `xl/externalLinks/`, `xl/embeddings/`, `xl/activeX/`, không mã hoá; (5) chống XXE: **từ chối** `<!DOCTYPE`/`<!ENTITY` ở 4 KB đầu mỗi phần XML, `XMLReader` với `LIBXML_NONET`, không bao giờ `LIBXML_NOENT/DTDLOAD`; (6) chỉ sheet đầu, ≤ 5000 dòng, ≤ 60 cột, ≤ 1000 ký tự/ô, 10 giây, 128 MB; (7) **chỉ giữ cột** `Mã phiếu, Loại, Trạng thái, Sản phẩm, Số lượng, Người xử lý, Ngày cập nhật, Mô tả` (chuẩn hoá bỏ dấu chữ thường); cột khác bỏ ngay tại bước đọc, không vào đối tượng/log/bảng; `Mô tả` chỉ để đếm số đơn bằng regex, **không lưu nguyên văn**; (8) công thức không bao giờ tính; `so_luong` nguyên 1 đến 100.000; chỉ `Xuất bán hàng` + `HOÀN THÀNH` tính; dòng sai trả về `rejectedRows[]` kèm lý do tiếng Việt; (9) ghi trong một giao dịch, báo chính xác số dòng nhận/loại; (10) log chỉ ghi số lượng và sha256. CẤM `use OpenSpout\`.

### 13.5 Vận hành
Secrets chỉ qua biến môi trường/Docker secret; CI: `pint`, test, `composer audit`, quét bí mật (mẫu `sf_[A-Za-z0-9]{40}`, `APP_KEY=base64:`, khoá riêng); sao lưu PG hằng đêm mã hoá + thử khôi phục hằng tháng kèm `VerifyAuditChain`; log JSON có `request_id`, `actor_id`, không chứa mật khẩu/secret; không `composer require` trong **bất kỳ** WP nào (luật dự án).

---

## 14. Dữ liệu mẫu và đồng hồ giả

### 14.1 Nguyên tắc (RÀNG BUỘC)
1. **Bịa và xác định hoàn toàn**: không `rand`, `faker`, `now()`; ID từ `DeterministicIds::ulid(kind, key)`; hai lần seed cho cùng băm dump (`DemoWorldDeterminismTest`). Không đọc `Resources/` ngoài `Phan_tich_chuc_nang_app.md`; **không trường tên/SĐT/địa chỉ khách** ở bất kỳ đâu (mã phiếu, mã vận đơn, mã hồ sơ, tên shop đều bịa).
2. **Đi qua use case thật** (audit, sự kiện, khoá duy nhất đúng) với `DemoClock::travelTo()` đặt giờ lịch sử; **chỉ nhập khối** lịch sử lớn (dòng sổ 01 đến 25/11, mã vận đơn lịch sử) qua `ImportHistoricalEntries`/`ImportHistoricalShipments` (một dòng audit tổng, `is_history`); `DemoWorldConsistencyTest` bù phần bất biến mà nhập khối bỏ qua.
3. Mỗi module viết seeder của mình (`<Module>DemoSeeder implements DemoSeederStep`, ở `Database/Seeders`); WP-DEMO chỉ sở hữu bộ điều phối + kiểm định + kịch bản.
4. `DemoClock`: `today()` = ngày của thế giới; `now() = max(giờ thật VN đặt vào ngày thế giới, sự kiện muộn nhất đã ghi + 1 phút)` (SPEC 3); lưu `shared_demo_clock.last_event_at`; `travelTo(Instant)` chỉ seeder/lệnh. Production dùng `SystemClock`; `ProductionSafetyGuard` cấm `DemoClock` ở production.
5. **Hai thế giới** (D-18), chọn bằng `sf:demo:seed --world=spec27|e2e30` hoặc `SF_DEMO_WORLD`:

| Thế giới | Ngày | Nguồn | Nội dung chính |
|---|---|---|---|
| `spec27` (mặc định, **buổi demo thứ Sáu**) | 27/11/2026 | SPEC.md + DANG_DO | bảng 14.2 |
| `e2e30` | 30/11/2026 08:30 | `docs/requirements/E2E-SCENARIO.md`, `e2e/scenario/day.py`, `e2e/fixtures/*` | trạng thái 08:30 (4 người dùng, 14 sản phẩm kèm mã Salework **khớp `day.py`**, 4 combo, 6 khu, hãng SHOPEE EX/J&T/BEST/GHN/hỏa tốc/ngoài sàn, tồn đầu ngày mục 1 của tài liệu); `sf:demo:advance --to=HH:MM` chạy tiếp mốc giờ trong bảng 2 bằng use case (idempotent: chạy lại không đổi); dùng cho Selenium và có thể dùng làm kịch bản demo |

### 14.2 Thế giới `spec27`: thứ tự seed

| `order()` | Module | Nội dung | Cách |
|---|---|---|---|
| 10 | Identity | vai `admin`, `warehouse_staff` theo mục 9; 4 tài khoản `admin`, `admin2` (Admin), `nvkho1`, `nvkho2` (NV Kho); mật khẩu từ `SF_DEMO_PASSWORD`; `admin` bật 2FA bằng `SF_DEMO_ADMIN_TOTP_SECRET` | use case |
| 20 | Catalog | 15 sản phẩm `gy, xy, ku, oil, u50, u30, u10, x120, x40, g330, x330, g100, x100, mineoki, coc` (cốc `deducts_stock=true, counts_in_daily_stats=false`); combo `goi_xa` (gy+xy), `xa_oil` (xy+oil), `kem_u_oil` (ku+oil, giả định), `combo_3` Yoneya **chưa xác nhận**; khu A đến F (Mineoki thuộc A, A `counts_combos`); đơn vị `jt, best, spx, ghn (mẫu GHN), express, off_platform, unknown` kèm alias skill | use case |
| 30 | Ledger | mốc `2026-11-25 23:59` với tồn sổ `kiem2511` (u30 4326, u50 1970, x40 1544, x120 1018, g100 2744, x100 1505, gy 468, xy 567, oil 964, x330 0, u10 1488, g330 1914, ku 11995; mineoki, coc: số bịa nhỏ); lịch sử dòng sổ 01 đến 25/11 (`HistoryGenerator` chia tổng tháng theo trọng số ngày trong tuần + largest remainder, Chủ nhật thấp, **không bỏ ngày 22 và 24/11**, kèm nhập hàng/hàng hoàn để tồn đầu 01/11 ≥ 0; `g330` có ≥ 84 xuất trong 19 đến 26/11) | nhập khối |
| 40 | Fulfillment (1) | 25/11: một phiếu bổ sung **nháp** 18:41 (PN001, chưa chạm sổ). 26/11: `2611-P1` và `2611-P2` (tổng 144 đơn, 339 chai, do `nvkho1` 10:05 và `nvkho2` 15:10 xác nhận), hàng bổ sung 26/11 (quà), mã vận đơn hai phiên; mã vận đơn lịch sử | use case + nhập khối |
| 50 | Returns | 21 kiện (14 đã kiểm, 4 chờ kiểm, 3 chờ về), 8 hồ sơ (phủ 5 tình trạng, một sắp hết hạn, một quá hạn); hai kiện kiểm 26/11 sinh **+8 u50, +1 oil** | use case |
| 60 | Fulfillment (2) | đối chiếu 26/11 kịch bản `khop`, **chốt ngày 26/11** bởi `admin`; 27/11: `2711-P1` (94 đơn, 122 chai: oil 1, u50 37, u30 31, u10 4, x120 6, x40 10, g330 9, g100 12, x100 12; 94 mã vận đơn: 18 SPX + 71 J&T + 5 BEST; nhận 09:30/09:31; **chưa xác nhận**; phiếu `EX180465447` 18 đơn Shopee, `EX116042921` 20 đơn TikTok, phiếu thứ ba 56 đơn mã bịa cố định); `SimulateSkillSend` sẵn sàng (P2 `2711-P2` chỉ khi bấm, một lần) | use case |
| 70 | StockTake | đợt `DK-2511` (mốc 25/11 23:59, khu A đến F, ảnh chụp = `kiem2511`) **đang mở**; nộp khu theo `sf.demo.profile` (`friday`: A đến D đã nộp; `spec`: đủ 6); hai vướng thật: phiếu nháp PN001 và lượt chuyển Xịt 40ml 40 chai D→A **một đầu** (nhập khối loại `area_transfer` đầu `out`, không đổi tồn nên không đổi ảnh chụp) | use case |
| 80 | Ledger (2) | `DC-001` đến `DC-005` như nháp cũ (DC-005 trước mốc nên dòng sinh ra là lịch sử); đề xuất có nguồn đợt | use case |
| 90 | Audit | `CheckpointAuditChain`; chuỗi hợp lệ | use case |

### 14.3 Bất biến kiểm cho dữ liệu mẫu (`DemoWorldConsistencyTest`, chạy ở CI cho cả hai profile)
1. Tồn đầu 01/11 mọi sản phẩm ≥ 0. 2. Sau `ConfirmPrintSession(2711-P1)` mỗi sản phẩm giảm đúng số lượng phiếu, tổng −122 (assert nhất quán, **không** gán cứng oil 964/u50 1941/u30 4295 vì phiên 26/11 cũng trừ kho). 3. Số đơn khớp mã vận đơn: Shopee 18/18, TikTok 76/76 (71 J&T + 5 BEST). 4. Bảng chênh đợt 2511 với đủ 6 khu bằng phiếu giấy 25/11: `3/13 khớp`, `7 dư +54`, `3 thiếu −98`, ba chênh lớn (`u10 +5`, `g330 −96`, `ku +40`); ở `friday` nộp thêm E, F ra đúng số đó. 5. Hai vướng của đợt 2511 **chặn** `CloseStockTakeRound`, mỗi vướng có liên kết sửa; xử lý xong thì chốt được. 6. Báo cáo tháng: cột ngày cộng ra tổng; tồn cuối = `stockOf`. 7. Chuỗi audit hợp lệ; `sf:integrity:check` sạch; `sf:db:verify-guards` đủ; hai lần seed cùng băm. 8. Kịch bản bấm của sếp (`FridayDemoScriptTest`): `nvkho1` xác nhận P1 → "Giả lập skill gửi" → nạp Excel `lech` → giải thích lệch → `admin` "Sửa theo file Excel" → chốt 27/11 → thử ghi 26/11 bị từ chối cả hai vai → đếm nốt E, F → xem bảng chênh → `nvkho1` đề xuất, thử tự duyệt bị chặn, `admin` duyệt → xem Báo cáo tháng và Lịch sử sửa. 9. `e2e30`: số liệu mục 3 của E2E-SCENARIO (bán theo phiếu 180, tồn sổ cuối ngày, chênh +3/−2/−1) khớp.

### 14.4 Lệnh
`sf:demo:seed [--world] [--profile]`, `sf:demo:reset` (= `migrate:fresh` dưới kết nối migrator + seed; **từ chối khi `APP_ENV=production`**; sau reset dòng audit đầu là `demo_reset` ghi ai bấm), `sf:demo:advance --to=HH:MM` (e2e30), `sf:modules:check`, `sf:db:verify-guards`, `sf:integrity:check`, `sf:permissions:sync`, `sf:audit:verify`, `sf:audit:checkpoint`. Mọi lệnh `sf:demo:*` từ chối ở production. Bản nháp session cũ (`KhoTam::reset`) bị xoá cùng nút reset từng trang (SPEC 2: chỉ một công cụ toàn cục).

---

## 15. Quy tắc kiểm thử

### 15.1 Bố cục và công cụ
| Bộ | Thư mục | Đặc điểm |
|---|---|---|
| Unit | `tests/Unit/Modules/<Module>/{Domain,Application}/` | PHPUnit thuần, **không** extend `Tests\TestCase`, không nạp Laravel, dùng `Testing/InMemory*` và `FrozenClock` (test A23) |
| Feature | `tests/Feature/Modules/<Module>/` | nạp Laravel, SQLite `:memory:`, `RefreshDatabase`, đi qua bus thật; helper `ActAs::admin()/staff()`, `FrozenClock` |
| Cross | `tests/Feature/Cross/` | kịch bản nhiều module (xác nhận P1 → tồn đổi → báo cáo) |
| Demo | `tests/Feature/Demo/` | `DemoWorldConsistencyTest`, `DemoWorldDeterminismTest`, `FridayDemoScriptTest`, `E2eScenarioDayTest` |
| Security | `tests/Security/` | mục 15.5 |
| Architecture | `tests/Architecture/` | mục 16, chạy **đầu tiên** trong CI (fail fast), < 2 giây |
| Integration (PG) | nhóm `#[Group('pgsql')]` | chạy cả SQLite và PostgreSQL 16 trong CI (máy dev không có `pdo_pgsql`) |

Lệnh: `APP_ENV=testing SESSION_DRIVER=array php artisan test <file|--testsuite=Unit>`; kiểu mã `vendor/bin/pint <tệp mình sửa>`. `phpunit.xml` (WP-00) khai báo suite `Architecture`, `Unit`, `Feature`, `Security`, `Demo`. **Không** mạng, không khởi động/dừng server, không composer.

### 15.2 Định nghĩa hoàn thành chung (DoD, mọi WP)
(1) test Unit + Feature của phần mình xanh trên SQLite; (2) `tests/Architecture` xanh; (3) `pint` sạch trên tệp mình; (4) mọi `ErrorCode` có dịch; mọi command ghi có quyền + audit (hoặc `#[NotAudited]` có lý do) + (nếu có ngày) `ConcernsBusinessDate`; (5) test đặc tả chuyển từ nháp cũ (mục 15.3) đã có tương đương **trước khi** xoá mã cũ; (6) trang liên quan chạy ở 390 px và có `data-testid`; (7) README ngắn của module (`app/Modules/<Module>/README.md`: mục đích, aggregate, Contracts, quyền, lệnh) tiếng Việt; (8) không tệp ngoài vùng sở hữu bị sửa.

### 15.3 Bộ đặc tả chạy được từ bản nháp
Các test cũ (43 phương thức trong `KhoTest`, `HangHoanTest`, `DemKhoTest`, `BanPhacThaoTest`, `ExampleTest`; DANG_DO đếm 53 ca kể cả bộ dữ liệu) là **đặc tả hành vi**: mỗi test cũ có **một test mới cùng ý nghĩa** ở module đích (ánh xạ ở `WORK-PACKAGES.md` mục 6) trước khi xoá lớp cũ. Giữ nguyên các số: −122, 94 mã vận đơn, 21 kiện, 8 hồ sơ, 326 dòng sổ mẫu không âm đầu tháng. `ExampleTest` cũ (GET `/` trả 302) thay bằng "khách chưa đăng nhập bị chuyển về trang đăng nhập".

### 15.4 Test bất biến SPEC (tên chuẩn, xem bảng truy vết 18.2)
`ConfirmWritesMinus122OnceTest`, `LockedDayRefusesEveryWriteTest` (sinh tự động: mỗi command `ConcernsBusinessDate` × {NV, Admin không lý do}), `PastedCodesPersistTest`, `SubmissionChangesVarianceTest`, `RecountAppearsForAssigneeTest`, `ApprovalChangesLiveStockNotSnapshotTest`, `RenameShowsEverywhereTest`, `StaffSeesOnlyOwnProposalsTest`, `CountPageNeverContainsBookStockTest`, `InspectionPostsGoodUnitsOnlyTest`, `ReportClosingEqualsLiveStockTest`, `NoObjectInSessionOrLivewireStateTest`.

### 15.5 Test bảo mật (mô hình đe dọa 13.1)
`LedgerAppendOnlyIntegrationTest` (UPDATE/DELETE thô bị từ chối, cả hai CSDL), `SelfApprovalForbiddenTest` (cả Admin; có `CHECK` DB), `StaffNeverReopensDayTest`, `AuditChainTamperDetectedTest`, `EveryMutatingCommandAuditsTest`, `PipelineFailClosedTest` (command thiếu thuộc tính quyền bị từ chối), `LoginThrottleAndLockoutTest`, `TwoFactorReplayRejectedTest`, `AdminMustEnrollTwoFactorTest`, `StepUpRequiredTest`, `SafeXlsxReaderTest` (zip bomb, XXE, macro, `.xlsm`, công thức, cột lạ bị bỏ), `CsvFormulaEscapeTest`, `ProductionSafetyGuardTest` (từng điều kiện), `IdorTest` (đổi id trên URL/Livewire), `PiiNotStoredTest`, `SecureHeadersTest`, `SessionAbsoluteExpiryTest`, `ApiTokenScopeTest` (P1), `DemoFeaturesBlockedInProductionTest`.

---

## 16. Test kiến trúc tự động (không cần gói composer)

Cài đặt: `tests/Support/SourceIndex.php` quét một lần `app/Modules/**/*.php` bằng `token_get_all` (PHP 8: `T_NAME_QUALIFIED`, `T_NAME_FULLY_QUALIFIED`), thu: namespace, `use` (kể cả group/alias), FQCN trong thân, lời gọi hàm, lời gọi tĩnh, thuộc tính. Mỗi test in danh sách vi phạm kèm **đường dẫn:dòng**. `tests/Support/ModuleGraphFixture.php` là bản sao máy đọc của bảng 2.2.

### 16.1 Luật phân tầng
| Luật | Nội dung | Phạm vi |
|---|---|---|
| L01 | `Domain/` và `Contracts/` **không** `use`/dùng FQCN thuộc `Illuminate\`, `Filament\`, `Livewire\`, `Carbon\`, `Symfony\`, `Psr\Log`, `App\Models`, `App\Support`, `App\Filament`; chỉ PHP chuẩn + `SharedKernel\Domain` + chính module | mọi module |
| L02 | `Application/` không dùng `Illuminate\Database`, `Illuminate\Support\Facades`, `Illuminate\Http`, `Filament\`, `Livewire\`, `Carbon\`; **được** `Illuminate\Support\Collection/Arr/Str`; chỉ `Domain` của mình, `SharedKernel\{Domain,Application}`, cổng của mình | |
| L03 | `Domain/` không dùng `Application\`, `Infrastructure\`, `Presentation\` của bất kỳ module nào | |
| L04 | `Application/` không dùng `Infrastructure\`, `Presentation\` | |
| L05 | Module X chỉ `use App\Modules\Y\…` khi Y = `SharedKernel` (chỉ `Domain`, `Application`) **hoặc** Y ∈ `ModuleGraph[X]` **và** namespace con là `Contracts\…` **và** file nằm ở `Infrastructure\Acl\`, `Infrastructure\Contract\` hoặc `Presentation\` của X. `Testing/` dùng bản giả Contracts | |
| L06 | Đồ thị thực (suy từ mã) ⊆ `ModuleGraph` khai báo, không chu trình (Tarjan) | |
| L07 | Cấm hàm/trạng thái ẩn trong `Domain/` và `Application/`: `now(`, `today(`, `date(`, `time(`, `strtotime(`, `rand(`, `mt_rand(`, `random_int(`, `uniqid(`, `app(`, `auth(`, `config(`, `request(`, `session(`, `cache(`, `logger(`, `env(`, `DB::`, `Auth::`, `Cache::`, `new DateTime(Immutable)` không tham số, thuộc tính `static` đổi được | |
| L08 | `Presentation/` không dùng `Domain\*Repository`, `Infrastructure\Persistence`, `*Record`, `*Handler`; chỉ `Application\*Command/*Query` của mình và `Contracts` được phép | |
| L09 | Aggregate/Entity/VO/Event là `final` (hoặc `abstract` nếu lớp nền); VO, Event, DTO `readonly`; Event `implements DomainEvent`, tên thì quá khứ | |
| L10 | Mỗi interface trong `Domain\…Repository` đúng một aggregate root, tên `…Repository`, có cài đặt ở `Infrastructure\Persistence`; không repository cho thực thể con | |
| L11 | Mỗi `…Command`/`…Query` có `#[RequiresPermission]`/`#[Authenticated]`/`#[PublicUseCase]`/`#[InternalUseCase]`; mỗi command ghi có `AuditRecorder` trong constructor handler hoặc `#[NotAudited]`; command đụng ngày nghiệp vụ `implements ConcernsBusinessDate` hoặc `#[NotDateBound]`; mỗi `…Handler` đúng một command/query | |
| L12 | Migration: tên bảng có tiền tố module; mọi `foreign/constrained/references` chỉ trỏ bảng cùng tiền tố; không cột trong danh sách cấm khách (mục 8.1); bảng AO gọi `AppendOnlyGuard::install`; không SQL thô trừ `Raw/` được chú thích; không `strftime/date_trunc/to_char` | |
| L13 | Mọi `ErrorCode` có khoá dịch trong `lang/vi` của module; mọi `__()` trong `Presentation` tồn tại; `validation.php` đủ thuộc tính; mọi `Permission` có nhãn | |
| L14 | Test `Unit/Modules/*` không extend `Tests\TestCase` | |
| L15 | `App\Modules` không import `App\Support\Kho\*`, `App\Filament\*`, `App\Models\User` (nháp cũ) | |
| L16 | `Database/Seeders` không `rand`, `faker`, `fake(`, `Str::random`, `now(`, `Carbon::now`; chỉ `DeterministicIds` + `DemoClock` | |
| L17 | `StockTake\Application\Count\*` và trang Đếm kho: DTO không có thuộc tính khớp `/book\|ton_so\|variance\|chenh\|expected\|snapshot/i`; không import `Ledger\*`, `BookSnapshot*`, `Variance*` | |
| L18 | Định danh trong code là tiếng Anh ASCII; **cấm** từ nháp cũ trong `app/Modules`: `SoCai`, `PhienIn`, `VanDon`, `DotKiem`, `HoanHang`, `DoiChieu`, `ChotNgay`, `KhoTam`, `DeXuat`, `NhatKy`, `DanhMuc`, `NguoiDung`, `LoiNghiepVu`, `DongHo`, `Quyen`, `VaiTro`; chuỗi hiển thị chỉ ở `lang/vi` | |

### 16.2 Danh mục test
| Test | Kiểm |
|---|---|
| A01 `ModuleRegistryMatchesDirectoriesTest` | `config/modules.php` khớp `app/Modules/*`, thứ tự theo tầng, mỗi module có `XModule` |
| A02 `ModuleGraphTest` | L05, L06; so với `ModuleGraphFixture` (đổi phụ thuộc phải sửa fixture **và** CONTRACT 2.2) |
| A03 `LayerDependencyTest` | L01 đến L04 |
| A04 `ContractsPurityTest` | L01 cho `Contracts`; mọi interface Contracts có bản giả trong `Testing/` |
| A05 `PurityAndTimeTest` | L07 |
| A06 `NoSelfApprovalPermissionTest` | không tồn tại khoá quyền "approve_own"/"overwrite"; `AdjustmentProposal::approve` so id; A06b `OnlyReopenDayOpensDayTest`: chỉ `ReopenDayHandler` ghi `status='open'` |
| A07 `LedgerAppendOnlyConventionTest` | `LedgerEntryRepository` không `update/delete/save/remove`; `LedgerEntryRecord` chỉ được dùng trong `Ledger\Infrastructure`; trigger đã cài |
| A08 `PresentationBoundaryTest` | L08, F-03 |
| A09 `CommandConventionTest` | L11 (audit/quyền/handler) |
| A10 `RepositoryConventionTest` | L10 |
| A11 `DateBoundCommandTest` | danh sách 10.5 đúng: mọi command thuộc bảng `strict`/`ac:` implements `ConcernsBusinessDate`; còn lại có `#[NotDateBound]` |
| A12 `EventConventionTest` | L09 phần Event; sự kiện có người nghe ngoài module nằm ở `Contracts\Event` |
| A13 `TranslationCoverageTest` | L13 |
| A14 `MigrationAndPrivacyTest` | L12 + quét seeder/fixture tìm mẫu SĐT/email + quét thuộc tính DTO/aggregate có tên cấm |
| A15 `NoRawHtmlTest` | F-16 |
| A16 `DemoSeederDeterminismStaticTest` | L16 |
| A17 `BlindCountTypesTest` | L17 |
| A18 `CountPageNeverImportsLedgerTest` | F-17 |
| A19 `LivewireStateTypesTest` | F-04 (phản chiếu thuộc tính public của mọi Page/Livewire) |
| A20 `IdentifierLanguageTest` | L18 |
| A21 `ForbiddenApiTest` | cấm `OpenSpout\`, `eval(`, `unserialize(` dữ liệu ngoài, `DB::raw` ngoài `Raw/` |
| A22 `EnvOnlyInConfigTest` | `env(` chỉ trong `config/` |
| A23 `UnitTestIsolationTest` | L14 |
| A24 `PermissionCatalogTest` | mỗi khoá trong `#[RequiresPermission]` thuộc một enum; mỗi `case` được dùng ≥ 1 lần (hoặc `unused`); mỗi khoá có nhãn; `admin` phủ hết; `warehouse_staff` đúng bảng 9 |
| A25 `FilamentPluginConventionTest` | mỗi module có plugin, không `Resource`, không `discoverPages(app_path(...))` chung (sau bóc dần), mỗi trang có `canAccess` |
| A26 `HandlerPerCommandTest` | tên `XCommand` ↔ `XHandler`, `XQuery` ↔ `XQueryHandler`, một-một |

---

## 17. Bảng thuật ngữ Việt sang Anh (định danh mã)

| Việt (nháp cũ) | Anh (mã) | Ghi chú |
|---|---|---|
| Sổ kho, `SoCai` | `Ledger`, `LedgerEntry` | module `Ledger` |
| Dòng sổ / loại | `LedgerEntryType`: `order_export` Xuất đơn, `receipt` Nhập hàng, `customer_return` Hàng hoàn, `area_transfer` Chuyển khu, `gift` Quà bổ sung, `replacement` Bù hàng, `sample` Mẫu/KOC/live, `shopee_inbound` Gửi kho Shopee, `damage` Hỏng/bể, `adjustment` Điều chỉnh | |
| Tồn, `ton(sp, at)` | `StockQuery::stockOf/stockAt/stockAtEndOfDay` | luôn tính |
| Mốc, `moc` | `StockBaseline` | |
| `DeXuat` Đề xuất điều chỉnh | `AdjustmentProposal` (`DC-006`) | |
| Duyệt, tự duyệt | `approve`, `CannotApproveOwnProposal` | |
| `PhienIn` Phiên in đơn | `PrintSession` (`2711-P1`) | |
| Phiếu Salework | `SalesSlip` (`EX…`) | |
| Hàng bổ sung, phiếu nháp | `SupplementaryExport` (`XB0001`) | quà, bù hàng, hỏa tốc, ngoài sàn |
| `VanDonKho` Vận đơn, mã vận đơn | `Shipment`, `TrackingCode` | chuỗi 5 bước |
| Bàn giao | `Handover` (`ShipmentHandover`) | |
| `DoiChieuNgay` Đối chiếu | `DayReconciliation` (`SalesReconciliation` trong UI nhãn "Đối chiếu Salework") | |
| Chốt ngày, `ChotNgay`, khoá ngày | `BusinessDay`, `CloseDay`, `ReopenDay`, `BusinessDayLock` | |
| `DotKiem` Đợt kiểm | `StockTakeRound` (`DK-2511`) | |
| Nộp khu | `AreaSubmission` | |
| Đếm lại | `RecountRequest` | |
| Ra vào khi đếm | `StockFlow` | không ghi sổ kho |
| Bảng chênh | `VarianceTable` (dẫn xuất) | |
| Ảnh chụp tồn sổ | `BookSnapshot` | |
| Đếm mù | `BlindCount` | |
| `HoanHang` Kiện về | `ReturnParcel` | bom, huỷ, khách trả |
| Kiểm hàng | `Inspection` (`KH0001`) | |
| Hồ sơ trả hàng | `ComplaintCase` (`HS0001`) | |
| `DanhMuc` | `Catalog` | |
| Sản phẩm, combo, khu, đơn vị vận chuyển | `Product`, `Combo`, `WarehouseArea`/`AreaCode`, `Carrier` | |
| Quy cách thùng | `unitsPerCarton`, `CartonExpression` | |
| `NhatKy` Lịch sử sửa | `AuditEntry`, `AuditTrail` | |
| `Quyen`, `NguoiDung`, `VaiTro` | `Permission`, `User`, `Role` | |
| `LoiNghiepVu` | `DomainException` + `ErrorCode` | |
| `KhoTam` (session store) | **xoá** | thay bằng CSDL |
| `DongHo` | `Clock`, `DemoClock` | |
| `Mau/*`, `DuLieuMau` | `Database/Seeders` từng module | |
| Báo cáo tháng, Hôm nay | `MonthlyReport`, `TodayBoard` | `Reporting` |
| Ghi sau chốt | `postedAfterClose` | |
| Hàng ra/vào, chuyển khu | `StockFlow`, `AreaTransfer` | |

---

## 18. Bảng truy vết

### 18.1 Hai mươi quyết định sản phẩm cố định của SPEC

| # | Quyết định | Module | Use case chính | Cơ chế / bất biến | Test |
|---|---|---|---|---|---|
| 1 | 4 người dùng, bộ chuyển, đồng bộ vai, không tự duyệt | Identity, SharedKernel | `SwitchDemoUser`, `ApproveAdjustment` | `INV-LED-13`, F-09, D-19 | `SelfApprovalForbiddenTest`, `DemoUserSwitchTest` |
| 2 | Một công cụ "Làm lại dữ liệu mẫu" toàn cục | SharedKernel | `sf:demo:reset` | D-26, F-09 | `DemoResetTest` |
| 3 | Đồng hồ mẫu 27/11, giờ không lùi | SharedKernel | `DemoClock` | 14.1.4 | `DemoClockMonotonicTest` |
| 4 | Xác nhận xuất theo phiên tạo dòng sổ; ánh xạ lý do → loại; khu A; bỏ `tru_ton=false` | Fulfillment, Ledger | `ConfirmPrintSession`, `PostSupplement` | `INV-FUL-2/7`, 6.4 bảng ánh xạ | `ConfirmWritesMinus122OnceTest`, `SupplementMappingTest` |
| 5 | Hàng bổ sung mọi lúc khi ngày mở; huỷ xác nhận chỉ Admin có lý do, đảo, không xoá | Fulfillment | `AddSupplementAfterConfirmation`, `UndoSessionConfirmation` | `INV-FUL-6/7`, D-16 | `UndoConfirmationTest` |
| 6 | Khoá ngày trong store cho mọi ghi liên quan; mở khoá Admin lý do; ghi sau chốt | Fulfillment, Ledger | `CloseDay`, `ReopenDay`, mọi `ConcernsBusinessDate` | 10.5, `INV-LED-8`, `INV-FUL-9/10` | `LockedDayRefusesEveryWriteTest`, `StaffNeverReopensDayTest` |
| 7 | Phiên: 27/11 chỉ P1; "Giả lập skill gửi" thêm P2; 26/11 hai phiên khoá; chọn ngày | Fulfillment | `ReceiveSkillPayload`, `SimulateSkillSend` | 14.2, `INV-FUL-3/4` | `SimulateSkillSendOnceTest` |
| 8 | Excel canned; sửa theo Excel; số đơn khớp mã theo kênh | Fulfillment | `UploadReconciliationFile`, `CorrectSlipFromExcel` | `INV-FUL-5/11/12/13`, `SlipComparator` | `ReconciliationScenarioTest`, `OrderCountMatcherTest` |
| 9 | Chuỗi trạng thái vận đơn; dán mã kiểm rồi "Lưu N mã hợp lệ"; mẫu GHN | Fulfillment, Catalog | `RegisterTrackingCodes`, `ShipmentTracking::advance` | `INV-FUL-8` | `PastedCodesPersistTest`, `ShipmentTransitionTest` |
| 10 | Màn Hàng bom/huỷ/hoàn 3 tab; chỉ chai đạt cộng sổ; hồ sơ tự mở; chỉ Admin sửa hồ sơ | Returns, Fulfillment | `ReportReturning`, `ReceiveReturnedParcels`, `InspectParcels`, `ShipmentHandover::scan` | `INV-RET-1..10` | `InspectionPostsGoodUnitsOnlyTest`, `ReturnCaseAdminOnlyTest` |
| 11 | Báo cáo tháng: 4 tab, CSV, mọi số tính từ store | Reporting | `GetMonthlyReportSummary`, `ExportMonthlyReportCsv` | `INV-REP-1..4` | `ReportClosingEqualsLiveStockTest`, `CsvBomAndFormulaEscapeTest` |
| 12 | Tab Tồn kho Admin (đếm mù); tồn âm cảnh báo; không tồn theo khu | Ledger | `GetStockOverview` | `INV-LED-11`, 6.4 | `NegativeStockWarnsTest` |
| 13 | Đếm mù: NV chỉ thấy đề xuất của mình + điều chỉnh đã duyệt của đợt đã chốt | Ledger, StockTake | `ListAdjustmentProposals`, `GetCountSheet` | `INV-LED-15`, `INV-STK-5`, L17 | `StaffSeesOnlyOwnProposalsTest`, `CountPageNeverContainsBookStockTest` |
| 14 | Một đợt mở; 25/11 seed; ảnh chụp đóng băng; bảng chênh dẫn xuất; hành động hàng; đóng băng khi chốt; điều kiện chốt thật | StockTake | `OpenStockTakeRound`, `SubmitAreaCount`, `RequestRecount`, `CloseStockTakeRound` | `INV-STK-1..11`, D-17 | `SubmissionChangesVarianceTest`, `RecountAppearsForAssigneeTest`, `ApprovalChangesLiveStockNotSnapshotTest`, `CloseConditionsAreRealTest`, `OneOpenRoundTest` |
| 15 | Combo (Cặp gội xả, Xả+Oil, Kem ủ+Oil giả định, Combo 3 chưa xác nhận); Mineoki khu A | Catalog, StockTake | `DefineCombo`, `ComboCatalog::split` | `INV-CAT-4/5` | `ComboSplitTest` |
| 16 | Sản phẩm sửa/thêm/ngừng, không xoá; đổi tên hiện mọi màn; cốc `tru_ton=true` | Catalog | `AddProduct`, `EditProduct`, `DeactivateProduct` | `INV-CAT-1/7`, `nameOf` | `RenameShowsEverywhereTest` |
| 17 | Tài khoản thêm/sửa/khoá, không tự khoá, không Admin cuối; ma trận quyền sinh từ một bảng | Identity | `RegisterUser`, `LockUser`, `GetPermissionMatrix` | `INV-IDN-1..10`, mục 9 | `LastAdminGuardTest`, `PermissionMatrixTest` |
| 18 | Lịch sử: mọi ghi log giờ/người/đối tượng/trường/cũ/mới/lý do | Audit | `AuditRecorder`, `SearchAuditTrail` | `INV-AUD-1..7`, bước 11 pipeline | `EveryMutatingCommandAuditsTest`, `AuditChainTamperDetectedTest` |
| 19 | Hôm nay: mọi thứ tính; chi tiết dòng thứ hai | Reporting | `GetTodayBoard`, `TodayContributor` | `INV-REP-5` | `TodayBoardComputedTest` |
| 20 | Thông báo kiểm tra tiếng Việt, `lang/vi/validation.php` | SharedKernel | `HandlesDomainErrors` | mục 11, L13 | `TranslationCoverageTest` (A13) |

### 18.2 Mười hai bất biến phải có test (cuối SPEC)

| # | Bất biến | Module | Test |
|---|---|---|---|
| 1 | Xác nhận P1 ghi đúng −122 `order_export`, đổi tồn; hai lần bất khả | Fulfillment, Ledger | `ConfirmWritesMinus122OnceTest` |
| 2 | Ngày chốt từ chối mọi ghi, cả hai vai | Fulfillment, Ledger | `LockedDayRefusesEveryWriteTest` |
| 3 | Mã dán được lưu bền | Fulfillment | `PastedCodesPersistTest` |
| 4 | Nộp đếm đổi bảng chênh | StockTake | `SubmissionChangesVarianceTest` |
| 5 | Đếm lại hiện cho người được giao và đổi dòng | StockTake | `RecountAppearsForAssigneeTest` |
| 6 | Duyệt đổi tồn sống, không đổi ảnh chụp đợt | Ledger, StockTake | `ApprovalChangesLiveStockNotSnapshotTest` |
| 7 | Đổi tên hiện ở màn khác | Catalog | `RenameShowsEverywhereTest` |
| 8 | NV không thấy đề xuất chờ/bị từ chối của người khác | Ledger | `StaffSeesOnlyOwnProposalsTest` |
| 9 | HTML trang đếm không chứa tồn sổ | StockTake | `CountPageNeverContainsBookStockTest` |
| 10 | Kiểm hàng hoàn chỉ ghi dòng cho chai đạt | Returns | `InspectionPostsGoodUnitsOnlyTest` |
| 11 | Tồn cuối báo cáo = `stockOf` | Reporting | `ReportClosingEqualsLiveStockTest` |
| 12 | Không giá trị session/Livewire là object PHP | Presentation | `NoObjectInSessionOrLivewireStateTest` + A19 |

### 18.3 Kịch bản E2E (`docs/requirements/E2E-SCENARIO.md`)

| Bước E2E | Phủ bởi |
|---|---|
| 08:45 skill gửi 2 gói P1; gửi lại bị từ chối | `ReceiveSkillPayload` + API (P1), `IdempotentIngestTest` |
| 09:05 dán mã (trùng, sai) | `PreviewPastedCodes`, `RegisterTrackingCodes` |
| 09:20 xác nhận P1 (133 chai) | `ConfirmPrintSession`; `E2eScenarioDayTest` |
| 09:30 bổ sung quà/bù/hỏa tốc `HT3011001` | `AddSupplementAfterConfirmation` |
| 10:00 chuyển khu D→A 24 chai | `PostAreaTransfer` |
| 14:10/14:30 phiên P2 | `ReceiveSkillPayload`, `ConfirmPrintSession` |
| 16:30 quét bàn giao 104/104 | `ShipmentHandover::scan` |
| 16:45 kiện về, kiểm (chỉ chai đạt) | `ReceiveReturnedParcels`, `InspectParcels` |
| 17:40 nạp `salework_2026-11-30_lech.xlsx` | `UploadReconciliationFile` + `SafeXlsxReader` (P1) |
| 17:50 lý do + sửa theo Excel | `ExplainMismatch`, `CorrectSlipFromExcel` |
| 18:00 chốt ngày | `CloseDay` |
| 18:30 đến 19:50 đợt kiểm, đếm mù, chênh +3/−2/−1, đếm lại, đề xuất, tự duyệt bị chặn, `admin2` duyệt, chốt đợt, báo cáo, lịch sử | `StockTake`, `Ledger`, `Reporting`, `Audit` |

---

## 19. Cấu hình `config/sf.php` (WP-00 sở hữu; `env()` chỉ ở đây)

| Khoá | Mặc định | Ghi chú |
|---|---|---|
| `demo.enabled` | `false` (`SF_DEMO_ENABLED`) | nhãn "Dữ liệu mẫu", công cụ demo, `DemoClock`; bật ở production thì app **từ chối khởi động** |
| `demo.user_switcher` | `false` | chuyển người dùng không mật khẩu; chỉ khi `demo.enabled` |
| `demo.world` | `spec27` | `spec27` \| `e2e30` |
| `demo.profile` | `friday` | `friday` \| `spec` (đợt 25/11) |
| `demo.password` | `null` (`SF_DEMO_PASSWORD`) | không viết cứng trong seeder |
| `demo.admin_totp_secret` | `null` (`SF_DEMO_ADMIN_TOTP_SECRET`) | |
| `demo.step_up_grace_minutes` | `30` | ép về `0` ngoài demo |
| `legacy_ui` | `true` | bật màn nháp cũ trong giai đoạn bóc dần; WP cuối đặt `false` rồi xoá |
| `security.require_2fa_roles` | `['admin']` | |
| `security.require_2fa_all` | `false` | production nên `true` |
| `security.step_up_minutes` | `10` | |
| `security.idle_minutes` | `['admin' => 30, 'warehouse_staff' => 60]` | |
| `security.absolute_session_hours` | `12` | |
| `security.password_min_length` | `12` | |
| `security.password_history` | `5` | |
| `security.lockout_base_minutes` | `15` | |
| `security.csp_mode` | `report_only` | `enforce` sau demo |
| `import.max_bytes` | `5242880` | 5 MB |
| `import.max_rows` | `5000` | |
| `import.reader` | `canned` | `canned` (demo) \| `xlsx` (thật) |
| `pagination.max_per_page` | `100` | |
| `audit.checkpoint_every_minutes` | `60` | |
| `four_eyes.reopen_day` | `false` | bật ở production nếu chị khách muốn |

---

## 20. Giả định, điều còn mở và việc ngoài phạm vi

### 20.1 Giả định mặc định (SPEC liệt kê, giữ nguyên) và giả định bổ sung của hợp đồng này

| # | Giả định | Nơi cô lập để dễ đổi |
|---|---|---|
| A-01 | Chuỗi trạng thái vận đơn `Đã in → Đã bàn giao → Đang hoàn → Đã nhận hoàn → Đã kiểm` (SPEC 9) | `ShipmentTransitionPolicy` |
| A-02 | Kem ủ + Oil = `ku+oil`; Combo 3 Yoneya chưa rõ nên không tách (SPEC 15) | dữ liệu combo (`confirmed`) |
| A-03 | Cốc `tru_ton=true`, không vào thống kê ngày (SPEC 16) | hai cờ sản phẩm |
| A-04 | Mapping lý do bổ sung → loại sổ (SPEC 4) | `SupplementReasonMapper` (một bảng) |
| A-05 | Chỉ chai **đạt** cộng kho khi kiểm hoàn (SPEC 10) | `InspectionPolicy` |
| A-06 | Đợt 25/11 demo mặc định `friday` (D-17) | `sf.demo.profile` |
| A-07 | Dòng sổ do kiểm hàng hoàn có `business_date = hôm nay`; nếu hôm nay đã chốt, NV bị từ chối và nhờ Admin mở khoá | `InspectParcelsCommand::businessDate` |
| A-08 | Bàn giao/báo hoàn/nhận kiện không bị khoá ngày in (D-24) | `#[NotDateBound]` |
| A-09 | Huỷ xác nhận đảo cả hàng bổ sung đã ghi của phiên (D-16) | `UndoSessionConfirmationHandler` |
| A-10 | 2FA bắt buộc cho Admin; NV tuỳ chọn ở demo, bắt buộc bằng cấu hình ở production | `identity_roles.require_two_factor`, `sf.security.require_2fa_all` |
| A-11 | Admin đặt lại mật khẩu (không email); phiên nhàn rỗi 30/60 phút | `sf.security.*` |
| A-12 | Hồ sơ trả hàng hạn mặc định +3 ngày, cảnh báo dưới 48 giờ | `CaseDeadlineCalculator` |
| A-13 | "SHOPEE EX" của skill = đơn vị `spx` | bí danh trong `catalog_carriers.aliases` |
| A-14 | Tệp xlsx demo dùng bộ đọc dựng sẵn (SPEC 8); bộ đọc thật bật bằng `sf.import.reader=xlsx` | `SpreadsheetReader` binding |

### 20.2 Câu hỏi mở cho chủ dự án (không chặn thiết kế; cần trả lời trước thứ Ba 01/12)
1. D-17: giữ `friday` (E, F trống để sếp thử đếm) làm mặc định, hay `spec`? 2. Bắt buộc 2FA cho NV ở production? 3. Chị khách có muốn `four_eyes.reopen_day` (cần Admin thứ hai xác nhận mở khoá)? 4. Nơi neo băm ngoài máy (email chủ tiệm, kho object, máy khác) và thời hạn giữ audit/IP bảo mật? 5. Quy trình go-live: ai chốt giờ cắt và mốc tồn đầu tiên (`EstablishBaseline`)? 6. Tab `CASE TRẢ HÀNG HOÀN TIỀN` của sheet gốc có tên khách: xác nhận **không nhập**. 7. Máy chủ PostgreSQL production ở đâu, ai giữ sao lưu?

### 20.3 Ngoài phạm vi trước 04/12 (đã thiết kế chỗ cắm)
Outbox + worker; chuỗi băm sổ kho + neo ngoài; phân vùng audit PG; đọc xlsx thật chạy mặc định (WP-F4 vẫn cố gắng trước thứ Sáu nhưng không chặn demo); API skill + token (WP-F3, P1); CSP chế độ chặn; offline/QR thùng; mốc đếm 9h/13h.

*Hết CONTRACT.md.*

