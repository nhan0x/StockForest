@php
    $laAdmin = \App\Support\VaiTro::laAdmin();
    $buoc = [
        ['Phiên in đơn', 'Kiểm phiếu, xác nhận xuất', '/admin/phien-in-don'],
        ['Vận đơn, hàng hoàn', 'Mã, bàn giao, kiện về', '/admin/van-don'],
        ['Đối chiếu Salework', 'Tải Excel, ghi lý do'.($laAdmin ? ', chốt ngày' : ''), '/admin/doi-chieu-salework'],
        ['Đếm kho', 'Mỗi người một khu', '/admin/dem-kho'],
        [$laAdmin ? 'Bảng chênh' : 'Sổ kho', $laAdmin ? 'Đếm lại, điều chỉnh' : 'Xem nhập xuất', $laAdmin ? '/admin/bang-chenh' : '/admin/so-kho'],
    ];
@endphp
<x-filament::modal id="sf-huong-dan" width="3xl" :close-by-clicking-away="true" alignment="start">
    <x-slot name="heading">Một ngày làm việc</x-slot>
        <div class="sf-tour">
        @foreach ($buoc as $i => [$ten, $mota, $url])
            <a class="sf-tour-card" href="{{ url($url) }}">
                <span class="sf-tour-num">{{ $i + 1 }}</span>
                <span><b>{{ $ten }}</b><span>{!! $mota !!}</span></span>
            </a>
        @endforeach
    </div>
</x-filament::modal>
