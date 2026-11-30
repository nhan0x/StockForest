<div data-testid="hanh-trinh" x-data="{ chao: localStorage.getItem('sf-da-chao') !== '1' }">
    <div class="sf-welcome" x-show="chao" x-cloak style="margin-bottom:1rem">
        <p><b>Lần đầu dùng StockForest?</b> Xem hướng dẫn 2 phút để biết một ngày làm việc diễn ra thế nào.</p>
        <button type="button" x-on:click="$dispatch('open-modal', { id: 'sf-huong-dan' })">Xem hướng dẫn</button>
        <button type="button" class="ghost" x-on:click="chao = false; localStorage.setItem('sf-da-chao', '1')">Đã biết, ẩn đi</button>
    </div>

    <div class="sf-journey">
        <h3>Hành trình hôm nay</h3>
        <ol class="sf-steps">
            @foreach ($buoc as $b)
                <li class="sf-step {{ $b['trang_thai'] }}">
                    <a href="{{ $b['url'] }}" title="{{ $b['ten'] }}">
                        <span class="sf-dot">
                            @if ($b['xong'])
                                <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 010 1.4l-7.5 7.5a1 1 0 01-1.4 0L3.3 9.7a1 1 0 111.4-1.4l3.8 3.8 6.8-6.8a1 1 0 011.4 0z" clip-rule="evenodd"/></svg>
                            @else
                                {{ $b['so'] }}
                            @endif
                        </span>
                        <span>
                            <span class="sf-step-name" style="display:block">{{ $b['ten'] }}</span>
                            <span class="sf-step-note" style="display:block">{{ $b['ghi_chu'] }}</span>
                        </span>
                    </a>
                </li>
            @endforeach
        </ol>

        @if ($hienTai)
            <div class="sf-next" data-testid="viec-tiep-theo">
                <div class="sf-next-text">
                    <small>Việc tiếp theo</small>
                    <b>{{ $hienTai['tieu_de'] }}</b>
                    <span>{{ $hienTai['mo_ta'] }}</span>
                </div>
                <a href="{{ $hienTai['url'] }}">{{ $hienTai['nut'] }} →</a>
            </div>
        @else
            <div class="sf-next sf-next--done" data-testid="viec-tiep-theo">
                <div class="sf-next-text">
                    <small>Hoàn tất</small>
                    <b>Đã xong mọi bước trong ngày</b>
                    <span>Số liệu đã chốt. Bạn có thể xem báo cáo hoặc lịch sử thay đổi.</span>
                </div>
            </div>
        @endif
    </div>
</div>
