{{--
    Sheet QUẢN KHO trên web: tab XUẤT, Nhập, Master, thanh tab ở đáy như Google Sheets (không có tab Gui VN).
    Cột rộng theo tỉ lệ sheet, kiểu chữ / màu lấy từ lần nhập sheet mới nhất (chưa nhập thì dùng kiểu mặc định trong CSS dưới).
    Ô sửa thẳng như sheet: Enter hoặc bấm ra ngoài là lưu, Esc là bỏ. Ô nhiều dòng: Alt+Enter xuống dòng.
    Dòng cuối của XUẤT / Nhập là ô bắn barcode (máy quét gõ mã rồi Enter); Nhập để trống số lượng là 1 như sheet.
--}}
@php
    use App\Filament\Pages\PhienInDon;
    use App\Support\Kho\KieuXlsx;

    $kt = $kieu[$tab] ?? [];
    $kieuDong = $kt['dong'] ?? [];
    $kieuTieuDe = $kt['tieu_de'] ?? [];
    $px = fn ($pt): string => round((float) $pt * 4 / 3, 2).'px';
    $soChu = fn ($n): string => $n === null ? '' : (string) $n;

    // Độ rộng cột trên sheet (px) để chia tỉ lệ.
    $rong = match ($tab) {
        'xuat' => ['A' => 223, 'B' => 389, 'C' => 213, 'D' => 265, 'E' => 293],
        'nhap' => ['A' => 271, 'B' => 339, 'C' => 271, 'D' => 271, 'E' => 271],
        default => array_merge(
            ['A' => 131, 'B' => 399],
            $hienCotAn ? ['C' => 106, 'D' => 106, 'E' => 106, 'F' => 106] : [],
            ['G' => 154, 'H' => 288, 'I' => 341, 'J' => 250],
        ),
    };
    $tongRong = array_sum($rong);
