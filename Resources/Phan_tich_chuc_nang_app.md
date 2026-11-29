# StockForest: phân tích luồng và chức năng app

Bản ngày 27/11/2026.

## 0. Trạng thái

**Bảng thống kê ngày 27/11 chưa đúng hoàn toàn** so với file Salework (mục 0.2): ô `B1537` (Shopee, Ủ 30ml) ghi 8, phiếu Salework ghi 7. Ngoài ra có 2 chai Gội Yoneya ở cột `HT` không có trong file Salework.

| Nguồn | Tình trạng |
|---|---|
| `ĐƠN HÀNG.xlsx` (lưu 11:23 ngày 27/11) | Đã đọc `THỐNG KÊ MỚI`, các tab vận chuyển và công thức. Chưa phân tích `THỐNG KÊ`, `BẢNG THỐNG KÊ`, `ĐƠN GÓI SAI`, `Đặt vật tư`, các tab ẩn |
| `Copy of QUẢN KHO.xlsx` | Đã đọc giá trị và công thức |
| File Salework `xuat_nhap - 2026-11-27…xlsx` | Đã đọc |
| 3 PDF, 5 ảnh | Đã đọc |
| Mô tả skill `salework-in-don-thong-ke` trên máy | Đã đọc, không chạy |

### 0.1 Quy trình quản kho (theo bạn mô tả, kèm công thức trong file)
1. Ở `XUẤT`, chép lại khối barcode sản phẩm xuống dòng mới. Tên tự hiện (`VLOOKUP` sang `Master`), giờ tự điền (`NOW()`).
2. Sang sheet đơn hàng, chép cột `TỔNG` dán vào cột số lượng của `XUẤT`. Cột này là cột `R` của `THỐNG KÊ MỚI` (bạn gọi là tab bắn đơn; tab `Bắn đơn` trong file không có cột `TỔNG`).
3. Ở `Nhập`, có barcode thì tên và giờ tự điền, số lượng mặc định `1`, nhiều hơn thì gõ đè. `XUẤT` không có mặc định này. Mình hiểu đây là phần "tự động import". **Cần xác nhận.**
4. `Master` cộng `Nhập` và `XUẤT` theo **tên sản phẩm**, dùng để đối chiếu với Salework. Cột tồn = `(Nhập tay + Nhập tự động) - Xuất`.

Từ 01/10, 43/44 đợt ghi gộp có từ 13 dòng trở lên (tính theo cùng mốc giờ) dùng đúng thứ tự Gội, Xả, Kem ủ, Dầu dưỡng Yoneya, Ủ 50, 30, 10, Xịt 120, 40, Gội 330, Xả 330, Gội 100, Xả 100. Đợt còn lại giữ thứ tự này rồi thêm 6 dòng. Thứ tự này trùng thứ tự hàng của `THỐNG KÊ MỚI` theo skill. Một số đợt chỉ có 11 hoặc 12 dòng, và Mineoki (hàng thứ 14 của thống kê) không nằm trong khối, nên **dán theo vị trí có thể lệch hàng**.

### 0.2 Đối chiếu Salework ngày 27/11
File có 3 phiếu "Xuất bán hàng", đều HOÀN THÀNH: Shopee 18 đơn (08:57), TikTok 20 và 56 đơn (09:01). Tổng 94 đơn, không trùng.

| Sản phẩm | Shopee | TikTok | Salework | `XUẤT` 10:10 | Chênh |
|---|---:|---:|---:|---:|---:|
| Dầu dưỡng Yoneya | 1 | 0 | 1 | 1 | 0 |
| Ủ 50ml | 8 | 29 | 37 | 37 | 0 |
| **Ủ 30ml** | 7 | 24 | **31** | **32** | **+1** |
| Ủ 10ml | 0 | 4 | 4 | 4 | 0 |
| Xịt 120ml | 0 | 6 | 6 | 6 | 0 |
| Xịt 40ml | 1 | 9 | 10 | 10 | 0 |
| Gội FH 330ml | 3 | 6 | 9 | 9 | 0 |
| Gội FH 100ml | 4 | 8 | 12 | 12 | 0 |
| Xả FH 100ml | 4 | 8 | 12 | 12 | 0 |
| **Tổng** | **28** | **94** | **122** | **123** | **+1** |

