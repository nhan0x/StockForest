# StockForest: Bản đồ module (MODULE-MAP)

Tài liệu ngắn cho người mới. Chi tiết ràng buộc ở [`CONTRACT.md`](CONTRACT.md). Lý do quyết định ở [`adr/`](adr/). Gói việc ở [`WORK-PACKAGES.md`](WORK-PACKAGES.md).

## 1. Bức tranh một dòng

StockForest là **modular monolith** Laravel 13 + Filament 5: một CSDL (SQLite khi dev, PostgreSQL 16 khi production), một panel Filament, **chín module** theo DDD. Màn hình chỉ gọi use case; sổ kho chỉ thêm; mọi thay đổi để lại vết; ngày chốt thì khoá; đếm kho là đếm mù.

## 2. Đồ thị phụ thuộc (mũi tên = "được dùng Contracts của")

```mermaid
graph BT
  SK[SharedKernel<br/>L0: kiểu, cổng, bus, đồng hồ]
  ID[Identity L1<br/>tài khoản, vai trò, 2FA]
  AU[Audit L1<br/>nhật ký chuỗi băm, sức khoẻ]
  CA[Catalog L1<br/>sản phẩm, combo, khu, đơn vị VC]
  LE[Ledger L2<br/>sổ kho chỉ-thêm, mốc, đề xuất]
  FU[Fulfillment L3<br/>phiên in, vận đơn, đối chiếu, CHỐT NGÀY]
  RE[Returns L4<br/>kiện hoàn, kiểm hàng, hồ sơ]
  ST[StockTake L4<br/>đợt kiểm, đếm mù, chênh]
  RP[Reporting L5<br/>Hôm nay, báo cáo tháng]
  ID --> SK
  AU --> SK
  CA --> SK
  LE --> CA
  LE --> ID
  FU --> LE
  FU --> CA
  FU --> ID
  RE --> FU
  RE --> LE
  ST --> FU
  ST --> LE
  RP --> RE
  RP --> ST
  RP --> FU
  RP --> LE
```

(Mọi module còn phụ thuộc `SharedKernel`; `Returns`, `StockTake`, `Reporting` còn dùng `Catalog` và `Identity`.) Không chu trình. Ngược chiều giải bằng **cổng ở SharedKernel**:

```
  Fulfillment ──cài──▶ BusinessDayLock ◀──dùng── bus + Ledger.LedgerWriter
  Audit       ──cài──▶ AuditRecorder   ◀──dùng── mọi module (cùng giao dịch)
  Identity    ──cài──▶ Authorizer      ◀──dùng── bus (mọi use case)
  StockTake   ──cài──▶ LedgerVisibilityPolicy ◀──dùng── Ledger (đếm mù)
  mọi module  ──cài──▶ TodayContributor / HealthCheck / IntegrityCheck ◀── Reporting / Audit
```

## 3. Mỗi module làm gì và sở hữu trang nào

| Module | Làm gì | Trang (slug) | Aggregate chính |
|---|---|---|---|
| `SharedKernel` | `ProductKey`, `BusinessDate`, `Reason`, `Actor`; `CommandBus`/`QueryBus` 12 bước; `Clock`/`DemoClock`; trigger chỉ-thêm; khung demo; thanh trên | thanh trên | (không) |
| `Identity` | đăng nhập, 2FA, step-up, vai trò, ma trận quyền, khoá tài khoản, token API | `tai-khoan`, đăng nhập, hồ sơ | `User`, `Role`, `ApiToken` |
| `Audit` | ai, lúc nào, đối tượng, trường, cũ, mới, lý do; chuỗi băm; sức khoẻ hệ thống | `lich-su`, `suc-khoe-he-thong` | `AuditEntry` |
| `Catalog` | sản phẩm (không xoá), combo (có combo chưa xác nhận), khu A..F, đơn vị vận chuyển (định dạng mã) | `san-pham` | `Product`, `Combo`, `WarehouseArea`, `Carrier` |
| `Ledger` | sổ kho chỉ-thêm, tồn tính từ mốc, chuyển khu hai đầu, đề xuất và duyệt (không tự duyệt) | `so-kho`, `duyet-dieu-chinh` | `LedgerEntry`, `StockBaseline`, `AdjustmentProposal` |
| `Fulfillment` | nhận phiên từ skill, xác nhận xuất (trừ kho), hàng bổ sung, vận đơn, bàn giao, đối chiếu Excel, **chốt/mở khoá ngày** | `phien-in-don`, `van-don`, `doi-chieu-salework` | `PrintSession`, `SupplementaryExport`, `Shipment`, `BusinessDay`, `DayReconciliation` |
| `Returns` | quét kiện về, kiểm hàng (chỉ chai đạt cộng kho), hồ sơ trả hàng | `hang-hoan` | `ReturnParcel`, `Inspection`, `ComplaintCase` |
| `StockTake` | mở đợt, đếm mù từng khu, đếm lại, ra/vào, bảng chênh, điều kiện chốt thật | `dem-kho`, `bang-chenh` | `StockTakeRound` |
| `Reporting` | "Hôm nay" (việc cần làm), báo cáo tháng, CSV; **không lưu số nào** | `hom-nay`, `bao-cao-thang` | (không) |