@endphp
<div
    class="sf-qk"
    data-tab="{{ $tab }}"
    data-ten="{{ json_encode($tenTheoBarcode ?? [], JSON_UNESCAPED_UNICODE) }}"
    data-testid="sheet-quan-kho"
    x-init="khoiDong()"
    x-on:keydown.escape.window="if (toanManHinh && ! $event.target.closest('.sf-qk-bang tbody tr:not(.sf-qk-moi)')) datToan(false)"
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
            if (e.isComposing) return;
            e.preventDefault();
            // Như Google Sheets: Alt+Enter (hoặc Shift / Cmd / Ctrl + Enter) xuống dòng trong ô, Enter là lưu rồi xuống ô dưới.
            if (e.altKey || e.shiftKey || e.metaKey || e.ctrlKey) {
                document.execCommand('insertText', false, '\n');
                return;
            }
            this.xuong(el);
        },
        xuong(el, e = null) {
            // Như Google Sheets: Enter lưu ô rồi sang ô cùng cột ở dòng dưới (Shift+Enter: dòng trên); bỏ qua dòng không sửa được.
            if (e && e.isComposing) return;
            const td = el.closest('td');
            const cot = td ? [...td.classList].find((c) => /^c[A-Z]$/.test(c)) : null;
            const len = !! (e && e.shiftKey);
            let hang = td ? td.parentElement : null;
            let o = null;
            while (cot && hang && ! o) {
                hang = len ? hang.previousElementSibling : hang.nextElementSibling;
                if (! hang || hang.classList.contains('sf-qk-moi')) break;
                o = hang.querySelector(`td.${cot} input.o, td.${cot} [contenteditable]`);
            }
            if (! o) { el.blur(); return; }
            o.focus();
            o.scrollIntoView({ block: 'nearest' });
            if (o.select) o.select();
        },
        toanManHinh: false,
        thuPhong: '1',
        khoiDong() {
            this.datToan(localStorage.getItem('sf-qk-toan-man-hinh') === '1');
            this.datThuPhong(localStorage.getItem('sf-qk-thu-phong') || '1');
        },
        datToan(bat) {
            // Bảng phủ cả cửa sổ (ẩn thanh bên, tiêu đề trang) để thấy nhiều dòng, cột hơn. Esc để thoát.
            this.toanManHinh = bat;
            document.body.classList.toggle('sf-qk-toan', bat);
            localStorage.setItem('sf-qk-toan-man-hinh', bat ? '1' : '0');
        },
        datThuPhong(z) {
            // Như ô Thu phóng của Google Sheets: nhỏ lại để thấy nhiều dòng hơn.
            this.thuPhong = z;
            document.documentElement.style.setProperty('--sf-qk-zoom', z);
            localStorage.setItem('sf-qk-thu-phong', z);
        },
        destroy() {
            document.body.classList.remove('sf-qk-toan');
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
        <span class="sf-qk-xem" wire:ignore>
            <label class="sf-qk-xem">
                <span>Thu phóng</span>
                <select class="sf-qk-nut" aria-label="Thu phóng bảng" title="Thu phóng: nhỏ lại để thấy nhiều dòng hơn"
                    x-model="thuPhong" x-on:change="datThuPhong($el.value)" data-testid="thu-phong">
                    @foreach (['1' => '100%', '0.9' => '90%', '0.8' => '80%', '0.75' => '75%', '0.67' => '67%', '0.5' => '50%'] as $z => $nhan)
                        <option value="{{ $z }}">{{ $nhan }}</option>
                    @endforeach
                </select>
            </label>
            <button type="button" class="sf-qk-nut" x-on:click="datToan(! toanManHinh)" data-testid="nut-toan-man-hinh"
                x-text="toanManHinh ? 'Thu nhỏ lại (Esc)' : 'Toàn màn hình'">Toàn màn hình</button>
        </span>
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
                        default => [
                            'A' => ' ', 'B' => 'Tên hàng', 'C' => 'Chưa nhận', 'D' => 'Nhập tay', 'E' => 'Nhap tu dong', 'F' => 'Xuất',
                            'G' => now('Asia/Ho_Chi_Minh')->format('d/m/Y'), 'H' => 'Phong reset', 'I' => 'Kiểm kê', 'J' => 'MA HANG SALEWORK',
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
                        @php
                            $tuDong = $d['nguon'] === \App\Support\Kho\QuanKho::NGUON_TU_DONG;
                            $suaTay = $d['sua_tay'];
                            $dieuChinh = (bool) ($d['dieu_chinh'] ?? false);
                        @endphp
                        <tr
                            wire:key="d-{{ $d['id'] }}"
                            @class(['tu-dong' => $tuDong || $suaTay, 'sua-tay' => $suaTay, 'dieu-chinh' => $dieuChinh])
                            @if (isset($d['kieu']['cao'])) style="height: {{ $px($d['kieu']['cao']) }}" @endif
                            @if ($tuDong) title="Tự lấy TỔNG của Phiên in đơn ngày {{ substr($d['gio'], 0, 10) }}. Gõ số khác vào ô số lượng thì số đó thay cho TỔNG." @endif
                            @if ($suaTay) title="Số đã sửa tay thay cho TỔNG của Phiên in đơn. Bấm × ở số dòng để lấy lại TỔNG." @endif
                            @if ($dieuChinh) title="Dòng điều chỉnh / chốt kiểm kê tồn kho" @endif
                        >
                            <th class="so">
                                <span class="so-chu">{{ $d['so_dong'] }}</span>
                                @if ($d['sua'] && ! $tuDong)
                                    <button
                                        type="button"
                                        class="sf-qk-xoa"
                                        title="{{ $suaTay ? 'Bỏ số sửa tay, lấy lại TỔNG Phiên in đơn' : 'Xoá dòng '.$d['so_dong'] }}"
                                        aria-label="{{ $suaTay ? 'Lấy lại TỔNG Phiên in đơn dòng '.$d['so_dong'] : 'Xoá dòng '.$d['so_dong'] }}"
                                        wire:click="xoaDong({{ $d['id'] }})"
                                        wire:confirm="{{ $suaTay
                                            ? 'Bỏ số sửa tay ở dòng '.$d['so_dong'].' ('.($d['ten'] ?: $d['barcode']).' · '.$d['so_luong'].'), lấy lại TỔNG của Phiên in đơn?'
                                            : 'Xoá dòng '.$d['so_dong'].' ('.($d['ten'] ?: $d['barcode']).($d['so_luong'] === null ? '' : ' · '.$d['so_luong']).')?' }}"
                                    >×</button>
                                @endif
                            </th>
                            <td class="cA" title="{{ $d['barcode'] }}" style="{{ KieuXlsx::css($d['kieu']['A'] ?? null) }}">
                                @if ($d['sua'] && ! $tuDong && ! $suaTay)
                                    <input class="o o-ma" value="{{ $d['barcode'] }}" aria-label="Barcode dòng {{ $d['so_dong'] }}" spellcheck="false"
                                        x-on:change="sua($el, 'suaDong', {{ $d['id'] }}, 'barcode')"
                                        x-on:keydown.enter.prevent="xuong($el, $event)" x-on:keydown.escape="huy($el)">
                                @else
                                    {{ $d['barcode'] }}
                                @endif
                            </td>
                            <td class="cB" style="{{ KieuXlsx::css($d['kieu']['B'] ?? null) }}">{{ $d['ten'] }}</td>
                            <td class="cC" style="{{ KieuXlsx::css($d['kieu']['C'] ?? null) }}">
                                @if ($d['sua'] && $tuDong)
                                    <input class="o o-so" value="{{ $soChu($d['so_luong']) }}" inputmode="numeric" aria-label="Số lượng dòng {{ $d['so_dong'] }}"
                                        x-on:change="sua($el, 'suaDongTuDong', {{ \Illuminate\Support\Js::from($d['id']) }}, 'so_luong')"
                                        x-on:keydown.enter.prevent="xuong($el, $event)" x-on:keydown.escape="huy($el)">
                                @elseif ($d['sua'])
                                    <input class="o o-so" value="{{ $soChu($d['so_luong']) }}" inputmode="numeric" aria-label="Số lượng dòng {{ $d['so_dong'] }}"
                                        x-on:change="sua($el, 'suaDong', {{ $d['id'] }}, 'so_luong')"
                                        x-on:keydown.enter.prevent="xuong($el, $event)" x-on:keydown.escape="huy($el)">
                                @else
                                    {{ $soChu($d['so_luong']) }}
                                @endif
                            </td>
                            <td class="cD" style="{{ KieuXlsx::css($d['kieu']['D'] ?? null) }}">{{ $d['gio'] }}</td>
                            <td class="cE" style="{{ KieuXlsx::css($d['kieu']['E'] ?? null) }}">
                                @if ($dieuChinh)
                                    <span class="sf-qk-nhan-dc" data-testid="nhan-dieu-chinh">Điều chỉnh tồn</span>
                                @endif
                                @if ($d['sua'] && ! $tuDong)
                                    <input class="o {{ $dieuChinh ? 'o-co-nhan' : '' }}" value="{{ $d['ghi_chu'] }}" aria-label="Ghi chú dòng {{ $d['so_dong'] }}"
                                        x-on:change="sua($el, 'suaDong', {{ $d['id'] }}, 'ghi_chu')"
                                        x-on:keydown.enter.prevent="xuong($el, $event)" x-on:keydown.escape="huy($el)">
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
                @else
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
                                        x-on:keydown.enter.prevent="xuong($el, $event)" x-on:keydown.escape="huy($el)">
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
                            @php
                                // Nhập tay, Xuất, Tồn gõ số mới được: web thêm dòng chênh lệch vào Nhập / XUẤT. Chưa nhận, Nhập tự động lấy từ tab Gui VN của sheet.
                                $cotSo = $hienCotAn
                                    ? ['C' => 'chua_nhan', 'D' => 'nhap_tay', 'E' => 'nhap_tu_dong', 'F' => 'xuat', 'G' => 'ton']
                                    : ['G' => 'ton'];
                            @endphp
                            @foreach ($cotSo as $cot => $khoa)
                                <td
                                    class="c{{ $cot }}"
                                    style="{{ KieuXlsx::css($m['kieu'][$cot] ?? null) }}"
                                    @if (in_array($khoa, ['chua_nhan', 'nhap_tu_dong'], true)) title="Lấy từ tab Gui VN của sheet QUẢN KHO" @endif
                                >
                                    @if ($coQuyen && in_array($khoa, ['nhap_tay', 'xuat', 'ton'], true))
                                        <div class="sf-qk-o-ton-wrap">
                                            @if ($khoa === 'ton')
                                                <button type="button" class="sf-qk-nut-ct"
                                                    data-testid="chi-tiet-ton-{{ $m['barcode'] ?: $m['id'] }}"
                                                    title="Xem chi tiết công thức tồn & chốt kiểm kê"
                                                    aria-label="Chi tiết tồn {{ trim($m['ten']) }}"
                                                    wire:click="moChiTietTon({{ $m['id'] }})">🔍</button>
                                            @endif
                                            <input class="o o-so" data-testid="{{ $khoa }}-{{ $m['barcode'] }}" value="{{ $m[$khoa] }}" inputmode="numeric" spellcheck="false"
                                                aria-label="{{ ['nhap_tay' => 'Nhập tay', 'xuat' => 'Xuất', 'ton' => 'Tồn'][$khoa] }} {{ trim($m['ten']) }}"
                                                title="{{ $khoa === 'ton' ? 'Bấm 🔍 để xem chi tiết cách tính / chốt tồn cuối hôm qua, hoặc gõ số mới rồi Enter để điều chỉnh tồn hiện tại' : 'Gõ số mới rồi Enter: web ghi thêm dòng chênh lệch vào tab '.($khoa === 'xuat' ? 'XUẤT' : 'Nhập') }}"
                                                x-on:change="sua($el, 'suaMaster', {{ $m['id'] }}, '{{ $khoa }}')"
                                                x-on:keydown.enter.prevent="xuong($el, $event)" x-on:keydown.escape="huy($el)">
                                        </div>
                                    @else
                                        <div class="sf-qk-o-ton-wrap">
                                            @if ($khoa === 'ton')
                                                <button type="button" class="sf-qk-nut-ct"
                                                    data-testid="chi-tiet-ton-{{ $m['barcode'] ?: $m['id'] }}"
                                                    title="Xem chi tiết công thức tồn"
                                                    aria-label="Chi tiết tồn {{ trim($m['ten']) }}"
                                                    wire:click="moChiTietTon({{ $m['id'] }})">🔍</button>
                                            @endif
                                            <span data-testid="{{ $khoa }}-{{ $m['barcode'] }}">{{ $m[$khoa] }}</span>
                                        </div>
                                    @endif
                                </td>
                            @endforeach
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

    @if ($tab === 'master' && ! empty($chiTietTon))
        @php $ct = $chiTietTon; @endphp
        <div class="sf-qk-modal-nen" data-testid="modal-chi-tiet-ton" wire:key="modal-ct-{{ $ct['id'] }}-{{ $ct['ton_hien_tai'] }}"
            x-data="{
                moc: 'hom_qua',
                soThucTe: '{{ $ct['ton_cuoi_hom_qua'] }}',
                capNhatReset: true,
                ghiChu: '',
                tonHomQua: {{ $ct['ton_cuoi_hom_qua'] }},
                nhapHomNay: {{ $ct['tong_nhap_hom_nay'] }},
                xuatHomNay: {{ $ct['tong_xuat_hom_nay'] }},
                tonHienTai: {{ $ct['ton_hien_tai'] }},
                ngayHomQua: '{{ $ct['ngay_hom_qua'] }}',
                ngayHomNay: '{{ $ct['ngay_hom_nay'] }}',
                doiMoc(m) {
                    this.moc = m;
                    this.soThucTe = String(m === 'hom_qua' ? this.tonHomQua : this.tonHienTai);
                },
                soHopLe() {
                    return /^-?\d+$/.test(this.soThucTe.trim());
                },
                soMoi() {
                    return this.soHopLe() ? parseInt(this.soThucTe.trim(), 10) : 0;
                },
                tonSoTaiMoc() {
                    return this.moc === 'hom_qua' ? this.tonHomQua : this.tonHienTai;
                },
                chenh() {
                    return this.soMoi() - this.tonSoTaiMoc();
                },
                tonSauChot() {
                    return this.moc === 'hom_qua'
                        ? this.soMoi() + this.nhapHomNay - this.xuatHomNay
                        : this.soMoi();
                },
                async luuChot() {
                    if (! this.soHopLe()) { this.bip(); return; }
                    const kq = await this.goi('chotTonMaster', {{ $ct['id'] }}, this.soThucTe.trim(), this.moc, this.capNhatReset, this.ghiChu.trim());
                    if (kq && kq.loi) this.bip();
                }
            }"
            x-on:keydown.escape.window="$wire.dongChiTietTon()"
            x-on:click.self="$wire.dongChiTietTon()"
        >
            <div class="sf-qk-modal" role="dialog" aria-modal="true" aria-label="Chi tiết công thức tồn {{ $ct['ten'] }}">
                <div class="sf-qk-modal-dau">
                    <div>
                        <div class="sf-qk-modal-td">{{ $ct['ten'] }}</div>
                        <div class="sf-qk-modal-phu">
                            Barcode: <code>{{ $ct['barcode'] ?: 'Chưa có' }}</code>
                            @if ($ct['reset'] !== '')
                                · Phong reset đang ghi: <strong>{{ $ct['reset'] }}</strong>
                            @endif
                        </div>
                    </div>
                    <button type="button" class="sf-qk-nut" wire:click="dongChiTietTon">Đóng (Esc)</button>
                </div>

                <div class="sf-qk-ct-cong-thuc">
                    <div class="sf-qk-ct-o">
                        <span>Tồn cuối {{ $ct['ngay_hom_qua'] }}</span>
                        <strong data-testid="ct-ton-hom-qua">{{ number_format($ct['ton_cuoi_hom_qua'], 0, ',', '.') }}</strong>
                    </div>
                    <div class="sf-qk-ct-dau">+</div>
                    <div class="sf-qk-ct-o nhap">
                        <span>Nhập {{ $ct['ngay_hom_nay'] }} ({{ count($ct['nhap_hom_nay']) }} dòng)</span>
                        <strong data-testid="ct-nhap-hom-nay">{{ number_format($ct['tong_nhap_hom_nay'], 0, ',', '.') }}</strong>
                    </div>
                    <div class="sf-qk-ct-dau">−</div>
                    <div class="sf-qk-ct-o xuat">
                        <span>Xuất {{ $ct['ngay_hom_nay'] }} ({{ count($ct['xuat_hom_nay']) }} dòng)</span>
                        <strong data-testid="ct-xuat-hom-nay">{{ number_format($ct['tong_xuat_hom_nay'], 0, ',', '.') }}</strong>
                    </div>
                    <div class="sf-qk-ct-dau">=</div>
                    <div class="sf-qk-ct-o ton">
                        <span>Tồn hiện tại ({{ $ct['ngay_hom_nay'] }})</span>
                        <strong data-testid="ct-ton-hien-tai">{{ number_format($ct['ton_hien_tai'], 0, ',', '.') }}</strong>
                    </div>
                </div>

                <div class="sf-qk-ct-luy-ke">
                    Luỹ kế toàn sổ: Nhập tay <strong>{{ number_format($ct['nhap_tay'], 0, ',', '.') }}</strong>
                    + Nhập tự động (Gui VN) <strong>{{ number_format($ct['nhap_tu_dong'], 0, ',', '.') }}</strong>
                    − Xuất <strong>{{ number_format($ct['xuat'], 0, ',', '.') }}</strong>
                    @if ($ct['chua_nhan'] > 0)
                        · Chưa nhận (Gui VN): <strong>{{ number_format($ct['chua_nhan'], 0, ',', '.') }}</strong>
                    @endif
                </div>

                <div class="sf-qk-ct-2cot">
                    <div class="sf-qk-ct-hop">
                        <div class="sf-qk-ct-hop-td">Dòng Nhập hôm nay ({{ $ct['ngay_hom_nay'] }})</div>
                        @if ($ct['nhap_hom_nay'] === [])
                            <div class="sf-qk-ct-trong">Hôm nay chưa có dòng Nhập nào.</div>
                        @else
                            <ul class="sf-qk-ct-ds">
                                @foreach ($ct['nhap_hom_nay'] as $dn)
                                    <li @class(['la-dc' => $dn['dieu_chinh']])>
                                        <span class="gio">{{ $dn['gio'] }}</span>
                                        <strong class="sl">{{ $dn['so_luong'] > 0 ? '+'.$dn['so_luong'] : $dn['so_luong'] }}</strong>
                                        @if ($dn['dieu_chinh'])
                                            <span class="sf-qk-nhan-dc">Điều chỉnh tồn</span>
                                        @endif
                                        <span class="gc">{{ $dn['ghi_chu'] ?: 'Nhập hàng' }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>

                    <div class="sf-qk-ct-hop">
                        <div class="sf-qk-ct-hop-td">Dòng XUẤT hôm nay ({{ $ct['ngay_hom_nay'] }})</div>
                        @if ($ct['xuat_hom_nay'] === [])
                            <div class="sf-qk-ct-trong">Hôm nay chưa có dòng XUẤT nào.</div>
                        @else
                            <ul class="sf-qk-ct-ds">
                                @foreach ($ct['xuat_hom_nay'] as $dx)
                                    <li @class(['la-dc' => $dx['dieu_chinh']])>
                                        <span class="gio">{{ $dx['gio'] }}</span>
                                        <strong class="sl">−{{ $dx['so_luong'] }}</strong>
                                        @if ($dx['dieu_chinh'])
                                            <span class="sf-qk-nhan-dc">Điều chỉnh tồn</span>
                                        @endif
                                        <span class="gc">{{ $dx['ghi_chu'] ?: 'Xuất kho' }}{{ $dx['sua_tay'] ? ' (đã sửa tay)' : '' }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </div>

                @if ($coQuyen)
                    <div class="sf-qk-ct-chot">
                        <div class="sf-qk-ct-hop-td">Chốt kiểm kê / Reset số tồn chuẩn</div>
                        @if (! $ct['barcode_hop_le'])
                            <p class="sf-qk-ct-loi">{{ $ct['ly_do_khong_chot'] }}</p>
                        @else
                            <div class="sf-qk-ct-moc">
                                <label :class="{ 'chon': moc === 'hom_qua' }">
                                    <input type="radio" name="moc_chot" value="hom_qua" :checked="moc === 'hom_qua'" x-on:change="doiMoc('hom_qua')">
                                    <div>
                                        <strong>Tồn cuối ngày hôm qua ({{ $ct['ngay_hom_qua'] }} 23:59)</strong>
                                        <small>Dùng khi đối chiếu/kiểm kê cuối ngày {{ $ct['ngay_hom_qua'] }} hoặc đầu sáng nay; nhập/xuất của hôm nay vẫn cộng trừ tiếp.</small>
                                    </div>
                                </label>
                                <label :class="{ 'chon': moc === 'hien_tai' }">
                                    <input type="radio" name="moc_chot" value="hien_tai" :checked="moc === 'hien_tai'" x-on:change="doiMoc('hien_tai')">
                                    <div>
                                        <strong>Tồn thực tế ngay lúc này ({{ $ct['ngay_hom_nay'] }})</strong>
                                        <small>Dùng khi vừa đếm kệ xong ngay lúc này (số đếm đã bao gồm cả nhập/xuất hôm nay).</small>
                                    </div>
                                </label>
                            </div>

                            <div class="sf-qk-ct-nhap-hang">
                                <label>
                                    <span>Số đếm thực tế</span>
                                    <input type="text" inputmode="numeric" class="sf-qk-tim" x-model="soThucTe" data-testid="o-so-chot-ton"
                                        x-on:keydown.enter.prevent="luuChot()">
                                </label>
                                <label style="flex:1">
                                    <span>Ghi chú thêm (tuỳ chọn)</span>
                                    <input type="text" class="sf-qk-tim" style="width:100%" x-model="ghiChu" maxlength="300"
                                        placeholder="Vd: Đếm lại kệ khu A" x-on:keydown.enter.prevent="luuChot()">
                                </label>
                            </div>

                            <label class="sf-qk-ct-tick">
                                <input type="checkbox" x-model="capNhatReset">
                                <span>Tự động đồng bộ cột <strong>Phong reset</strong> thành <code x-text="(moc === 'hom_qua' ? ngayHomQua : ngayHomNay) + ' ' + (soHopLe() ? soMoi() : '…')"></code> (để chữ ghi chú và số sổ luôn khớp nhau)</span>
                            </label>

                            <div class="sf-qk-ct-xem-truoc" x-show="soHopLe()">
                                <template x-if="chenh() === 0">
                                    <span>Số thực tế đã khớp đúng sổ tại mốc này (<strong x-text="tonSoTaiMoc()"></strong>). Bấm lưu để đồng bộ cột Phong reset.</span>
                                </template>
                                <template x-if="chenh() !== 0">
                                    <span>
                                        Sổ tại mốc này đang là <strong x-text="tonSoTaiMoc()"></strong>, bạn nhập <strong x-text="soMoi()"></strong>
                                        → hệ thống sẽ tự ghi 1 dòng điều chỉnh <strong x-text="(chenh() > 0 ? '+' : '') + chenh()"></strong> vào tab Nhập
                                        → <strong>Tồn hiện tại sẽ từ <span x-text="tonHienTai"></span> thành <span x-text="tonSauChot()"></span></strong>.
                                    </span>
                                </template>
                            </div>

                            <div class="sf-qk-ct-nut-hang">
                                <button type="button" class="sf-qk-nut-chinh" data-testid="nut-luu-chot-ton" x-on:click="luuChot()">
                                    Xác nhận chốt tồn
                                </button>
                            </div>
                        @endif
                    </div>
                @endif
            </div>
        </div>
    @endif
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
.sf-qk-xem { display: inline-flex; gap: .5rem; align-items: center; }
.sf-qk-xem select.sf-qk-nut { padding-right: 1.6rem; }
.sf-qk-bang { zoom: var(--sf-qk-zoom, 1); }
/* Toàn màn hình: bảng phủ cả cửa sổ như mở riêng Google Sheets. */
body.sf-qk-toan { overflow: hidden; }
body.sf-qk-toan .sf-qk {
    position: fixed;
    inset: 0;
    z-index: 45;
    grid-template-rows: auto minmax(0, 1fr) auto;
    padding: .5rem .75rem 0;
    background: #fff;
}
body.sf-qk-toan .sf-qk-khung { height: auto; min-height: 0; }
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
/* Ô nhiều dòng (tên hàng Master, Phong reset, Kiểm kê...) giữ xuống dòng như sheet. */
.sf-qk-bang .o-chu { white-space: pre-wrap; overflow-wrap: anywhere; outline: none; min-height: 1em; }
.sf-qk-bang .o-chu[contenteditable]:focus { box-shadow: inset 0 0 0 2px #1a73e8; background: rgb(26 115 232 / .04); }
.sf-qk-bang td.trong { color: #80868b; font-style: italic; }
.sf-qk-bang tr.tu-dong td.cE a { color: #1155cc; text-decoration: underline; }
/* Số đã sửa tay thay cho TỔNG Phiên in đơn: góc ô có tam giác cam như ô có ghi chú trên sheet. */
.sf-qk-bang tr.sua-tay td.cC { position: relative; }
.sf-qk-bang tr.sua-tay td.cC::after { content: ''; position: absolute; top: 0; right: 0; border-style: solid; border-width: 0 8px 8px 0; border-color: transparent #f29900 transparent transparent; pointer-events: none; }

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

/* Dòng điều chỉnh tồn / reset & nút xem chi tiết công thức tồn ở Master */
.sf-qk-bang tbody tr.dieu-chinh td.cC,
.sf-qk-bang tbody tr.dieu-chinh td.cE { background-color: #fff8e1 !important; }
.sf-qk-nhan-dc {
    display: inline-block;
    margin-right: 6px;
    padding: 1px 6px;
    border-radius: 4px;
    border: 1px solid #f59e0b;
    background: #fef3c7;
    color: #92400e;
    font-family: Arial, sans-serif;
    font-size: 11px;
    font-weight: 600;
    line-height: 1.3;
    vertical-align: middle;
}
.sf-qk-bang input.o.o-co-nhan { width: calc(100% - 96px); display: inline-block; vertical-align: middle; }
.sf-qk-o-ton-wrap { display: flex; align-items: center; justify-content: flex-end; gap: 4px; width: 100%; height: 100%; }
.sf-qk-o-ton-wrap input.o { flex: 1; min-width: 0; }
.sf-qk-nut-ct {
    flex-shrink: 0;
    opacity: .45;
    padding: 2px 4px;
    border: 1px solid transparent;
    border-radius: 4px;
    background: transparent;
    font-size: 13px;
    line-height: 1;
    cursor: pointer;
}
.sf-qk-bang tbody tr:hover .sf-qk-nut-ct,
.sf-qk-nut-ct:focus,
.sf-qk-nut-ct:hover { opacity: 1; background: #eff6ff; border-color: #bfdbfe; }

/* Modal chi tiết công thức tồn & chốt kiểm kê */
.sf-qk-modal-nen {
    position: fixed;
    inset: 0;
    z-index: 60;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 1rem;
    background: rgb(15 23 42 / .48);
}
.sf-qk-modal {
    width: 100%;
    max-width: 760px;
    max-height: 90dvh;
    overflow-y: auto;
    padding: 1.15rem 1.25rem;
    border-radius: 10px;
    background: #fff;
    color: #1f2937;
    box-shadow: 0 20px 45px rgb(0 0 0 / .25);
    font-family: system-ui, -apple-system, sans-serif;
    font-size: .875rem;
}
.sf-qk-modal-dau { display: flex; align-items: flex-start; justify-content: space-between; gap: 1rem; padding-bottom: .75rem; border-bottom: 1px solid #e5e7eb; }
.sf-qk-modal-td { font-size: 1.1rem; font-weight: 700; color: #111827; }
.sf-qk-modal-phu { margin-top: .2rem; font-size: .8rem; color: #6b7280; }
.sf-qk-ct-cong-thuc {
    display: flex;
    flex-wrap: wrap;
    align-items: stretch;
    gap: .45rem;
    margin-top: .9rem;
}
.sf-qk-ct-o {
    flex: 1 1 120px;
    padding: .55rem .7rem;
    border: 1px solid #e5e7eb;
    border-radius: 8px;
    background: #f9fafb;
}
.sf-qk-ct-o span { display: block; font-size: .75rem; color: #6b7280; }
.sf-qk-ct-o strong { display: block; margin-top: .15rem; font-size: 1.25rem; color: #111827; }
.sf-qk-ct-o.nhap { background: #fefce8; border-color: #fde047; }
.sf-qk-ct-o.xuat { background: #fef2f2; border-color: #fecaca; }
.sf-qk-ct-o.ton { background: #ecfdf5; border-color: #6ee7b7; }
.sf-qk-ct-o.ton strong { color: #047857; }
.sf-qk-ct-dau { display: flex; align-items: center; font-size: 1.15rem; font-weight: 700; color: #6b7280; }
.sf-qk-ct-luy-ke { margin-top: .55rem; font-size: .78rem; color: #6b7280; }
.sf-qk-ct-2cot { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: .75rem; margin-top: .85rem; }
.sf-qk-ct-hop { padding: .65rem .75rem; border: 1px solid #e5e7eb; border-radius: 8px; background: #fff; }
.sf-qk-ct-hop-td { font-weight: 700; font-size: .82rem; color: #374151; margin-bottom: .45rem; }
.sf-qk-ct-trong { font-size: .8rem; color: #9ca3af; font-style: italic; }
.sf-qk-ct-ds { list-style: none; margin: 0; padding: 0; display: grid; gap: .35rem; max-height: 150px; overflow-y: auto; }
.sf-qk-ct-ds li { display: flex; flex-wrap: wrap; align-items: center; gap: .4rem; font-size: .8rem; padding: .25rem .35rem; border-radius: 4px; background: #f9fafb; }
.sf-qk-ct-ds li.la-dc { background: #fffbeb; }
.sf-qk-ct-ds .gio { color: #6b7280; font-family: monospace; font-size: .75rem; }
.sf-qk-ct-ds .sl { font-weight: 700; min-width: 2.2rem; }
.sf-qk-ct-ds .gc { color: #374151; word-break: break-word; }
.sf-qk-ct-chot { margin-top: .9rem; padding: .85rem; border: 1px solid #dbeafe; border-radius: 8px; background: #f8fafc; }
.sf-qk-ct-moc { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: .55rem; margin-top: .4rem; }
.sf-qk-ct-moc label { display: flex; align-items: flex-start; gap: .5rem; padding: .55rem .65rem; border: 1px solid #d1d5db; border-radius: 6px; background: #fff; cursor: pointer; }
.sf-qk-ct-moc label.chon { border-color: #2563eb; background: #eff6ff; }
.sf-qk-ct-moc small { display: block; margin-top: .15rem; font-size: .74rem; color: #6b7280; line-height: 1.3; }
.sf-qk-ct-nhap-hang { display: flex; flex-wrap: wrap; gap: .75rem; margin-top: .7rem; }
.sf-qk-ct-nhap-hang label span { display: block; font-size: .78rem; font-weight: 600; color: #374151; margin-bottom: .2rem; }
.sf-qk-ct-tick { display: flex; align-items: center; gap: .45rem; margin-top: .6rem; font-size: .8rem; color: #374151; cursor: pointer; }
.sf-qk-ct-xem-truoc { margin-top: .65rem; padding: .55rem .7rem; border-radius: 6px; background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; font-size: .82rem; }
.sf-qk-ct-nut-hang { margin-top: .75rem; display: flex; justify-content: flex-end; }
.sf-qk-nut-chinh { padding: .45rem 1rem; border: 0; border-radius: 6px; background: #059669; color: #fff; font-weight: 600; font-size: .85rem; cursor: pointer; }
.sf-qk-nut-chinh:hover { background: #047857; }
.sf-qk-ct-loi { color: #dc2626; font-size: .82rem; margin: .25rem 0 0; }
</style>
