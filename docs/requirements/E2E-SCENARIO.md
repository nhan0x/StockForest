# Kịch bản kiểm thử trọn một ngày làm việc (E2E)

Ngày nghiệp vụ mô phỏng: **thứ Hai 30/11/2026**. Mọi số liệu là **dữ liệu bịa, cố định**, không có thông tin khách hàng.
Dữ liệu nằm trong [`e2e/scenario/day.py`](../../e2e/scenario/day.py); các tệp đầu vào sinh bằng `python e2e/gen_fixtures.py`
vào `e2e/fixtures/`. Bộ test tự kiểm tra: `python -m pytest e2e/tests/test_scenario_selfcheck.py` (24 test, không cần web).

Kịch bản này dùng để: (1) chạy Selenium kiểm tra toàn bộ luồng, (2) làm kịch bản demo cho sếp thứ Sáu,
(3) làm dữ liệu mẫu của lệnh nạp demo (`demo:seed`) của backend thật.

## 1. Trạng thái lúc 08:30

- Người dùng: `admin`, `admin2` (Admin); `nvkho1`, `nvkho2` (Nhân viên kho).
- Danh mục: 14 sản phẩm (kèm mã Salework), 4 combo, 6 khu A–F, hãng vận chuyển SHOPEE EX, J&T, BEST, GHN, hoả tốc, ngoài sàn.
- Tồn đầu ngày (sổ kho): Ủ 50ml 1.260, Ủ 30ml 2.480, Ủ 10ml 640, Xịt 120ml 530, Xịt 40ml 930, Gội FH 330ml 1.104,
  Gội FH 100ml 1.830, Xả FH 100ml 1.020, Dầu dưỡng 716, Gội Yoneya 312, Xả Yoneya 340, Kem ủ 2.150, Mineoki 96, Xả FH 330ml 0.
- Chưa có phiên in đơn, mã vận đơn, đợt kiểm nào của ngày 30/11.

## 2. Dòng thời gian và kết quả mong đợi

| Giờ | Ai | Việc | Kết quả mong đợi |
|---|---|---|---|
| 08:45 | Skill in đơn | Gửi 2 gói cho **phiên 3011-P1**: Shopee (2 phiếu, 23 đơn, 23 mã SHOPEE EX), TikTok (2 phiếu, 53 đơn, 41 mã J&T + 12 mã BEST) | Một phiên P1 chờ xác nhận. Thống kê ngày: 4 phiếu, 76 đơn, 133 chai (Shopee 36, TikTok 97). Tab Vận đơn có đúng 76 mã, mỗi mã trạng thái "Đã in". Gửi lại cùng gói bị từ chối (trùng phiếu, trùng mã) |
| 09:05 | Kho (`nvkho1`) | Dán thêm một khối mã (có 1 mã trùng, 1 mã sai định dạng) | App báo rõ mã mới / trùng / sai, chỉ lưu mã hợp lệ |
| 09:20 | `nvkho1` | Xác nhận phiếu xuất P1 | Sổ kho ghi các dòng "Xuất đơn" tổng 133 chai; tồn trừ tương ứng; xác nhận lần hai không làm được |
| 09:30 | `nvkho1` | Thêm hàng bổ sung: quà không hiện (Gội 100 ×1, Xả 100 ×1), bù hàng (Ủ 30 ×1), hoả tốc (Ủ 50 ×1, mã `HT3011001`) | 4 dòng sổ đúng loại; mã hoả tốc xuất hiện ở Vận đơn |
| 10:00 | `nvkho2` | Chuyển 24 chai Ủ 50ml từ khu D sang khu A | Một lần nhập, sổ sinh 2 dòng (ra D, vào A); tổng tồn không đổi |
| 14:10 | Skill | Gửi **phiên 3011-P2**: Shopee (1 phiếu, 11 đơn, 11 mã), TikTok (1 phiếu, 17 đơn, 13 J&T + 4 BEST) | Phiên P2 riêng; thống kê P2: 28 đơn, 47 chai. Tổng ngày 104 đơn, 180 chai |
| 14:30 | `nvkho2` | Xác nhận phiếu xuất P2 | Thêm 47 chai "Xuất đơn" |
| 16:30 | `nvkho1` | Quét bàn giao toàn bộ mã cho hãng | 104/104 mã "Đã bàn giao" (và hoả tốc) |
| 16:45 | `nvkho2` | Kiện về: 3 kiện (bom J&T, khách trả SPX, huỷ BEST); kiểm hàng | Chỉ chai **đạt** cộng kho: Ủ 50 +1, Gội 100 +1, Ủ 30 +1 (1 chai bể không cộng), Xịt 40 +2. Mã chuyển "Đã kiểm". Hồ sơ trả hàng tự mở cho kiện có chai bể |
| 17:40 | `nvkho1` | Nạp file Excel Salework `salework_2026-11-30_lech.xlsx` | Chỉ tính phiếu "Xuất bán hàng" + HOÀN THÀNH; phiếu "Nhập hàng hoàn" vào hàng chờ hoàn; phiếu "ĐANG XỬ LÝ" bị bỏ qua. Ba chỗ lệch: Ủ 30ml phiếu `EX301100102` (skill 3, Excel 4), phiếu `EX301100202` có ở skill nhưng không có trong Excel, phiếu `EX301109999` có ở Excel nhưng skill bỏ sót. Số đơn khớp mã vận đơn: Shopee 34/34, TikTok 70/70 |
| 17:50 | `nvkho1` | Ghi lý do cho từng chỗ lệch; Admin bấm "Sửa theo file Excel" cho phiếu lệch số lượng | Có lịch sử ai/lúc nào/vì sao; số liệu đổi theo Excel và để lại dòng điều chỉnh |
| 18:00 | `admin` | Chốt ngày 30/11 | Sau chốt, mọi ghi vào ngày này đều bị từ chối với nhân viên; Admin phải kèm lý do; mở khoá chỉ Admin |
| 18:30 | `admin` | Mở đợt kiểm (khu A–F) | Mốc tồn sổ được chụp; đợt kiểm duy nhất đang mở |
| 18:40–19:10 | `nvkho1`, `nvkho2` | Đếm mù theo khu (thùng × 48 + lẻ), nộp từng khu | Màn đếm không bao giờ hiện tồn sổ hay số của người khác |
| 19:15 | `admin` | Xem bảng chênh | **Ủ 30ml DƯ 3** (khu F), **Gội FH 330ml THIẾU 2** (khu A), **Dầu dưỡng THIẾU 1** (khu D), các sản phẩm khác = 0 |
| 19:20 | `admin` | Yêu cầu đếm lại Ủ 30ml khu F; nhân viên đếm lại và nộp | Số lần đếm lại lưu thêm, không ghi đè; bảng chênh cập nhật theo lần đếm lại |
| 19:30 | `nvkho1` | Đề xuất điều chỉnh cho 3 chỗ chênh | Đề xuất ở trạng thái chờ duyệt, tồn chưa đổi |
| 19:35 | `nvkho1` | Thử tự duyệt đề xuất của mình | Bị từ chối (không tự duyệt) |
| 19:40 | `admin2` | Duyệt cả 3 đề xuất | Sổ kho thêm 3 dòng "Điều chỉnh"; tồn hiện tại = số thực đếm; bảng chênh của đợt đã chốt vẫn giữ ảnh chụp ban đầu |
| 19:45 | `admin` | Chốt đợt kiểm | Chỉ chốt được khi mọi khu đã nộp, không còn phiếu xuất nháp, không còn chuyển khu thiếu một đầu |
| 19:50 | `admin` | Xem Báo cáo tháng và Lịch sử sửa | Xuất theo ngày 30/11 = 180 chai; nhập–xuất–tồn: tồn cuối = tồn hiện tại; lịch sử có đủ mọi thao tác ở trên |

