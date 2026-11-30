@php
    // Khi Livewire cập nhật trang, đường dẫn thật là /livewire/update: lấy lại đường dẫn gốc để khung không biến mất.
    $duongDan = trim(str_starts_with(request()->path(), 'livewire') ? \Livewire\Livewire::originalPath() : request()->path(), '/');
    $khoa = explode('/', $duongDan)[1] ?? 'hom-nay';
    $hd = config("huong_dan.{$khoa}");
    $dinhDang = fn (string $s): string => preg_replace('/\*\*(.+?)\*\*/u', '<b>$1</b>', e($s));
@endphp
@if ($hd)
    <div class="sf-guide-wrap" x-data="{ mo: (localStorage.getItem('sf-hd-{{ $khoa }}') ?? '1') === '1', dat(v) { this.mo = v; localStorage.setItem('sf-hd-{{ $khoa }}', v ? '1' : '0') } }" data-testid="huong-dan-trang">
        <div class="sf-guide" x-show="mo" x-cloak>
            <div class="sf-guide-head">
                <span class="sf-guide-ico"><svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M10 2a6 6 0 00-3.5 10.9c.3.3.5.7.5 1.1v.5a1 1 0 001 1h4a1 1 0 001-1V14c0-.4.2-.8.5-1.1A6 6 0 0010 2zM8 17.5a.75.75 0 01.75-.75h2.5a.75.75 0 010 1.5h-2.5A.75.75 0 018 17.5z"/></svg></span>
                <div class="sf-guide-purpose">{!! $dinhDang($hd['muc_dich']) !!}</div>
                <button type="button" class="sf-guide-toggle" x-on:click="dat(false)">Ẩn</button>
            </div>
            <ol class="sf-guide-steps">
                @foreach ($hd['cac_buoc'] as $b)
                    <li>{!! $dinhDang($b) !!}</li>
                @endforeach
            </ol>
            @isset($hd['meo'])
                <div class="sf-guide-tip"><b>Lưu ý:</b> {!! $dinhDang($hd['meo']) !!}</div>
            @endisset
        </div>
        <button type="button" class="sf-guide-mini" x-show="! mo" x-cloak x-on:click="dat(true)">
            <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zM8.94 7.2a1.5 1.5 0 112.1 1.9c-.6.5-1.04.97-1.04 1.9v.2a.75.75 0 001.5 0v-.2c0-.15.05-.25.4-.55A3 3 0 107.5 7.2a.75.75 0 101.44.4zM10 14.5a.9.9 0 100-1.8.9.9 0 000 1.8z" clip-rule="evenodd"/></svg>
            Xem hướng dẫn trang này
        </button>
    </div>
@endif
