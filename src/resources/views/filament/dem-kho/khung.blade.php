@php
    $p = $getLivewire();
    $man = $p->man();
@endphp

<style>
    .dk { --dk-line: var(--gray-200); --dk-soft: var(--gray-50); --dk-text: var(--gray-950); --dk-mute: var(--gray-500); --dk-bg: #fff; --dk-ok: var(--success-600); --dk-warn: var(--warning-600); --dk-bad: var(--danger-600); color: var(--dk-text); min-width: 0; max-width: 100%; overflow-x: clip; }
    .dark .dk { --dk-line: var(--gray-700); --dk-soft: var(--gray-800); --dk-text: #fff; --dk-mute: var(--gray-400); --dk-bg: var(--gray-900); --dk-ok: var(--success-400); --dk-warn: var(--warning-400); --dk-bad: var(--danger-400); }
    .dk-chips { max-width: 100%; display: flex; gap: .5rem; overflow-x: auto; padding-bottom: .25rem; }
    .dk-chip { flex: none; border: 1px solid var(--dk-line); background: var(--dk-bg); border-radius: .75rem; padding: .5rem 1rem; font-weight: 600; font-size: .9rem; cursor: pointer; color: var(--dk-text); }
    .dk-chip.on { border-color: var(--primary-600); background: var(--primary-600); color: #fff; }
    .dk-chip small { margin-inline-start: .35rem; font-weight: 500; opacity: .85; }
    .dk-bar { position: sticky; top: 4rem; z-index: 20; display: flex; flex-wrap: wrap; align-items: center; gap: .75rem 1rem; margin-top: .75rem; padding: .625rem .875rem; background: var(--dk-bg); border: 1px solid var(--dk-line); border-radius: .75rem; box-shadow: 0 1px 2px rgb(0 0 0 / .05); }
    .dk-bar-main { flex: 1 1 12rem; min-width: 0; }
    .dk-bar-main b { font-size: 1.05rem; }
    .dk-bar-main span { color: var(--dk-mute); font-size: .85rem; margin-inline-start: .5rem; }
    .dk-prog { height: .3rem; margin-top: .35rem; border-radius: 9999px; background: var(--dk-line); overflow: hidden; }
    .dk-prog > i { display: block; height: 100%; background: var(--primary-600); transition: width .2s; }
    .dk-gio { display: flex; align-items: center; gap: .4rem; }
    .dk-gio label { font-size: .8rem; color: var(--dk-mute); }
    .dk-in { width: 100%; min-width: 0; height: 2.5rem; border: 1px solid var(--dk-line); border-radius: .5rem; padding: 0 .6rem; background: var(--dk-bg); color: var(--dk-text); font-size: 1rem; }
    .dk-in:focus { outline: 2px solid var(--primary-600); outline-offset: -1px; }
    .dk-in:disabled { background: var(--dk-soft); color: var(--dk-mute); }
    .dk-gio .dk-in { width: 7rem; }
    .dk-link { background: none; border: 0; color: var(--primary-600); font-size: .85rem; cursor: pointer; padding: 0; }
    .dk-note { margin-top: .75rem; padding: .6rem .875rem; border-radius: .75rem; background: var(--dk-soft); border: 1px solid var(--dk-line); font-size: .9rem; }
    .dk-list { margin-top: .75rem; border: 1px solid var(--dk-line); border-radius: .75rem; background: var(--dk-bg); overflow: hidden; }
    .dk-head, .dk-row { display: grid; grid-template-columns: minmax(0, 1fr) 12rem 7rem 6rem; gap: .5rem; align-items: center; padding: .4rem .875rem; }
    .dk-head { background: var(--dk-soft); color: var(--dk-mute); font-size: .78rem; font-weight: 600; text-transform: uppercase; letter-spacing: .03em; }
    .dk-row { border-top: 1px solid var(--dk-line); }
    .dk-row:focus-within { background: var(--dk-soft); }
    .dk-name { min-width: 0; font-weight: 500; }
    .dk-name small { margin-inline-start: .4rem; color: var(--dk-mute); font-weight: 400; }
    .dk-tong { text-align: end; font-weight: 700; font-size: 1.05rem; font-variant-numeric: tabular-nums; }
    .dk-tong.rong { color: var(--dk-mute); font-weight: 400; }
    .dk-tong.sai { color: var(--dk-bad); }
    .dk-sec { padding: .5rem .875rem; background: var(--dk-soft); border-top: 1px solid var(--dk-line); font-size: .8rem; font-weight: 600; color: var(--dk-mute); }
    .dk-row.combo { grid-template-columns: minmax(0, 1fr) 7rem; }
    .dk-card { margin-top: .75rem; border: 1px solid var(--dk-warn); border-radius: .75rem; padding: .75rem .875rem; background: var(--dk-bg); }
    .dk-card .dk-row { border: 0; padding-inline: 0; grid-template-columns: minmax(0, 1fr) 9rem 6rem 6rem auto; }
    .dk-rv { margin-top: .75rem; border: 1px solid var(--dk-line); border-radius: .75rem; background: var(--dk-bg); }
    .dk-rv > summary { cursor: pointer; padding: .7rem .875rem; font-weight: 600; font-size: .9rem; }
    .dk-rv-body { padding: 0 .875rem .75rem; font-size: .9rem; }
    .dk-rv-row { display: flex; gap: .75rem; align-items: center; padding: .3rem 0; border-top: 1px solid var(--dk-line); }
    .dk-rv-row .pos { color: var(--dk-ok); font-weight: 600; }
    .dk-rv-row .neg { color: var(--dk-bad); font-weight: 600; }
    .dk-empty { margin-top: 1rem; padding: 2rem 1rem; text-align: center; border: 1px dashed var(--dk-line); border-radius: .75rem; color: var(--dk-mute); }
    @media (max-width: 40rem) {
        .dk-head { display: none; }
        .dk-row { grid-template-columns: minmax(0, 1fr) 6rem 5rem; row-gap: .25rem; padding: .5rem .75rem; }
        .dk-row .dk-name { grid-column: 1 / -1; }
        .dk-row .dk-thung { grid-column: 1 / 2; }
        .dk-row.combo { grid-template-columns: minmax(0, 1fr) 6rem; }
        .dk-row.combo .dk-name { grid-column: auto; }
        .dk-card .dk-row { grid-template-columns: 1fr 1fr; }
        .dk-card .dk-name, .dk-card .dk-btn { grid-column: 1 / -1; }
        .dk-bar { top: 3.5rem; padding: .5rem .625rem; }
        .dk-bar-main { flex-basis: 100%; }
        .dk-gio .dk-in { width: 6.5rem; }
    }
</style>

<div class="dk">
    @if ($man === null)
        <div class="dk-empty">Chưa có đợt kiểm đang mở.</div>
    @else
        {{-- Yêu cầu đếm lại giao cho tôi --}}
        @foreach ($p->demLaiCuaToi() as $y)
            <div class="dk-card" wire:key="dl-{{ $y['id'] }}">
                <div style="font-weight:600;margin-bottom:.4rem">Đếm lại · {{ $y['ten_sp'] }} · {{ $y['ten_khu'] }}</div>
                <div class="dk-row">
                    <div class="dk-name">Số đang thấy</div>
                    <input class="dk-in" inputmode="tel" placeholder="Thùng, VD: 3x48" wire:model.blur="demLai.{{ $y['id'] }}.thung">
                    <input class="dk-in" inputmode="numeric" placeholder="Lẻ" wire:model.blur="demLai.{{ $y['id'] }}.le">
                    <input class="dk-in" type="time" wire:model.blur="demLai.{{ $y['id'] }}.gio">
                    <div class="dk-btn"><x-filament::button size="sm" wire:click="nopDemLai('{{ $y['id'] }}')">Nộp</x-filament::button></div>
                </div>
            </div>
        @endforeach

        {{-- Chọn khu --}}
        <div class="dk-chips" style="margin-top:.25rem">
            @foreach ($man['khu'] as $ma => $k)
                <button type="button" wire:key="chip-{{ $ma }}" wire:click="chonKhu('{{ $ma }}')" class="dk-chip {{ $ma === $p->khu ? 'on' : '' }}">
                    Khu {{ $ma }}@if ($k['da_nop'])<small>✓</small>@endif
                </button>
            @endforeach
        </div>

        @php
            $k = $man['khu'][$p->khu] ?? array_values($man['khu'])[0];
            $ma = $k['ma'];
            $khoa = ! $k['duoc_nop'];
            $dong = $p->soDongDaNhap($ma);
            $tong = count($k['san_pham']) + ($ma === 'A' ? count($p->dsCombo()) : 0);
            $sanPham = \App\Support\Kho\DanhMuc::sanPham()->all();
        @endphp

        {{-- Thanh tiến độ và nút nộp luôn trong tầm mắt --}}
        <div class="dk-bar" wire:key="bar-{{ $ma }}">
            <div class="dk-bar-main">
                <b>{{ $k['ten'] }}</b><span>{{ $dong }}/{{ $tong }} dòng</span>
                <div class="dk-prog"><i style="width: {{ $tong ? round($dong / $tong * 100) : 0 }}%"></i></div>
            </div>
            @if (! $k['da_nop'])
                <div class="dk-gio">
                    <label for="gio-{{ $ma }}">Giờ đếm</label>
                    <input id="gio-{{ $ma }}" class="dk-in" type="time" wire:model.blur="gio.{{ $ma }}" @disabled($khoa)>
                    <button type="button" class="dk-link" wire:click="gioHienTai">Bây giờ</button>
                </div>
                {{ $p->nopAction }}
            @endif
        </div>

        @if ($k['da_nop'])
            <div class="dk-note">
                @if ($k['nop']['cua_toi'])
                    ✓ Đã nộp lúc {{ substr($k['nop']['luc_nop'], 11, 5) }} · đếm {{ $k['nop']['gio_dem'] }}. Cần sửa → Admin gửi đếm lại.
                @else
                    {{ $k['nop']['ten_nguoi'] }} đã nộp. Cần sửa → Admin gửi đếm lại.
                @endif
            </div>
        @endif

        @if (! $k['da_nop'] || $k['nop']['cua_toi'])
            <div class="dk-list" wire:key="list-{{ $ma }}">
                <div class="sf-count-hint" style="margin-bottom:.5rem">
                    Nhập <b>số thùng × số chai mỗi thùng</b> vào ô Thùng nguyên (ví dụ <b>3x48</b> là 3 thùng 48 chai), chai lẻ ghi vào ô Lẻ. Tổng tự cộng.
                </div>
                <div class="dk-head"><div>Sản phẩm</div><div>Thùng nguyên</div><div>Lẻ</div><div style="text-align:end">Tổng</div></div>
                @foreach ($k['san_pham'] as $sp)
                    @php
                        $thung = data_get($p->so, "{$ma}.{$sp}.thung", '');
                        $le = data_get($p->so, "{$ma}.{$sp}.le", '');
                    @endphp
                    <div class="dk-row" wire:key="r-{{ $ma }}-{{ $sp }}" x-data="{ t: @js((string) $thung), l: @js((string) $le), get tong() { return window.dkTinh(this.t, this.l) } }">
                        <div class="dk-name">{{ $sanPham[$sp]['ten'] ?? $sp }}<small>{{ $sanPham[$sp]['ngan'] ?? '' }}</small></div>
                        <input class="dk-in dk-thung" inputmode="tel" autocomplete="off" placeholder="VD: 3x48" aria-label="Thùng nguyên · {{ $sanPham[$sp]['ten'] ?? $sp }}"
                               x-model="t" wire:model.blur="so.{{ $ma }}.{{ $sp }}.thung" @disabled($khoa)>
                        <input class="dk-in" inputmode="numeric" autocomplete="off" placeholder="0" aria-label="Lẻ · {{ $sanPham[$sp]['ten'] ?? $sp }}"
                               x-model="l" wire:model.blur="so.{{ $ma }}.{{ $sp }}.le" @disabled($khoa)>
                        <div class="dk-tong" :class="{ rong: tong === '', sai: tong === null }"
                             x-text="tong === '' ? '—' : (tong === null ? 'Sai' : tong.toLocaleString('vi-VN'))"></div>
                    </div>
                @endforeach

                @if ($ma === 'A')
                    <div class="dk-sec">Combo đóng sẵn (đếm theo bộ)</div>
                    @foreach ($p->dsCombo() as $id => $ten)
                        <div class="dk-row combo" wire:key="c-{{ $id }}">
                            <div class="dk-name">{{ $ten }}</div>
                            <input class="dk-in" inputmode="numeric" autocomplete="off" placeholder="0" aria-label="{{ $ten }} (bộ)"
                                   wire:model.blur="combo.{{ $id }}" @disabled($khoa)>
                        </div>
                    @endforeach
                @endif
            </div>
        @endif

        {{-- Hàng ra, vào sau giờ đếm --}}
        @php $luot = \App\Support\Kho\DotKiem::luotRaVao($man['dot']['id']); @endphp
        <details class="dk-rv" @if ($luot->isNotEmpty()) open @endif>
            <summary>Di chuyển hàng @if ($luot->isNotEmpty())({{ $luot->count() }})@endif</summary>
            <div class="dk-rv-body">
                @foreach ($luot as $r)
                    <div class="dk-rv-row" wire:key="rv-{{ $r['id'] }}">
                        <span>{{ $r['gio'] }}</span>
                        <span style="flex:1"><b>{{ $r['ten_sp'] }}</b> · {{ $r['so'] }}
                            <span style="color:var(--dk-mute)">· {{ $r['tu'] ? 'Khu '.$r['tu'] : 'Ngoài kho' }} → {{ $r['den'] ? 'Khu '.$r['den'] : 'Ngoài kho' }}@if (! $r['hai_dau'] && $r['tu'] && $r['den']) (khu kia không đếm đợt này)@endif @if ($r['ly_do'] && $r['ly_do'] !== 'Chuyển khu')· {{ $r['ly_do'] }}@endif</span>
                        </span>
                        @if ($r['duoc_bo'])<button type="button" class="dk-link" wire:click="boRaVao('{{ $r['id'] }}')">Bỏ</button>@endif
                    </div>
                @endforeach
                <div style="margin-top:.5rem">{{ $p->raVaoAction }}</div>
            </div>
        </details>
    @endif
</div>
