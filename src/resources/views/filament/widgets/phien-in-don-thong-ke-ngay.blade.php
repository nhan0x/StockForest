@php
    /** Hàng nào tô màu nhóm giống sheet: Xịt (kem), Gội/Xả FH 330ml (xanh lá), Gội/Xả FH 100ml (xanh dương). */
    $mauNhom = ['x120' => 'kem', 'x40' => 'kem', 'g330' => 'luc', 'x330' => 'luc', 'g100' => 'lam', 'x100' => 'lam'];
    $soCap = $bang['so_cap'];
    $phienMo = $bang['phien_hien_tai'];
    /** Cột của phiên bot in đơn đã gửi cũng sửa được, như sửa ô cũ trong sheet. */
    $phienDaNop = $bang['da_nop'];
    $choNhap = ! $chiXemNgayCu && ! $daChotNgay;
    $soCotTieuDe = 1 + 2 * $soCap + count($cotPhu);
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
    </style>

    <div
        class="ts-card"
        x-data="{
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
    >
        <div class="ts-note">
            @if ($chiXemNgayCu)
                <span class="ts-pill ts-pill-off">Ngày cũ · chỉ xem</span>
            @elseif ($daChotNgay)
                <span class="ts-pill ts-pill-off">Đã chốt kiểm · chỉ xem</span>
            @else
                <span class="ts-pill">Đang mở</span>
            @endif

            @if ($chiXemNgayCu)
                <span>Số liệu các phiên của ngày này, theo đúng mẫu tab THỐNG KÊ MỚI trong sheet.</span>
            @else
                <span>
                    <strong>Phiên {{ $phienMo }}</strong> ({{ $maPhienHienTai }}) nhập ở cặp cột
                    <span class="ts-chip-now"></span>tô xanh
                    · gõ số vào ô, <strong>Enter</strong> / <strong>↓</strong> xuống dòng, <strong>Tab</strong> sang ô kế
                    · sửa được cả ô của các phiên trước (tồn kho tính lại theo số mới)
                    · cột Thiếu, Tiktok, NS, HT nhập tay cả ngày (đơn hoả tốc bot in tự cộng vào HT)
                    · cột Thiếu tự cộng quà chọn ở Note thiếu quà (ô có góc xanh)
                    · bot in đơn gửi phiên mới thì bảng tự sang cặp cột kế tiếp
                </span>
            @endif
        </div>

        <div class="ts-scroll">
            <table class="ts-table">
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
                            <th class="ts-head {{ $hienTai ? 'ts-now' : '' }}" title="Phiên {{ $i }}">Shopee</th>
                            <th class="ts-head {{ $hienTai ? 'ts-now' : '' }}" title="Phiên {{ $i }}">Tiktok</th>
                        @endfor
                        @foreach ($cotPhu as $nhan)
                            <th class="ts-head">{{ $nhan }}</th>
                        @endforeach
                        <th class="ts-void-r" title="Tổng = cộng tất cả các cột"></th>
                    </tr>
                </thead>

                <tbody>
                    @foreach ($bang['dong'] as $hang => $dong)
                        <tr class="{{ 'ts-'.($mauNhom[$dong['khoa']] ?? 'trang') }}" wire:key="ts-row-{{ $dong['khoa'] }}">
                            <td class="ts-name">{{ $dong['ten'] }}</td>

                            @foreach ($dong['cap'] as $i => $cap)
                                @foreach (['shopee' => 'Shopee', 'tiktok' => 'TikTok'] as $khoaKenh => $kenh)
                                    @if ($choNhap && ($i === $phienMo || in_array($i, $phienDaNop, true)))
                                        <td class="ts-so {{ $i === $phienMo ? 'ts-now' : '' }}">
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
                                        <td class="ts-so">{{ $dongHienThi($cap[$khoaKenh]) }}</td>
                                    @endif
                                @endforeach
                            @endforeach

                            @foreach ($cotPhu as $khoaCot => $nhan)
                                @php
                                    $soTuNote = $khoaCot === 'thieu' ? $dong['tu_note'] : 0;
                                    $goiY = $soTuNote > 0 ? "Trong đó {$soTuNote} từ note thiếu quà" : null;
                                @endphp
                                @if ($choNhap)
                                    <td class="ts-so {{ $soTuNote > 0 ? 'ts-tu-note' : '' }}" @if ($goiY) title="{{ $goiY }}" @endif>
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
                                    <td class="ts-so {{ $soTuNote > 0 ? 'ts-tu-note' : '' }}" @if ($goiY) title="{{ $goiY }}" @endif>{{ $dongHienThi($dong['phu'][$khoaCot]) }}</td>
                                @endif
                            @endforeach

                            <td class="ts-tong">{{ $dong['tong'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</x-filament-widgets::widget>