4 sản phẩm còn lại trong khối đều bằng 0 và không có trong file Salework. Việc ghép đợt này với file dựa vào giờ (phiếu 08:57 và 09:01, sổ 10:10; tên file có `T101155`) và số lượng khớp. `XUẤT` không có mã đơn nên không đối được từng đơn.

**So ba bên (khối `THỐNG KÊ NGÀY 27/11`):**
- Chai lệch nằm ở **`B1537`**: số 8 gõ tay, phiếu Shopee `EX180465447` ghi 7. Mọi ô khác của cột Shopee và Tiktok khớp phiếu.
- Số 32 đã được chép sang `XUẤT`, nên lỗi (nếu có) không nằm ở bước chép.
- **`Q1532` (cột `HT`):** Gội Yoneya 2. File Salework không có Gội Yoneya và `XUẤT` đang ghi 0. File không cho biết số này được ghi lúc nào, hàng đã xuất chưa.
- Tổng thống kê 125 = 122 (Salework) + 1 (Ủ 30ml) + 2 (Gội Yoneya).
- **Số đơn khớp:** `SHOPEE EX` 18 mã = 18 đơn Shopee. `J&T` 71 + `BEST` 5 = 76 đơn TikTok. Đây là khớp số lượng; file không cho nối từng mã vận đơn với từng mã đơn.

**Chưa biết `B1537` là gõ nhầm hay có thêm 1 chai thật** (quà, bù hàng). Hỏi người ghi, hoặc xem lần kiểm kho tới: Ủ 30ml đang DƯ 3 (26/11). Nếu chỉ lấy 31 mà sổ ghi 32 thì sẽ thành DƯ 4. Nếu 32 đúng thì vẫn DƯ 3. Cách này chỉ đúng khi không có sai lệch mới khác.

### 0.2b Thống kê so với `XUẤT` trong tháng 10 và 11
- **Chỉ khoảng 6/48 ngày khớp đủ 13 sản phẩm, khoảng 439/624 ô (70%) khớp** khi so đợt ghi gộp chính của `XUẤT` với cột `TỔNG`, sau khi sửa 2 tiêu đề sai ngày. Số đổi theo cách chọn đợt (4 đến 6 ngày khớp đủ). Không tính ngày 27/11.
- Hai bên rõ ràng cùng nguồn (mỗi khối giống đúng ngày của nó nhất), nhưng không phải bản chép nguyên. Trong các ô lệch, khoảng 109 ô `XUẤT` cao hơn và 69 ô thấp hơn.
- Có thể do thống kê được sửa sau khi chép (dấu hiệu ở 23/10 và 28/10), hoặc `XUẤT` được chỉnh tay. Một bản chụp file không phân xử được. **Cần xem lịch sử phiên bản.** Phần lớn ô lệch chưa rõ nguyên nhân.
- Dầu dưỡng: ngày 20/11 `XUẤT` hơn thống kê 14, đúng bằng số Kem ủ TikTok. Giả thuyết "dầu tặng kèm không được đếm trong thống kê" yếu hơn ở 25 và 26/11, và không đúng ở một số ngày khác.
- 11/11: thống kê ghi Gội Yoneya 14, `XUẤT` ghi 0.

**Khối thống kê bị trùng (cộng cả tab sẽ đếm thừa):**
- Hai tiêu đề `26/10` (khối sau là 27/10) và hai tiêu đề `10/11` (khối sau là 11/11).
- Ba khối `05/11` giống hệt nhau.
- Số của khối `15/11` (Chủ nhật) nằm lại một lần nữa trong một cặp cột của khối `16/11`.
- Tháng 9 cũng có tiêu đề lặp (4/9, 5/9, 22/9), mình chưa so chi tiết.

