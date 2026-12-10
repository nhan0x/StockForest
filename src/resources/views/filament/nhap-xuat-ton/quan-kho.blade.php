{{--
    Sheet QUẢN KHO trên web: 4 tab XUẤT, Nhập, Master, Gui VN, thanh tab ở đáy như Google Sheets.
    Cột rộng theo tỉ lệ sheet, kiểu chữ / màu lấy từ lần nhập sheet mới nhất (chưa nhập thì dùng kiểu mặc định trong CSS dưới).
    Ô sửa thẳng như sheet: Enter hoặc bấm ra ngoài là lưu, Esc là bỏ. Ô nhiều dòng: Alt+Enter xuống dòng.
    Dòng cuối của XUẤT / Nhập là ô bắn barcode (máy quét gõ mã rồi Enter); Nhập để trống số lượng là 1 như sheet.
--}}
@php
    use App\Filament\Pages\PhienInDon;
    use App\Support\Kho\KieuXlsx;

    $khoaKieu = $tab === 'gui-vn' ? 'gui_vn' : $tab;
    $kt = $kieu[$khoaKieu] ?? [];
    $kieuDong = $kt['dong'] ?? [];
    $kieuTieuDe = $kt['tieu_de'] ?? [];
    $px = fn ($pt): string => round((float) $pt * 4 / 3, 2).'px';
    $soChu = fn ($n): string => $n === null ? '' : (string) $n;

    // Độ rộng cột trên sheet (px) để chia tỉ lệ.
    $rong = match ($tab) {
        'xuat' => ['A' => 223, 'B' => 389, 'C' => 213, 'D' => 265, 'E' => 293],
        'nhap' => ['A' => 271, 'B' => 339, 'C' => 271, 'D' => 271, 'E' => 271],
        'master' => array_merge(
            ['A' => 131, 'B' => 399],
            $hienCotAn ? ['C' => 106, 'D' => 106, 'E' => 106, 'F' => 106] : [],
            ['G' => 154, 'H' => 288, 'I' => 341, 'J' => 250],
        ),
        default => ['A' => 146, 'B' => 295, 'C' => 96, 'D' => 139, 'E' => 127, 'F' => 75, 'G' => 75, 'H' => 75],
    };
    $tongRong = array_sum($rong);
@endphp
<div
    class="sf-qk"
    data-tab="{{ $tab }}"
    data-ten="{{ json_encode($tenTheoBarcode ?? [], JSON_UNESCAPED_UNICODE) }}"
    data-testid="sheet-quan-kho"
    x-data="{
        dangGui: 0,
        tenMoi: '',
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
        tenCua(ma) {
            try { return JSON.parse(this.$root.dataset.ten || '{}')[ma.trim().toUpperCase()] ?? ''; } catch (e) { return ''; }
        },
        cuonXuong() {
            this.$nextTick(() => {
                const k = this.$refs.khung;
                if (k && ['xuat', 'nhap'].includes(this.$root.dataset.tab)) k.scrollTop = k.scrollHeight;
            });
        },
        async goi(ham, ...doi) {
            this.dangGui++;
            try { return await $wire.call(ham, ...doi); } finally { this.dangGui--; }
        },
        giaTri(el) {
            if (el.type === 'checkbox') return el.checked;
            if (el.isContentEditable) return el.innerText.replace(/\n+$/, '');
            return el.value;
        },
        giaTriCu(el) {
            if (el.type === 'checkbox') return el.defaultChecked;
            if (el.isContentEditable) return el.dataset.cu ?? '';
            return el.defaultValue;
        },
        async sua(el, ham, id, cot) {
            const moi = this.giaTri(el);
            const cu = this.giaTriCu(el);
            if (moi === cu) return;
            const kq = await this.goi(ham, id, cot, moi);
            if (kq && kq.loi) {
                this.bip();
                this.huy(el, false);
            }
        },
        huy(el, roi = true) {
            const cu = this.giaTriCu(el);
            if (el.type === 'checkbox') el.checked = cu;
            else if (el.isContentEditable) el.innerText = cu;
            else el.value = cu;
            if (roi) el.blur();
        },
        enterXuongDong(e, el) {
            e.preventDefault();
            // Như Google Sheets: Alt+Enter (hoặc Shift / Cmd / Ctrl + Enter) xuống dòng trong ô, Enter là lưu.
            if (e.altKey || e.shiftKey || e.metaKey || e.ctrlKey) {
                document.execCommand('insertText', false, '\n');
                return;
            }
            el.blur();
        },
        vaoO(el) {
            // Bấm chuột: trình duyệt đặt con trỏ sau lúc focus, nên đưa về cuối lúc nhả chuột; vào bằng Tab thì đưa ngay.
            el.dataset.moiVao = '1';
            setTimeout(() => { if (el.dataset.moiVao) this.cuoiO(el); });
        },
        cuoiO(el) {
            // Bấm vào ô nhiều dòng thì con trỏ đứng cuối chữ, gõ tiếp dòng mới như ghi thêm ngày kiểm kê.
            const r = document.createRange();
            r.selectNodeContents(el);
            r.collapse(false);
            const s = window.getSelection();
            s.removeAllRanges();
            s.addRange(r);
        },
        async themDong() {
            const ma = this.$refs.ma.value.trim();
            if (ma === '') { this.$refs.ma.focus(); return; }
            const kq = await this.goi('themDong', ma, this.$refs.so.value.trim(), this.$refs.gc.value.trim());
            if (kq && kq.loi) { this.bip(); return; }
            this.$refs.ma.value = '';
            this.$refs.so.value = '';
            this.$refs.gc.value = '';
            this.tenMoi = '';
            this.$refs.ma.focus();
            this.cuonXuong();
        },
        enterMa() {
            if (this.$refs.ma.value.trim() === '') return;
            if (this.$root.dataset.tab === 'nhap' || this.$refs.so.value.trim() !== '') this.themDong();
            else this.$refs.so.focus();
        },
        async themMaster() {
            const kq = await this.goi('themMaster', this.$refs.msMa.value.trim(), this.$refs.msTen.value.trim());
            if (kq && kq.loi) { this.bip(); return; }
            this.$refs.msMa.value = '';
            this.$refs.msTen.value = '';
        },
        async themGuiVn() {
            const kq = await this.goi('themGuiVn', this.$refs.gvMa.value.trim(), this.$refs.gvTen.value.trim(), this.$refs.gvSo.value.trim(), this.$refs.gvKh.value.trim());
            if (kq && kq.loi) { this.bip(); return; }
            ['gvMa', 'gvTen', 'gvSo', 'gvKh'].forEach((r) => this.$refs[r].value = '');
            this.$refs.gvMa.focus();
        },
    }"
