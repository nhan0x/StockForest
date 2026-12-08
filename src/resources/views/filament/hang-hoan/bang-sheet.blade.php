{{--
    Màn bắn đơn hoàn: chép y tab Bom-Hủy của sheet ĐƠN HÀNG — cột A–H rộng theo tỉ lệ sheet (A–E vừa màn, F–H cuộn ngang),
    cột A chữ Arial nền trắng, B–H Times New Roman nền vàng nhạt, dòng 1–2 màu cam/đỏ đứng yên khi cuộn, cột số dòng đứng yên
    khi cuộn ngang, dòng cũ trên, dòng mới dưới, mã bắn trùng tô đỏ ô MÃ ĐƠN HÀNG.
    Ô bắn là ô MÃ ĐƠN HÀNG của dòng trống cuối cùng: máy quét gõ mã rồi Enter (hoặc Tab) là lưu, dòng mới hiện ngay phía trên.
--}}
<div
    class="sf-sheet"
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
        cuonXuong() {
            this.$nextTick(() => {
                const k = this.$refs.khung;
                if (k) k.scrollTop = k.scrollHeight;
            });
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
                this.cuonXuong();
            }
        },
    }"
    x-init="cuonXuong(); $nextTick(() => $refs.o?.focus())"
>
    <div class="sf-sheet-cong-cu">
        <input
            type="search"
            class="sf-sheet-tim"
            wire:model.live.debounce.400ms="timMa"
            placeholder="Tìm mã (như Ctrl+F)"
            aria-label="Tìm mã"
        >
        @if ($dangTim)
            <span>{{ count($dong) }} dòng có mã này</span>
        @elseif ($conDongCu)
            <span>Đang hiện {{ count($dong) }} dòng cuối / {{ $tong }} dòng</span>
            <button type="button" class="sf-sheet-nut" wire:click="hienThem">Hiện thêm dòng cũ</button>
        @endif
    </div>

    <div class="sf-sheet-khung" x-ref="khung">
        <table class="sf-sheet-bang">
            <colgroup>
                <col class="c-so"><col class="c-a"><col class="c-b"><col class="c-c"><col class="c-d">
                <col class="c-e"><col class="c-f"><col class="c-g"><col class="c-h">
            </colgroup>
            <thead>
                <tr class="sf-sheet-chu-cot">
                    <th class="so"></th>
                    @foreach (['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H'] as $cot)
                        <th>{{ $cot }}</th>
                    @endforeach
                </tr>
                <tr class="sf-sheet-d1">
                    <th class="so">1</th>
                    <td class="cam"></td>
                    <td class="cam so-don"><div><span>Số đơn hàng đã bắn: <span data-testid="so-don-da-ban">{{ $soDon }}</span></span></div></td>
                    <td class="cam"></td>
                    <td class="do-chu tran">ĐƠN TRÙNG LẶP SẼ BỊ TÔ ĐỎ</td>
                    <td class="do-chu"></td>
                    <td class="do-chu">MÃ ĐƠN</td>
                    <td class="do-chu"></td>
                    <td class="do-chu"></td>
                </tr>
                <tr class="sf-sheet-d2">
                    <th class="so">2</th>
                    <td class="cam trai">MÃ ĐƠN HÀNG</td>
                    <td class="cam">NGÀY GIỜ XỬ LÝ</td>
                    <td class="cam">MÃ2</td>
                    <td class="cam">ĐƠN VỊ</td>
                    <td class="cam"></td><td class="cam"></td><td class="cam"></td><td class="cam"></td>
                </tr>
            </thead>
            <tbody>
                @foreach ($dong as $d)
                    <tr wire:key="dong-{{ $d['id'] }}">
                        <th class="so">
                            <span class="so-chu">{{ $d['so_dong'] }}</span>
                            @if ($coQuyen)
                                <button
                                    type="button"
                                    class="sf-sheet-xoa"
                                    title="Xoá dòng {{ $d['so_dong'] }}"
                                    aria-label="Xoá dòng {{ $d['so_dong'] }}"
                                    wire:click="xoaDong({{ $d['id'] }})"
                                    wire:confirm="Xoá dòng {{ $d['so_dong'] }}{{ $d['ma'] === '' ? '' : ' ('.$d['ma'].')' }}?"
                                >×</button>
                            @endif
                        </th>
                        <td @class(['a', 'trung' => $d['trung']])>{{ $d['ma'] }}</td>
                        <td class="vang">{{ $d['ngay_gio'] }}</td>
                        <td class="vang">{{ $d['ma2'] }}</td>
                        <td class="vang">{{ $d['don_vi'] }}</td>
                        @foreach ($d['khac'] as $chu)
                            <td class="vang">
                                @if (preg_match('~\Ahttps?://\S+\z~i', $chu))
                                    <a href="{{ $chu }}" target="_blank" rel="noopener noreferrer">{{ $chu }}</a>
                                @else
                                    {{ $chu }}
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @endforeach

                @if (! $dangTim && $coQuyen)
                    <tr class="sf-sheet-moi" wire:key="dong-moi">
                        <th class="so">{{ $tong + 3 }}</th>
                        <td class="a" :class="sanSang ? 'dang-chon' : ''">
                            <input
                                x-ref="o"
                                wire:ignore
                                type="text"
                                inputmode="text"
                                autocomplete="off"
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
                        </td>
                        <td class="vang goi-y" x-text="dangGui > 0 ? 'Đang lưu…' : (sanSang ? 'Sẵn sàng bắn' : '← Bấm vào ô để bắn')"></td>
                        <td class="vang"></td><td class="vang"></td><td class="vang"></td>
                        <td class="vang"></td><td class="vang"></td><td class="vang"></td>
                    </tr>
                @endif
            </tbody>
        </table>
    </div>

    @unless ($coQuyen)
        <p class="sf-sheet-khong-quyen">Tài khoản này chỉ xem, không bắn mã được.</p>
    @endunless

    {{-- Trang có bảng thì Filament để bảng vẽ hộp thoại của nút; màn này không hiện bảng nên tự vẽ. --}}
    <x-filament-actions::modals />