### 0.3 Rủi ro trong sheet hiện tại (thấy trong file tải về)
| Mức | Vấn đề | Nên làm |
|---|---|---|
| Gấp | Công thức tên và giờ ở `XUẤT` chỉ kéo đến dòng 1268, dữ liệu đã đến dòng 1207. Còn 61 dòng, khoảng 4 đợt. Dòng không có tên thì `Master` không cộng | Kiểm sheet gốc và kéo công thức xuống |
| Cần kiểm | Đợt ghi 02/11 17:21 (dòng 849-859) có 9 số giống hệt đợt 31/10 (dòng 838-848), tổng 352. `TD XUẤT` cũng ghi bộ số này ở cả 31/10 và 01/11 (Chủ nhật). Nghi dán trùng, chưa kết luận | Hỏi người ghi. Chưa tự sửa. Mốc đếm 18/11 nằm sau nên phép đối chiếu từ mốc không bị ảnh hưởng, còn tổng cả lịch sử và báo cáo tháng thì có |
| Cao | `Chưa nhận` và `Nhập tự động` trỏ tới nguồn `Gui VN` không có trong file, nên cột tồn báo `#VALUE!`. Trong bản đọc qua Drive là `#N/A` | Cho biết `Gui VN` là gì, sheet gốc có chạy không |
| Cao | Cột mã Salework chưa dùng để đối chiếu được: Ủ 10ml ghi `GOI_TIM_HATOMUGI` (file Salework dùng `FOREST_HAIR_10ML`); Gội 330, Gội 100, Xả 100, Xả 330 để trống; ô của Gội và Xả Yoneya là công thức nháp `=(80*20)+G3`, `=(240*20)+G4`; ô Kem ủ có xuống dòng thừa | App dùng bảng mã riêng, so theo mã đã chuẩn hoá |
| Vừa | `Master` cộng theo tên. Barcode lạ `4971710398564` ở `Nhập` không được cộng | App cộng theo barcode, chặn mã lạ |
| Vừa | Số lượng mặc định `1` ở `Nhập` (99 dòng đang dùng): không phân biệt được "đúng là 1" với "quên gõ" | App yêu cầu xác nhận số lượng |
| Vừa | `TD XUẤT` được gõ tay (có ô như `=9+50`), không lấy từ `XUẤT` | App tự tính báo cáo ngày |
| Cao | `J&T`: công thức giờ cột `B` bị lệch dòng, nhiều dòng trỏ sang `Bắn đơn` (`B18:B111`); ô `B1` trống nên `NOW()` tính lại. `B9:B111` cùng một giờ 10:55, kể cả 32 dòng không có mã. Cột `D`, `F` cũng lệch dòng | **Không dùng `TG XUẤT` của `J&T` làm giờ giao hàng.** Sửa công thức. Nguyên nhân có thể là do cắt, dán mã sang `Bắn đơn` (suy đoán) |
| Vừa | `BEST`: ô đếm `B6` chỉ đếm dòng 9-71. Quá 63 mã mỗi cột sẽ đếm thiếu trên phiếu giao | Mở rộng vùng đếm. `J&T` đếm đến dòng 300, `SHOPEE EX` đến 398 |
| Vừa | `Bom-Hủy`: ô đếm `B1` chỉ đếm dòng 3-988 trong khi dữ liệu đến dòng 8212. Công thức giờ tự tham chiếu chính ô đó, nhiều khả năng liên quan đến các ngày 30/12/1899. `B118`, `C118` bị `#REF!` | App tự ghi giờ và tự đếm |
| Thấp | Một số khối thống kê để trống ô `TỔNG` dòng Mineoki dù có số nhập (T10-11: 1/10, 7/10, 8/10, 19/11); `XUẤT` các ngày đó không có Mineoki. `GHN`: ô đếm bỏ sót `C9` | Kiểm lại tồn Mineoki |

## 1. Hai luồng hiện tại

### Đơn hàng
1. In đơn trên Salework (Shopee, TikTok), mỗi ngày có thể nhiều phiên.
2. Ghi số lượng từng sản phẩm vào `THỐNG KÊ MỚI`, mỗi phiên một cặp cột Shopee/TikTok. Theo skill: chỉ tính phiếu "Xuất bán hàng", không ghi cốc tạo bọt.
3. Ghi mã vận đơn vào `J&T`, `BEST`, `SHOPEE EX`.
4. Chuyển mã sang `Bắn đơn`, xoá ở các tab vận chuyển.
5. Sang ngày mới, tạo khối thống kê mới và đặt lại ngày.

Chỗ tốn công và dễ lỗi:
- Nhiều bước gõ, chép và xoá.
- Mỗi tab vận chuyển có 3 cột mã, vùng được đếm khác nhau giữa các tab (mục 0.3).
- `Bắn đơn` có 1.350 dòng chỉ có mã (không giờ, không đơn vị) và 14 mã trùng. `Bom-Hủy` có 3.386 dòng mang ngày 30/12/1899 (đếm trên bản đọc qua Drive).
- Cột `TG XUẤT` lấy giờ bằng công thức, ở `J&T` đang hỏng (mục 0.3).
- `Bắn đơn` nhận đơn vị vận chuyển theo 2 ký tự đầu của mã, tra ở tab `ĐVVC` (86 và 85: J&T; TT: BEST; SP: Shopee Express; GY và G8: GHN; 25: Hỏa tốc…). Tab này còn theo dõi số đơn giao theo ngày.

