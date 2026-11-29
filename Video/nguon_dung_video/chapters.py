"""The script: what is said, what is highlighted, what is clicked. Captions = narration."""


def run(m):
    chapter, card, snap, do, go = m.chapter, m.card, m.snap, m.do, m.go
    css, side, group, hdr, hdr_icon, modal, min_, mbtn, mfield, btn, table, row, section, field = (
        m.css, m.side, m.group, m.hdr, m.hdr_icon, m.modal, m.min_, m.mbtn, m.mfield, m.btn, m.table, m.row, m.section, m.field)
    close_modal, pick, type_in, upload, top, key = m.close_modal, m.pick, m.type_in, m.upload, m.top, m.key

    def rbtn(rowtext, text=None, **kw):
        return css('button, a', text, row=rowtext, **kw)

    def nav(path_text, say, **kw):
        snap(say, hl=side(path_text), click=side(path_text), click_caption=f'Bấm mục “{path_text}” ở thanh bên.', **kw)

    go('/admin')

    # =====================================================================
    chapter('1. Mở đầu')
    card('Hướng dẫn sử dụng web StockForest', kicker='VIDEO HƯỚNG DẪN', items=[
        'Mỗi màn hình dùng để làm gì',
        'Mỗi nút bấm vào sẽ xảy ra chuyện gì',
        'Chỗ nào mới chỉ là giao diện, chưa làm thật'],
        say=['Chào bạn. Đây là video hướng dẫn sử dụng trang web StockForest, đi qua từng màn hình và từng nút.'])
    card('Trước khi xem: đây là bản phác thảo', items=[
        'Số liệu trên màn hình là dữ liệu mẫu',
        'Chưa có backend: file tải lên không được đọc',
        'Thao tác chỉ lưu tạm trong phiên trình duyệt, không phải dữ liệu thật',
        'Chưa có đăng nhập, chưa nối với Salework'],
        say=['Lưu ý quan trọng. Web này mới là bản phác thảo giao diện. Nó chưa có backend, tức là chưa có phần xử lý và lưu dữ liệu thật. Mọi số liệu đều là dữ liệu mẫu.',
             'Vì vậy khi video nói một nút làm gì, đó là điều đang xảy ra trên bản phác thảo. Chỗ nào là dự kiến cho bản thật, video sẽ nói rõ.'])
    card('Việc hằng ngày: đơn hàng', numbered=True, items=[
        'Skill in đơn gửi dữ liệu vào web (dự kiến, chưa làm)',
        'Xem “Phiên in đơn”, rồi xác nhận phiếu xuất',
        'Cuối ngày nạp file Excel Salework để đối chiếu',
        'Ghi lý do cho phiếu lệch, rồi Admin chốt ngày'],
        say=['Trên bản phác thảo, việc đơn hàng mỗi ngày có bốn bước. Một, skill in đơn gửi dữ liệu vào web. Hai, xem phiên in đơn và xác nhận phiếu xuất.',
             'Ba, cuối ngày nạp file Excel của Salework để đối chiếu. Bốn, ghi lý do cho các phiếu lệch, rồi Admin chốt ngày.',
             'Phần đã thống nhất cho bản thật là bước một và bước ba. Việc xác nhận phiếu xuất, ghi lý do và chốt ngày là đề xuất để bạn góp ý.'])

    # =====================================================================
    chapter('2. Thanh trên và thanh bên')
    snap(['Đây là màn hình đầu tiên. Phần khung gồm thanh trên cùng và thanh bên trái, màn nào cũng có.'], hl=[], dim=False)
    snap(['Nhãn “Dữ liệu mẫu” chỉ để nhắc rằng số trên web chưa phải số thật. Nhãn này không bấm được.'],
         hl=css('.fi-topbar span, .fi-topbar div', 'Dữ liệu mẫu'))
    snap(['Hai nút “Admin” và “Nhân viên” dùng để xem thử web theo từng vai trò. Không cần mật khẩu.',
          'Bấm nút nào thì web đổi sang vai đó và quay về màn Hôm nay. Nút đang được tô vàng là vai bạn đang xem.'],
         hl=[btn('Admin', exact=True), btn('Nhân viên', exact=True)])
    snap(['Ba biểu tượng này đổi giao diện: mặt trời là nền sáng, mặt trăng là nền tối, màn hình là theo cài đặt của máy.'],
         hl=[css('button', label='Bật giao diện sáng'), css('button', label='Bật giao diện tối'), css('button', label='Bật giao diện theo hệ thống')])
    snap(['Mũi tên cạnh tên StockForest dùng để thu gọn thanh bên, cho phần nội dung rộng hơn.'],
         hl=css('button', label='Thu gọn thanh bên'), click=css('button', label='Thu gọn thanh bên'))
    snap(['Khi thu gọn, thanh bên chỉ còn biểu tượng. Bấm mũi tên lần nữa để mở lại.'],
         hl=css('button', label='Mở rộng thanh bên'), click=css('button', label='Mở rộng thanh bên'))
    snap(['Thanh bên chia ba nhóm. Nhóm “Đơn hàng” là việc xử lý đơn trong ngày. Nhóm “Kho và kiểm kho” là sổ kho và đếm hàng. Bấm tên nhóm để gập hoặc mở.'],
         hl=[group('Đơn hàng'), group('Kho và kiểm kho')], dim=False)
    snap(['Nhãn nhỏ bên cạnh tên mục báo tình trạng. “Chờ file” nghĩa là chưa nạp Excel để đối chiếu. Số 3 màu vàng là ba đề xuất điều chỉnh tồn đang chờ duyệt.'],
         hl=[side('Đối chiếu Salework'), side('Duyệt điều chỉnh tồn')])
    m.b.js("(()=>{const e=document.querySelector('.fi-sidebar-nav'); e.scrollTop=e.scrollHeight; return 1})()")
    snap(['Cuộn thanh bên xuống sẽ thấy nhóm “Quản trị”, chỉ Admin mới thấy nhóm này. Chữ GĐ3, cũng như GĐ2 ở mục Hàng bom, huỷ, hoàn, là chức năng để giai đoạn sau.'],
         hl=group('Quản trị'))
    m.b.js("(()=>{document.querySelector('.fi-sidebar-nav').scrollTop=0; return 1})()")

    # =====================================================================
    chapter('3. Hôm nay')
    stat = lambda t: css('.fi-wi-stats-overview-stat', t)
    snap(['Màn “Hôm nay” cho biết nhanh tình hình trong ngày. Cả bốn ô số đều bấm được, mỗi ô đưa bạn đến đúng màn.'],
         hl=[stat('Đơn ngày 27/11'), stat('Sản phẩm skill đã gửi'), stat('Đối chiếu Salework'), stat('Đợt kiểm đang mở')], tags=[1, 2, 3, 4])
    snap(['Ô thứ nhất là số đơn trong ngày, chia theo Shopee và TikTok. Ô thứ hai là số sản phẩm và số phiếu skill đã gửi. Cả hai ô mở màn Phiên in đơn.'],
         hl=[stat('Đơn ngày 27/11'), stat('Sản phẩm skill đã gửi')], tags=[1, 2])
    snap(['Ô thứ ba là tình trạng đối chiếu, bấm vào sẽ mở màn Đối chiếu Salework.',
          'Ô thứ tư là số đợt kiểm kho đang mở. Admin bấm vào sẽ đến Bảng chênh tồn, còn Nhân viên sẽ đến màn Đếm kho.'],
         hl=[stat('Đối chiếu Salework'), stat('Đợt kiểm đang mở')], tags=[3, 4])
    snap(['Bảng “Việc cần làm” liệt kê việc theo vai trò. Cột trạng thái cho biết việc nào đang chờ, việc nào cần xử lý.',
          'Bấm vào một dòng, hoặc mũi tên cuối dòng, chỉ mở màn tương ứng. Việc thật vẫn phải làm ở màn đó.'],
         hl=table())
    task = css('tbody tr td div, tbody tr td span', 'Chốt đối chiếu 27/11')
    snap(['Rê chuột vào tên một việc sẽ thấy dòng giải thích.'], hl=[css('.tippy-box')], hover=task)
    nav('Phiên in đơn', 'Bây giờ mình đi theo đúng thứ tự công việc, bắt đầu từ Phiên in đơn.')

    # =====================================================================
    chapter('4. Phiên in đơn')
    snap(['Màn này cho xem những phiếu skill đã gửi trong ngày. Dải vàng nhắc rằng phiếu xuất của phiên này chưa được xác nhận.'],
         hl=css('.fi-callout', 'Phiếu xuất chờ xác nhận'))
    snap(['Bảng “Phiên 1” liệt kê từng phiếu: mã phiếu, kênh bán, số đơn, số sản phẩm và giờ web nhận. Bấm vào mã phiếu để sao chép mã.',
          'Trong bản thật, dự kiến skill gửi dữ liệu và web tự tạo phiên. Hiện chưa có skill nào gửi vào, ba phiếu này là dữ liệu mẫu.'],
         hl=table(0))
    snap(['Phía dưới là “Thống kê ngày”, cộng số lượng từng sản phẩm theo Shopee và TikTok. Bảng này tương ứng phần thống kê trong sheet đơn hàng.'],
         hl=table(1), scroll=table(1), block='start')
    m.b.js('window.scrollTo(0, document.documentElement.scrollHeight)')
    snap(['Cuối bảng là dòng “Tổng cộng”. Số 0 trong bảng được hiện bằng dấu gạch cho dễ nhìn.'], hl=css('tr', 'Tổng cộng'))
    funnel = css('.fi-ta-ctn button', label='Lọc', nth=-1)
    m.b.scroll(table(1), 'start'); m.b.js('window.scrollBy(0,-90)')
    snap(['Biểu tượng phễu mở bộ lọc. Công tắc “Hiện cả sản phẩm bằng 0” cho thấy thêm các sản phẩm không có số, bật xong phải bấm “Áp dụng bộ lọc”.'],
         hl=funnel, click=funnel)
    snap(['Bật hoặc tắt công tắc xong phải bấm “Áp dụng bộ lọc” thì bảng mới đổi. Riêng “Đặt lại” thì tắt công tắc và đổi bảng ngay.'], hl=css('.fi-dropdown-panel', 'Hiện cả sản phẩm'))
    key('Escape', 'Escape', 27); m.do(css('.fi-header-heading'), 0.4); top()
    snap(['Góc trên bên phải có hai nút. Mình mở nút “Khác” trước.'], hl=hdr('Khác'), click=hdr('Khác'))
    menu = lambda t: css('.fi-dropdown-list-item', t)
    snap(['“Làm lại bản mẫu” xoá ngay phần xác nhận phiếu xuất để xem lại từ đầu, không hỏi lại. “Đối chiếu cuối ngày” chuyển sang màn đối chiếu.',
          '“Không chạy skill? Lập từ file” dành cho ngày không chạy skill.'],
         hl=[menu('Làm lại bản mẫu'), menu('Đối chiếu cuối ngày'), menu('Không chạy skill')], tags=[1, 2, 3], tagpos='left',
         click=menu('Không chạy skill'))
    snap(['Hộp này cho chọn file xuất nhập của Salework rồi bấm “Lập thống kê”. Bản phác thảo chưa đọc file: nó xoá file tạm và báo cho bạn biết, số không đổi.',
          'Bấm “Huỷ thao tác” để đóng hộp.'], hl=modal(), click=mbtn('Huỷ thao tác'))
    top()
    snap(['Nút chính của màn này là “Xác nhận phiếu xuất”. Admin và Nhân viên đều bấm được.'],
         hl=hdr('Xác nhận phiếu xuất'), click=hdr('Xác nhận phiếu xuất'))
    snap(['Hộp xác nhận hiện số lượng từng sản phẩm, cộng chung cả ba phiếu của Phiên 1, tổng là 122. Phần này chỉ để xem lại, không sửa được.'], hl=modal(), dim=False)
    add = mbtn('Thêm hàng ngoài file')
    snap(['Bên dưới là mục “Hàng ngoài file”, dành cho hàng có xuất kho nhưng không nằm trong phiếu. Có bốn lý do để chọn: quà không hiện, bù hàng, đơn hỏa tốc, đơn ngoài sàn.'],
         hl=add, scroll=add, block='center', click=add)
    selects = lambda n: min_('button.fi-select-input-btn', nth=n)
    qty = min_('input[type=number], input[inputmode=numeric]')
    m.b.scroll(mbtn('Xác nhận xuất kho'), 'end')
    pick(selects(0), 'Gội FH 330ml'); type_in(qty, '1'); pick(selects(1), 'Quà không hiện')
    snap(['Mỗi dòng gồm sản phẩm, số lượng, lý do, và mã vận đơn nếu có. Ba mục đầu bắt buộc. Ở đây mình thêm thử một chai Gội FH 330ml, lý do quà không hiện.',
          'Nếu thêm nhầm, bấm biểu tượng thùng rác màu đỏ ở cuối dòng để bỏ dòng đó.'],
         hl=min_('.fi-fo-table-repeater, .fi-fo-repeater, table', nth=-1), scroll=mbtn('Xác nhận xuất kho'), block='end')
    snap(['Nút “Xác nhận xuất kho” lưu lại lần xác nhận. “Huỷ thao tác” đóng hộp và không lưu gì.'],
         hl=[mbtn('Xác nhận xuất kho'), mbtn('Huỷ thao tác')], tags=[1, 2], click=mbtn('Xác nhận xuất kho'))
    top()
    snap(['Xác nhận xong, dải chuyển sang màu xanh, ghi người xác nhận, giờ và tổng số sản phẩm. Hàng ngoài file có bảng riêng, và nút xác nhận biến mất.'],
         hl=[css('.fi-callout', 'Đã xác nhận phiếu xuất'), section('Hàng ngoài file đã xác nhận')], tags=[1, 2], toast=True, wait=0.5)
    snap(['Cẩn thận: trên bản phác thảo, xác nhận chỉ được lưu tạm. Tồn kho chưa bị trừ và Sổ kho cũng không thêm dòng nào.'],
         hl=css('.fi-callout', 'Đã xác nhận phiếu xuất'))
    nav('Vận đơn', 'Tiếp theo là màn Vận đơn.')

    # =====================================================================
    chapter('5. Vận đơn')
    tabs = css('.fi-tabs')
    snap(['Màn này dùng để tra mã vận đơn. Các thẻ phía trên lọc nhanh theo đơn vị vận chuyển: Tất cả, SHOPEE EX, J&T và BEST, kèm số mã của mỗi bên.',
          'Các mã ở đây đều là mã giả.'], hl=tabs)
    snap(['Ví dụ bấm thẻ J&T thì bảng chỉ còn các mã J&T.'], hl=css('.fi-tabs-item', 'J&T'), click=css('.fi-tabs-item', 'J&T'))
    top()
    search = css('.fi-ta-search-field input')
    type_in(search, '862000000000')
    snap(['Ô tìm kiếm lọc theo một phần mã vận đơn, trong thẻ đang chọn. Muốn bỏ tìm thì bấm dấu x. Bấm tiêu đề cột có mũi tên nhỏ để sắp xếp, bấm vào mã để sao chép.'],
         hl=[css('.fi-ta-search-field'), table()], tags=[1, 2], dim=False)
    per_page = css('.fi-pagination')
    snap(['Cuối bảng có thể chọn số dòng trên mỗi trang.'], hl=per_page, scroll=per_page, block='end')
    do(css('.fi-tabs-item', 'Tất cả')); type_in(search, ' '); top()
    snap(['Nút “Dán mã hàng loạt” dùng để kiểm tra nhiều mã một lúc.'], hl=hdr('Dán mã hàng loạt'), click=hdr('Dán mã hàng loạt'))
    type_in(min_('textarea'), 'SPXVN0000001M\nSPXVN0000099M\nSPXVN0000099M\nABC123', 0.6)
    snap(['Dán các mã vào ô, mỗi mã một dòng, rồi bấm “Kiểm tra mã”.'], hl=[min_('textarea'), mbtn('Kiểm tra mã')], tags=[1, 2], click=mbtn('Kiểm tra mã'))
    snap(['Web báo bốn nhóm: mã mới hợp lệ, mã trùng với danh sách, mã bị lặp trong phần vừa dán, và mã sai định dạng.',
          'Đây chỉ là kiểm tra, không thêm mã nào vào bảng. Quy tắc định dạng đang dựa theo mã giả, nên mã thật có thể bị báo sai.'], hl=css('.fi-no-notification'), toast=True)
    nav('Đối chiếu Salework', 'Đến màn quan trọng nhất của cuối ngày: Đối chiếu Salework.')

    # =====================================================================
    chapter('6. Đối chiếu Salework')
    top()
    card('Màn Đối chiếu Salework trả lời một câu hỏi', items=[
        'Dữ liệu skill gửi vào web có khớp với file Excel xuất từ Salework không?',
        'So theo mã phiếu trước, rồi so số lượng từng sản phẩm',
        'Bản phác thảo chưa đọc file: kết quả so là dữ liệu dựng sẵn'],
        say=['Màn này trả lời một câu hỏi: dữ liệu skill đã gửi có khớp với file Excel của Salework không. Web so theo mã phiếu trước, rồi đến số lượng.',
             'Nhắc lại, bản phác thảo chưa đọc file. Kết quả so mà bạn sắp thấy là ví dụ dựng sẵn.'])
    snap(['Khi chưa nạp file, dải màu xanh dương báo “Chưa có file để so”. Bảng đã có ba phiếu của skill, cột File Excel còn trống, kết quả là “Chờ file Excel”.'],
         hl=[css('.fi-callout', 'Chưa có file để so'), table()], tags=[1, 2])
    snap(['Dòng “Số đơn khớp mã vận đơn: 94 / 94” hiện chỉ là chữ cố định, web chưa so mã vận đơn nào. File Excel của Salework cũng không có mã vận đơn.'],
         hl=css('.fi-ta-header', 'Theo mã phiếu'))
    chot = hdr('Duyệt đối chiếu và chốt ngày')
    snap(['Đây là nút “Duyệt đối chiếu và chốt ngày”. Chỉ Admin nhìn thấy nút này. Lúc này nút đang mờ vì chưa so file.',
          'Rê chuột vào sẽ thấy gợi ý “Nạp file Excel và so sánh trước”. Bấm lúc này không có gì xảy ra.'], hl=chot, hover=chot)
    snap(['Biểu tượng mũi tên vòng bên cạnh là “Làm lại bản mẫu”. Bấm vào sẽ xoá ngay kết quả so, mọi lý do và trạng thái chốt, không hỏi lại.'],
         hl=hdr_icon(), hover=hdr_icon())
    snap(['Ô “Ngày đối chiếu” chọn ngày cần so. Bản mẫu chỉ có dữ liệu ngày 27/11. Nếu chọn 26/11, web báo ngày này skill chưa gửi dữ liệu.'],
         hl=field('Ngày đối chiếu'))
    snap(['Ô thứ hai là nơi nạp file Excel Salework. Chỉ nhận đuôi .xlsx, tối đa 5 MB. Bạn có thể kéo thả file vào, hoặc bấm “Tìm kiếm” để chọn.'],
         hl=field('File Excel Salework'))
    snap(['“Kết quả mẫu” chỉ có trong bản phác thảo. Vì web chưa đọc file, bạn chọn muốn xem ví dụ “Có lệch” hay “Khớp”.',
          'Khi mở lại trang, ô này tự về “Có lệch”, dù bảng vẫn giữ kết quả đã so trước đó.'], hl=field('Kết quả mẫu'))
    sosanh = btn('So sánh (kết quả mẫu)')
    snap(['Nút “So sánh” bắt đầu đối chiếu. Thử bấm khi chưa chọn file.'], hl=sosanh, click=sosanh)
    snap(['Web từ chối và báo “Chọn file Excel Salework trước khi so sánh”.'], hl=field('File Excel Salework'))
    upload()
    snap(['Mình chọn một file ví dụ và chờ tải lên xong. Dòng chữ đỏ còn lại là báo lỗi của lần bấm trước.',
          'Chọn nhầm file thì bấm dấu x trên file để bỏ. Chọn file thôi thì kết quả chưa đổi.'], hl=field('File Excel Salework'))
    snap(['Giờ bấm “So sánh”.'], hl=sosanh, click=sosanh)
    top()
    badges = [css('.fi-badge', t) for t in ('Khớp: 1', 'Lệch số lượng: 1', 'Không có trong Excel: 1', 'Skill gửi thiếu: 1')]
    snap(['So xong, dải đỏ báo còn 3 phiếu lệch cần ghi lý do. Nhãn trên menu cũng đổi thành số 3.'],
         hl=[css('.fi-callout', 'Còn 3 phiếu'), side('Đối chiếu Salework')], tags=[1, 2])
    snap(['Bốn nhãn đếm số phiếu theo kết quả. Số 0 sẽ có màu xám. Bốn nhãn này chỉ để xem, không bấm để lọc được.'], hl=badges)
    at = dict(scroll=row('EXMINHHOA01'), block='center')
    snap(['Một, “Khớp”: mã phiếu có ở cả hai bên và số lượng từng sản phẩm giống nhau. Phiếu này không cần làm gì thêm.'], hl=row('EX162421284'), **at)
    snap(['Hai, “Lệch số lượng”: cùng mã phiếu, nhưng ít nhất một sản phẩm có số lượng khác nhau. Hai cột ở bảng này chỉ là tổng, nên tổng bằng nhau vẫn có thể lệch.'], hl=row('EX180465447'), **at)
    snap(['Ba, “Không có trong Excel”: skill đã gửi phiếu này nhưng file Excel không có.'], hl=row('EX116042921'), **at)
    snap(['Bốn, “Skill gửi thiếu”: file Excel có phiếu mà skill không gửi. Phiếu ở dòng này được bịa ra để minh hoạ.'], hl=row('EXMINHHOA01'), **at)
    top()
    eye = rbtn('EX180465447', label='Chi tiết')
    snap(['Biểu tượng con mắt ở cuối dòng là “Chi tiết”. Mình mở phiếu bị lệch số lượng.'], hl=eye, click=eye)
    snap(['Hộp này so từng sản phẩm trong phiếu: một cột là skill gửi, một cột là file Excel. Ở ví dụ này chỉ Ủ 30ml khác nhau, skill gửi 7 còn Excel là 8.',
          'Hộp chỉ để xem, không tô màu dòng lệch. Bấm “Đóng” để quay lại.'], hl=modal(), click=mbtn('Đóng'))
    reason_btn = lambda code: rbtn(code, 'Ghi lý do')
    snap(['Dòng chưa khớp có thêm nút “Ghi lý do”. Cả Admin và Nhân viên đều bấm được.'],
         hl=reason_btn('EX180465447'), click=reason_btn('EX180465447'))
    do(min_('button.fi-select-input-btn'), 0.6, scroll=False)
    snap(['“Lý do” là ô bắt buộc, có năm lựa chọn: skill đọc sai số lượng, skill bỏ sót phiếu, file Excel lọc thiếu phiếu, phiếu bị huỷ, hoặc khác.'], hl=css('.fi-select-input-dropdown, [role=listbox]'), dim=False, keep_focus=True)
    do(min_('button.fi-select-input-btn'), 0.5, scroll=False)
    pick(min_('button.fi-select-input-btn'), 'Skill đọc sai số lượng')
    type_in(min_('textarea'), 'Ủ 30ml đọc sai', 0.5)
    snap(['Ô “Ghi chú” không bắt buộc, tối đa 200 ký tự.', 'Chọn lý do xong thì bấm “Gửi” để lưu. “Huỷ thao tác” thì đóng hộp, không lưu.'],
         hl=[mbtn('Gửi'), mbtn('Huỷ thao tác')], tags=[1, 2], click=mbtn('Gửi'))
    top()
    snap(['Lý do hiện ngay dưới kết quả, và số phiếu còn thiếu lý do giảm còn 2. Nút “Ghi lý do” của dòng này biến mất, hiện chưa có nút sửa hay xoá lý do.'],
         hl=[row('EX180465447'), css('.fi-callout', 'Còn 2 phiếu')], tags=[1, 2], toast=True)
    gap = section('Sản phẩm bị chênh')
    snap(['Phía dưới, khung “Sản phẩm bị chênh” cộng theo sản phẩm. Cột “Chênh” bằng số skill gửi trừ số trong file Excel.',
          'Số dương là skill gửi nhiều hơn file. Số âm là skill gửi ít hơn file.'], hl=gap, scroll=gap, block='end')
    snap(['Hai cột “Ngoài file” và “Sổ kho” chỉ hiện sau khi đã xác nhận phiếu xuất. Chai Gội FH 330ml mình thêm lúc nãy nằm ở cột “Ngoài file”.',
          'Dòng này đang chênh bằng 0, nhưng vẫn được hiện vì có hàng ngoài file.'],
         hl=css('tr', 'Gội FH 330ml', within='.fi-section'), scroll=gap, block='end')
    snap(['Cột “Sổ kho” ở đây là số skill gửi cộng hàng ngoài file. Nó không đọc từ màn Sổ kho, nên không dùng để kiểm chứng được.'],
         hl=gap, scroll=gap, block='end')
    top()
    snap(['Quay lại nút chốt. Sau khi so file, nút đã sáng, kể cả khi còn phiếu chưa có lý do. Mình thử bấm lúc còn thiếu 2 lý do.'],
         hl=chot, click=chot)
    snap(['Web mở hộp xác nhận, có nút “Xác nhận” và “Huỷ thao tác”. Hộp không liệt kê phiếu còn thiếu. Mình bấm “Xác nhận”.'],
         hl=modal(), click=mbtn('Xác nhận'))
    snap(['Web từ chối chốt và báo còn 2 phiếu không khớp chưa có lý do.'], hl=css('.fi-no-notification', 'Chưa chốt được'), toast=True)
    snap(['Ngày vẫn chưa chốt, và nút chốt vẫn còn đó.'], hl=chot)
    snap(['Vậy nên phải ghi đủ lý do. Mình ghi lý do cho hai phiếu còn lại.'],
         hl=[reason_btn('EX116042921'), reason_btn('EXMINHHOA01')], tags=[1, 2], scroll=row('EXMINHHOA01'))
    for code, why in (('EX116042921', 'File Excel lọc thiếu phiếu'), ('EXMINHHOA01', 'Skill bỏ sót phiếu')):
        top(); do(reason_btn(code)); pick(min_('button.fi-select-input-btn'), why); do(mbtn('Gửi'), 1.2, scroll=False)
    top()
    snap(['Khi mọi phiếu lệch đã có lý do, dải chuyển xanh “Không còn phiếu thiếu lý do”, và số trên menu biến mất.'],
         hl=[css('.fi-callout', 'Không còn phiếu thiếu lý do'), side('Đối chiếu Salework')], tags=[1, 2])
    snap(['Bấm “Duyệt đối chiếu và chốt ngày” lần nữa.'], hl=chot, click=chot)
    snap(['Đọc hộp xác nhận rồi bấm “Xác nhận”. Nếu chưa muốn chốt, bấm “Huỷ thao tác”.'],
         hl=[mbtn('Xác nhận'), mbtn('Huỷ thao tác')], tags=[1, 2], click=mbtn('Xác nhận'))
    top()
    snap(['Chốt thành công trên bản phác thảo. Web báo “Đã chốt ngày 27/11 (bản mẫu)”.'], hl=css('.fi-no-notification', 'Đã chốt ngày'), toast=True)
    snap(['Dải màu xanh lá báo ngày đã chốt và nút chốt biến mất. Sau khi chốt không ghi thêm được lý do, còn “Chi tiết” vẫn xem được.'],
         hl=css('.fi-callout', 'Ngày 27/11 đã chốt'))
    card('Nút chốt: bản phác thảo CHƯA khoá thật', items=[
        'Bấm “So sánh” lại (có file) hoặc “Làm lại bản mẫu”: mất lý do và trạng thái chốt, không hỏi. Nhân viên cũng làm được',
        'Màn Phiên in đơn không bị khoá theo',
        'Chưa lưu ai chốt, chốt lúc nào; không ghi vào Lịch sử sửa',
        'Chốt không bắt buộc phải xác nhận phiếu xuất trước'],
        say=['Điều cần nhớ về nút chốt. Hộp xác nhận ghi “Sau khi chốt, sửa gì cũng phải ghi lý do”, nhưng bản phác thảo chưa làm quy tắc này.',
             'Hiện nay, so sánh lại hoặc làm lại bản mẫu sẽ xoá trạng thái chốt mà không hỏi, kể cả khi người bấm là Nhân viên.',
             'Web chưa lưu ai là người chốt, và việc chốt không khoá màn Phiên in đơn. Chưa xác nhận phiếu xuất thì web vẫn cho chốt.',
             'Bản thật xử lý những điểm này thế nào vẫn cần bạn xác nhận.'])
    card('Khớp Excel chưa có nghĩa là hàng đã đúng', items=[
        'Khớp: dữ liệu web nhận giống dữ liệu trong file Salework',
        'Không chứng minh người nhặt hàng đã lấy đúng chai',
        'Đếm thật cho biết tồn trong kho có đúng với sổ không, không soát được từng đơn'],
        say=['Thêm một điều. Khớp với Excel chỉ cho biết hai nguồn số liệu giống nhau, không chứng minh hàng đã được nhặt đúng.',
             'Đếm kho thật cho biết hàng còn trong kho có đúng với sổ hay không, nhưng cũng không cho biết từng đơn đã nhặt đúng chưa.'])
    nav('Hàng bom, huỷ, hoàn', 'Mục cuối của nhóm Đơn hàng là “Hàng bom, huỷ, hoàn”.')

    # =====================================================================
    chapter('7. Hàng bom, huỷ, hoàn')
    snap(['Màn này để dành cho giai đoạn hai, gồm quét bàn giao, đơn bom và huỷ, kiểm hàng hoàn. Hiện chưa có nút nào dùng được.'], hl=css('.fi-empty-state'))
    nav('Sổ kho', 'Bây giờ sang phần kho. Đầu tiên là Sổ kho.')

    # =====================================================================
    chapter('8. Sổ kho')
    snap(['Sổ kho là danh sách hàng vào, ra, chuyển khu và điều chỉnh. Mỗi dòng ghi thời gian, loại, sản phẩm, số lượng và người ghi. Số âm là hàng đi ra.',
          'Các dòng “Xuất đơn” là dữ liệu mẫu cố định, không phải do lần xác nhận phiếu lúc nãy tạo ra.',
          'Cột “Trạng thái” để trống là dòng đã ghi. Dòng “Chờ Admin duyệt” hoặc “Từ chối” thì chưa tính vào tồn.'],
         hl=table(), dim=False)
    warn = css('.fi-callout', 'chờ duyệt')
    snap(['Khung vàng cho biết còn bao nhiêu đề xuất chờ duyệt. Admin bấm “Mở màn duyệt” để sang trang duyệt.'], hl=warn)
    ledger_filter = css('.fi-ta-ctn button', label='Lọc')
    snap(['Nút phễu mở bộ lọc theo loại giao dịch hoặc theo sản phẩm. Chọn xong bấm “Áp dụng bộ lọc”, muốn bỏ thì bấm “Đặt lại”.'],
         hl=ledger_filter, click=ledger_filter)
    snap(['Đây là hai ô lọc.'], hl=css('.fi-dropdown-panel', 'Loại'))
    key('Escape', 'Escape', 27); go('/admin/so-kho')
    snap(['“Ghi bút toán” dùng để ghi tay một lần hàng vào hoặc ra.'], hl=hdr('Ghi bút toán'), click=hdr('Ghi bút toán'))
    pick(min_('button.fi-select-input-btn', nth=0), 'Chuyển khu')
    snap(['Có bảy loại: nhập hàng, hàng hoàn, chuyển khu, quà bổ sung, mẫu hoặc KOC và live, gửi kho Shopee, hỏng hoặc bể. Các ô cần điền đổi theo loại.',
          'Ví dụ chuyển khu phải chọn cả khu đi và khu đến, web tự ghi thành hai dòng. Quà, hàng mẫu và hàng hỏng bể bắt buộc ghi lý do.'], hl=modal(), dim=False)
    snap(['Bấm “Ghi sổ” thì dòng được thêm ngay, không cần duyệt. Bút toán ghi thử chỉ được lưu tạm và không tính lại số tồn ở màn nào. Mình bấm huỷ.'],
         hl=[mbtn('Ghi sổ'), mbtn('Huỷ thao tác')], tags=[1, 2], scroll=mbtn('Ghi sổ'), click=mbtn('Huỷ thao tác'))
    top()
    snap(['“Đề xuất điều chỉnh” dùng khi muốn tăng hoặc giảm tồn. Khác với bút toán, đề xuất phải được Admin duyệt.'],
         hl=hdr('Đề xuất điều chỉnh'), click=hdr('Đề xuất điều chỉnh'))
    snap(['Chọn sản phẩm, khu, tăng hay giảm, số lượng và lý do. Nếu sửa cho một dòng đã ghi sai thì chọn thêm dòng đó. Dòng cũ không bị sửa.'], hl=modal(), dim=False)
    snap(['“Gửi đề xuất” đưa nó sang màn Duyệt điều chỉnh tồn. Mình chỉ xem nên bấm huỷ.'],
         hl=[mbtn('Gửi đề xuất'), mbtn('Huỷ thao tác')], tags=[1, 2], scroll=mbtn('Gửi đề xuất'), click=mbtn('Huỷ thao tác'))
    top()
    snap(['Biểu tượng mũi tên vòng ở đây xoá các dòng ghi thử, đề xuất mới và cả kết quả duyệt, không hỏi lại. Nên cẩn thận khi bấm.'],
         hl=hdr_icon(), hover=hdr_icon())
    nav('Đếm kho theo khu', 'Tiếp theo là màn Đếm kho theo khu.')

    # =====================================================================
    chapter('9. Đếm kho theo khu')
    snap(['Màn này để nhập số đếm thực tế, theo kiểu đếm mù: người đếm không nhìn thấy tồn sổ, chỉ ghi số mình đang thấy. Admin cũng vậy.'],
         hl=css('.fi-header', 'Đếm kho'))
    snap(['Mũi tên vòng ở góc trên là “Làm lại bản mẫu”. Bấm vào sẽ xoá ngay, không hỏi lại, mọi số đang đếm, số đã nộp và dòng hàng ra vào của cả hai vai.'],
         hl=hdr_icon(), hover=hdr_icon())
    snap(['Sáu thẻ từ khu A đến khu F, mỗi khu đếm và nộp riêng. Trang mở ra ở khu A, còn trống. Mình bấm sang khu D, nơi có ví dụ điền sẵn theo phiếu giấy ngày 25/11.'],
         hl=css('.fi-tabs'), click=css('.fi-tabs-item', 'Khu D'))
    top()
    time_field = field('Giờ đếm khu D')
    snap(['“Giờ đếm” là bắt buộc. Có thể tự gõ, hoặc bấm “Bây giờ” để lấy giờ hiện tại. Bên cạnh cho biết đã nhập bao nhiêu dòng.'], hl=section('Giờ đếm khu D'), scroll=time_field)
    block = css('fieldset', 'Ủ 10ml ·')
    snap(['Mỗi sản phẩm có ô “Thùng nguyên” và ô “Lẻ”. Ở ô thùng, bạn gõ phép tính như trên phiếu giấy. Ví dụ 3x224+1x462 là 3 thùng 224 chai cộng 1 thùng 462 chai.',
          'Web tự tính ra ô “Tổng”, bằng thùng nguyên cộng lẻ. Nếu bỏ trống cả hai ô thì tổng là “Chưa nhập”, khác với nhập số 0.'], hl=block, scroll=block)
    do(css('.fi-tabs-item', 'Khu A')); top()
    type_in(css('input[id="form.A.g330.thung"]'), '3y224', 2.0)
    bad = css('fieldset', 'Gội FH 330ml ·')
    snap(['Mình qua khu A để thử gõ sai, ví dụ gõ chữ y thay cho dấu nhân. Ô sẽ báo lỗi màu đỏ để bạn sửa.'], hl=bad, scroll=bad)
    combo = css('fieldset, .fi-section', 'Combo đóng sẵn', nth=0)
    snap(['Riêng khu A có thêm phần “Combo đóng sẵn”, đếm theo bộ. Màn này không tự tách combo ra sản phẩm lẻ.'], hl=combo, scroll=combo)
    do(css('.fi-tabs-item', 'Khu D'))
    top()
    submit = btn('Nộp số khu D')
    snap(['Mình quay lại khu D. Đếm xong thì bấm “Nộp số khu D”. Web chưa cho nộp nếu thiếu giờ đếm, còn ô nhập sai, hoặc khu chưa nhập dòng nào.'],
         hl=submit, scroll=submit, click=submit)
    snap(['Hộp xác nhận ghi giờ đếm và các dòng còn để trống. Nếu còn dòng trống, bạn phải đánh dấu xác nhận đã đếm và không có hàng, rồi mới bấm “Nộp”.'], hl=modal(), dim=False)
    if m.b.count(min_('input[type=checkbox]')):
        do(min_('input[type=checkbox]'), 0.5, scroll=False)
    snap(['Bấm “Nộp”.'], hl=mbtn('Nộp'), click=mbtn('Nộp'))
    top()
    recount = btn('Đếm lại khu D')
    snap(['Nộp xong, các ô của khu bị khoá, và thẻ khu D có dấu tích.'], hl=css('.fi-tabs-item', 'Khu D'))
    snap(['Muốn sửa thì bấm “Đếm lại khu D”, rồi xác nhận trong hộp hiện ra. Lần đếm mới bắt đầu từ ô trống.',
          'Số đã nộp được giữ tạm, không bị ghi đè, nhưng bản phác thảo chưa có chỗ để xem lại số đó.'], hl=recount, scroll=recount)
    move = btn('Ghi hàng ra, vào', exact=True)
    snap(['Cuối trang là phần “Hàng ra, vào sau giờ đếm”. Khi có hàng được lấy ra hoặc cho vào sau lúc đã đếm, bấm “Ghi hàng ra, vào”.'],
         hl=move, scroll=move, click=move)
    snap(['Chọn khu, sản phẩm, lấy ra hay cho vào, số chai và giờ. Bấm “Ghi” thì web chỉ lưu thêm một dòng, chưa tự cộng trừ vào số đếm. Nếu ghi nhầm, chính người đã ghi có nút “Bỏ dòng” để bỏ dòng đó.',
          'Mình chỉ xem nên bấm “Huỷ thao tác”.'], hl=modal(), dim=False, click=mbtn('Huỷ thao tác'))
    top()
    snap(['Lưu ý: trên bản phác thảo, số bạn nộp ở màn này chưa được chuyển sang Bảng chênh tồn.'], hl=css('.fi-tabs'))
    nav('Bảng chênh tồn', 'Giờ đến Bảng chênh tồn, chỉ dành cho Admin.')

    # =====================================================================
    chapter('10. Bảng chênh tồn')
    top()
    snap(['Bảng này so tồn trên sổ với số thực đếm của đợt kiểm 25/11. Các con số ở đây là dữ liệu mẫu cố định.',
          'Bốn ô tóm tắt chỉ để xem.'], hl=css('.fi-wi-stats-overview'))
    snap(['Mỗi dòng có tồn sổ, số thực đếm và mức chênh. DƯ là đếm được nhiều hơn sổ, THIẾU là ít hơn sổ, ĐỦ là khớp.',
          'Dòng lệch từ 5 trở lên được tô đỏ. Con số 5 này chỉ là ngưỡng mẫu.'], hl=table(), scroll=table(), block='start', dim=False)
    snap(['Cột “Trạng thái” cho biết dòng đó đang tới đâu, ví dụ Khớp, Chờ xử lý, Chờ duyệt điều chỉnh, Đang đếm lại, hay Đã ghi lý do.'],
         hl=table(), scroll=table(), block='start', dim=False)
    tools = css('.fi-ta-header-toolbar')
    snap(['Phía trên bảng có ô tìm sản phẩm, nút phễu để lọc dư, thiếu, đủ hoặc chỉ dòng lệch lớn, và nút chọn cột để hiện thêm số chênh lần trước. Bấm tiêu đề cột để sắp xếp.'],
         hl=tools, scroll=tools, block='start')
    detail = rbtn('Gội FH 330ml', 'Chi tiết theo khu')
    snap(['“Chi tiết theo khu” ở mỗi dòng cho xem số đếm từng khu.'], hl=detail, scroll=row('Gội FH 330ml'), click=detail)
    snap(['Hộp này tách số thực đếm theo từng khu, kèm một số giao dịch trong sổ kho mẫu. Danh sách giao dịch không lọc theo ngày, nên đừng coi đó là lý do gây lệch.'],
         hl=modal(), dim=False, click=mbtn('Đóng'))
    dots = rbtn('Gội FH 330ml', label='Thao tác')
    snap(['Nút ba chấm mở thêm thao tác cho dòng đó.'], hl=dots, scroll=row('Gội FH 330ml'), click=dots)
    item = lambda t: css('.fi-dropdown-list-item', t)
    snap(['“Yêu cầu đếm lại” và “Ghi lý do”. Mình mở yêu cầu đếm lại.'], hl=[item('Yêu cầu đếm lại'), item('Ghi lý do')], tags=[1, 2], click=item('Yêu cầu đếm lại'))
    snap(['Chọn khu cần đếm lại và người đếm. Theo thiết kế, người được giao không thấy tồn sổ hay mức chênh. Bấm “Gửi yêu cầu” thì dòng đổi thành “Đang đếm lại”.',
          'Khi đó đợt kiểm chưa chốt được. Bản phác thảo cũng chưa gửi yêu cầu sang màn Đếm kho. Mình bấm “Huỷ thao tác”, rồi mở lại nút ba chấm.'], hl=modal(), dim=False, click=mbtn('Huỷ thao tác'))
    do(dots);
    snap(['Còn đây là “Ghi lý do”.'], hl=item('Ghi lý do'), click=item('Ghi lý do'))
    snap(['Chọn lý do chênh. Ô “Ghi chú” chỉ bắt buộc khi chọn “Khác”. Ghi lý do không đổi tồn sổ. Muốn đổi tồn phải có đề xuất điều chỉnh được duyệt.',
          'Trang này không có nút tạo đề xuất. Đề xuất mới gửi từ Sổ kho, nhưng bản phác thảo chưa nối nó với bảng này. Mình bấm “Huỷ thao tác”.'], hl=modal(), dim=False, click=mbtn('Huỷ thao tác'))
    top()
    cond = section('Điều kiện chốt đợt kiểm')
    do(css('.fi-section-header', 'Điều kiện chốt đợt kiểm'))
    snap(['Bấm tiêu đề “Điều kiện chốt đợt kiểm” để mở khung. Có ba điều kiện: các khu đã nộp số, phiếu xuất không còn nháp, và chuyển khu đủ hai đầu.',
          'Tình trạng đang hiện là dữ liệu mẫu, chưa lấy từ màn Đếm kho, Phiên in đơn hay Sổ kho.'], hl=cond, scroll=cond)
    top()
    opener = hdr('Mở đợt kiểm')
    snap(['“Mở đợt kiểm” tạo đợt mới: tên đợt, mốc chốt chung và các khu tham gia.'], hl=opener, click=opener)
    snap(['Bản phác thảo chỉ lưu tên đợt và mốc chốt, còn bảng bên dưới vẫn là số của đợt 25/11. Mình bấm huỷ.'], hl=modal(), dim=False, click=mbtn('Huỷ thao tác'))
    top()
    closer = hdr('Chốt đợt kiểm')
    snap(['“Chốt đợt kiểm” dùng để khoá đợt kiểm khi đã xong. Lưu ý: bản phác thảo chưa khoá màn Đếm kho khi chốt.'], hl=closer, click=closer)
    snap(['Hộp cho biết điều kiện nào chưa đạt. Thử bấm chốt khi chưa đủ.'], hl=modal(), dim=False, click=mbtn('Chốt đợt kiểm'))
    snap(['Web từ chối và báo còn điều kiện chưa đạt. Phải đạt đủ cả ba mới chốt được. Hộp vẫn mở, mình đóng nó lại.'], hl=css('.fi-no-notification'), toast=True)
    close_modal(); top()
    preview = hdr('Xem thử')
    snap(['Nút “Xem thử” chỉ là công cụ của bản phác thảo. Mình bấm để mở ra.'], hl=preview, click=preview)
    sim = css('.fi-dropdown-list-item', 'Giả lập đủ điều kiện chốt')
    snap(['“Giả lập đủ điều kiện chốt” chỉ làm cả ba điều kiện thành “Đạt” để thử, chưa chốt gì. Mũi tên vòng bên dưới là làm lại bản mẫu, xoá ngay thao tác thử.'],
         hl=css('.fi-dropdown-panel', 'Giả lập'), click=sim)
    top()
    snap(['Giả lập xong, muốn chốt vẫn phải bấm “Chốt đợt kiểm”.'], hl=closer, click=closer)
    snap(['Cả ba điều kiện đã đạt. Mình bấm “Chốt đợt kiểm” trong hộp.'], hl=modal(), dim=False, click=mbtn('Chốt đợt kiểm'))
    top()
    snap(['Đợt được ghi là đã chốt. Nút “Yêu cầu đếm lại” và “Ghi lý do” ẩn đi. Tồn sổ không đổi. Chốt thật phải dựa trên dữ liệu thật, không phải giả lập.'],
         hl=css('.fi-header'), toast=True)
    nav('Duyệt điều chỉnh tồn', 'Tiếp theo là màn Duyệt điều chỉnh tồn.')

    # =====================================================================
    chapter('11. Duyệt điều chỉnh tồn')
    top()
    snap(['Đây là nơi Admin duyệt hoặc từ chối đề xuất tăng giảm tồn. Đề xuất đang chờ nằm trên cùng.'], hl=table(), dim=False)
    locked = rbtn('Gội Yoneya', 'Duyệt')
    snap(['Dòng này do chính Admin đề xuất, nên nút “Duyệt” bị khoá: không ai được tự duyệt đề xuất của mình. Nút “Từ chối” thì vẫn bấm được.',
          'Bản phác thảo chỉ có một tài khoản Admin, nên đề xuất này chưa ai duyệt được.'], hl=[locked, css('.tippy-box')], hover=locked)
    approve = rbtn('Ủ 50ml', 'Duyệt', exact=True)
    snap(['Đề xuất của nhân viên thì duyệt được. Mình bấm “Duyệt”.'], hl=approve, click=approve)
    snap(['Hộp nói rõ điều sẽ xảy ra: Sổ kho thêm một dòng “Điều chỉnh”, các dòng cũ giữ nguyên. Bấm “Duyệt” để đồng ý, hoặc “Huỷ thao tác”.'], hl=modal(), dim=False, click=mbtn('Duyệt'))
    snap(['Trạng thái đổi thành “Đã duyệt” và số trên menu giảm còn 2. Trong Sổ kho, dòng “Điều chỉnh” đang chờ nay được tính là đã ghi, và việc duyệt vào Lịch sử sửa.',
          'Chưa có nút hoàn tác từng đề xuất. Riêng mũi tên vòng ở góc phải xoá ngay mọi kết quả duyệt, từ chối và đề xuất mới. Con số tồn cũng chưa được tính lại.',
          'Rê chuột vào cột người đề xuất, sản phẩm hoặc trạng thái để xem mã, nguồn đề xuất và ghi chú xử lý.'],
         hl=[row('Ủ 50ml'), side('Duyệt điều chỉnh tồn')], tags=[1, 2], toast=True)
    reject = rbtn('Dầu dưỡng', 'Từ chối', exact=True)
    snap(['“Từ chối” dùng khi không đồng ý.'], hl=reject, click=reject)
    snap(['Phải ghi lý do từ chối. Tồn sổ giữ nguyên. Mình bấm huỷ.'], hl=modal(), dim=False, click=mbtn('Huỷ thao tác'))
    top()
    nav('Sản phẩm và combo', 'Cuối cùng là nhóm Quản trị, chỉ Admin thấy.')

    # =====================================================================
    chapter('12. Nhóm Quản trị')
    snap(['“Sản phẩm và combo” là danh mục sản phẩm: tên, tên ngắn, mã vạch, mã Salework, có vào thống kê và có trừ tồn hay không.',
          'Một số sản phẩm chưa có mã Salework được xác nhận.'], hl=table(0), dim=False)
    edit = rbtn('Ủ 50ml', 'Sửa')
    snap(['Nút “Sửa” mở thông tin của một sản phẩm.'], hl=edit, scroll=row('Ủ 50ml'), click=edit)
    snap(['Sửa xong phải ghi “Lý do sửa” rồi bấm “Lưu”, thay đổi sẽ vào Lịch sử sửa. Hiện các màn khác vẫn dùng danh mục mẫu cũ.',
          'Lần này mình không sửa gì nên bấm “Huỷ thao tác”.'], hl=modal(), dim=False, click=mbtn('Huỷ thao tác'))
    combos = table(1)
    snap(['Bên dưới là thành phần các combo, chỉ để xem. Thành phần này đang là giả định, cần bạn xác nhận.'], hl=combos, scroll=combos, block='end')
    top()
    nav('Tài khoản và quyền', 'Tiếp theo là Tài khoản và quyền.')
    add_user = hdr('Thêm tài khoản')
    snap(['Trang này có danh sách tài khoản. “Thêm tài khoản” mở hộp nhập tên hiển thị, tên đăng nhập và vai trò. Bản phác thảo không tạo tài khoản thật.'],
         hl=add_user, click=add_user)
    snap(['Đây là hộp thêm tài khoản. Mình bấm huỷ.'], hl=modal(), dim=False, click=mbtn('Huỷ thao tác'))
    top()
    snap(['Các mũi tên vòng ở nhóm Quản trị cũng là “Làm lại bản mẫu”: xoá ngay thao tác thử trên trang đó, không hỏi lại.'], hl=hdr_icon(), hover=hdr_icon())
    matrix = table(1)
    snap(['“Ma trận quyền” đề xuất ai được làm gì. Đây là đề xuất đang chờ xác nhận. Bảng này không điều khiển quyền thật của web, nên bạn hãy xem kỹ và góp ý.'],
         hl=matrix, scroll=matrix, block='start', dim=False)
    snap(['Đây là phần cuối của ma trận quyền.'], hl=matrix, scroll=matrix, block='end', dim=False)
    top()
    nav('Lịch sử sửa', 'Mục tiếp theo là Lịch sử sửa.')
    snap(['“Lịch sử sửa” cho xem ai sửa gì, lúc nào, giá trị cũ, giá trị mới và lý do. Trang chỉ để xem, có ô tìm kiếm và bộ lọc.',
          'Lần duyệt vừa rồi có trong bảng. Nhưng nhiều thao tác chưa được ghi vào đây, ví dụ xác nhận phiếu, ghi sổ kho, nộp số đếm, ghi lý do đối chiếu và chốt ngày.'], hl=table(), dim=False)
    nav('Báo cáo tháng', 'Còn lại là Báo cáo tháng.')
    snap(['“Báo cáo tháng” để dành cho giai đoạn ba, hiện chưa có chức năng.'], hl=css('.fi-empty-state'))

    # =====================================================================
    chapter('13. Vai Nhân viên')
    staff = btn('Nhân viên', exact=True)
    snap(['Giờ xem web bằng vai Nhân viên.'], hl=staff, click=staff)
    snap(['Menu của Nhân viên ngắn hơn: không có Bảng chênh tồn, Duyệt điều chỉnh tồn và nhóm Quản trị.'], hl=css('.fi-sidebar-nav'))
    snap(['Danh sách việc cần làm cũng khác: xác nhận phiếu xuất, đối chiếu cuối ngày và đếm kho.'], hl=table())
    do(side('Đối chiếu Salework')); top()
    snap(['Ở màn đối chiếu, Nhân viên vẫn nạp file, so sánh và ghi lý do, nhưng không có nút “Duyệt đối chiếu và chốt ngày”.'],
         hl=[field('File Excel Salework'), btn('So sánh (kết quả mẫu)')])
    snap(['Lưu ý: Nhân viên vẫn xoá được trạng thái Admin đã chốt, bằng mũi tên vòng hoặc bằng cách nạp file rồi so sánh lại. Theo mình, bản thật nên chặn cả hai.'],
         hl=[hdr_icon(), btn('So sánh (kết quả mẫu)')], tags=[1, 2], tagpos='left')
    do(side('Sổ kho')); top()
    snap(['Ở Sổ kho, Nhân viên không thấy các đề xuất mẫu chưa được duyệt của đợt kiểm 25/11, để giữ đếm mù. Dòng đã duyệt thì vẫn hiện.',
          'Lưu ý: đề xuất mới gửi từ màn Sổ kho vẫn hiện cho Nhân viên, kể cả khi đang chờ duyệt.'], hl=table(), dim=False)

    # =====================================================================
    chapter('14. Tổng kết')
    card('Tóm tắt một ngày làm việc', numbered=True, items=[
        'Phiên in đơn: xem phiếu, thêm hàng ngoài file, xác nhận phiếu xuất',
        'Đối chiếu Salework: nạp Excel, bấm So sánh',
        'Xem “Chi tiết” và “Ghi lý do” cho từng phiếu lệch',
        'Admin: “Duyệt đối chiếu và chốt ngày”'],
        say=['Tóm lại, mỗi ngày: vào Phiên in đơn để xem phiếu và xác nhận xuất. Cuối ngày vào Đối chiếu Salework, nạp Excel và bấm so sánh.',
             'Xem chi tiết, ghi lý do cho từng phiếu lệch, rồi Admin duyệt đối chiếu và chốt ngày.'])
    card('Khi kiểm kho', numbered=True, items=[
        'Admin mở đợt kiểm. Đếm mù và nộp từng khu',
        'Bảng chênh tồn: xem DƯ / THIẾU, yêu cầu đếm lại, ghi lý do',
        'Cần đổi tồn: gửi đề xuất ở Sổ kho, một Admin khác người đề xuất duyệt',
        'Đủ ba điều kiện thì Admin chốt đợt kiểm'],
        say=['Khi kiểm kho: Admin mở đợt kiểm, các khu được đếm và nộp. Admin xem bảng chênh, yêu cầu đếm lại hoặc ghi lý do.',
             'Nếu cần đổi tồn thì gửi đề xuất ở Sổ kho, để một Admin không phải người đề xuất duyệt. Đủ ba điều kiện thì chốt đợt kiểm.'])
    card('Những việc bản thật còn phải làm', items=[
        'Nhận dữ liệu từ skill in đơn và đọc file Excel Salework',
        'Đăng nhập, phân quyền, lưu dữ liệu thật',
        'Nối Đếm kho với Bảng chênh; xác nhận xuất thì trừ tồn',
        'Chốt ngày phải khoá thật và ghi lại lịch sử'],
        say=['Bản thật còn phải làm: nhận dữ liệu từ skill in đơn và đọc file Excel Salework. Thêm đăng nhập, phân quyền và lưu dữ liệu thật.',
             'Nối đếm kho với bảng chênh, xác nhận xuất thì trừ tồn. Chốt ngày phải khoá thật và có ghi lại lịch sử.',
             'Cảm ơn bạn đã xem. Nếu màn nào chưa đúng với cách làm ở kho, hãy ghi lại để mình sửa.'])
