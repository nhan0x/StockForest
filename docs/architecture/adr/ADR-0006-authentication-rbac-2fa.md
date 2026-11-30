# ADR-0006: Xác thực, RBAC một vai trò, 2FA bằng Filament, step-up, bộ chuyển người dùng chỉ ở demo

- Trạng thái: Chấp nhận (30/11/2026); liên quan D-06, D-07, D-19, D-20; mục 6.1, 9, 13

## Bối cảnh
Bản nháp không có đăng nhập; bộ chuyển 4 người dùng và khoá `vai_tro` trong session. Khách đòi bảo mật mạnh. Filament 5.12 có sẵn `Panel::multiFactorAuthentication()`, `AppAuthentication::recoverable()` (đã xác minh trong `vendor/filament/filament/src/Panel/Concerns/HasAuth.php`, `Auth/MultiFactor/App`) và `pragmarx/google2fa` có trong vendor; `spatie/laravel-permission` không có và không được cài (luật: không composer).

## Quyết định
1. **Đăng nhập thật** (username + mật khẩu argon2id ≥ 12 ký tự, lịch sử 5, danh sách mật khẩu thông dụng nhúng sẵn), throttle 5/phút theo (username, IP), khoá luỹ tiến 15 phút đến 24 giờ, thông báo lỗi chung, `regenerate` phiên, không "ghi nhớ đăng nhập", không đặt lại qua email (Admin đặt lại, buộc đổi).
2. **2FA TOTP + 8 mã khôi phục** dùng cơ chế Filament; `UserRecord` là adapter mỏng, mọi ghi 2FA uỷ quyền sang command (có audit). Admin **bắt buộc** (`identity_roles.require_two_factor`); NV tuỳ chọn, bắt buộc bằng cấu hình ở production. Spike 1 giờ đầu WP-I1; dự phòng: trang thử thách TOTP tự viết (`TotpVerifier`).
3. **RBAC tự viết nhỏ**: một vai trò mỗi người (D-06); quyền là enum mỗi module (D-07), 43 khoá ở bảng CONTRACT mục 9; vai `admin` được cấp **tường minh** bằng `sf:permissions:sync`, không có "is_admin" ngầm. "Tự duyệt" và "sửa đè sổ" là **bất biến**, không phải quyền.
4. **Cưỡng chế sáu lớp**, lớp chính ở pipeline bus; UI dùng cùng `Authorizer::can`.
5. **Step-up** 10 phút cho thao tác nhạy cảm (huỷ xác nhận, mở khoá ngày, duyệt điều chỉnh, chốt đợt kiểm, lập mốc, đổi quyền/vai, đặt lại thông tin xác thực, xuất audit, reset demo).
6. **Bộ chuyển người dùng** (SPEC 1) chỉ khi `sf.demo.enabled` và `APP_ENV≠production`; là command `SwitchDemoUser` có audit `security`; coi như vừa xác thực trong `step_up_grace_minutes` (mặc định 30, ép 0 ngoài demo). `ProductionSafetyGuard` từ chối khởi động nếu cấu hình demo lọt production. Mật khẩu demo từ `SF_DEMO_PASSWORD`, không nằm trong repo.
7. Phiên: nhàn rỗi 60 phút (NV) / 30 phút (Admin), tuyệt đối 12 giờ, cookie `Secure`, `HttpOnly`, `SameSite=Lax`.

## Hệ quả
- Tốt: đáp ứng "bảo mật mạnh" mà không cần gói mới; một nguồn quyền duy nhất cho UI, bus, ma trận.
- Chi phí: friction khi demo (đăng nhập thật, step-up): giảm bằng bộ chuyển và `step_up_grace_minutes`; kịch bản demo có phần "đăng nhập thật + 2FA" trình diễn riêng.
- Rủi ro: API MFA Filament chưa chạy thử trong repo này (R4 của đề xuất); đã có phương án dự phòng.

## Phương án đã loại
- Nhiều vai mỗi người ngay từ v1: dư với SPEC; có thể thêm bảng nối sau mà không đổi `Permission`.
- Enum quyền duy nhất ở kernel (security): một tệp dễ rà nhưng là điểm xung đột cho agent song song; thay bằng enum mỗi module + **bảng chuẩn một nơi** trong CONTRACT và test A24 buộc khớp.