## 4. Một lát cắt dọc: "Xác nhận phiếu xuất P1" (đường găng)

```
Trang Phiên in đơn ──ConfirmPrintSessionCommand──▶ CommandBus
   1 RequestContext → 2 Authentication → 3 Authorization (fulfillment.sessions.confirm)
   → 4 StepUp (không) → 6 Idempotency → 7 Transaction BEGIN
   → 8 BusinessDayLock.admit(27/11)         [Fulfillment cài, ngày mở?]
   → 9 ConfirmPrintSessionHandler:
        PrintSession.confirm()              [máy trạng thái, phiên bản]
        LedgerPosting.post(print_session/2711-P1, 9 dòng, −122)   [Ledger, cùng giao dịch]
            └ LedgerWriter: admit lần nữa, UNIQUE(nguồn) chặn ghi hai lần
        AuditRecorder.record(confirm_export …)  [cùng giao dịch]
   → 10 gom sự kiện → 11 AuditCompleteness → COMMIT
   → sau commit: PrintSessionConfirmed ──▶ (Reporting làm mới khi đọc)
Kết quả: tồn đổi đúng −122; bấm lần hai: trạng thái + khoá nguồn từ chối.
```

## 5. Bốn rào chắn "không thể quên"

| Rào chắn | Ở đâu | Cưỡng chế bằng |
|---|---|---|
| Quyền | bước 3 của bus; thiếu thuộc tính quyền là **từ chối** | A09, A24 |
| Khoá ngày | bước 8 của bus **và** `LedgerWriter` | A11, `LockedDayRefusesEveryWriteTest` |
| Audit cùng giao dịch | bước 11 (thiếu thì rollback, mọi môi trường) | A09, `EveryMutatingCommandAuditsTest` |
| Sổ chỉ-thêm | kiểu, repository, Eloquent guard, trigger, grant, đối soát | A07, `LedgerAppendOnlyIntegrationTest` |

## 6. Cây thư mục rút gọn của một module

```
app/Modules/Ledger/
  Contracts/                    ← mặt công khai duy nhất (đóng băng)
  Domain/{Entry,Baseline,Proposal}/         ← thuần PHP, không Laravel
  Application/{Entry,Baseline,Proposal}/    ← XCommand + XHandler, XQuery + XQueryHandler, Port/
  Infrastructure/{Persistence,Acl,Contract,Bindings}/   ← Eloquent *Record, repository, SQL reader
  Presentation/Filament/Pages/  ← LedgerPage, AdjustmentApprovalPage (chỉ gọi bus)
  Database/{Migrations,Seeders}/  Resources/{lang/vi,views}/  Testing/
```

## 7. Đọc tiếp theo vai
- Người làm một module: `CONTRACT.md` mục 4, 5, và mục 6 của module đó; mục 8 (bảng); mục 9 (quyền); `WORK-PACKAGES.md` gói của mình.
- Người làm giao diện: mục 12 (Filament), `docs/architecture/testids.md`.
- Người rà bảo mật: mục 13, 15.5, 16; ADR-0004, 0006, 0009.
- Người chuẩn bị demo: mục 14, `docs/DEMO.md`.
