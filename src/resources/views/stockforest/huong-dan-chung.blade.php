@php
    $laAdmin = \App\Support\VaiTro::laAdmin();
    $buoc = [
        ['Phiên in đơn', 'Skill gửi đơn vào. Kiểm số lượng, thêm quà hoặc hàng ngoài file, rồi <b>xác nhận phiếu xuất</b> để trừ kho.', '/admin/phien-in-don'],
        ['Vận đơn và hàng hoàn', 'Mã vận đơn tự có từ skill. Quét bàn giao cho hãng, quét kiện hoàn về và kiểm hàng.', '/admin/van-don'],
        ['Đối chiếu Salework (cuối ngày)', 'Tải file Excel Salework, so với số liệu đã ghi, ghi lý do cho phiếu lệch'.($laAdmin ? ', rồi <b>chốt ngày</b>.' : '. Admin sẽ chốt ngày.'), '/admin/doi-chieu-salework'],
        ['Đếm kho', 'Mỗi người đếm một khu, nhập số thùng và số lẻ rồi nộp. Bạn không thấy tồn sổ để số đếm khách quan.', '/admin/dem-kho'],
        ['Bảng chênh và duyệt điều chỉnh', 'So tồn sổ với thực đếm, tìm nguyên nhân lệch, đề xuất điều chỉnh và '.($laAdmin ? 'duyệt.' : 'chờ Admin duyệt.'), $laAdmin ? '/admin/bang-chenh' : '/admin/so-kho'],
    ];
@endphp
<x-filament::modal id="sf-huong-dan" width="3xl" :close-by-clicking-away="true" alignment="start">
    <x-slot name="heading">Một ngày làm việc với StockForest</x-slot>
    <x-slot name="description">Làm theo thứ tự từ 1 đến 5. Bấm vào từng bước để mở đúng màn hình.</x-slot>
    <div class="sf-tour">
        @foreach ($buoc as $i => [$ten, $mota, $url])
            <a class="sf-tour-card" href="{{ url($url) }}">
                <span class="sf-tour-num">{{ $i + 1 }}</span>
                <span><b>{{ $ten }}</b><span>{!! $mota !!}</span></span>
            </a>
        @endforeach
        <div>
            <p class="sf-tour-lead" style="font-weight:700;margin-bottom:.35rem">Ba điều cần nhớ</p>
            <ul class="sf-tour-rules">
                <li>Kho chỉ bị trừ sau khi bạn <b>xác nhận phiếu xuất</b>.</li>
                <li>Sổ kho <b>không sửa đè</b>. Nhập sai thì thêm một dòng điều chỉnh có ghi lý do.</li>
                <li>Mọi thay đổi đều được ghi lại: ai làm, lúc nào, vì sao (xem ở mục Lịch sử sửa).</li>
            </ul>
        </div>
    </div>
</x-filament::modal>