### Kiểm kho

| Việc | Quy tắc trên giấy |
|---|---|
| Hàng đổi khu | Ghi nhật ký 2 dòng: ra ở khu đi, vào ở khu đến. Không ghi gộp |
| Khu A lúc 9h, 13h | Đếm trên bảng treo, hàng lẻ và combo riêng |
| D, E, F | Đếm đầu giờ chiều. Người kiểm tổng tự đếm, không chép bảng treo |
| A | Đếm lúc được phân công. Hàng lấy ra sau lúc đếm ghi số âm ("xuất sau 18h"), không trừ hai lần |
| B, C | **Hai tài liệu khác nhau:** hướng dẫn ghi "đếm lúc được phân công", phiếu ghi "đếm sau khi đóng xong lượt đơn in lúc 18h" |
| Đếm ra số khác | Giữ nguyên hàng, báo người phụ trách |

| Khu | Nội dung |
|---|---|
| A | Hàng lẻ và combo đóng sẵn |
| B | Hàng đang đóng, chưa xử lý xong |
| C | Hàng quấn xốp, niêm phong |
| D (tầng 1), E (tầng 5) | Hàng dự trữ |
| F (tầng 6) | Dầu ủ 30ml |

Trên sheet: `XUẤT` được ghi gộp theo sản phẩm (ngày 25/11 lúc 18:20, bổ sung "đơn không hiện quà" lúc 18:41). `Nhập` ghi hàng trả, hàng mới, điều chỉnh. Cột `Kiểm kê` của `Master` ghi số đếm kèm DƯ/THIẾU.

## 2. Phép thử bằng số thật ngày 25/11

```
Thực đếm = A (trừ phần lấy sau khi đếm) + B + C + D + E + F + combo tách ra sản phẩm lẻ
Tồn sổ   = mốc đếm 18/11 + Nhập sau mốc - Xuất sau mốc
Chênh    = Thực đếm - Tồn sổ        (dương: DƯ, âm: THIẾU)
```

Công thức tồn sổ và chênh được suy từ `Master`: khớp 31/33 ghi chú DƯ/THIẾU từ 19/11 đến 26/11.

Bảng dưới cộng phiếu giấy 25/11. Tồn sổ tính đến hết ngày 25/11. Hai agent chép phiếu độc lập (không biết số cần khớp) ra cùng các số lượng. Ô tổng viết mờ thì lấy theo phép nhân cùng dòng.

| Sản phẩm | Phiếu | Tồn sổ | Phiếu - sổ | Master 25/11 | Ghi chú Master |
|---|---:|---:|---:|---:|---|
| Ủ 30ml | 4329 | 4326 | +3 | 4329 | DƯ 3 |
| Ủ 50ml | 1969 | 1970 | -1 | 1969 | THIẾU 1 |
| Xịt 40ml | 1545 | 1544 | +1 | 1545 | DƯ 1 |
| Xịt 120ml | 1018 | 1018 | 0 | 1018 | |
| Gội FH 100ml | 2746 | 2744 | +2 | 2746 | DƯ 2 |
| Xả FH 100ml | 1505 | 1505 | 0 | 1505 | |
| Gội Yoneya | 469 | 468 | +1 | 469 | DƯ 1 |
| Xả Yoneya | 566 | 567 | -1 | 566 | THIẾU 1 |
| Dầu dưỡng Yoneya | 966 | 964 | +2 | 966 | DƯ 2 |
| Xả FH 330ml | 0 | 0 | 0 | (trống) | |
| **Ủ 10ml** | 1493 | 1488 | **+5** | 1487 | **THIẾU 1** |
| **Gội FH 330ml** | 1818 | 1914 | **-96** | 1914 | |
| **Kem ủ Yoneya** | 12035 | 11995 | **+40** | 11995 | |

