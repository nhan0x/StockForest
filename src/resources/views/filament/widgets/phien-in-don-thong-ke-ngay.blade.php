@php
    /** Hàng nào tô màu nhóm giống sheet: Xịt (kem), Gội/Xả FH 330ml (xanh lá), Gội/Xả FH 100ml (xanh dương). */
    $mauNhom = ['x120' => 'kem', 'x40' => 'kem', 'g330' => 'luc', 'x330' => 'luc', 'g100' => 'lam', 'x100' => 'lam'];
    $soCap = $bang['so_cap'];
    $phienMo = $bang['phien_hien_tai'];
    /** Cột của phiên bot in đơn đã gửi cũng sửa được, như sửa ô cũ trong sheet. */
    $phienDaNop = $bang['da_nop'];
    $choNhap = ! $chiXemNgayCu && ! $daChotNgay;
    $soCotTieuDe = 1 + 2 * $soCap + count($cotPhu);
    /** Số thứ tự cột (data-c) để chọn vùng ô như Google Sheets: 0 là tên SP, rồi các cặp phiên, các cột nhập cả ngày, cuối là TỔNG. */
    $cotTong = 2 * $soCap + count($cotPhu) + 1;
    $viTriHt = array_search('ht', array_keys($cotPhu), true);
    $cotHt = $viTriHt === false ? null : 2 * $soCap + $viTriHt + 1;
    $tongHt = array_sum(array_map(fn (array $d): int => (int) ($d['phu']['ht'] ?? 0), $bang['dong']));
    $viTriHtTiktok = array_search('ht_tiktok', array_keys($cotPhu), true);
    $cotHtTiktok = $viTriHtTiktok === false ? null : 2 * $soCap + $viTriHtTiktok + 1;
    $tongHtTiktok = array_sum(array_map(fn (array $d): int => (int) ($d['phu']['ht_tiktok'] ?? 0), $bang['dong']));
    $dongHienThi = fn (int $so): string => $so > 0 ? (string) $so : '';
@endphp

