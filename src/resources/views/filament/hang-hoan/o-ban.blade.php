{{--
    Ô bắn đơn hoàn: làm giống tab Bom-Hủy của sheet ĐƠN HÀNG. Máy quét gõ mã rồi Enter là lưu ngay;
    ô tự xoá và giữ con trỏ để bắn mã tiếp. Mã trùng hoặc sai thì kêu bíp và hiện đỏ.
--}}
<div
    class="sf-ban"
    data-testid="o-ban-hoan"
    x-data="{
        sanSang: false,
        dangGui: 0,
        bip() {
            try {
                const am = new (window.AudioContext || window.webkitAudioContext)();
                [0, 0.18].forEach((tre) => {
                    const dao = am.createOscillator();
                    const to = am.createGain();
                    dao.type = 'square';
                    dao.frequency.value = 240;
                    to.gain.value = 0.08;
                    dao.connect(to);
                    to.connect(am.destination);
                    dao.start(am.currentTime + tre);
                    dao.stop(am.currentTime + tre + 0.12);
                });
                setTimeout(() => am.close(), 600);
            } catch (e) {}
        },
        async ban() {
            const o = this.$refs.o;
            const ma = o.value.trim();
            o.value = '';
            if (ma === '') return;
            this.dangGui++;
            try {
                const kq = await $wire.banMa(ma);
                if (kq && kq.loi) this.bip();
            } finally {
                this.dangGui--;
            }
        },
    }"
    x-init="$nextTick(() => $refs.o?.focus())"
    x-on:click="if (! $event.target.closest('select, button, a, input')) $refs.o?.focus()"
