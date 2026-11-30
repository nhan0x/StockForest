<div data-testid="hanh-trinh">
    <div class="sf-journey">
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
                    <b>{{ $hienTai['tieu_de'] }}</b>
                </div>
                <a href="{{ $hienTai['url'] }}">{{ $hienTai['nut'] }} →</a>
            </div>
        @else
            <div class="sf-next sf-next--done" data-testid="viec-tiep-theo">
                <div class="sf-next-text">
                    <b>Đã xong hôm nay</b>
                </div>
            </div>
        @endif
    </div>
</div>