</div>

<style>
.sf-sheet { display: grid; gap: .5rem; }
.sf-sheet-cong-cu {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: .5rem .75rem;
    font-size: .85rem;
    color: var(--gray-500);
}
.sf-sheet-tim {
    width: 16rem;
    padding: .35rem .6rem;
    border: 1px solid #c7c7c7;
    border-radius: 4px;
    background: #fff;
    color: #000;
    font-size: .85rem;
}
.sf-sheet-nut {
    padding: .3rem .6rem;
    border: 1px solid #c7c7c7;
    border-radius: 4px;
    background: #fff;
    color: #202124;
    font-size: .8rem;
}
.sf-sheet-khung {
    max-height: calc(100vh - 15rem);
    min-height: 24rem;
    overflow: auto;
    border: 1px solid #c7c7c7;
    background: #fff;
}
.sf-sheet-bang {
    /* Cột rộng theo sheet (px): A 282, B 302, C 175, D 203, E 249, F 249, G 203, H 203; A–E vừa khung như khi mở sheet. */
    width: 148%;
    min-width: 75rem;
    border-collapse: separate;
    border-spacing: 0;
    table-layout: fixed;
    font-family: 'Times New Roman', Times, serif;
    font-size: 16px;
    color: #000;
}
.sf-sheet-bang .c-so { width: 46px; }
.sf-sheet-bang .c-a { width: 15.11%; }
.sf-sheet-bang .c-b { width: 16.18%; }
.sf-sheet-bang .c-c { width: 9.38%; }
.sf-sheet-bang .c-d { width: 10.88%; }
.sf-sheet-bang .c-e,
.sf-sheet-bang .c-f { width: 13.34%; }
.sf-sheet-bang .c-g,
.sf-sheet-bang .c-h { width: 10.88%; }
.sf-sheet-bang td,
.sf-sheet-bang th {
    padding: 0 4px;
    height: 24px;
    border-right: 1px solid #e2e2e2;
    border-bottom: 1px solid #e2e2e2;
    text-align: center;
    vertical-align: middle;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: clip;
}
.sf-sheet-bang thead { position: sticky; top: 0; z-index: 2; }
.sf-sheet-chu-cot th,
.sf-sheet-bang th.so {
    background: #f8f9fa;
    color: #5f6368;
    font-family: Arial, sans-serif;
    font-size: 11px;
    font-weight: 400;
}
.sf-sheet-chu-cot th { height: 22px; border-bottom-color: #c7c7c7; }
.sf-sheet-bang th.so { position: sticky; left: 0; z-index: 1; padding: 0 2px; border-right-color: #c7c7c7; }
.sf-sheet-bang .cam { background: #ff9900; font-weight: 700; }
.sf-sheet-bang .trai,
.sf-sheet-bang td.a { text-align: left; }
.sf-sheet-d1 td,
.sf-sheet-d1 th { height: 62px; }
/* Như sheet: chữ canh phải trong ô B1, dài quá thì tràn sang ô A1 (ô B1 hẹp hơn trên sheet). */
.sf-sheet-d1 .so-don { font-size: 22.67px; overflow: visible; }
.sf-sheet-d1 .so-don > div { display: flex; justify-content: flex-end; white-space: nowrap; }
.sf-sheet-d1 .do-chu {
    background: #ff0000;
    color: #ffff00;
    font-size: 10.67px;
    font-weight: 700;
}
/* Chữ dài hơn ô D1 thì tràn sang ô đỏ bên phải như sheet. */
.sf-sheet-d1 .do-chu.tran { overflow: visible; }
.sf-sheet-d2 td,
.sf-sheet-d2 th { height: 48px; }
.sf-sheet-d2 .cam { border-bottom: 3px solid #bdbdbd; }
.sf-sheet-d2 th.so { border-bottom: 3px solid #bdbdbd; }
.sf-sheet-bang td.a { background: #fff; font-family: Arial, sans-serif; font-size: 13.33px; }
.sf-sheet-bang td.a.trung { background: #ff0000; }
.sf-sheet-bang td.vang { background: #fff2cc; }
.sf-sheet-bang td.vang a { color: #1155cc; text-decoration: underline; }
.sf-sheet-xoa {
    display: none;
    padding: 0 6px;
    border: 1px solid #d93025;
    border-radius: 3px;
    background: #fff;
    color: #d93025;
    font-family: Arial, sans-serif;
    font-size: 13px;
    line-height: 18px;
    cursor: pointer;
}
.sf-sheet-bang tbody tr:hover .sf-sheet-xoa,
.sf-sheet-xoa:focus { display: inline-block; }
.sf-sheet-bang tbody tr:hover .so-chu { display: none; }
.sf-sheet-moi td,
.sf-sheet-moi th { position: sticky; bottom: 0; z-index: 1; border-top: 1px solid #e2e2e2; }
.sf-sheet-bang .sf-sheet-moi th.so { z-index: 2; }
.sf-sheet-moi td.a { padding: 0; }
.sf-sheet-moi td.a.dang-chon { box-shadow: inset 0 0 0 2px #1a73e8; }
.sf-sheet-moi input {
    width: 100%;
    height: 100%;
    padding: 0 6px;
    border: 0;
    outline: none;
    background: transparent;
    color: #000;
    font: inherit;
}
.sf-sheet-moi input::placeholder { color: #9aa0a6; }
.sf-sheet-moi .goi-y { color: #80868b; font-size: 13px; font-family: Arial, sans-serif; }
.sf-sheet-khong-quyen { font-size: .875rem; color: var(--gray-500); }
</style>