- **9/12 sản phẩm có số `Master` khớp đúng tổng phiếu.** Xả 330ml không có số `Master`, phiếu và sổ cùng bằng 0.
- Kết quả này ủng hộ cách cộng các khu và tách combo. Nó **không** kiểm được quy tắc giờ đếm và nhật ký chuyển khu.
- Gội Yoneya, Xả Yoneya chỉ khớp khi cộng cả khu B và tách combo (cặp gội xả = 1 gội + 1 xả). Số 7 ở bảng combo được hiểu là "Xả + Oil" theo chữ viết tay. Cách hiểu này làm cả Xả và Oil khớp, nhưng cần bạn xác nhận.
- **Ủ 10ml:** phiếu cho DƯ 5, `Master` ghi THIẾU 1.
- **Gội 330ml và Kem ủ:** `Master` khác phiếu nhưng bằng đúng tồn sổ ở cả ngày 23, 25 và 26/11. Có thể số trong `Master` được lấy từ sổ, cũng có thể đã đếm lại và đếm đúng. Cần hỏi người nhập.
- Ô khu A của Gội 330ml bị viết đè, đọc là 37 nhưng không chắc. Chữ số này không đủ giải thích mức lệch 96.
- Phiếu ghi 17:11 ở cả hai mặt, trong khi mặt 2 yêu cầu đếm B, C sau lượt 18h. Mỗi khu cần có giờ đếm riêng.

## 3. Chức năng: 4 màn hình và 1 phần cài đặt

### 3.1 Đơn hàng
Thay `THỐNG KÊ MỚI`, các tab vận chuyển, `Bắn đơn`, `Bom-Hủy`.
- Nạp file Salework. App liệt kê phiếu theo giờ cập nhật để chọn, gộp thành phiên và sửa được. Chặn nạp trùng theo mã phiếu.
- **Thống kê ngày tự sinh:** sản phẩm × (Shopee, TikTok theo từng phiên) và cột TỔNG. Ngày mới tự có bảng mới.
- Phiếu "Nhập hàng hoàn" không cộng vào số bán, được đưa vào hàng chờ hàng hoàn.
- **Một danh sách mã vận đơn:** file Salework này chỉ có mã đơn, **không có mã vận đơn**, nên cần dán hàng loạt theo phiên (hoặc quét). Tab J&T, BEST, SHOPEE EX chỉ là bộ lọc. **Không chuyển, không xoá.** Báo mã trùng và sai định dạng.
- Giai đoạn 2: quét tại chỗ và theo dõi trạng thái, máy chủ ghi giờ. Chuỗi dự kiến: Đã in → Đã quét bàn giao → Hoàn về → Đã kiểm nhận. Nhánh ngoại lệ: in lỗi hoặc chưa đi; huỷ trước bàn giao (cất lại kệ, đảo phiếu xuất); hoàn thiếu hoặc hỏng.

Chuỗi trạng thái là **giả định**. Trong skill, "bắn đơn" là bước Chuẩn bị hàng + Đi đơn trên Salework, làm **trước** khi in. Trên sheet lại có tab `Bắn đơn` nhận mã sau khi in. Cần bạn xác nhận (câu 7).

### 3.2 Đối chiếu Salework
Màn hình trả lời câu "thống kê có đúng không".

| Cột | Nguồn |
|---|---|
| Salework | File nạp vào |
| Thống kê ghi tay | Dán khối `THỐNG KÊ NGÀY` từ sheet |
| Số ghi sổ kho | `XUẤT` hoặc sổ kho trong app |

- Kết quả theo sản phẩm: ĐÚNG hoặc LỆCH bao nhiêu, kèm ô lý do. So theo ngày × kênh trước, so theo phiên sau khi đã gán phiếu vào phiên. Lỗi kiểu `B1537` hiện ra ngay.
- **So số đơn:** số đơn trong phiếu Salework theo kênh so với số mã vận đơn theo đơn vị vận chuyển (27/11: 18 = 18, 76 = 71 + 5).
- **Dòng bổ sung có cấu trúc:** quà không hiện, bù hàng, hỏa tốc, đơn ngoài file phải chọn lý do và kèm mã vận đơn nếu có. Hiện các việc này nằm ở ghi chú tự do cột `T`, cột `HT`/`NS` và ghi chú của `XUẤT`.
- **Chốt ngày:** sau khi chốt, sửa số phải ghi ai sửa, lúc nào, vì sao. Hiện thống kê và `XUẤT` lệch nhau mà không truy được bên nào sửa.
- Khi bỏ sheet, cột thống kê ghi tay không còn. Còn lại là Salework so với kho.
- **Hiện nay `XUẤT` là bản chép của cột `TỔNG`**, không phải số kho đếm riêng. So Salework với `XUẤT` kiểm được bảng thống kê và bước chép, không phát hiện được lấy nhầm hàng.
- **Phương án A (đề xuất, giống cách đang làm):** nạp file, app tạo phiếu xuất nháp, kho thêm dòng bù hoặc quà có lý do rồi xác nhận. Không còn bước chép. Lấy nhầm hàng được phát hiện bằng đếm kho.
- **Phương án B (chặt hơn, tốn công hơn):** kho nhập số đã lấy khi chưa thấy số Salework, xác nhận rồi mới hiện chênh.
- Ở cả hai phương án, dòng "Xuất đơn" chỉ sinh từ bước xác nhận, không nhập tay song song, và chỉ trừ tồn sau khi xác nhận.

