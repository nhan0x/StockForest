# Chốt chức năng: tạm dừng ngày 28/11/2026 theo yêu cầu người dùng

## Yêu cầu
1. Làm đủ mọi màn trên web, chốt chức năng, bỏ hết giai đoạn, có dữ liệu mẫu (vẫn không backend).
2. Sau đó làm gọn giao diện cho dễ nhìn. Màn Đếm kho rất quan trọng: dễ dùng, tinh gọn
   (hướng đã nói với người dùng: mỗi sản phẩm một dòng Thùng · Lẻ · Tổng; tiến độ và nút nộp luôn trong tầm mắt; dùng tốt trên điện thoại).

## Đã xong
- Sao lưu bản trước khi sửa: _sao_luu/mockup_truoc_khi_chot_2711/
- Khảo sát: sheets.json (đề xuất màn hàng hoàn, báo cáo tháng), gaps.json (36 chỗ còn làm giả hoặc chưa nối).
- Đặc tả và các giả định đã chọn: SPEC.md (các agent đọc file này; đường dẫn trong workflow trỏ về thư mục tạm, cần đổi sang thư mục này).

## Bước 1 xong (29/11/2026): lớp dữ liệu chung chạy được
- Đã viết bù 4 file dữ liệu mẫu còn thiếu trong mockup/app/Support/Kho/Mau/: SoCaiMau, NhatKyMau, HoanHangMau, KiemKhoMau
  (KhoTam gọi tới chúng nhưng chưa có nên cả lớp chưa nạp được). Sổ kho mẫu: 326 dòng, tồn đầu tháng không âm.
- Đợt kiểm 25/11 đang mở với 6 khu đã nộp: số thực đếm và chênh khớp 100% phiếu giấy 25/11. Hai việc còn vướng để chốt:
  phiếu nháp PN001 (25/11 18:41) và lượt chuyển Xịt 40ml D sang A mới ghi một đầu.
- Hàng hoàn mẫu: 21 kiện (14 đã kiểm, 4 chờ kiểm, 3 chờ về), 8 hồ sơ. Mọi mã và hồ sơ là dữ liệu bịa.
- Chưa làm đợt kiểm cũ (chỉ có 1 đợt, 25/11). Chưa có lang/vi, chưa có API.md.
- mockup/tests/Feature/KhoTest.php: 14 test qua (xác nhận -122, khoá ngày, mã dán lưu lại, đếm mù, đếm lại, duyệt không đổi ảnh chụp,
  không tự duyệt, hàng hoàn chỉ cộng chai đạt, báo cáo kỳ = tồn hiện tại, không có object trong session...).
- Web vẫn chạy như bản sao lưu: chưa màn nào dùng lớp mới.

## Bước 2 xong (29/11/2026): màn "Hàng bom, huỷ, hoàn" (màn đầu tiên nối vào lớp Kho)
- mockup/app/Filament/Pages/HangHoan.php + Widgets/HangHoanSoLieu.php: 4 ô số liệu, 3 tab (Quét bàn giao, Kiện về, Hồ sơ trả hàng),
  quét/dán mã, báo đang hoàn, kiểm hàng (một hoặc gộp nhiều kiện), đổi loại, huỷ dòng, tạo/sửa/chuyển bước hồ sơ (chỉ Admin). Bỏ nhãn GĐ2.
- tests/Feature/HangHoanTest.php: 4 test qua. Chưa mở bằng trình duyệt thật (tiện ích Chrome không kết nối); mới kiểm HTTP 200 cả 3 tab + Livewire.
- ExampleTest (mẫu của Laravel, GET / trả 302) fail từ trước, giống bản sao lưu.

## Bước 3 xong (28/11/2026 theo giờ máy): làm lại màn "Đếm kho theo khu"
- Viết lại DemKho.php + resources/views/filament/dem-kho/ (khung.blade.php, tinh-thung.blade.php) nối vào DotKiem (đếm mù thật):
  mỗi sản phẩm một dòng (Thùng nguyên, Lẻ, Tổng tự tính khi gõ), thanh tiến độ + giờ đếm + nút Nộp dính ở đầu khi cuộn,
  chọn khu bằng nút, bản nháp tự lưu, combo khu A, hàng ra vào gom trong một mục, yêu cầu đếm lại hiện ở đầu, Admin có nút Mở đợt kiểm.
- Dữ liệu mẫu đổi: đợt 25/11 chỉ có khu A đến D đã nộp; khu E và F để trống cho người xem thử đếm. Nộp nốt E, F thì số thực đếm trùng phiếu giấy (có test).
- KhoTam::PHIEN_BAN = 2 (buộc dựng lại dữ liệu mẫu trong session cũ).
- Thanh trên: trên điện thoại ẩn nhãn "Dữ liệu mẫu" và nút theme "theo hệ thống" cho đỡ tràn.
- Test: DemKhoTest 5 qua; cả bộ 48 test chỉ fail ExampleTest (có từ trước). Đã xem ảnh chụp cỡ máy tính và cỡ điện thoại 390px (Chrome chạy nền); chưa bấm thử bằng tay.

## Bước 3b: hàng chuyển, ra, vào khi đếm (theo góp ý của người dùng)
- DotKiem::ghiRaVao có thêm đầu kia: chuyển giữa hai khu (tự ghi đầu đối diện cho khu kia nếu khu đó cũng đếm trong đợt, bỏ một lượt là bỏ cả hai đầu)
  hoặc ra khỏi kho / vào từ ngoài (bắt buộc chọn lý do). luotRaVao() cho danh sách một dòng mỗi lượt.
- Màn Đếm kho: form "Lấy đi đâu / Lấy từ đâu", lý do khi ra ngoài, một câu báo khu nào sẽ được cập nhật; danh sách hiện "Khu D → Khu A".
- Ghi ở đây chỉ để bù số đếm của đợt, KHÔNG ghi Sổ kho (dòng sổ ngày 25/11 trở về trước không ghi tay được). Lượt chuyển Xịt 40ml D sang A còn thiếu đầu nhận trong Sổ kho vẫn xử lý ở Sổ kho / điều kiện chốt đợt.
- Test: thêm 5 (KhoTest 3, DemKhoTest 2); cả bộ 53 test chỉ fail ExampleTest cũ.

## Còn lại
Nối các màn còn lại vào lớp Kho: Đơn hàng (Phiên in đơn, Vận đơn, Đối chiếu), Kho (Sổ kho, Duyệt, Bảng chênh), Quản trị (Sản phẩm, Tài khoản, Lịch sử, Báo cáo tháng), Hôm nay
-> thanh trên cùng (chọn người dùng 4 tài khoản, làm lại dữ liệu mẫu chung) -> rà gọn các màn -> bấm thử trình duyệt.
Video trong Video/ sẽ cũ sau khi xong.