>
    <div class="sf-qk-cong-cu">
        <input
            type="search"
            class="sf-qk-tim"
            wire:model.live.debounce.400ms="tim"
            placeholder="Tìm (như Ctrl+F)"
            aria-label="Tìm trên tab đang mở"
        >
        @if (in_array($tab, ['xuat', 'nhap'], true))
            @if ($dangTim)
                <span>{{ count($dong) }} dòng có chữ này{{ count($dong) >= \App\Filament\Pages\NhapXuatKho::SO_DONG_TIM ? ' (hiện '.count($dong).' dòng cuối)' : '' }}</span>
            @elseif ($conDongCu)
                <span>Đang hiện {{ count($dong) }} dòng cuối / {{ $tong }} dòng</span>
                <button type="button" class="sf-qk-nut" wire:click="hienThem">Hiện thêm dòng cũ</button>
            @else
                <span>{{ $tong }} dòng</span>
            @endif
        @endif
        @if ($tab === 'master')
            <button type="button" class="sf-qk-nut" wire:click="$toggle('hienCotAn')" data-testid="nut-cot-an">
                {{ $hienCotAn ? 'Ẩn cột C–F' : 'Hiện cột C–F đang ẩn (Chưa nhận, Nhập tay, Nhập tự động, Xuất)' }}
            </button>
        @endif
        <span class="sf-qk-luu" x-show="dangGui > 0" x-cloak>Đang lưu…</span>
        <span class="sf-qk-nguon">
            @if ($lanNhap)
                Sheet nhập {{ $lanNhap->created_at?->timezone('Asia/Ho_Chi_Minh')->format('d/m H:i') }} bởi {{ $lanNhap->imported_by }}
            @else
                Chưa nhập sheet QUẢN KHO{{ $laAdmin ? ': bấm "Nhập từ sheet QUẢN KHO" ở góc trên' : '' }}
            @endif
        </span>
    </div>

    <div
        class="sf-qk-khung"
        x-ref="khung"
        wire:key="khung-{{ $tab }}-{{ $hienCotAn ? 1 : 0 }}"
        x-init="cuonXuong()"
    >
        <table class="sf-qk-bang" style="min-width: {{ round($tongRong * 0.8) }}px">
            <colgroup>
                <col class="c-so">
                @foreach ($rong as $w)
                    <col style="width: {{ round($w / $tongRong * 100, 3) }}%">
                @endforeach
            </colgroup>
            <thead>
                <tr class="sf-qk-chu-cot">
                    <th class="so"></th>
                    @foreach (array_keys($rong) as $cot)
                        <th>{{ $cot }}</th>
                    @endforeach
                </tr>

                {{-- Dòng 1: tiêu đề như sheet --}}
                @php
                    $tieuDe = match ($tab) {
                        'xuat' => ['A' => 'Barcode', 'B' => 'Tên hàng XUẤT', 'C' => "Số lượng \nXUẤT kho", 'D' => "Ngày giờ \nhiển thị tự động", 'E' => 'Ghi chú'],
                        'nhap' => ['A' => 'Barcode', 'B' => 'Tên hàng NHẬP', 'C' => "Số lượng \nNHẬP KHO", 'D' => "Ngày giờ \nhiển thị tự động", 'E' => 'Ghi chú'],
                        'master' => [
                            'A' => ' ', 'B' => 'Tên hàng', 'C' => 'Chưa nhận', 'D' => 'Nhập tay', 'E' => 'Nhap tu dong', 'F' => 'Xuất',
                            'G' => now('Asia/Ho_Chi_Minh')->format('d/m/Y'), 'H' => 'Phong reset', 'I' => 'Kiểm kê', 'J' => 'MA HANG SALEWORK',
                        ],
                        default => [
                            'A' => ' ', 'B' => 'TÊN HÀNG', 'C' => 'SL', 'D' => "Kí hiệu \nthùng\nNote", 'E' => "Check\nChỉ Check khi\nsố lượng đúng",
                            'F' => "Khong duoc\nXoa", 'G' => 'HÀNG CHƯA NHẬN', 'H' => "Ghi chú \nsố lượng \nthực tế",
                        ],
                    };
                @endphp
                <tr class="sf-qk-d1" @if (isset($kieuTieuDe['cao'])) style="height: {{ $px($kieuTieuDe['cao']) }}" @endif>
                    <th class="so">1</th>
                    @foreach (array_keys($rong) as $cot)
                        <td class="c{{ $cot }}" style="{{ KieuXlsx::css($kieuTieuDe[$cot] ?? null) }}">{{ $tieuDe[$cot] ?? '' }}</td>
                    @endforeach
                </tr>
            </thead>

            <tbody>
                {{-- ============================================================ XUẤT / Nhập --}}
                @if (in_array($tab, ['xuat', 'nhap'], true))
                    @foreach ($dong as $d)
                        @php $tuDong = $d['nguon'] === \App\Support\Kho\QuanKho::NGUON_TU_DONG; @endphp
                        <tr
                            wire:key="d-{{ $d['id'] }}"
                            @class(['tu-dong' => $tuDong])
                            @if (isset($d['kieu']['cao'])) style="height: {{ $px($d['kieu']['cao']) }}" @endif
                            @if ($tuDong) title="Tự lấy TỔNG của Phiên in đơn ngày {{ substr($d['gio'], 0, 10) }}. Sửa số ở Phiên in đơn." @endif
                        >
                            <th class="so">
                                <span class="so-chu">{{ $d['so_dong'] }}</span>
                                @if ($d['sua'])
                                    <button
                                        type="button"
                                        class="sf-qk-xoa"
                                        title="Xoá dòng {{ $d['so_dong'] }}"
                                        aria-label="Xoá dòng {{ $d['so_dong'] }}"
                                        wire:click="xoaDong({{ $d['id'] }})"
                                        wire:confirm="Xoá dòng {{ $d['so_dong'] }} ({{ $d['ten'] ?: $d['barcode'] }}{{ $d['so_luong'] === null ? '' : ' · '.$d['so_luong'] }})?"
                                    >×</button>
                                @endif
                            </th>
                            <td class="cA" title="{{ $d['barcode'] }}" style="{{ KieuXlsx::css($d['kieu']['A'] ?? null) }}">
                                @if ($d['sua'])
                                    <input class="o o-ma" value="{{ $d['barcode'] }}" aria-label="Barcode dòng {{ $d['so_dong'] }}" spellcheck="false"
                                        x-on:change="sua($el, 'suaDong', {{ $d['id'] }}, 'barcode')"
                                        x-on:keydown.enter.prevent="$el.blur()" x-on:keydown.escape="huy($el)">
                                @else
                                    {{ $d['barcode'] }}
                                @endif
                            </td>
                            <td class="cB" style="{{ KieuXlsx::css($d['kieu']['B'] ?? null) }}">{{ $d['ten'] }}</td>
                            <td class="cC" style="{{ KieuXlsx::css($d['kieu']['C'] ?? null) }}">
                                @if ($d['sua'])
                                    <input class="o o-so" value="{{ $soChu($d['so_luong']) }}" inputmode="numeric" aria-label="Số lượng dòng {{ $d['so_dong'] }}"
                                        x-on:change="sua($el, 'suaDong', {{ $d['id'] }}, 'so_luong')"
                                        x-on:keydown.enter.prevent="$el.blur()" x-on:keydown.escape="huy($el)">
                                @else
                                    {{ $soChu($d['so_luong']) }}
                                @endif
                            </td>
                            <td class="cD" style="{{ KieuXlsx::css($d['kieu']['D'] ?? null) }}">{{ $d['gio'] }}</td>
                            <td class="cE" style="{{ KieuXlsx::css($d['kieu']['E'] ?? null) }}">
                                @if ($d['sua'])
                                    <input class="o" value="{{ $d['ghi_chu'] }}" aria-label="Ghi chú dòng {{ $d['so_dong'] }}"
                                        x-on:change="sua($el, 'suaDong', {{ $d['id'] }}, 'ghi_chu')"
                                        x-on:keydown.enter.prevent="$el.blur()" x-on:keydown.escape="huy($el)">
                                @elseif ($tuDong)
                                    <a href="{{ PhienInDon::getUrl(['ngay' => substr((string) $d['luc'], 0, 10)]) }}" wire:navigate>{{ $d['ghi_chu'] }}</a>
                                @else
                                    {{ $d['ghi_chu'] }}
                                @endif
                            </td>
                        </tr>
                    @endforeach

                    @if (! $dangTim && $coQuyen)
                        <tr class="sf-qk-moi" wire:key="moi-{{ $tab }}">
                            <th class="so">{{ $tong + 2 }}</th>
                            <td class="cA">
                                <input x-ref="ma" wire:ignore class="o o-ma-moi" autocomplete="off" spellcheck="false" maxlength="64"
                                    placeholder="Bắn barcode" aria-label="Barcode dòng mới" data-testid="o-ban-barcode"
                                    x-init="$nextTick(() => $el.focus())"
                                    x-on:input="tenMoi = tenCua($el.value)"
                                    x-on:keydown.enter.prevent="enterMa()"
                                    x-on:keydown.tab="if ($el.value.trim() !== '' && ! $event.shiftKey) { $event.preventDefault(); $refs.so.focus() }">
                            </td>
                            <td class="cB" x-text="tenMoi"></td>
                            <td class="cC">
                                <input x-ref="so" wire:ignore class="o o-so" inputmode="numeric" autocomplete="off" maxlength="8"
                                    placeholder="{{ $tab === 'nhap' ? '1' : 'Số lượng' }}" aria-label="Số lượng dòng mới"
                                    x-on:keydown.enter.prevent="themDong()">
                            </td>
                            <td class="cD goi-y">tự động</td>
                            <td class="cE">
                                <input x-ref="gc" wire:ignore class="o" autocomplete="off" maxlength="1000"
                                    placeholder="Ghi chú" aria-label="Ghi chú dòng mới"
                                    x-on:keydown.enter.prevent="themDong()">
                            </td>
                        </tr>
                    @endif

                {{-- ============================================================ Master --}}
                @elseif ($tab === 'master')
                    @forelse ($master as $i => $m)
                        <tr wire:key="m-{{ $m['id'] }}" @if (isset($m['kieu']['cao'])) style="height: {{ $px($m['kieu']['cao']) }}" @endif>
                            <th class="so">
                                <span class="so-chu">{{ $i + 2 }}</span>
                                @if ($laAdmin)
                                    <button type="button" class="sf-qk-xoa" title="Xoá dòng {{ $i + 2 }}" aria-label="Xoá dòng {{ $i + 2 }}"
                                        wire:click="xoaMaster({{ $m['id'] }})"
                                        wire:confirm="Xoá {{ trim($m['ten']) }} khỏi Master? Các dòng XUẤT / Nhập của barcode này sẽ không còn tên.">×</button>
                                @endif
                            </th>
                            <td class="cA" title="{{ $m['barcode'] }}" style="{{ KieuXlsx::css($m['kieu']['A'] ?? null) }}">
                                @if ($laAdmin)
                                    <input class="o o-ma" value="{{ $m['barcode'] }}" aria-label="Barcode {{ trim($m['ten']) }}" spellcheck="false"
                                        x-on:change="sua($el, 'suaMaster', {{ $m['id'] }}, 'barcode')"
                                        x-on:keydown.enter.prevent="$el.blur()" x-on:keydown.escape="huy($el)">
                                @else
                                    {{ $m['barcode'] }}
                                @endif
                            </td>
                            <td class="cB" style="{{ KieuXlsx::css($m['kieu']['B'] ?? null) }}">
                                @if ($laAdmin)
                                    <div class="o-chu" contenteditable="plaintext-only" spellcheck="false" x-on:focus="vaoO($el)" x-on:mouseup="if ($el.dataset.moiVao) { delete $el.dataset.moiVao; cuoiO($el) }" x-on:keydown="delete $el.dataset.moiVao" data-cu="{{ $m['ten'] }}"
                                        aria-label="Tên hàng dòng {{ $i + 2 }}"
                                        x-on:blur="sua($el, 'suaMaster', {{ $m['id'] }}, 'ten')"
                                        x-on:keydown.enter="enterXuongDong($event, $el)" x-on:keydown.escape="huy($el)">{{ $m['ten'] }}</div>
                                @else
                                    <div class="o-chu">{{ $m['ten'] }}</div>
                                @endif
                            </td>
                            @if ($hienCotAn)
                                @foreach (['C' => 'chua_nhan', 'D' => 'nhap_tay', 'E' => 'nhap_tu_dong', 'F' => 'xuat'] as $cot => $khoa)
                                    <td class="c{{ $cot }}" style="{{ KieuXlsx::css($m['kieu'][$cot] ?? null) }}">{{ $m[$khoa] }}</td>
                                @endforeach
                            @endif
                            <td class="cG" style="{{ KieuXlsx::css($m['kieu']['G'] ?? null) }}" data-testid="ton-{{ $m['barcode'] }}">{{ $m['ton'] }}</td>
                            @foreach (['H' => 'reset', 'I' => 'kiem_ke', 'J' => 'salework'] as $cot => $khoa)
                                <td class="c{{ $cot }}" style="{{ KieuXlsx::css($m['kieu'][$cot] ?? null) }}">
                                    @if ($coQuyen)
                                        <div class="o-chu" contenteditable="plaintext-only" spellcheck="false" x-on:focus="vaoO($el)" x-on:mouseup="if ($el.dataset.moiVao) { delete $el.dataset.moiVao; cuoiO($el) }" x-on:keydown="delete $el.dataset.moiVao" data-cu="{{ $m[$khoa] }}"
                                            aria-label="{{ $tieuDe[$cot] }} {{ trim($m['ten']) }}"
                                            x-on:blur="sua($el, 'suaMaster', {{ $m['id'] }}, '{{ $khoa }}')"
                                            x-on:keydown.enter="enterXuongDong($event, $el)" x-on:keydown.escape="huy($el)">{{ $m[$khoa] }}</div>
                                    @else
                                        <div class="o-chu">{{ $m[$khoa] }}</div>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @empty
                        <tr><th class="so">2</th><td colspan="{{ count($rong) }}" class="trong">Chưa có dòng Master: nhập sheet QUẢN KHO trước.</td></tr>
                    @endforelse

                    @if ($laAdmin && ! $dangTim)
                        <tr class="sf-qk-moi sf-qk-moi-master" wire:key="moi-master">
                            <th class="so">{{ count($master) + 2 }}</th>
                            <td class="cA"><input x-ref="msMa" wire:ignore class="o" placeholder="Barcode" aria-label="Barcode dòng Master mới"
                                x-on:keydown.enter.prevent="$refs.msTen.focus()"></td>
                            <td class="cB"><input x-ref="msTen" wire:ignore class="o" placeholder="Tên hàng mới, Enter để thêm" aria-label="Tên hàng Master mới"
                                x-on:keydown.enter.prevent="themMaster()"></td>
                            <td colspan="{{ count($rong) - 2 }}" class="goi-y">Thêm sản phẩm vào Master (admin)</td>
                        </tr>
                    @endif

                {{-- ============================================================ Gui VN --}}
                @else
                    @foreach ($guiVn as $i => $g)
                        <tr wire:key="g-{{ $g['id'] }}" @if (isset($g['kieu']['cao'])) style="height: {{ $px($g['kieu']['cao']) }}" @endif>
                            <th class="so">
                                <span class="so-chu">{{ $i + 2 }}</span>
                                @if ($laAdmin)
                                    <button type="button" class="sf-qk-xoa" title="Xoá dòng {{ $i + 2 }}" aria-label="Xoá dòng {{ $i + 2 }}"
                                        wire:click="xoaGuiVn({{ $g['id'] }})"
                                        wire:confirm="Xoá dòng {{ $i + 2 }} ({{ trim($g['ten']) }} · {{ $g['so_luong'] }})?">×</button>
                                @endif
                            </th>
                            <td class="cA" title="{{ $g['barcode'] }}" style="{{ KieuXlsx::css($g['kieu']['A'] ?? null) }}">
                                @if ($coQuyen)
                                    <input class="o o-ma" value="{{ $g['barcode'] }}" aria-label="Barcode dòng {{ $i + 2 }}" spellcheck="false"
                                        x-on:change="sua($el, 'suaGuiVn', {{ $g['id'] }}, 'barcode')"
                                        x-on:keydown.enter.prevent="$el.blur()" x-on:keydown.escape="huy($el)">
                                @else
                                    {{ $g['barcode'] }}
                                @endif
                            </td>
                            <td class="cB" style="{{ KieuXlsx::css($g['kieu']['B'] ?? null) }}">
                                @if ($coQuyen)
                                    <div class="o-chu" contenteditable="plaintext-only" spellcheck="false" x-on:focus="vaoO($el)" x-on:mouseup="if ($el.dataset.moiVao) { delete $el.dataset.moiVao; cuoiO($el) }" x-on:keydown="delete $el.dataset.moiVao" data-cu="{{ $g['ten'] }}"
                                        aria-label="Tên hàng dòng {{ $i + 2 }}"
                                        x-on:blur="sua($el, 'suaGuiVn', {{ $g['id'] }}, 'ten')"
                                        x-on:keydown.enter="enterXuongDong($event, $el)" x-on:keydown.escape="huy($el)">{{ $g['ten'] }}</div>
                                @else
                                    <div class="o-chu">{{ $g['ten'] }}</div>
                                @endif
                            </td>
                            @foreach (['C' => 'so_luong', 'D' => 'ky_hieu'] as $cot => $khoa)
                                <td class="c{{ $cot }}" style="{{ KieuXlsx::css($g['kieu'][$cot] ?? null) }}">
                                    @if ($coQuyen)
                                        <input class="o" value="{{ $soChu($g[$khoa]) }}" @if ($khoa === 'so_luong') inputmode="numeric" @endif
                                            aria-label="{{ $cot === 'C' ? 'SL' : 'Kí hiệu thùng' }} dòng {{ $i + 2 }}"
                                            x-on:change="sua($el, 'suaGuiVn', {{ $g['id'] }}, '{{ $khoa }}')"
                                            x-on:keydown.enter.prevent="$el.blur()" x-on:keydown.escape="huy($el)">
                                    @else
                                        {{ $soChu($g[$khoa]) }}
                                    @endif
                                </td>
                            @endforeach
                            <td class="cE" style="{{ KieuXlsx::css($g['kieu']['E'] ?? null) }}">
                                <input type="checkbox" class="o-check" @checked($g['da_check']) @disabled(! $coQuyen)
                                    aria-label="Đã nhận đủ dòng {{ $i + 2 }}"
                                    x-on:change="sua($el, 'suaGuiVn', {{ $g['id'] }}, 'check')">
                            </td>
                            <td class="cF" style="{{ KieuXlsx::css($g['kieu']['F'] ?? null) }}">{{ $g['da_check'] ? $soChu($g['so_luong']) : '' }}</td>
                            <td class="cG" style="{{ KieuXlsx::css($g['kieu']['G'] ?? null) }}">{{ $g['da_check'] ? 0 : $soChu($g['so_luong']) }}</td>
                            <td class="cH" style="{{ KieuXlsx::css($g['kieu']['H'] ?? null) }}">
                                @if ($coQuyen)
                                    <input class="o" value="{{ $g['ghi_chu'] }}" aria-label="Ghi chú số lượng thực tế dòng {{ $i + 2 }}"
                                        x-on:change="sua($el, 'suaGuiVn', {{ $g['id'] }}, 'ghi_chu')"
                                        x-on:keydown.enter.prevent="$el.blur()" x-on:keydown.escape="huy($el)">
                                @else
                                    {{ $g['ghi_chu'] }}
                                @endif
                            </td>
                        </tr>
                    @endforeach

                    @if ($coQuyen && ! $dangTim)
                        <tr class="sf-qk-moi" wire:key="moi-gui-vn">
                            <th class="so">{{ count($guiVn) + 2 }}</th>
                            <td class="cA"><input x-ref="gvMa" wire:ignore class="o" placeholder="Barcode" aria-label="Barcode dòng Gui VN mới"
                                x-on:input="if ($refs.gvTen.value === '' || $refs.gvTen.dataset.tu === '1') { $refs.gvTen.value = tenCua($el.value); $refs.gvTen.dataset.tu = '1' }"
                                x-on:keydown.enter.prevent="$refs.gvSo.focus()"></td>
                            <td class="cB"><input x-ref="gvTen" wire:ignore class="o" placeholder="Tên hàng" aria-label="Tên hàng dòng Gui VN mới"
                                x-on:input="$el.dataset.tu = '0'" x-on:keydown.enter.prevent="$refs.gvSo.focus()"></td>
                            <td class="cC"><input x-ref="gvSo" wire:ignore class="o" inputmode="numeric" placeholder="SL" aria-label="SL dòng Gui VN mới"
                                x-on:keydown.enter.prevent="themGuiVn()"></td>
                            <td class="cD"><input x-ref="gvKh" wire:ignore class="o" placeholder="Kí hiệu" aria-label="Kí hiệu thùng dòng Gui VN mới"
                                x-on:keydown.enter.prevent="themGuiVn()"></td>
                            <td colspan="4" class="goi-y">Hàng mới gửi từ VN: nhập rồi Enter. Nhận đủ thì check ô E.</td>
                        </tr>
                    @endif
                @endif
            </tbody>
        </table>
    </div>

    {{-- Thanh tab ở đáy như Google Sheets, gạch màu là màu tab trên sheet --}}
    <nav class="sf-qk-tabs" role="tablist" aria-label="Tab của sheet QUẢN KHO">
        @foreach ($cacTab as $khoa => [$ten, $mau])
            <button
                type="button"
                role="tab"
                aria-selected="{{ $tab === $khoa ? 'true' : 'false' }}"
                @class(['dang-mo' => $tab === $khoa])
                style="--mau-tab: {{ $mau }}"
                wire:click="$set('tab', '{{ $khoa }}')"
                data-testid="tab-{{ $khoa }}"
            >{{ $ten }}</button>
        @endforeach
    </nav>

    @unless ($coQuyen)
        <p class="sf-qk-khong-quyen">Tài khoản này chỉ xem, không ghi sổ kho được.</p>
    @endunless