<x-filament-widgets::widget>
    <style>
        .ts-card {
            border-radius: var(--sf-radius, .875rem);
            border: 1px solid var(--sf-border, var(--gray-200));
            background: var(--sf-surface, #fff);
            box-shadow: var(--sf-shadow);
            overflow: hidden;
        }

        .ts-note {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: .4rem .75rem;
            padding: .7rem 1rem;
            border-bottom: 1px solid var(--sf-border-subtle, var(--gray-100));
            font-size: .8rem;
            color: var(--gray-600);
        }
        .dark .ts-note { color: var(--gray-400); }
        .ts-note strong { color: var(--gray-950); }
        .dark .ts-note strong { color: #fff; }
        .ts-pill {
            display: inline-flex;
            align-items: center;
            font-size: .72rem;
            font-weight: 700;
            padding: .15rem .6rem;
            border-radius: 999px;
            background: var(--primary-600);
            color: #fff;
        }
        .ts-pill-off { background: var(--gray-500); }
        .ts-pill-ht {
            background: #d97706;
            border: 0;
            cursor: pointer;
        }
        .ts-pill-ht:hover { background: #b45309; }
        .ts-chip-now {
            display: inline-block;
            width: .9rem;
            height: .9rem;
            border: 1px solid #000;
            background: #cfe2ff;
            vertical-align: -.15rem;
            margin-inline-end: .3rem;
        }

        /* Tờ giấy trắng giống Google Sheets, giữ nguyên ở cả chế độ tối */
        .ts-scroll {
            overflow-x: auto;
            background: #fff;
            color: #000;
            color-scheme: light;
            padding: .75rem;
        }
        .ts-table {
            border-collapse: collapse;
            table-layout: fixed;
            font-family: "Times New Roman", Times, serif;
            font-size: 16px;
            background: #fff;
        }
        .ts-table col.ts-ca { width: 190px; }
        .ts-table col.ts-cb { width: 62px; }
        .ts-table col.ts-cr { width: 90px; }

        .ts-table th,
        .ts-table td {
            border: 1px solid #000;
            padding: 0;
            height: 32px;
            text-align: center;
            vertical-align: middle;
            font-weight: 400;
        }
        .ts-table .ts-title {
            background: #ff0;
            color: #f00;
            font-size: 28px;
            font-weight: 700;
            height: 41px;
            text-transform: uppercase;
        }
        .ts-table .ts-void { border: 0; background: transparent; }
        .ts-table .ts-void-r { border: 0; }
        .ts-table .ts-head {
            color: #f00;
            font-weight: 700;
            font-size: 15px;
            background: #fff;
        }
        .ts-table .ts-head.ts-now { background: #cfe2ff; }

        .ts-table td.ts-name {
            text-align: left;
            padding-inline: .5rem;
            font-weight: 700;
            white-space: nowrap;
            position: sticky;
            left: 0;
            z-index: 1;
        }
        .ts-table tr.ts-kem td { background: #fff2cc; }
        .ts-table tr.ts-luc td { background: #d9ead3; }
        .ts-table tr.ts-lam td { background: #cfe2f3; }
        .ts-table tr td { background: #fff; }
        .ts-table tr.ts-kem td, .ts-table tr.ts-luc td, .ts-table tr.ts-lam td { background-clip: padding-box; }
        .ts-table td.ts-now { box-shadow: inset 0 0 0 100px rgb(26 115 232 / .10); }
        /* Góc xanh như ô có ghi chú trong sheet: trong ô có số từ note thiếu quà */
        .ts-table td.ts-tu-note { position: relative; }
        .ts-table td.ts-tu-note::after {
            content: "";
            position: absolute;
            top: 0;
            right: 0;
            border-top: 9px solid #0f9d58;
            border-left: 9px solid transparent;
            pointer-events: none;
        }

        .ts-table td.ts-so {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 15px;
            font-variant-numeric: tabular-nums;
        }
        .ts-table td.ts-tong {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 15px;
            text-align: right;
            padding-inline: .5rem;
            background: #fff !important;
            font-variant-numeric: tabular-nums;
        }

        .ts-in {
            display: block;
            width: 100%;
            height: 100%;
            min-height: 30px;
            padding: 0 2px;
            border: 0;
            background: transparent;
            color: #000;
            text-align: center;
            font: inherit;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 15px;
            font-weight: 600;
            font-variant-numeric: tabular-nums;
            outline: none;
            border-radius: 0;
        }
        .ts-in:focus {
            outline: 2px solid #1a73e8;
            outline-offset: -2px;
            background: #fff;
        }
        .ts-in::placeholder { color: transparent; }
        .ts-in.ts-in-cu { font-weight: 400; }
        .ts-in.ts-in-cu:hover { background: rgb(26 115 232 / .08); }

        /* Kéo chuột chọn vùng ô như Google Sheets: tắt bôi đen chữ theo hàng của trình duyệt, ô nhập vẫn gõ được */
        .ts-table { user-select: none; -webkit-user-select: none; }
        .ts-in { user-select: text; -webkit-user-select: text; }
        .ts-table td[data-c] { cursor: cell; }
        .ts-table th[data-c] { cursor: pointer; }
        .ts-goi-y-chep { color: var(--gray-500); }
    </style>

    <div
        class="ts-card"
        x-data="{
            chon: null,
            dangKeo: false,
            bao: '',
            hetBao: null,
            oCua(e) {
                const td = e.target.closest('td[data-c]');
                return td && $root.contains(td) ? td : null;
            },
            batDau(e) {
                const td = this.oCua(e);
                if (e.button !== 0 || ! td) {
                    return;
                }
                const r = +td.dataset.r;
                const c = +td.dataset.c;
                if (e.shiftKey && this.chon) {
                    e.preventDefault();
                    this.chon = { ...this.chon, r2: r, c2: c };
                    this.boGoChu();
                    return;
                }
                this.chon = { r1: r, c1: c, r2: r, c2: c };
                this.dangKeo = true;
            },
            keo(e) {
                const td = this.dangKeo ? this.oCua(e) : null;
                if (! td || ! this.chon || (+td.dataset.r === this.chon.r2 && +td.dataset.c === this.chon.c2)) {
                    return;
                }
                this.chon = { ...this.chon, r2: +td.dataset.r, c2: +td.dataset.c };
                this.boGoChu();
            },
            chonCot(c) {
                this.chon = { r1: 0, c1: c, r2: $root.querySelectorAll('tbody tr').length - 1, c2: c };
                this.boGoChu();
            },
            cuonToiCot(c) {
                const th = $root.querySelector(`th[data-c='${c}']`);
                if (th) {
                    th.scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'center' });
                }
                this.chonCot(c);
            },
            // Chọn nhiều ô: thoát ô đang gõ (số đã gõ vẫn lưu) và bỏ phần chữ trình duyệt đang bôi đen.
            boGoChu() {
                const dang = document.activeElement;
                if (dang && dang.classList && dang.classList.contains('ts-in')) {
                    dang.blur();
                }
                window.getSelection()?.removeAllRanges();
            },
            vung() {
                const s = this.chon;
                return { r0: Math.min(s.r1, s.r2), r9: Math.max(s.r1, s.r2), c0: Math.min(s.c1, s.c2), c9: Math.max(s.c1, s.c2) };
            },
            cssChon() {
                if (! this.chon) {
                    return '';
                }
                const v = this.vung();
                const o = [];
                for (let r = v.r0; r <= v.r9; r++) {
                    for (let c = v.c0; c <= v.c9; c++) {
                        o.push(`.ts-table td[data-r='${r}'][data-c='${c}']`);
                    }
                }
                return o.join(',') + '{box-shadow: inset 0 0 0 100px rgb(26 115 232 / .22) !important;}';
            },
            // Vùng đang chọn thành chữ như Google Sheets: cột cách bằng Tab, hàng xuống dòng. null = chép như thường.
            noiDungChep() {
                if (! this.chon) {
                    return null;
                }
                const v = this.vung();
                const motO = v.r0 === v.r9 && v.c0 === v.c9;
                const dang = document.activeElement;
                if (motO && dang && dang.classList && dang.classList.contains('ts-in')) {
                    return null; // đang gõ trong 1 ô: chép chữ như thường
                }
                const dong = [];
                for (let r = v.r0; r <= v.r9; r++) {
                    const o = [];
                    for (let c = v.c0; c <= v.c9; c++) {
                        const td = $root.querySelector(`td[data-r='${r}'][data-c='${c}']`);
                        const nhap = td ? td.querySelector('input') : null;
                        o.push(td ? (nhap ? nhap.value : td.textContent).trim() : '');
                    }
                    dong.push(o.join('\t'));
                }
                return { chu: dong.join('\n'), soO: (v.r9 - v.r0 + 1) * (v.c9 - v.c0 + 1) };
            },
            // Bấm Ctrl/⌘ + C: bôi sẵn một ô chữ ẩn để trình duyệt chịu chạy lệnh Copy khi trang không bôi đen gì.
            chep(e) {
                if (! (e.metaKey || e.ctrlKey) || e.altKey || e.shiftKey || e.key.toLowerCase() !== 'c') {
                    return;
                }
                const noi = this.noiDungChep();
                if (! noi) {
                    return;
                }
                const tam = document.createElement('textarea');
                tam.value = noi.chu;
                tam.setAttribute('readonly', '');
                tam.style.cssText = 'position: fixed; top: 0; left: 0; width: 1px; height: 1px; opacity: 0;';
                document.body.appendChild(tam);
                tam.focus({ preventScroll: true });
                tam.select();
                // Lệnh Copy có thể tới sau phím bấm một nhịp (Chrome trên Mac đi qua menu): chỉ gỡ ô ẩn sau khi đã chép.
                tam.addEventListener('copy', () => setTimeout(() => tam.remove(), 0));
                setTimeout(() => tam.remove(), 1000);
            },
            // Đúng lúc trình duyệt chép (phím tắt hoặc menu Edit): tự đưa vùng đã chọn vào clipboard, không cần xin quyền.
            vaoClipboard(e) {
                const noi = this.noiDungChep();
                if (! noi) {
                    return;
                }
                e.clipboardData.setData('text/plain', noi.chu);
                e.preventDefault();
                this.bao = `Đã chép ${noi.soO} ô`;
                clearTimeout(this.hetBao);
                this.hetBao = setTimeout(() => this.bao = '', 2500);
            },
            lay(goc, cot, hang) {
                return goc.querySelector(`input[data-cot='${cot}'][data-hang='${hang}']`);
            },
            nhay(el, buoc) {
                const goc = el.closest('.ts-card');
                const dich = this.lay(goc, el.dataset.cot, parseInt(el.dataset.hang, 10) + buoc);
                if (dich) {
                    dich.focus();
                    dich.select();
                }
            },
            async luu(el) {
                if (el.value === el.dataset.goc) {
                    return;
                }
                el.dataset.goc = el.value;
                if (el.dataset.loai === 'phien') {
                    await $wire.capNhatSoLuong(el.dataset.khoa, el.dataset.kenh, el.value, el.dataset.phien);
                } else {
                    // Ô Thiếu có quà từ note thì không xuống thấp hơn số đó: hiện lại đúng số máy đã lưu.
                    const so = await $wire.capNhatCotPhu(el.dataset.khoa, el.dataset.kenh, el.value);
                    if (typeof so === 'number') {
                        el.value = so > 0 ? String(so) : '';
                        el.dataset.goc = el.value;
                    }
                }
            },
            async enter(el) {
                const goc = el.closest('.ts-card');
                const cot = el.dataset.cot;
                const hangKe = parseInt(el.dataset.hang, 10) + 1;
                this.nhay(el, 1);
                await this.luu(el);
                $nextTick(() => {
                    // Chỉ lấy lại con trỏ khi bảng vẽ lại làm mất nó; đang gõ ở ô khác thì không kéo ngược về.
                    const dangGo = document.activeElement;
                    if (dangGo && dangGo.classList && dangGo.classList.contains('ts-in')) {
                        return;
                    }
                    const dich = this.lay(goc, cot, hangKe);
                    if (dich) {
                        dich.focus();
                        dich.select();
                    }
                });
            }
        }"
        @keydown.window="chep($event)"
        @copy.window="vaoClipboard($event)"
        @keydown.escape.window="chon = null"
        @mouseup.window="dangKeo = false"
    >
        <style wire:ignore x-text="cssChon()"></style>

        <div class="ts-note">
            @if ($chiXemNgayCu)
                <span class="ts-pill ts-pill-off">Ngày cũ · chỉ xem</span>
            @elseif ($daChotNgay)
                <span class="ts-pill ts-pill-off">Đã chốt kiểm · chỉ xem</span>
            @else
                <span class="ts-pill">Đang mở</span>
            @endif

            @if ($tongHt > 0 && $cotHt !== null)
                <button
                    type="button"
                    class="ts-pill ts-pill-ht"
                    @click="cuonToiCot({{ $cotHt }})"
                    title="Bấm để cuộn nhanh tới cột HT bên phải bảng"
                >Hỏa tốc (HT): {{ $tongHt }} SP →</button>
            @endif

            @if ($tongHtTiktok > 0 && $cotHtTiktok !== null)
                <button
                    type="button"
                    class="ts-pill ts-pill-ht"
                    @click="cuonToiCot({{ $cotHtTiktok }})"
                    title="Bấm để cuộn nhanh tới cột HT TikTok bên phải bảng"
                >Hỏa tốc TikTok: {{ $tongHtTiktok }} SP →</button>
            @endif

            @if ($chiXemNgayCu)
                <span>Số liệu các phiên của ngày này, theo đúng mẫu tab THỐNG KÊ MỚI trong sheet.</span>
            @else
                <span>
                    <strong>Phiên {{ $phienMo }}</strong> ({{ $maPhienHienTai }}) nhập ở cặp cột
                    <span class="ts-chip-now"></span>tô xanh
                    · gõ số vào ô, <strong>Enter</strong> / <strong>↓</strong> xuống dòng, <strong>Tab</strong> sang ô kế
                    · sửa được cả ô của các phiên trước (tồn kho tính lại theo số mới)
                    · cột Thiếu, Tiktok, NS, HT, HT TikTok nhập tay cả ngày (đơn hoả tốc bot in tự cộng vào HT / HT TikTok)
                    · cột Thiếu tự cộng quà chọn ở Note thiếu quà (ô có góc xanh)
                    · bot in đơn gửi phiên mới thì bảng tự sang cặp cột kế tiếp
                </span>
            @endif
            <span class="ts-goi-y-chep">
                Chép như Google Sheets: kéo chuột chọn vùng ô (bấm tiêu đề để chọn cả cột, bấm ô trống trên cột TỔNG để chọn cả cột TỔNG), rồi <strong>Ctrl/⌘ + C</strong>
            </span>
            <span class="ts-pill" wire:ignore x-show="bao" x-text="bao" style="display: none"></span>
        </div>

        <div class="ts-scroll">
            <table class="ts-table" @mousedown="batDau($event)" @mouseover="keo($event)" @mousedown.outside="chon = null">
                <colgroup>
                    <col class="ts-ca">
                    @for ($i = 0; $i < 2 * $soCap + count($cotPhu); $i++)
                        <col class="ts-cb">
                    @endfor
                    <col class="ts-cr">
                </colgroup>

                <thead>
                    <tr>
                        <th class="ts-title" colspan="{{ $soCotTieuDe }}">{{ $tieuDe }}</th>
                        <th class="ts-void-r"></th>
                    </tr>
                    <tr>
                        <th class="ts-head"></th>
                        @for ($i = 1; $i <= $soCap; $i++)
                            @php $hienTai = $choNhap && $i === $phienMo; @endphp
                            <th class="ts-head {{ $hienTai ? 'ts-now' : '' }}" title="Phiên {{ $i }} · bấm để chọn cả cột" data-c="{{ 2 * $i - 1 }}" @click="chonCot({{ 2 * $i - 1 }})">Shopee</th>
                            <th class="ts-head {{ $hienTai ? 'ts-now' : '' }}" title="Phiên {{ $i }} · bấm để chọn cả cột" data-c="{{ 2 * $i }}" @click="chonCot({{ 2 * $i }})">Tiktok</th>
                        @endfor
                        @foreach ($cotPhu as $nhan)
                            <th class="ts-head" title="Bấm để chọn cả cột" data-c="{{ 2 * $soCap + $loop->iteration }}" @click="chonCot({{ 2 * $soCap + $loop->iteration }})">{{ $nhan }}</th>
                        @endforeach
                        <th class="ts-void-r" title="Tổng = cộng tất cả các cột · bấm để chọn cả cột TỔNG" data-c="{{ $cotTong }}" @click="chonCot({{ $cotTong }})"></th>
                    </tr>
                </thead>

                <tbody>
                    @foreach ($bang['dong'] as $hang => $dong)
                        <tr class="{{ 'ts-'.($mauNhom[$dong['khoa']] ?? 'trang') }}" wire:key="ts-row-{{ $dong['khoa'] }}">
                            <td class="ts-name" data-r="{{ $hang }}" data-c="0">{{ $dong['ten'] }}</td>

                            @foreach ($dong['cap'] as $i => $cap)
                                @foreach (['shopee' => 'Shopee', 'tiktok' => 'TikTok'] as $khoaKenh => $kenh)
                                    @php $c = 2 * $i - ($khoaKenh === 'shopee' ? 1 : 0); @endphp
                                    @if ($choNhap && ($i === $phienMo || in_array($i, $phienDaNop, true)))
                                        <td class="ts-so {{ $i === $phienMo ? 'ts-now' : '' }}" data-r="{{ $hang }}" data-c="{{ $c }}">
                                            <input
                                                type="text"
                                                inputmode="numeric"
                                                pattern="[0-9]*"
                                                autocomplete="off"
                                                class="ts-in {{ $i === $phienMo ? '' : 'ts-in-cu' }}"
                                                aria-label="{{ $dong['ten'] }} · {{ $kenh }} · Phiên {{ $i }}"
                                                data-loai="phien"
                                                data-phien="{{ $i }}"
                                                data-khoa="{{ $dong['khoa'] }}"
                                                data-kenh="{{ $kenh }}"
                                                data-cot="p{{ $i }}-{{ $kenh }}"
                                                data-hang="{{ $hang }}"
                                                data-goc="{{ $dongHienThi($cap[$khoaKenh]) }}"
                                                value="{{ $dongHienThi($cap[$khoaKenh]) }}"
                                                wire:key="ts-{{ $dong['khoa'] }}-p{{ $i }}-{{ $kenh }}"
                                                @focus="$el.select()"
                                                @change="luu($el)"
                                                @keydown.enter.prevent="enter($el)"
                                                @keydown.arrow-down.prevent="nhay($el, 1)"
                                                @keydown.arrow-up.prevent="nhay($el, -1)"
                                            >
                                        </td>
                                    @else
                                        <td class="ts-so" data-r="{{ $hang }}" data-c="{{ $c }}">{{ $dongHienThi($cap[$khoaKenh]) }}</td>
                                    @endif
                                @endforeach
                            @endforeach

                            @foreach ($cotPhu as $khoaCot => $nhan)
                                @php
                                    $soTuNote = $khoaCot === 'thieu' ? $dong['tu_note'] : 0;
                                    $goiY = $soTuNote > 0 ? "Trong đó {$soTuNote} từ note thiếu quà" : null;
                                @endphp
                                @if ($choNhap)
                                    <td class="ts-so {{ $soTuNote > 0 ? 'ts-tu-note' : '' }}" data-r="{{ $hang }}" data-c="{{ 2 * $soCap + $loop->iteration }}" @if ($goiY) title="{{ $goiY }}" @endif>
                                        <input
                                            type="text"
                                            inputmode="numeric"
                                            pattern="[0-9]*"
                                            autocomplete="off"
                                            class="ts-in"
                                            aria-label="{{ $dong['ten'] }} · {{ $nhan }}"
                                            data-loai="phu"
                                            data-khoa="{{ $dong['khoa'] }}"
                                            data-kenh="{{ $khoaCot }}"
                                            data-cot="phu-{{ $khoaCot }}"
                                            data-hang="{{ $hang }}"
                                            data-goc="{{ $dongHienThi($dong['phu'][$khoaCot]) }}"
                                            value="{{ $dongHienThi($dong['phu'][$khoaCot]) }}"
                                            wire:key="ts-{{ $dong['khoa'] }}-phu-{{ $khoaCot }}-{{ $dong['phu'][$khoaCot] }}"
                                            @focus="$el.select()"
                                            @change="luu($el)"
                                            @keydown.enter.prevent="enter($el)"
                                            @keydown.arrow-down.prevent="nhay($el, 1)"
                                            @keydown.arrow-up.prevent="nhay($el, -1)"
                                        >
                                    </td>
                                @else
                                    <td class="ts-so {{ $soTuNote > 0 ? 'ts-tu-note' : '' }}" data-r="{{ $hang }}" data-c="{{ 2 * $soCap + $loop->iteration }}" @if ($goiY) title="{{ $goiY }}" @endif>{{ $dongHienThi($dong['phu'][$khoaCot]) }}</td>
                                @endif
                            @endforeach

                            <td class="ts-tong" data-r="{{ $hang }}" data-c="{{ $cotTong }}">{{ $dong['tong'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</x-filament-widgets::widget>
