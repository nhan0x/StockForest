@php
    use App\Filament\Pages\PhienInDon;

    $ngay = $ngay ?? null;
    $chiXem = $chiXem ?? false;
    $ghiChu = collect(PhienInDon::ghiChuThieuQua($ngay))->reverse()->values();
    $luaChonPhien = $chiXem ? [] : PhienInDon::luaChonPhienGhiChu();
    $phienTuNhan = ! $chiXem && ($phienTuNhan ?? false);
@endphp

<div class="nq-card">
    <style>
        .nq-card {
            border-radius: var(--sf-radius, .875rem);
            border: 1px solid var(--sf-border, var(--gray-200));
            background: var(--sf-surface, #fff);
            box-shadow: var(--sf-shadow);
            overflow: hidden;
        }
        .dark .nq-card { background: var(--sf-surface, rgb(255 255 255 / .03)); }

        .nq-head {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: .4rem 1rem;
            padding: .9rem 1.1rem;
            border-bottom: 1px solid var(--sf-border-subtle, var(--gray-100));
        }
        .nq-title { font-size: 1rem; font-weight: 700; color: var(--gray-950); }
        .dark .nq-title { color: #fff; }
        .nq-sub { font-size: .8rem; color: var(--gray-500); }
        .dark .nq-sub { color: var(--gray-400); }

        .nq-form {
            display: grid;
            grid-template-columns: minmax(10rem, 15rem) minmax(0, 1fr) 10.5rem auto;
            gap: .6rem;
            padding: .85rem 1.1rem;
            border-bottom: 1px solid var(--sf-border-subtle, var(--gray-100));
            align-items: start;
        }
        @media (max-width: 40rem) {
            .nq-form { grid-template-columns: 1fr; }
        }
        .nq-input {
            width: 100%;
            height: 2.4rem;
            padding: 0 .75rem;
            border-radius: .55rem;
            border: 1.5px solid var(--sf-border, var(--gray-200));
            background: var(--sf-canvas, #f8fafc);
            color: var(--gray-950);
            font-size: .9rem;
            outline: none;
        }
        .dark .nq-input { background: rgb(255 255 255 / .04); border-color: var(--gray-700); color: #fff; }
        .nq-input:focus {
            border-color: var(--primary-600);
            box-shadow: 0 0 0 3px rgb(16 185 129 / .18);
        }
        .nq-phien { display: flex; flex-direction: column; gap: .2rem; }
        .nq-select { padding-right: 1.9rem; cursor: pointer; }
        .nq-select.nq-tu-nhan { border-color: var(--primary-600); background: rgb(16 185 129 / .08); }
        .nq-hint { font-size: .72rem; color: var(--primary-700, #047857); padding-left: .2rem; }
        .dark .nq-hint { color: var(--primary-400); }
        .nq-pill {
            height: 1.75rem;
            padding: 0 1.6rem 0 .55rem;
            border-radius: 999px;
            border: 1px solid var(--sf-border, var(--gray-200));
            background-color: var(--sf-canvas, #f8fafc);
            background-position: right .35rem center;
            background-size: 1rem;
            color: var(--gray-700);
            font-size: .78rem;
            font-weight: 600;
            cursor: pointer;
        }
        .dark .nq-pill { background-color: rgb(255 255 255 / .04); border-color: var(--gray-700); color: var(--gray-200); }
        .nq-pill:hover { border-color: var(--primary-600); }
        .nq-btn {
            height: 2.4rem;
            padding: 0 1.1rem;
            border-radius: .55rem;
            border: 0;
            background: var(--primary-600);
            color: #fff;
            font-size: .85rem;
            font-weight: 700;
            cursor: pointer;
            white-space: nowrap;
        }
        .nq-btn:hover { background: var(--primary-700); }
        .nq-err { grid-column: 1 / -1; font-size: .78rem; color: var(--danger-600, #dc2626); }

        .nq-wrap { overflow-x: auto; }
        .nq-table { width: 100%; border-collapse: collapse; font-size: .88rem; }
        .nq-table th {
            padding: .55rem 1.1rem;
            text-align: left;
            font-size: .72rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .05em;
            color: var(--gray-500);
            background: var(--sf-canvas, var(--gray-50));
            border-bottom: 1px solid var(--sf-border, var(--gray-200));
            white-space: nowrap;
        }
        .dark .nq-table th { background: rgb(255 255 255 / .025); color: var(--gray-400); }
        .nq-table td {
            padding: .55rem 1.1rem;
            border-bottom: 1px solid var(--sf-border-subtle, var(--gray-100));
            color: var(--gray-900);
            vertical-align: top;
        }
        .dark .nq-table td { color: var(--gray-100); }
        .nq-table td.nq-ma { font-family: ui-monospace, monospace; white-space: nowrap; }
        .nq-table td.nq-nd { white-space: pre-wrap; word-break: break-word; min-width: 14rem; }
        .nq-table td.nq-mute { color: var(--gray-500); white-space: nowrap; }
        .nq-del {
            border: 0;
            background: transparent;
            color: var(--danger-600, #dc2626);
            font-size: .8rem;
            font-weight: 600;
            cursor: pointer;
        }
        .nq-del:hover { text-decoration: underline; }
        .nq-empty { padding: 1.1rem; text-align: center; font-size: .85rem; color: var(--gray-500); }
    </style>

    <div class="nq-head">
        <div class="nq-title">Note thiếu quà · {{ $ghiChu->count() }} dòng</div>
        <div class="nq-sub">Nhân viên ghi khi kiểm đơn thấy thiếu quà. Chỉ là ghi chú, không trừ tồn kho.</div>
    </div>

    @unless ($chiXem)
        <form class="nq-form" wire:submit.prevent="themGhiChu">
            <input
                type="text"
                class="nq-input"
                placeholder="Mã vận đơn / mã đơn (nếu có)"
                maxlength="60"
                wire:model.live.debounce.500ms="ghiChuMa"
                autocomplete="off"
            >
            <input
                type="text"
                class="nq-input"
                placeholder="VD: đơn ngày 5/12 mua 3 Ủ 50ml, không hiện Gội + Xả 1"
                maxlength="300"
                wire:model="ghiChuNoiDung"
                autocomplete="off"
            >
            <div class="nq-phien">
                <select
                    class="nq-input nq-select {{ $phienTuNhan ? 'nq-tu-nhan' : '' }}"
                    aria-label="Phiên của đơn thiếu quà"
                    title="Phiên của đơn thiếu quà"
                    wire:model.live="ghiChuPhien"
                >
                    @foreach ($luaChonPhien as $so => $nhan)
                        <option value="{{ $so }}">{{ $nhan }}</option>
                    @endforeach
                </select>
                @if ($phienTuNhan)
                    <span class="nq-hint">Tự nhận từ mã vận đơn</span>
                @endif
            </div>
            <button type="submit" class="nq-btn">Thêm note</button>
            @error('ghiChuNoiDung')
                <div class="nq-err">{{ $message }}</div>
            @enderror
            @error('ghiChuMa')
                <div class="nq-err">{{ $message }}</div>
            @enderror
            @error('ghiChuPhien')
                <div class="nq-err">{{ $message }}</div>
            @enderror
        </form>
    @endunless

    @if ($ghiChu->isEmpty())
        <div class="nq-empty">Chưa có note thiếu quà nào{{ $chiXem ? ' trong ngày này' : ' hôm nay' }}.</div>
    @else
        <div class="nq-wrap">
            <table class="nq-table">
                <thead>
                    <tr>
                        <th>Lúc</th>
                        <th>Phiên</th>
                        <th>Mã vận đơn / mã đơn</th>
                        <th>Note</th>
                        <th>Người ghi</th>
                        @unless ($chiXem)
                            <th></th>
                        @endunless
                    </tr>
                </thead>
                <tbody>
                    @foreach ($ghiChu as $r)
                        <tr wire:key="nq-{{ $r['id'] }}">
                            <td class="nq-mute">{{ $r['luc'] ?? '' }}</td>
                            <td class="nq-mute">
                                @if ($chiXem)
                                    Phiên {{ $r['phien'] ?? '' }}
                                @else
                                    <select
                                        class="nq-pill"
                                        aria-label="Đổi phiên của note"
                                        title="Bấm để đổi phiên"
                                        wire:change="doiPhienGhiChu('{{ $r['id'] }}', $event.target.value)"
                                    >
                                        @php $phienNote = (int) ($r['phien'] ?? 0); @endphp
                                        @foreach ($luaChonPhien + [$phienNote => 'Phiên '.$phienNote] as $so => $nhan)
                                            <option value="{{ $so }}" @selected($phienNote === $so)>{{ $nhan }}</option>
                                        @endforeach
                                    </select>
                                @endif
                            </td>
                            <td class="nq-ma">{{ $r['ma'] ?? '—' }}</td>
                            <td class="nq-nd">{{ $r['noi_dung'] }}</td>
                            <td class="nq-mute">{{ $r['nguoi'] ?? '' }}</td>
                            @unless ($chiXem)
                                <td>
                                    <button
                                        type="button"
                                        class="nq-del"
                                        wire:click="xoaGhiChu('{{ $r['id'] }}')"
                                        wire:confirm="Xoá note này?"
                                    >Xoá</button>
                                </td>
                            @endunless
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
