@php
    $laAdmin = \App\Support\VaiTro::laAdmin();
    $buoc = [
        ['Phiên in đơn', 'Bảng thống kê ngày, note thiếu quà', '/admin/phien-in-don'],
        ['Vận đơn, hàng hoàn', 'Mã, bàn giao, kiện về', '/admin/van-don'],
        ['Đối chiếu Salework', 'Tải Excel, ghi lý do'.($laAdmin ? ', chốt ngày' : ''), '/admin/doi-chieu-salework'],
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
