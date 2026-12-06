<x-filament-widgets::widget>
    <style>
        .tk-card {
            border-radius: var(--sf-radius, .875rem);
            border: 1px solid var(--sf-border, var(--gray-200));
            background: var(--sf-surface, #fff);
            box-shadow: var(--sf-shadow);
            overflow: hidden;
        }

        .tk-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: .65rem 1rem;
            padding: 1rem 1.25rem;
            border-bottom: 1px solid var(--sf-border-subtle, var(--gray-100));
        }

        .tk-head-left { display: flex; flex-direction: column; gap: .2rem; }
        .tk-title-row { display: flex; align-items: center; gap: .55rem; flex-wrap: wrap; }
        .tk-title {
            font-size: 1rem;
            font-weight: 700;
            letter-spacing: -.015em;
            color: var(--gray-950);
        }
        .dark .tk-title { color: #fff; }

        .tk-pill-open {
            display: inline-flex;
            align-items: center;
            gap: .3rem;
            font-size: .72rem;
            font-weight: 700;
            padding: .18rem .65rem;
            border-radius: 999px;
            background: var(--primary-600);
            color: #fff;
        }

        .tk-sub {
            font-size: .8rem;
            color: var(--gray-500);
        }
        .dark .tk-sub { color: var(--gray-400); }

        .tk-toggle {
            display: inline-flex;
            align-items: center;
            gap: .5rem;
            padding: .35rem .8rem;
            border-radius: 999px;
            border: 1px solid var(--sf-border, var(--gray-200));
            background: var(--sf-canvas, var(--gray-50));
            font-size: .8rem;
            font-weight: 600;
            color: var(--gray-700);
            cursor: pointer;
            user-select: none;
        }
        .dark .tk-toggle { background: rgb(255 255 255 / .04); color: var(--gray-300); }
        .tk-toggle input {
            accent-color: var(--primary-600);
            width: .95rem;
            height: .95rem;
            cursor: pointer;
        }

        .tk-wrap { width: 100%; overflow-x: auto; }
        .tk-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            font-size: .88rem;
        }

        .tk-table thead th {
            background: var(--sf-canvas, var(--gray-50));
            border-bottom: 1px solid var(--sf-border, var(--gray-200));
            padding: .7rem 1.25rem;
            font-size: .72rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .05em;
            color: var(--gray-500);
            text-align: left;
            white-space: nowrap;
        }
        .dark .tk-table thead th {
            background: rgb(255 255 255 / .025);
            color: var(--gray-400);
        }
        .tk-table thead th.num { text-align: right; }

        .tk-ch-dot {
            display: inline-block;
            width: .45rem;
            height: .45rem;
            border-radius: 999px;
            margin-inline-end: .35rem;
            vertical-align: middle;
        }

        .tk-table tbody tr td {
            padding: .5rem 1.25rem;
            border-bottom: 1px solid var(--sf-border-subtle, var(--gray-100));
            color: var(--gray-900);
            vertical-align: middle;
            transition: background .12s ease;
        }
        .dark .tk-table tbody tr td { color: var(--gray-100); }
        .tk-table tbody tr:hover td { background: rgb(16 185 129 / .035); }
        .tk-table tbody tr:focus-within td { background: rgb(16 185 129 / .07); }
        .dark .tk-table tbody tr:hover td { background: rgb(16 185 129 / .07); }
        .dark .tk-table tbody tr:focus-within td { background: rgb(16 185 129 / .14); }

        .tk-table .sp-name { font-weight: 600; white-space: nowrap; }
        .tk-table .num { text-align: right; font-variant-numeric: tabular-nums; }
        .tk-table .mute { color: var(--gray-400); }

        /* Ô nhập số trực tiếp, rộng rãi, không có mũi tên thừa */
        .tk-input {
            width: 6.75rem;
            height: 2.35rem;
            padding: 0 .75rem;
            border-radius: .55rem;
            border: 1.5px solid var(--sf-border, var(--gray-200));
            background: var(--sf-canvas, #f8fafc);
            color: var(--gray-950);
            text-align: right;
            font-size: .92rem;
            font-weight: 700;
            font-variant-numeric: tabular-nums;
            outline: none;
            transition: all .14s ease;
        }
        .tk-input::placeholder {
            color: var(--gray-400);
            font-weight: 500;
        }
        .tk-input:hover {
            border-color: var(--primary-400);
            background: #fff;
        }
        .tk-input:focus {
            border-color: var(--primary-600);
            background: #fff;
            box-shadow: 0 0 0 3px rgb(16 185 129 / .18);
        }
        .tk-input.has-val {
            background: #fff;
            border-color: var(--gray-300);
        }
        .dark .tk-input {
            background: rgb(255 255 255 / .04);
            border-color: var(--gray-700);
            color: #fff;
        }
        .dark .tk-input:hover,
        .dark .tk-input:focus,
        .dark .tk-input.has-val {
            background: var(--gray-950);
            border-color: var(--primary-500);
        }

        .tk-total-col {
            font-weight: 800;
            font-size: .94rem;
            color: var(--gray-950);
            width: 7rem;
        }
        .dark .tk-total-col { color: #fff; }

        .tk-day-col {
            font-weight: 800;
            font-size: .92rem;
            color: var(--primary-700);
            background: rgb(16 185 129 / .045);
            width: 8.5rem;
        }
        .dark .tk-day-col {
            color: var(--primary-400);
            background: rgb(16 185 129 / .08);
        }
        .tk-table thead th.tk-day-head {
            color: var(--primary-700);
            background: rgb(16 185 129 / .07);
        }
        .dark .tk-table thead th.tk-day-head {
            color: var(--primary-400);
            background: rgb(16 185 129 / .12);
        }

        .tk-table tfoot td {
            padding: .85rem 1.25rem;
            border-top: 2px solid var(--sf-border, var(--gray-200));
            background: var(--sf-canvas, var(--gray-50));
            font-weight: 800;
            color: var(--gray-950);
            font-variant-numeric: tabular-nums;
        }
        .dark .tk-table tfoot td {
            background: rgb(255 255 255 / .035);
            color: #fff;
        }
        .tk-table tfoot td.tk-grand {
            color: var(--primary-700);
            font-size: 1rem;
        }
        .dark .tk-table tfoot td.tk-grand { color: var(--primary-400); }
    </style>

    <div
        class="tk-card"
        x-data="{
            focusO(root, kenh, rowIdx) {
                const target = root.querySelector(`input[data-kenh='${kenh}'][data-row='${rowIdx}']`);
                if (target) {
                    target.focus();
                    target.select();
                }
            },
            async luuVaNhay(el, khoa, kenh, buoc) {
                const root = el.closest('.tk-card');
                const nextIdx = parseInt(el.dataset.row, 10) + buoc;
                const val = el.value;
                this.focusO(root, kenh, nextIdx);
                await $wire.capNhatSoLuong(khoa, kenh, val);
                $nextTick(() => this.focusO(root, kenh, nextIdx));
            },
            nhayO(el, buoc) {
                const root = el.closest('.tk-card');
                const kenh = el.dataset.kenh;
                const nextIdx = parseInt(el.dataset.row, 10) + buoc;
                this.focusO(root, kenh, nextIdx);
            }
        }"
    >
        <div class="tk-head">
            <div class="tk-head-left">
                <div class="tk-title-row">
                    <span class="tk-title">Nhập số lượng · Phiên {{ $soPhienHienTai }} ({{ $maPhienHienTai }})</span>
                    <span class="tk-pill-open">{{ $daChotNgay ? 'Đã chốt kiểm' : 'Đang mở' }}</span>
                </div>
                <div class="tk-sub">
                    @if ($daChotNgay)
                        Ngày đã chốt kiểm · Chỉ xem
                    @else
                        Gõ số trực tiếp vào ô <strong>Shopee</strong> hoặc <strong>TikTok</strong> · Nhấn <strong>Enter</strong> / <strong>↓</strong> để xuống dòng kế tiếp, <strong>Tab</strong> để sang cột
                    @endif
                </div>
            </div>

            @if (! $tuDongHienTatCa)
                <label class="tk-toggle">
                    <input type="checkbox" wire:model.live="hienCaKhong">
                    <span>Hiện cả sản phẩm bằng 0</span>
                </label>
            @endif
        </div>

        <div class="tk-wrap">
            <table class="tk-table">
                <thead>
                    <tr>
                        <th>Sản phẩm</th>
                        <th class="num" style="width:9.5rem"><i class="tk-ch-dot" style="background:#f97316"></i>Shopee</th>
                        <th class="num" style="width:9.5rem"><i class="tk-ch-dot" style="background:#475569"></i>TikTok</th>
                        <th class="num" style="width:7.5rem">Tổng phiên {{ $soPhienHienTai }}</th>
                        @if ($coLichSuPhien)
                            <th class="num tk-day-head" style="width:8.5rem">Tổng {{ $soPhienHienTai }} phiên</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $rowIdx => $row)
                        <tr wire:key="p{{ $soPhienHienTai }}-row-{{ $row['khoa'] }}">
                            <td class="sp-name">{{ $row['san_pham'] }}</td>

                            @if (! $daChotNgay)
                                <td class="num">
                                    <input
                                        type="text"
                                        inputmode="numeric"
                                        pattern="[0-9]*"
                                        autocomplete="off"
                                        placeholder="0"
                                        class="tk-input {{ $row['shopee'] > 0 ? 'has-val' : '' }}"
                                        data-kenh="Shopee"
                                        data-row="{{ $rowIdx }}"
                                        value="{{ $row['shopee'] > 0 ? $row['shopee'] : '' }}"
                                        wire:key="p{{ $soPhienHienTai }}-{{ $row['khoa'] }}-Shopee"
                                        @focus="$el.select()"
                                        @change="$wire.capNhatSoLuong('{{ $row['khoa'] }}', 'Shopee', $el.value)"
                                        @keydown.enter.prevent="luuVaNhay($el, '{{ $row['khoa'] }}', 'Shopee', 1)"
                                        @keydown.arrow-down.prevent="nhayO($el, 1)"
                                        @keydown.arrow-up.prevent="nhayO($el, -1)"
                                    >
                                </td>
                                <td class="num">
                                    <input
                                        type="text"
                                        inputmode="numeric"
                                        pattern="[0-9]*"
                                        autocomplete="off"
                                        placeholder="0"
                                        class="tk-input {{ $row['tiktok'] > 0 ? 'has-val' : '' }}"
                                        data-kenh="TikTok"
                                        data-row="{{ $rowIdx }}"
                                        value="{{ $row['tiktok'] > 0 ? $row['tiktok'] : '' }}"
                                        wire:key="p{{ $soPhienHienTai }}-{{ $row['khoa'] }}-TikTok"
                                        @focus="$el.select()"
                                        @change="$wire.capNhatSoLuong('{{ $row['khoa'] }}', 'TikTok', $el.value)"
                                        @keydown.enter.prevent="luuVaNhay($el, '{{ $row['khoa'] }}', 'TikTok', 1)"
                                        @keydown.arrow-down.prevent="nhayO($el, 1)"
                                        @keydown.arrow-up.prevent="nhayO($el, -1)"
                                    >
                                </td>
                            @else
                                <td class="num {{ $row['shopee'] === 0 ? 'mute' : '' }}">{{ $row['shopee'] === 0 ? '–' : $row['shopee'] }}</td>
                                <td class="num {{ $row['tiktok'] === 0 ? 'mute' : '' }}">{{ $row['tiktok'] === 0 ? '–' : $row['tiktok'] }}</td>
                            @endif

                            <td class="num tk-total-col {{ $row['tong'] === 0 ? 'mute' : '' }}">
                                {{ $row['tong'] === 0 ? '–' : $row['tong'] }}
                            </td>
                            @if ($coLichSuPhien)
                                <td class="num tk-day-col {{ $row['tong_ca_ngay'] === 0 ? 'mute' : '' }}">
                                    {{ $row['tong_ca_ngay'] === 0 ? '–' : $row['tong_ca_ngay'] }}
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <td>Tổng cộng Phiên {{ $soPhienHienTai }}</td>
                        <td class="num">{{ $tongShopee === 0 ? '–' : $tongShopee }}</td>
                        <td class="num">{{ $tongTiktok === 0 ? '–' : $tongTiktok }}</td>
                        <td class="num tk-grand">{{ $tongPhien === 0 ? '–' : $tongPhien }}</td>
                        @if ($coLichSuPhien)
                            <td class="num tk-grand">{{ $tongCaNgay === 0 ? '–' : number_format($tongCaNgay) }}</td>
                        @endif
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</x-filament-widgets::widget>