</div>

{{-- Kiểu chung của dòng từng tab lấy từ sheet đã nhập (đè lên kiểu mặc định bên dưới); ô khác kiểu có style riêng. --}}
@if ($kieuDong !== [])
    <style>
        @if (isset($kieuDong['cao']))
            .sf-qk[data-tab="{{ $tab }}"] .sf-qk-bang tbody tr { height: {{ $px($kieuDong['cao']) }}; }
        @endif
        @foreach ($kieuDong as $cot => $k)
            @if ($cot !== 'cao' && is_array($k))
                .sf-qk[data-tab="{{ $tab }}"] .sf-qk-bang tbody td.c{{ $cot }} { {!! KieuXlsx::css($k) !!}; }
            @endif
        @endforeach
    </style>
@endif

<style>
[x-cloak] { display: none !important; }
.sf-qk { display: grid; gap: 0; }
.sf-qk-cong-cu {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: .5rem .75rem;
    padding-bottom: .5rem;
    font-size: .85rem;
    color: var(--gray-500);
}
.sf-qk-tim {
    width: 16rem;
    padding: .35rem .6rem;
    border: 1px solid #c7c7c7;
    border-radius: 4px;
    background: #fff;
    color: #000;
    font-size: .85rem;
}
.sf-qk-nut {
    padding: .3rem .6rem;
    border: 1px solid #c7c7c7;
    border-radius: 4px;
    background: #fff;
    color: #202124;
    font-size: .8rem;
}
.sf-qk-luu { color: #1a73e8; }
.sf-qk-nguon { margin-left: auto; font-size: .8rem; }
.sf-qk-khung {
    height: calc(100dvh - 21.5rem);
    min-height: 24rem;
    overflow: auto;
    border: 1px solid #c7c7c7;
    border-bottom: 0;
    background: #fff;
}
.sf-qk-bang {
    width: 100%;
    border-collapse: separate;
    border-spacing: 0;
    table-layout: fixed;
    font-family: Arial, sans-serif;
    font-size: 13.33px;
    color: #000;
}
.sf-qk-bang .c-so { width: 46px; }
.sf-qk-bang td,
.sf-qk-bang th {
    padding: 0 3px;
    border-right: 1px solid #e2e2e2;
    border-bottom: 1px solid #e2e2e2;
    background: #fff;
    vertical-align: bottom;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: clip;
}
.sf-qk-bang thead { position: sticky; top: 0; z-index: 3; }
.sf-qk-chu-cot th,
.sf-qk-bang th.so {
    background: #f8f9fa;
    color: #5f6368;
    font-family: Arial, sans-serif;
    font-size: 11px;
    font-weight: 400;
    text-align: center;
    vertical-align: middle;
}
.sf-qk-chu-cot th { height: 22px; border-bottom-color: #c7c7c7; }
.sf-qk-bang th.so { position: sticky; left: 0; z-index: 1; padding: 0 2px; border-right-color: #c7c7c7; }
.sf-qk-bang thead th.so { z-index: 4; }
.sf-qk-d1 td { white-space: pre-line; vertical-align: middle; }
.sf-qk-d1 th.so { border-bottom: 3px solid #bdbdbd; }
.sf-qk-d1 td { border-bottom: 3px solid #bdbdbd; }

/* Kiểu mặc định theo sheet QUẢN KHO (pt × 4/3 = px), dùng khi chưa nhập sheet. */
.sf-qk[data-tab="xuat"] .sf-qk-bang tbody tr { height: 39px; }
.sf-qk[data-tab="nhap"] .sf-qk-bang tbody tr { height: 51px; }
.sf-qk[data-tab="master"] .sf-qk-bang tbody tr { height: 73px; }
.sf-qk[data-tab="gui-vn"] .sf-qk-bang tbody tr { height: 49px; }
.sf-qk-bang tbody td { vertical-align: middle; }
.sf-qk-bang tbody td.cA { font-family: 'Libre Barcode 39', monospace; font-size: 13.33px; text-align: left; }
.sf-qk[data-tab="xuat"] .sf-qk-bang tbody td.cB { background: #b7e1cd; font-family: 'Times New Roman', serif; font-size: 16px; }
.sf-qk[data-tab="xuat"] .sf-qk-bang tbody td.cC { font-size: 21.33px; font-weight: 700; text-align: right; }
.sf-qk[data-tab="xuat"] .sf-qk-bang tbody td.cD { background: #fce5cd; font-family: 'Times New Roman', serif; }
.sf-qk[data-tab="xuat"] .sf-qk-bang tbody td.cE { font-family: 'Times New Roman', serif; font-size: 24px; }
.sf-qk[data-tab="nhap"] .sf-qk-bang tbody td.cA { font-size: 16px; }
.sf-qk[data-tab="nhap"] .sf-qk-bang tbody td.cB { background: #ffff00; font-family: 'Times New Roman', serif; font-size: 16px; }
.sf-qk[data-tab="nhap"] .sf-qk-bang tbody td.cC { font-size: 21.33px; font-weight: 700; text-align: right; }
.sf-qk[data-tab="nhap"] .sf-qk-bang tbody td.cD { font-family: 'Times New Roman', serif; font-size: 16px; }
.sf-qk[data-tab="nhap"] .sf-qk-bang tbody td.cE { font-family: 'Times New Roman', serif; }
.sf-qk[data-tab="master"] .sf-qk-bang tbody td.cB { font-size: 16px; white-space: normal; }
.sf-qk[data-tab="master"] .sf-qk-bang tbody td.cC,
.sf-qk[data-tab="master"] .sf-qk-bang tbody td.cD,
.sf-qk[data-tab="master"] .sf-qk-bang tbody td.cE,
.sf-qk[data-tab="master"] .sf-qk-bang tbody td.cF { font-size: 16px; text-align: right; }
.sf-qk[data-tab="master"] .sf-qk-bang tbody td.cG { font-size: 21.33px; font-weight: 700; text-align: right; }
.sf-qk[data-tab="master"] .sf-qk-bang tbody td.cH,
.sf-qk[data-tab="master"] .sf-qk-bang tbody td.cI,
.sf-qk[data-tab="master"] .sf-qk-bang tbody td.cJ { font-family: 'Times New Roman', serif; text-align: center; }
.sf-qk[data-tab="gui-vn"] .sf-qk-bang tbody td.cA { text-align: center; }
.sf-qk[data-tab="gui-vn"] .sf-qk-bang tbody td.cB { font-family: 'Times New Roman', serif; font-size: 14.67px; white-space: normal; }
.sf-qk[data-tab="gui-vn"] .sf-qk-bang tbody td.cC { font-family: 'Times New Roman', serif; font-size: 32px; text-align: center; }
.sf-qk[data-tab="gui-vn"] .sf-qk-bang tbody td.cD { font-family: 'Times New Roman', serif; font-size: 24px; text-align: center; }
.sf-qk[data-tab="gui-vn"] .sf-qk-bang tbody td.cE { background: #00ff00; text-align: center; }
.sf-qk[data-tab="gui-vn"] .sf-qk-bang tbody td.cF { font-family: 'Times New Roman', serif; font-size: 32px; text-align: center; }
.sf-qk[data-tab="gui-vn"] .sf-qk-bang tbody td.cG,
.sf-qk[data-tab="gui-vn"] .sf-qk-bang tbody td.cH { font-family: 'Times New Roman', serif; font-size: 16px; }
/* Ô nhiều dòng (tên hàng Master, Phong reset, Kiểm kê...) giữ xuống dòng như sheet. */
.sf-qk-bang .o-chu { white-space: pre-wrap; overflow-wrap: anywhere; outline: none; min-height: 1em; }
.sf-qk-bang .o-chu[contenteditable]:focus { box-shadow: inset 0 0 0 2px #1a73e8; background: rgb(26 115 232 / .04); }
.sf-qk-bang td.trong { color: #80868b; font-style: italic; }
.sf-qk-bang tr.tu-dong td.cE a { color: #1155cc; text-decoration: underline; }

/* Ô sửa trông như ô sheet; bấm vào thì có viền xanh như ô đang chọn. */
.sf-qk-bang input.o {
    width: 100%;
    height: 100%;
    min-height: 1.4em;
    padding: 0;
    border: 0;
    outline: none;
    background: transparent;
    color: inherit;
    font: inherit;
    text-align: inherit;
}
.sf-qk-bang input.o:focus { box-shadow: 0 0 0 2px #1a73e8; background: #fff; }
/* Barcode hiện bằng phông mã vạch như sheet; đang sửa thì hiện số cho dễ đọc. */
.sf-qk-bang input.o-ma:focus { font-family: Arial, sans-serif; font-size: 13.33px; }
.sf-qk-bang input.o::placeholder { color: #9aa0a6; font-family: Arial, sans-serif; font-size: 13px; font-weight: 400; }
.sf-qk-bang input.o-check { width: 18px; height: 18px; accent-color: #188038; cursor: pointer; }
.sf-qk-bang input.o-check:disabled { cursor: default; }

.sf-qk-xoa {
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
.sf-qk-bang tbody tr:hover .sf-qk-xoa,
.sf-qk-xoa:focus { display: inline-block; }
.sf-qk-bang tbody tr:hover th.so:has(.sf-qk-xoa) .so-chu { display: none; }

.sf-qk-moi td,
.sf-qk-moi th { position: sticky; bottom: 0; z-index: 2; border-top: 1px solid #c7c7c7; }
.sf-qk-bang .sf-qk-moi th.so { z-index: 3; }
.sf-qk-bang .sf-qk-moi input.o-ma-moi { font-family: Arial, sans-serif; font-size: 13.33px; }
.sf-qk-bang .sf-qk-moi input.o-ma-moi:focus { box-shadow: 0 0 0 2px #1a73e8; }
.sf-qk-bang .goi-y { color: #80868b; font-size: 13px; font-family: Arial, sans-serif; font-weight: 400; }
.sf-qk-moi-master td,
.sf-qk-moi-master th { height: 40px; }

/* Thanh tab ở đáy như Google Sheets. */
.sf-qk-tabs {
    display: flex;
    gap: 2px;
    padding: 0 0 0 46px;
    border: 1px solid #c7c7c7;
    background: #f1f3f4;
    overflow-x: auto;
}
.sf-qk-tabs button {
    position: relative;
    padding: .45rem 1.1rem .55rem;
    border: 0;
    background: transparent;
    color: #444746;
    font-family: Arial, sans-serif;
    font-size: 13px;
    white-space: nowrap;
    cursor: pointer;
}
.sf-qk-tabs button::after {
    content: '';
    position: absolute;
    left: 0;
    right: 0;
    bottom: 0;
    height: 4px;
    background: var(--mau-tab);
}
.sf-qk-tabs button:hover { background: #e8eaed; }
.sf-qk-tabs button.dang-mo {
    background: #fff;
    color: #0b57d0;
    font-weight: 700;
    box-shadow: 0 1px 3px rgb(0 0 0 / .2);
}
.sf-qk-khong-quyen { padding-top: .5rem; font-size: .875rem; color: var(--gray-500); }
</style>