>
    <div class="sf-ban-dau">
        <div class="sf-ban-so">
            Số đơn đã bắn hôm nay: <strong data-testid="so-don-da-ban">{{ $dem['hom_nay'] }}</strong>
            <span class="sf-ban-thang">· tháng {{ $thang }}: {{ $dem['thang'] }}</span>
            @if ($dem['trung_hom_nay'] > 0)
                <span class="sf-ban-thang">· bắn trùng hôm nay: {{ $dem['trung_hom_nay'] }}</span>
            @endif
        </div>
        <div class="sf-ban-do">ĐƠN TRÙNG LẶP SẼ BỊ TÔ ĐỎ</div>
    </div>

    @if ($coQuyen)
        <div class="sf-ban-hang">
            <div class="sf-ban-o" :class="sanSang ? 'is-san-sang' : ''">
                <input
                    x-ref="o"
                    wire:ignore
                    type="text"
                    inputmode="text"
                    autocomplete="off"
                    autocapitalize="characters"
                    spellcheck="false"
                    maxlength="5000"
                    aria-label="Mã vận đơn"
                    placeholder="Bắn mã vận đơn vào đây"
                    data-testid="o-nhap-ma"
                    x-on:keydown.enter.prevent="ban()"
                    x-on:keydown.tab="if ($el.value.trim() !== '') { $event.preventDefault(); ban() }"
                    x-on:focus="sanSang = true"
                    x-on:blur="sanSang = false"
                >
                <span class="sf-ban-den" x-text="dangGui > 0 ? 'Đang lưu…' : (sanSang ? 'Sẵn sàng bắn' : 'Bấm vào ô để bắn')"></span>
            </div>

            <label class="sf-ban-loai">
                <span>Loại</span>
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="loaiBan" aria-label="Loại kiện">
                        @foreach ($chonLoai as $khoa => $nhan)
                            <option value="{{ $khoa }}">{{ $nhan }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </label>
        </div>
    @else
        <p class="sf-ban-khong-quyen">Tài khoản này chỉ xem, không bắn mã được.</p>
    @endif

    @if ($lanBan !== [])
        <ol class="sf-ban-kq" data-testid="ket-qua-ban">
            @foreach ($lanBan as $r)
                <li @class(['is-loi' => $r['loi'], 'is-canh-bao' => ! $r['loi'] && ! $r['khop_don'], 'is-moi-nhat' => $loop->first])>
                    <code>{{ $r['ma'] }}</code>
                    <b>{{ $r['ten_ket_qua'] }}</b>
                    <span>{{ $r['thong_diep'] }}</span>
                    <time>{{ substr($r['luc'], 11) }}</time>
                </li>
            @endforeach
        </ol>
    @endif
</div>

<style>
.sf-ban {
    display: grid;
    gap: .75rem;
    padding: 1rem;
    border: 1px solid var(--sf-shopee-border);
    border-radius: var(--sf-radius);
    background: var(--sf-surface);
    box-shadow: var(--sf-shadow-xs);
}
.sf-ban-dau {
    display: flex;
    flex-wrap: wrap;
    align-items: stretch;
    gap: .5rem;
}
.sf-ban-so {
    flex: 1 1 18rem;
    padding: .6rem .9rem;
    border-radius: var(--sf-radius-sm);
    background: #f59e0b;
    color: #111827;
    font-weight: 700;
    font-size: 1.05rem;
}
.sf-ban-so strong { font-size: 1.35rem; }
.sf-ban-thang { font-weight: 600; font-size: .9rem; }
.sf-ban-do {
    display: flex;
    align-items: center;
    padding: .6rem .9rem;
    border-radius: var(--sf-radius-sm);
    background: #dc2626;
    color: #fff;
    font-weight: 700;
    font-size: .8rem;
    letter-spacing: .02em;
}
.sf-ban-hang {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-end;
    gap: .75rem;
}
.sf-ban-o {
    position: relative;
    flex: 1 1 22rem;
}
.sf-ban-o input {
    width: 100%;
    padding: .85rem 8.5rem .85rem 1rem;
    border: 2px solid var(--sf-border);
    border-radius: var(--sf-radius-sm);
    background: var(--sf-canvas);
    color: inherit;
    font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
    font-size: 1.25rem;
    font-weight: 600;
    letter-spacing: .03em;
    text-transform: uppercase;
    outline: none;
}
.sf-ban-o.is-san-sang input {
    border-color: var(--sf-ok);
    box-shadow: 0 0 0 4px rgb(5 150 105 / .15);
}
.sf-ban-den {
    position: absolute;
    top: 50%;
    right: .9rem;
    transform: translateY(-50%);
    font-size: .8rem;
    font-weight: 600;
    color: var(--gray-500);
    pointer-events: none;
}
.sf-ban-o.is-san-sang .sf-ban-den { color: var(--sf-ok); }
.sf-ban-loai {
    display: grid;
    gap: .25rem;
    min-width: 12rem;
    font-size: .8rem;
    font-weight: 600;
    color: var(--gray-600);
}
.dark .sf-ban-loai { color: var(--gray-300); }
.sf-ban-khong-quyen { font-size: .875rem; color: var(--gray-500); }
.sf-ban-kq {
    display: grid;
    gap: .3rem;
    margin: 0;
    padding: 0;
    list-style: none;
    font-size: .875rem;
}
.sf-ban-kq li {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    gap: .25rem .6rem;
    padding: .4rem .7rem;
    border-radius: var(--sf-radius-sm);
    background: rgb(5 150 105 / .08);
    opacity: .75;
}
.sf-ban-kq li.is-moi-nhat { opacity: 1; font-size: .95rem; }
.sf-ban-kq li.is-canh-bao { background: rgb(217 119 6 / .12); }
.sf-ban-kq li.is-loi { background: rgb(225 29 72 / .12); color: var(--sf-bad); }
.sf-ban-kq code { font-weight: 700; }
.sf-ban-kq time { margin-left: auto; color: var(--gray-500); font-variant-numeric: tabular-nums; }

/* Dòng bắn trùng trong bảng: tô đỏ như sheet. */
.fi-ta-row.sf-dong-trung,
.fi-ta-row.sf-dong-trung > td { background: rgb(254 226 226 / .75); }
.dark .fi-ta-row.sf-dong-trung,
.dark .fi-ta-row.sf-dong-trung > td { background: rgb(225 29 72 / .16); }
</style>