File mẫu 27/11 có các cột:

| Cột | Dùng để |
|---|---|
| Mã phiếu | Chống nạp trùng |
| Loại, Trạng thái | Cộng phiếu "Xuất bán hàng" đã HOÀN THÀNH |
| Sản phẩm, Số lượng | Mã SKU và số lượng |
| Người xử lý | Chứa kênh SHOPEE hoặc TIKTOK |
| Ngày cập nhật | Xếp phiên (là giờ cập nhật, chưa chắc là giờ tạo) |
| Mô tả | Số đơn và danh sách mã đơn của phiếu. Số lượng không tách theo từng đơn |

Mẫu này chưa có phiếu hoàn. Skill ghi rằng Product Report lệch với phiếu xuất kho.

### 3.3 Sổ kho
Thay `Nhập` và `XUẤT`.
- Mỗi dòng có loại bắt buộc: Nhập hàng, Xuất đơn, Hàng hoàn, Chuyển khu, Quà bổ sung, Mẫu/KOC/phòng live, Gửi kho Shopee, Hỏng/bể, Điều chỉnh.
- Chuyển khu nhập một lần, app sinh 2 dòng.
- Lưu ngày nghiệp vụ, giờ ghi, người ghi. Sai thì thêm dòng điều chỉnh có lý do, không sửa đè.

### 3.4 Kiểm kho
Thay phiếu A đến F và cột `Kiểm kê`.
- Phiếu đếm trên điện thoại theo khu, cùng thứ tự sản phẩm như phiếu giấy. Nhập số thùng × số chai, cộng lẻ. App tự nhân, cộng, tách combo.
- **Đếm mù:** không hiện tồn sổ và số của người khác.
- **Đợt kiểm** có giờ đếm riêng từng khu và một mốc chốt chung. Hàng di chuyển giữa lúc đếm và mốc chốt phải được ghi, **cho mọi khu và cả hai chiều**, để không cộng trùng hoặc bỏ sót.
- Giờ ghi sổ khác giờ lấy hàng, nên "lấy ra sau khi đếm" phải là dòng ghi rõ khu nào, app không tự suy từ giờ ghi sổ.
- Chưa cho chốt khi còn khu chưa đếm, phiếu xuất chưa xác nhận hoặc chuyển khu thiếu một đầu.
- **Bảng chênh:** Tồn sổ, Thực đếm, Chênh, thay đổi so với lần trước. Bấm vào xem từng khu và giao dịch. Số đếm do app đưa sang, không ai gõ lại tổng.
- Lệch thì đếm lại hoặc ghi lý do. Lần đếm lại được lưu thêm. Người phụ trách duyệt mới điều chỉnh tồn.
- Mất mạng vẫn đếm được, lưu giờ đếm trên máy và đồng bộ sau không tạo trùng. Phiếu giấy làm dự phòng, có chỗ nhập bù kèm giờ đếm thật.
- Để giai đoạn 3: bảng treo 9h/13h (chưa thấy số này dùng trong đối chiếu tổng) và QR trên nhãn thùng niêm phong (mã như D-35, quy cách 36×6 = 216).

### Cài đặt
Sản phẩm (tên ngắn như U50, barcode, mã Salework), thành phần combo, quy cách thùng, khu, đơn vị vận chuyển, người dùng và quyền. Mỗi sản phẩm có 2 thiết lập riêng: **có vào thống kê đơn** và **có trừ tồn** (cốc không vào thống kê chưa có nghĩa là không trừ tồn). Không lưu thông tin khách hàng.

