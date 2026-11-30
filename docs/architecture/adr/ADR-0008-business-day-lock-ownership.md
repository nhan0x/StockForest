# ADR-0008: Khoá ngày thuộc Fulfillment, cổng ở SharedKernel, cưỡng chế ở bus và LedgerWriter

- Trạng thái: Chấp nhận (30/11/2026); D-03, D-24; mục 10.5 `CONTRACT.md`

## Bối cảnh
SPEC 6: khoá ngày áp cho **mọi ghi liên quan ngày đó** (so sánh, lý do, xác nhận, bổ sung, huỷ, dán mã, ghi sổ lùi ngày); NV không bao giờ gỡ; Admin mở khoá cần lý do; ghi lùi sổ của Admin phải có lý do và gắn cờ "ghi sau chốt". Ba đề xuất đặt chủ sở hữu khác nhau (Fulfilment, Inventory, Orders); security thêm trigger đọc chéo bảng.

## Quyết định
- Aggregate `BusinessDay` (+ `DayLockEvent` chỉ-thêm) thuộc **`Fulfillment`**, vì điều kiện chốt (mọi phiên xác nhận, đối chiếu khớp hoặc đã giải thích, hết phiếu nháp, số đơn khớp mã) là nghiệp vụ đơn hàng.
- **Cổng `BusinessDayLock` ở SharedKernel**, `Fulfillment` cài (đảo phụ thuộc): `Ledger` kiểm khoá mà không biết Fulfillment.
- Cưỡng chế **hai lớp ở ứng dụng**: (1) bước 8 của bus cho mọi command `ConcernsBusinessDate` (danh sách bắt buộc ở 10.5, test A11); (2) `LedgerWriter` gọi `admit` cho mọi dòng ghi (phòng handler quên). **Không trigger DB đọc bảng module khác** (ADR-0005).
- Hai chế độ: `strict` (cả Admin bị chặn; phải mở khoá ngày) cho phiên/đối chiếu/vận đơn/bổ sung; `after-close` (Admin có `ledger.entries.post_after_close` + lý do, dòng gắn `posted_after_close`) cho ghi sổ tay/duyệt điều chỉnh.
- `admit` tuần tự hoá với `CloseDay` bằng cột `lock_version` (UPDATE có điều kiện `status='open'`), không cần khoá advisory.
- Chuyển trạng thái vận đơn (bàn giao, báo hoàn, nhận kiện) **không** gắn ngày in (D-24); kiểm hàng hoàn ghi sổ ngày **hôm nay** nên NV bị chặn nếu hôm nay đã chốt (giả định A-07, cần xác nhận).
- Chỉ `ReopenDayHandler` được ghi `status='open'` (test A06b).

## Hệ quả
- Tốt: một nơi sở hữu trạng thái khoá; Ledger độc lập; test sinh tự động "mọi command ngày-bound × {NV, Admin không lý do}".
- Chi phí: `admit` chạm một dòng ngày mỗi lệnh ghi (xếp hàng trên PG); giao dịch ngắn, ít người dùng nên chấp nhận.
- Việc mở: bật `four_eyes.reopen_day` ở production nếu chị khách muốn.
