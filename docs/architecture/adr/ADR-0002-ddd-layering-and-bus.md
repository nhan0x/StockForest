# ADR-0002: Phân tầng DDD, Contracts công khai, bus nhỏ với pipeline cố định, không outbox

- Trạng thái: Chấp nhận (30/11/2026); liên quan D-05, D-09, D-10, D-11, D-12

## Bối cảnh
`ddd-purist` đề xuất miền thuần tuyệt đối, bus 9 middleware và outbox; `laravel-pragmatist` đề xuất lớp nền `CommandHandler` và không outbox; `security-integrity` đề xuất `UseCaseBus` 11 bước fail-closed. Cần cân bằng tính đúng đắn, tốc độ làm trong 4 ngày và an toàn cho agent song song.

## Quyết định
1. Mỗi module có năm vùng: `Contracts` (công khai duy nhất), `Domain`, `Application`, `Infrastructure`, `Presentation`, chia theo slice (aggregate/tính năng).
2. `Domain` và `Contracts` **thuần PHP** (không Illuminate, Filament, Livewire, Carbon). `Application` cấm Eloquent, DB, Facade, Filament, Livewire, Carbon nhưng được dùng `Illuminate\Support\Collection/Arr/Str`. Thời gian chỉ qua `Clock`.
3. Module khác chỉ được biết `Contracts`, và chỉ trong `Infrastructure\Acl`, `Infrastructure\Contract` hoặc `Presentation`.
4. **Một `CommandBus`/`QueryBus` nội bộ** với pipeline cố định 12 bước (xác thực, quyền, step-up, idempotency, giao dịch, khoá ngày, handler, gom sự kiện, kiểm audit, commit). Handler là lớp `final` với `__invoke`, **không có lớp nền**. Thiếu thuộc tính quyền thì từ chối (fail-closed); thiếu audit thì rollback ở mọi môi trường.
5. Nhất quán mạnh qua `Contracts` đồng bộ trong **cùng giao dịch**. Sự kiện miền phát **sau commit**, người nghe đồng bộ và idempotent. **Không outbox** trong v1.
6. Không nhúng Livewire chéo module; trang gọi Contracts có kiểu (tab "Quét bàn giao" của Returns gọi `ShipmentHandover`).

## Hệ quả
- Handler thuần, dễ test bằng bản giả `InMemory*`; pipeline làm việc cắt ngang nên agent không thể quên quyền, khoá ngày, audit.
- Chi phí: nhiều lớp (Record, Mapper, Reader) hơn kiểu Laravel thường; giảm bằng mẫu bắt buộc ở CONTRACT mục 5 để mọi module giống nhau.
- Rủi ro: nếu trễ, được nới L02 (cho `Collection` đã có) hoặc gộp `Query` thành lớp đọc SQL; **không bao giờ nới** L01, L05, L11.
- Outbox, hàng đợi bất đồng bộ và worker là việc sau 04/12; chỗ cắm sẵn là `DomainEventDispatcher`.

## Phương án đã loại
- Miền cấm tuyệt đối cả `Application` khỏi Collection: tốn công không đổi giá trị.
- Lớp nền `CommandHandler` template: dễ bị bỏ qua hoặc lệch giữa module.
- Event sourcing, CQRS tách CSDL, bus bên thứ ba: ngoài nhu cầu.
