# CI/CD và deploy StockForest

Web chạy trên VPS `14.225.207.161`, thư mục `/opt/stockforest`, gồm 4 container (app, nginx, postgres, redis) với tổng trần RAM 576 MB.

## CI: tự chạy, không đụng tới VPS

File `.github/workflows/ci.yml` chạy trên máy của GitHub mỗi khi mở hoặc cập nhật PR vào `main`, và mỗi lần gộp vào `main`:

| Bước | Làm gì |
|---|---|
| Kiểu code (Pint) và composer | `pint --test`, `composer validate`; `composer audit` chỉ cảnh báo |
| Test (SQLite) | toàn bộ `php artisan test` |
| Test (PostgreSQL 18 + Redis) | chạy migration rồi toàn bộ test trên Postgres và Redis giống máy chủ |
| Build image và chạy thử cả cụm | build image production, dựng đủ 4 container như trên VPS, gọi `/health/ready` và `/admin/login` |

PR có dấu ✗ đỏ thì chưa gộp. Bấm vào dấu ✗ để xem bước nào lỗi.

## Deploy: bấm nút trên GitHub

File `.github/workflows/deploy.yml`. Không tự chạy khi gộp PR, chỉ chạy khi bấm nút, để web không khởi động lại giữa lúc đang in đơn.

1. Mở <https://github.com/nhan0x/StockForest/actions/workflows/deploy.yml>.
2. Bấm **Run workflow**, để nhánh **main**, bấm **Run workflow** màu xanh.
3. Chờ khoảng 8–12 phút. Thứ tự: chạy lại CI → build image trên GitHub, đẩy lên GHCR → SSH vào VPS tải image, cập nhật file cấu hình, khởi động lại, kiểm tra `/health/ready`.
4. Xong khi cả 4 ô (Chỉ deploy từ main, CI, Build, Triển khai lên VPS) đều có dấu ✓ xanh. Mở web, bấm `Cmd + Shift + R`.

Web chỉ gián đoạn ở bước cuối, thường dưới 1 phút. Nên deploy lúc không in đơn.

Nếu bản mới không trả lời `/health/ready` sau 120 giây, workflow tự quay về image cũ, web vẫn chạy bản cũ, và lần chạy báo ✗ đỏ kèm log.

CSS/JS/font của Filament (`src/public/{css,js,fonts}/filament`) không nằm trong git. Image tự sinh chúng lúc build; bước triển khai chạy `scripts/chep-tai-nguyen-filament.sh` để chép từ image ra thư mục `src/public` mà nginx phục vụ. CI cũng kiểm tra mọi file CSS/JS trên trang đăng nhập phải trả về 200.

### Quay lại bản trước

Mở danh sách lần chạy Deploy, chọn lần **cũ** đã thành công (✓), bấm **Re-run all jobs**. Lần chạy lại dùng đúng commit của lần đó.

Lưu ý: nếu bản mới đã thêm migration (đổi bảng dữ liệu), quay lại bản cũ không gỡ migration. Hỏi người viết code trước khi quay lại trong trường hợp này.

## Cài đặt một lần (trước lần deploy đầu tiên)

Làm trên máy Mac đã SSH được vào VPS. Mỗi lệnh chạy riêng.

**1. Tạo khoá SSH riêng cho GitHub Actions** (không dùng khoá cá nhân):

```bash
ssh-keygen -t ed25519 -N "" -C "github-actions-deploy@stockforest" -f ~/.ssh/stockforest_deploy
```

**2. Cho khoá đó vào VPS.** Phải có `-f`: nếu không, khi máy Mac đã SSH được bằng khoá khác (ví dụ `~/.ssh/config` có `IdentityFile ~/.ssh/id_ed25519`), `ssh-copy-id` báo nhầm "already exist" và bỏ qua khoá mới.

```bash
ssh-copy-id -f -i ~/.ssh/stockforest_deploy.pub root@14.225.207.161
```

Kiểm tra chỉ bằng khoá mới, phải in ra `OK`:

