Làm tiếp dự án StockForest ở /Users/nguyenluke/Documents/StockForest. Trả lời tôi bằng tiếng Việt, ngắn gọn.

## Đọc trước khi làm (trong _sao_luu/ke_hoach_chot_chuc_nang/)
1. DANG_DO.md: việc đang dở tới đâu.
2. SPEC.md: đặc tả, luật bắt buộc, các quyết định đã chọn.
3. gaps.json: 36 chỗ còn làm giả hoặc chưa nối, cách làm cho hoàn chỉnh, đề xuất lớp dữ liệu chung (shared_store_proposal).
4. sheets.json: đề xuất cho màn Hàng bom/huỷ/hoàn và Báo cáo tháng, dựa trên sheet thật.
Thêm nếu cần: Resources/Phan_tich_chuc_nang_app.md (nghiệp vụ).

## Dự án
- Web quản lý đơn hàng và kiểm kho, thay hai Google Sheet "ĐƠN HÀNG" và "QUẢN KHO".
- Hiện là BẢN PHÁC THẢO giao diện trong mockup/: Filament 5.12.0, Laravel 13.42.0, Livewire 4.4.9 (cùng bản với repo leader fujimiya-shion/taytrongbantay-backend). Không database, không backend, không đăng nhập; dữ liệu mẫu + session.
- Luồng đã thống nhất: skill in đơn gửi JSON vào web -> web tự tạo phiên và thống kê ngày (Shopee và TikTok chung mã phiên) -> cuối ngày nạp Excel Salework, so theo mã phiếu rồi số lượng. Salework Open API công khai không đọc được phiếu xuất hay mã vận đơn.

## Việc cần làm, theo thứ tự
A. Làm hoàn chỉnh mọi màn đang có trên web, chốt chức năng, KHÔNG chia giai đoạn (bỏ nhãn GĐ2, GĐ3 và màn trống), có đủ dữ liệu mẫu để tôi hình dung. Vẫn chỉ là giao diện, không làm backend.
B. Sau đó tinh gọn giao diện cho dễ nhìn. Màn "Đếm kho theo khu" RẤT QUAN TRỌNG: phải dễ dùng và gọn.
   - Hiện mỗi sản phẩm là một khung lớn, khu A có 17 dòng nên cuộn rất dài.
   - Hướng đã đề xuất: mỗi sản phẩm một dòng (Thùng nguyên · Lẻ · Tổng), tiến độ và nút Nộp luôn trong tầm mắt, dùng tốt trên điện thoại.
   - Các màn khác rà lại cho đỡ rối. Tôi không thích giao diện nhiều chữ.

## Hiện trạng (dừng ngày 28/11/2026)
- Bản trước khi sửa: _sao_luu/mockup_truoc_khi_chot_2711/. Thư mục dự án không dùng git, đừng xoá bản sao lưu này.
- mockup/app/Support/Kho/ là lớp dữ liệu chung VIẾT DỞ, chưa màn nào dùng. Có các lớp chính và 4 file trong Mau/. Chưa có test riêng, chưa có lang/vi, chưa có tài liệu API, chưa ai soát. Mới chỉ biết là không lỗi cú pháp (các lớp chính và Mau/): hãy đọc và kiểm tra trước khi dùng, sai thì sửa hoặc viết lại.
- Lúc dừng: web chạy như bản sao lưu, 22 test qua, 13 trang đều mở được (với vai Admin).
- Đã có sẵn trên giao diện: màn Vận đơn có thẻ "Giao hàng nhanh · Hoả tốc" và "Đơn ngoài sàn", nhận mã khai ở "Hàng ngoài file" của Phiên in đơn.
- Lỗi đã biết, cần sửa trong việc A: nút chốt ngày chưa khoá thật (so sánh lại hoặc Làm lại bản mẫu, kể cả Nhân viên, là mất); Nhân viên thấy đề xuất mới đang chờ duyệt (hở đếm mù); số đếm không sang Bảng chênh; xác nhận phiếu xuất không ghi Sổ kho; duyệt điều chỉnh không đổi tồn; một số lỗi bắt buộc hiện tiếng Anh.

## Lưu ý về quyết định
Các mục "Fixed product decisions" trong SPEC.md là giả định do trợ lý trước tự chọn, TÔI CHƯA XÁC NHẬN từng mục (4 người dùng mẫu, lý do hàng ngoài file ghi vào loại sổ kho nào, chỉ hàng hoàn "đạt" mới cộng kho, thành phần combo, chuỗi trạng thái vận đơn...). Cứ dùng để làm, và khi báo kết quả thì liệt kê gọn để tôi duyệt.

## Luật bắt buộc
- Không cài thêm gói nào khi tôi chưa đồng ý (kể cả Laravel Boost mà mockup/CLAUDE.md mặc định yêu cầu). Máy không có Node nên class Tailwind tự viết sẽ không có CSS.
- KHÔNG gọi skill salework-in-don-thong-ke: gọi là chạy in đơn thật. Chỉ được đọc file SKILL.md.
- Các tab Bom-Hủy và CASE TRẢ HÀNG HOÀN TIỀN có dữ liệu khách: không chép vào web hay báo cáo. Mọi mã, tên, hồ sơ mẫu phải là dữ liệu bịa.
- Không sửa Resources/ và Video/. Video hướng dẫn đã cũ; chỉ quay lại khi tôi yêu cầu (script ở Video/nguon_dung_video/).

## Chạy và kiểm tra (trong thư mục mockup/)
- Server (chỉ chạy nếu http://localhost:8123 chưa mở): php artisan serve --host=127.0.0.1 --port=8123
  Chạy từ shell. Trước đây để công cụ preview tự khởi động PHP thì bị treo trong thư mục Documents.
- Test: APP_ENV=testing SESSION_DRIVER=array php artisan test tests/Feature/BanPhacThaoTest.php
  Một số test đang khớp theo hành vi cũ, đổi chức năng thì cập nhật test.
- Định dạng code: vendor/bin/pint app tests
- Ngoài test, phải mở từng màn trên trình duyệt để xem thật, cả cỡ điện thoại với màn Đếm kho.

## Cách làm
- Lần trước việc bị đứt vì hết hạn mức giữa chừng và máy ngủ. Hãy làm theo từng bước nhỏ, mỗi bước xong thì web vẫn chạy được, và cập nhật DANG_DO.md sau mỗi bước.
- Xong thì báo: đã làm gì, đã kiểm tra bằng cách nào, còn gì chưa làm, và các giả định cần tôi duyệt.