## 4. Dữ liệu chính

| Bảng | Nội dung |
|---|---|
| SanPham, Combo | Danh mục, thành phần combo |
| PhienIn, PhieuSalework | Phiên, phiếu đã nạp, số lượng theo sản phẩm |
| VanDon, SuKienVanDon | Một mã một bản ghi, kèm lịch sử |
| ButToanKho | Loại, sản phẩm, số lượng, khu đi, khu đến, ngày, người, lý do |
| DotKiem, DongKiem | Số đếm theo khu, giờ đếm, người đếm, lần đếm, mốc chốt |
| ThongKeNhapTay, DoiChieu | Số dán từ sheet, kết quả so, lý do, người duyệt |
| Thung (giai đoạn 3) | Thùng niêm phong |

## 5. Lộ trình

| Giai đoạn | Làm gì | Trên sheet |
|---|---|---|
| 1 | Cài đặt; nạp Salework và thống kê ngày; danh sách mã vận đơn (nạp, dán, chống trùng, lọc); đối chiếu Salework; sổ kho gồm chuyển khu; đợt kiểm và bảng chênh | Chạy song song. Qua đợt chạy thử thì khoá `Nhập`, `XUẤT`, `Kiểm kê`, thống kê và tab vận chuyển |
| 2 | Quét bàn giao, bom/huỷ/hoàn, kiểm hàng hoàn theo sản phẩm | Khoá `Bắn đơn`, `Bom-Hủy` |
| 3 | QR thùng, tồn theo khu, bảng 9h/13h, báo cáo tháng (thay `TD XUẤT`) | |

Chuyển đổi:
- Chọn giờ cắt sau lượt đơn cuối. Đếm tổng một lần làm **mốc tồn mới**, ghi rõ đơn đã in chưa lấy hàng, hàng ở B và hàng hoàn chưa xử lý.
- Không dùng lịch sử trong 2 tab `Nhập`, `XUẤT` để tính tồn. Với 4 sản phẩm Yoneya, tổng hai tab lệch mốc đếm hàng nghìn. Nhiều khả năng phần thiếu nằm ở `Nhập tự động` (nguồn `Gui VN`), nhưng chưa kiểm được. App cần biết hàng từ nguồn này được nhập vào bằng cách nào.
- Nạp mã vận đơn cũ còn trong thời hạn có thể hoàn, để chống trùng và nối hàng hoàn.
- Tiêu chí kết thúc chạy thử (đề xuất): 5 ngày làm việc liền mà mọi chênh giữa app và sheet đều giải thích được.

## 6. Phạm vi cần quyết định
Tab `CASE TRẢ HÀNG HOÀN TIỀN` theo dõi hồ sơ trả hàng, hoàn tiền (sàn, tình trạng hàng nhận về, khiếu nại, hạn xử lý, lý do). Đây có thể là một chức năng ở giai đoạn 2. Tab này chứa tên người dùng của khách nên cần phân quyền nếu đưa vào app; khi đó câu "không lưu thông tin khách hàng" ở mục 3 phải sửa. `ĐƠN GÓI SAI` và `Đặt vật tư` chưa đưa vào đề xuất.

## 7. Cần bạn xác nhận
1. `B1537` và 2 Gội Yoneya cột `HT` ngày 27/11 là gì? "Tự động import" ở `Nhập` có phải là tên, giờ và số lượng tự điền không? Có đưa hồ sơ trả hàng hoàn tiền vào app không?
2. Chọn phương án A hay B ở mục 3.2?
3. `Gui VN` là sheet hay file nào? Hàng gửi về có được ghi vào `Nhập` nữa không?
4. Ủ 10ml, Gội 330ml, Kem ủ ngày 25/11: số trong `Master` lấy từ đâu? Cột `Kiểm kê` luôn là số đếm thật không?
5. Thành phần từng combo. Số 7 trên phiếu có đúng là "Xả + Oil" không?
6. B, C đếm lúc nào: lúc được phân công hay sau lượt 18h?
7. Tab `Bắn đơn` nghĩa là đã bàn giao cho đơn vị vận chuyển hay bước nào? Ai làm, bằng thiết bị gì?
8. Cốc và phụ kiện còn trừ tồn không? Ai được duyệt điều chỉnh tồn?