```bash
ssh -F /dev/null -i ~/.ssh/stockforest_deploy -o IdentitiesOnly=yes -o IdentityAgent=none root@14.225.207.161 echo OK
```

**3. Tạo môi trường `production` trên GitHub:**

```bash
gh api -X PUT repos/nhan0x/StockForest/environments/production
```

**4. Biến địa chỉ máy chủ:**

```bash
gh variable set DEPLOY_HOST --env production --repo nhan0x/StockForest --body 14.225.207.161
```

```bash
gh variable set DEPLOY_USER --env production --repo nhan0x/StockForest --body root
```

Tuỳ chọn: `DEPLOY_PORT` (mặc định 22), `DEPLOY_PATH` (mặc định `/opt/stockforest`).

**5. Secret khoá SSH:**

```bash
gh secret set DEPLOY_SSH_KEY --env production --repo nhan0x/StockForest < ~/.ssh/stockforest_deploy
```

**6. Secret dấu vân tay máy chủ**, lấy từ máy Mac đã tin máy chủ này, để GitHub không bị lừa kết nối nhầm máy:

```bash
ssh-keygen -F 14.225.207.161 | grep -v '^#' | gh secret set DEPLOY_KNOWN_HOSTS --env production --repo nhan0x/StockForest
```

**7. Kiểm tra** trong GitHub → Settings → Environments → production: có 2 secret và 2 biến.

Sau khi deploy thử thành công, có thể xoá khoá riêng trên máy (GitHub đã giữ bản của nó): `rm ~/.ssh/stockforest_deploy`. Muốn thu hồi quyền của GitHub thì xoá dòng `github-actions-deploy@stockforest` trong `/root/.ssh/authorized_keys` trên VPS.

**Tuỳ chọn, nên làm:** GitHub → Settings → Branches → Add rule cho `main` → bật *Require status checks to pass* và chọn 4 bước CI ở bảng trên. Khi đó PR chưa xanh thì không bấm gộp được.

## Những thứ deploy KHÔNG đổi

- File `/opt/stockforest/.env` trên VPS (mật khẩu, `APP_KEY`, token bot in đơn) giữ nguyên. Muốn đổi thì SSH vào VPS sửa, rồi chạy Deploy lại.
- Dữ liệu Postgres và Redis nằm trong volume Docker, không bị xoá.

## Lỗi thường gặp

| Lần chạy báo | Nghĩa là | Làm gì |
|---|---|---|
| Môi trường production còn thiếu … | Chưa cài secret/biến | Làm phần "Cài đặt một lần" |
| `Permission denied (publickey)` | VPS chưa có khoá của GitHub | Làm lại bước 2 |
| `Host key verification failed` | Dấu vân tay máy chủ sai hoặc VPS cài lại | Làm lại bước 6 |
| Thiếu `/opt/stockforest/.env` | VPS chưa từng deploy | Deploy lần đầu bằng script dự phòng |
| Bản mới không trả lời `/health/ready` | App mới không lên; đã tự quay về bản cũ | Xem log trong bước "Khởi động bản mới và kiểm tra" |
| Web hiện chữ trơn, không có màu/khung, load chậm | CSS/JS Filament trả 404 | Chạy Deploy lại; bước triển khai sẽ chép lại tài nguyên từ image |

## Dự phòng: deploy từ máy Mac

Khi GitHub Actions không chạy được, dùng `scripts/deploy-vps.sh`. Script build image ngay trên VPS nên VPS tốn RAM lúc build. Chạy từ một bản clone sạch của `main`; script tự dừng nếu thư mục có file sửa dở hoặc không đúng `origin/main`.

```bash
git clone https://github.com/nhan0x/StockForest.git ~/Documents/StockForest/deploy-main
```

```bash
cd ~/Documents/StockForest/deploy-main && git pull && VPS_HOST=14.225.207.161 VPS_USER=root bash scripts/deploy-vps.sh
```

Script giữ nguyên `.env` trên VPS. Chỉ khi VPS chưa có `.env` thì nó chép `.env.production` ở máy lên. Thêm `UPDATE_ENV=1` nếu thật sự muốn ghi đè.
