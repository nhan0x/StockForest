@php
    use App\Filament\Pages\PhienInDon;
    use App\Support\DuLieuMau;
    use App\Support\Kho\VanDonKho;

    $ngay = $ngay ?? null;
    $chiXem = $chiXem ?? false;
    $ghiChu = collect(PhienInDon::ghiChuThieuQua($ngay))->reverse()->values();
    $luaChonPhien = $chiXem ? [] : PhienInDon::luaChonPhienGhiChu();
    $phienTuNhan = ! $chiXem && ($phienTuNhan ?? false);
    $daChot = $daChot ?? false;
    /** Được chọn quà (đổi số trên bảng) khi đang xem hôm nay và ngày chưa chốt. */
    $choChonQua = ! $chiXem && ! $daChot;
    $sanPham = DuLieuMau::sanPham();
    $tenSp = fn (string $khoa): string => DuLieuMau::ten($khoa);
    $nutQua = [];
    foreach (PhienInDon::QUA_NHANH as $nut => $qua) {
        if (array_diff_key($qua, $sanPham) === []) {
            $nutQua[$nut] = count($qua) === 1 ? $tenSp((string) array_key_first($qua)) : 'Gội + Xả 100ml';
        }
    }
    $quaDangChon = $choChonQua ? ($quaDangChon ?? []) : [];

    /** Mã đang nhập đã có note hôm nay thì nhắc, để hai người không ghi trùng một đơn. */
    $maChuan = $chiXem ? '' : VanDonKho::chuanHoa($maDangNhap ?? '');
    $noteTrung = $maChuan === '' ? null : $ghiChu->first(fn (array $r): bool => VanDonKho::chuanHoa($r['ma'] ?? null) === $maChuan);
    $moTaQua = fn (array $qua): string => collect($qua)->map(fn (int $so, string $khoa): string => $tenSp($khoa).' ×'.$so)->implode(', ');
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
        .nq-table td .nq-pill:not(.nq-them) { max-width: 7.5rem; }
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
            padding: .55rem .75rem;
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
            padding: .55rem .75rem;
            border-bottom: 1px solid var(--sf-border-subtle, var(--gray-100));
            color: var(--gray-900);
            vertical-align: top;
        }
        .dark .nq-table td { color: var(--gray-100); }
        .nq-table td.nq-ma { font-family: ui-monospace, monospace; white-space: nowrap; }
        .nq-table td.nq-nd { white-space: pre-wrap; word-break: break-word; min-width: 8rem; }
        .nq-table td.nq-mute { color: var(--gray-500); white-space: nowrap; }
        .nq-table td.nq-nguoi { white-space: normal; min-width: 5.5rem; }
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

        .nq-qua {
            grid-column: 1 / -1;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: .45rem;
        }
        .nq-qua-nhan { font-size: .8rem; font-weight: 700; color: var(--gray-700); margin-inline-end: .2rem; }
        .dark .nq-qua-nhan { color: var(--gray-300); }
        .nq-chip {
            height: 2.1rem;
            padding: 0 .85rem;
            border-radius: 999px;
            border: 1.5px solid var(--sf-border, var(--gray-200));
            background: var(--sf-canvas, #f8fafc);
            color: var(--gray-800);
            font-size: .82rem;
            font-weight: 600;
            cursor: pointer;
            white-space: nowrap;
        }
        .dark .nq-chip { background: rgb(255 255 255 / .04); border-color: var(--gray-700); color: var(--gray-200); }
        .nq-chip:hover { border-color: var(--primary-600); }
        .nq-khac { width: auto; height: 2.1rem; padding-right: 1.9rem; font-size: .82rem; cursor: pointer; }
        .nq-tag {
            display: inline-flex;
            align-items: center;
            gap: .35rem;
            padding: .15rem .35rem .15rem .65rem;
            border-radius: 999px;
            background: rgb(16 185 129 / .12);
            color: var(--primary-700, #047857);
            font-size: .8rem;
            font-weight: 700;
            white-space: nowrap;
        }
        .nq-tag.nq-tag-xem { padding-right: .65rem; }
        .dark .nq-tag { color: var(--primary-300, #6ee7b7); }
        .nq-tag button {
            border: 0;
            min-width: 1.35rem;
            height: 1.35rem;
            border-radius: 999px;
            background: rgb(16 185 129 / .18);
            color: inherit;
            font-weight: 700;
            line-height: 1;
            cursor: pointer;
        }
        .nq-tag button:hover { background: rgb(16 185 129 / .32); }
        .nq-qua-ds { display: flex; flex-wrap: wrap; align-items: center; gap: .3rem; min-width: 14rem; }
        .nq-chua { font-size: .75rem; color: var(--gray-500); white-space: nowrap; }
        .nq-them { max-width: 7.75rem; }
        .nq-ma-o { display: flex; flex-direction: column; gap: .2rem; }
        .nq-trung { font-size: .72rem; color: var(--warning-700, #b45309); padding-left: .2rem; }
        .dark .nq-trung { color: var(--warning-400, #fbbf24); }
        .nq-btn:disabled { opacity: .6; cursor: wait; }
    </style>

    <div class="nq-head">
        <div class="nq-title">Note thiếu quà · {{ $ghiChu->count() }} dòng</div>
        <div class="nq-sub">Chọn quà thiếu thì số tự cộng vào cột Thiếu và trừ tồn kho. Note chỉ có chữ thì không cộng.</div>
    </div>

    @unless ($chiXem)
        <form class="nq-form" wire:submit.prevent="themGhiChu">
            @if ($choChonQua)
                <div class="nq-qua">
                    <span class="nq-qua-nhan">Quà thiếu</span>
                    @foreach ($nutQua as $nut => $nhan)
                        <button type="button" class="nq-chip" wire:click="chonQua('{{ $nut }}')">+ {{ $nhan }}</button>
                    @endforeach
                    <select
                        class="nq-input nq-khac"
                        aria-label="Quà khác"
                        x-on:change="if ($el.value) { $wire.chonQua($el.value); $el.value = ''; }"
                    >
                        <option value="">Quà khác…</option>
                        @foreach ($sanPham as $khoa => $sp)
                            <option value="{{ $khoa }}">{{ $sp['ten'] }}</option>
                        @endforeach
                    </select>
                    @foreach ($quaDangChon as $khoa => $so)
                        <span class="nq-tag" wire:key="nq-chon-{{ $khoa }}">
                            {{ $tenSp($khoa) }} ×{{ $so }}
                            <button type="button" wire:click="botQua('{{ $khoa }}')" title="Bớt 1" aria-label="Bớt 1 {{ $tenSp($khoa) }}">−</button>
                        </span>
                    @endforeach
                </div>
            @else
                <div class="nq-qua"><span class="nq-chua">Ngày đã chốt: note chỉ ghi chữ, không cộng vào bảng.</span></div>
            @endif
            <div class="nq-ma-o">
                <input
                    type="text"
                    class="nq-input"
                    placeholder="Mã vận đơn / mã đơn (nếu có)"
                    maxlength="60"
                    wire:model.live.debounce.500ms="ghiChuMa"
                    autocomplete="off"
                >
                @if ($noteTrung)
                    <span class="nq-trung">
                        Mã này đã có note lúc {{ $noteTrung['luc'] ?? '' }}{{ empty($noteTrung['qua']) ? '' : ': '.$moTaQua($noteTrung['qua']) }}
                    </span>
                @endif
            </div>
            <input
                type="text"
                class="nq-input"
                placeholder="{{ $choChonQua ? 'Ghi chú thêm (không bắt buộc khi đã chọn quà)' : 'VD: đơn ngày 5/12 mua 3 Ủ 50ml, không hiện Gội + Xả 1' }}"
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
            <button type="submit" class="nq-btn" wire:loading.attr="disabled" wire:target="themGhiChu">Thêm note</button>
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
                        <th>Quà thiếu</th>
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
                            <td>
                                <div class="nq-qua-ds">
                                    @foreach ($r['qua'] ?? [] as $khoa => $so)
                                        <span class="nq-tag {{ $choChonQua ? '' : 'nq-tag-xem' }}" wire:key="nq-{{ $r['id'] }}-{{ $khoa }}">
                                            {{ $tenSp($khoa) }} ×{{ $so }}
                                            @if ($choChonQua)
                                                <button type="button" wire:click="boQuaGhiChu('{{ $r['id'] }}', '{{ $khoa }}')" title="Bỏ quà này" aria-label="Bỏ {{ $tenSp($khoa) }}">✕</button>
                                            @endif
                                        </span>
                                    @endforeach
                                    @if ($choChonQua)
                                        <select
                                            class="nq-pill nq-them"
                                            aria-label="Chọn quà cho note"
                                            title="Chọn quà thiếu để cộng vào cột Thiếu"
                                            x-on:change="if ($el.value) { $wire.themQuaGhiChu('{{ $r['id'] }}', $el.value); $el.value = ''; }"
                                        >
                                            <option value="">{{ empty($r['qua']) ? '+ Chọn quà' : '+ Thêm' }}</option>
                                            @foreach ($nutQua as $nut => $nhan)
                                                <option value="{{ $nut }}">{{ $nhan }}</option>
                                            @endforeach
                                            @foreach ($sanPham as $khoa => $sp)
                                                @if (! isset($nutQua[$khoa]))
                                                    <option value="{{ $khoa }}">{{ $sp['ten'] }}</option>
                                                @endif
                                            @endforeach
                                        </select>
                                    @endif
                                    @if (empty($r['qua']))
                                        <span class="nq-chua">chưa cộng vào bảng</span>
                                    @endif
                                </div>
                            </td>
                            <td class="nq-nd">{{ $r['noi_dung'] !== '' ? $r['noi_dung'] : '—' }}</td>
                            <td class="nq-mute nq-nguoi">{{ $r['nguoi'] ?? '' }}</td>
                            @unless ($chiXem)
                                <td>
                                    @if (! $daChot || empty($r['qua']))
                                        <button
                                            type="button"
                                            class="nq-del"
                                            wire:click="xoaGhiChu('{{ $r['id'] }}')"
                                            wire:confirm="{{ empty($r['qua']) ? 'Xoá note này?' : 'Xoá note này? Quà của note sẽ được trừ lại khỏi cột Thiếu.' }}"
                                        >Xoá</button>
                                    @endif
                                </td>
                            @endunless
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