## 3. Số liệu cần khớp cuối ngày

Bán (theo phiếu): Ủ 50ml 45, Ủ 30ml 42, Ủ 10ml 7, Xịt 120ml 9, Xịt 40ml 18, Gội FH 330ml 20, Gội FH 100ml 19, Xả FH 100ml 16, Dầu dưỡng 4 (tổng 180).

Tồn sổ cuối ngày trước khi kiểm (đã tính bổ sung và hàng hoàn đạt):

| Sản phẩm | Tồn sổ | Thực đếm | Chênh |
|---|---:|---:|---:|
| Ủ 50ml | 1.215 | 1.215 | 0 |
| Ủ 30ml | 2.438 | 2.441 | **+3** |
| Ủ 10ml | 633 | 633 | 0 |
| Xịt 120ml | 521 | 521 | 0 |
| Xịt 40ml | 914 | 914 | 0 |
| Gội FH 330ml | 1.084 | 1.082 | **−2** |
| Gội FH 100ml | 1.811 | 1.811 | 0 |
| Xả FH 100ml | 1.003 | 1.003 | 0 |
| Dầu dưỡng | 712 | 711 | **−1** |
| Gội / Xả Yoneya, Kem ủ, Mineoki | 312 / 340 / 2.150 / 96 | giống sổ | 0 |

Số thực đếm theo từng khu: hàm `thuc_dem_theo_khu()` trong `day.py`.

## 4. Yêu cầu đối với backend thật (rút ra từ kịch bản)

1. **API cho skill**: `POST /api/v1/skill/phien` có xác thực bằng token riêng (lưu băm, quyền hẹp, thu hồi được, giới hạn tốc độ),
   nhận đúng khuôn JSON trong `e2e/fixtures/skill_*.json`; idempotent theo mã phiếu và mã vận đơn; trả lỗi tiếng Việt.
2. **Nạp Excel Salework thật**: đọc tệp `.xlsx` theo cột `Mã phiếu, Loại, Trạng thái, Sản phẩm, Số lượng, Người xử lý, Ngày cập nhật, Mô tả`;
   kiểm tra loại tệp, kích thước, số dòng; chống nạp trùng; không tin tên tệp. Không còn "kết quả dựng sẵn".
3. **Đồng hồ nghiệp vụ** có thể ghi đè ở môi trường dev/test (không bao giờ ở production) để kịch bản chạy "lúc 08:45".
4. **Lệnh nạp demo** (`php artisan demo:seed`) dựng đúng trạng thái lúc 08:30 ở mục 1; một lệnh khác đưa về trạng thái bất kỳ mốc giờ trong bảng.
5. **Selenium chạy trên web thật** dùng đúng nhãn tiếng Việt trên giao diện; mọi nút/ô quan trọng có `data-testid` ổn định.
6. Bản phác thảo hiện tại (dữ liệu session) **chưa nối các màn Đơn hàng, Vận đơn, Đối chiếu, Sổ kho vào cùng một kho dữ liệu**,
   nên chưa chạy trọn kịch bản được; việc nối đó chính là phần backend thật.
