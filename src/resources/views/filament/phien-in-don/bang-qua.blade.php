@php
    use App\Filament\Pages\PhienInDon;
    use App\Support\DuLieuMau;

    $rules = DuLieuMau::chuongTrinhQua();
    $sp = DuLieuMau::sanPham();
    $pending = PhienInDon::ngoaiFilePending();
    $canhBaoQua = PhienInDon::canhBaoQuaPhienHienTai();
    $soPhien = PhienInDon::soPhienHienTai();
    $daChotNgay = PhienInDon::daChotNgay();
@endphp

<style>
.pq { display: flex; flex-direction: column; gap: .75rem; }
.pq-box {
    border-radius: var(--sf-radius, .875rem);
    border: 1px solid var(--sf-border, var(--gray-200));
    background: var(--sf-surface, #fff);
    box-shadow: var(--sf-shadow);
    overflow: hidden;
}

.pq-head {
    display: flex;
    align-items: center;
    gap: .55rem;
    padding: .7rem 1.1rem;
    background: var(--sf-canvas, var(--gray-50));
    border-bottom: 1px solid var(--sf-border-subtle, var(--gray-100));
    font-size: .82rem;
    font-weight: 700;
    cursor: pointer;
    list-style: none;
    color: var(--gray-800);
    user-select: none;
}
.dark .pq-head { background: rgb(255 255 255 / .03); color: var(--gray-200); }
.pq-head::-webkit-details-marker { display: none; }
.pq-head-ico {
    width: 1.5rem;
    height: 1.5rem;
    border-radius: .45rem;
    display: grid;
    place-items: center;
    background: var(--primary-100);
    color: var(--primary-700);
    flex: none;
}
.dark .pq-head-ico { background: rgb(16 185 129 / .2); color: var(--primary-300); }
.pq-head-ico svg { width: .95rem; height: .95rem; }

.pq-badge {
    margin-inline-start: auto;
    font-size: .7rem;
    font-weight: 700;
    padding: .16rem .6rem;
    border-radius: 999px;
    background: var(--primary-50);
    color: var(--primary-700);
    border: 1px solid var(--primary-200);
}
.dark .pq-badge { background: rgb(16 185 129 / .16); color: var(--primary-300); border-color: rgb(16 185 129 / .3); }

.pq-chips {
    display: flex;
    flex-wrap: wrap;
    gap: .5rem;
    padding: .8rem 1.1rem;
}
.pq-chip {
    display: inline-flex;
    align-items: center;
    gap: .4rem;
    padding: .38rem .72rem;
    border-radius: .6rem;
    background: var(--sf-canvas, var(--gray-50));
    border: 1px solid var(--sf-border, var(--gray-200));
    font-size: .8rem;
    transition: border-color .15s, background .15s;
}
.pq-chip:hover {
    border-color: var(--primary-300);
    background: var(--primary-50);
}
.dark .pq-chip { background: rgb(255 255 255 / .04); }
.dark .pq-chip:hover { background: rgb(16 185 129 / .12); border-color: rgb(16 185 129 / .35); }

.pq-chinh { font-weight: 600; color: var(--gray-800); }
.dark .pq-chinh { color: var(--gray-100); }
.pq-arrow { color: var(--gray-400); font-size: .75rem; }
.pq-plus { color: var(--gray-400); font-size: .75rem; font-weight: 700; }
.pq-qua { color: var(--primary-700); font-weight: 700; }
.dark .pq-qua { color: var(--primary-300); }
.pq-qty-buy {
    font-size: .72rem;
    font-weight: 700;
    padding: .08rem .4rem;
    border-radius: 999px;
    background: var(--gray-200);
    color: var(--gray-700);
}
.dark .pq-qty-buy { background: rgb(255 255 255 / .12); color: var(--gray-200); }
.pq-qty {
    font-size: .72rem;
    font-weight: 700;
    padding: .08rem .4rem;
    border-radius: 999px;
    background: var(--primary-100);
    color: var(--primary-800);
}
.dark .pq-qty-buy {
    font-size: .72rem;
    font-weight: 700;
    padding: .08rem .4rem;
    border-radius: 999px;
    background: var(--gray-200);
    color: var(--gray-700);
}
.dark .pq-qty-buy { background: rgb(255 255 255 / .12); color: var(--gray-200); }
.pq-qty { background: rgb(16 185 129 / .22); color: var(--primary-200); }

/* Pending box */
.pq-box-warn { border-color: #fde68a; }
.dark .pq-box-warn { border-color: rgb(245 158 11 / .35); }
.pq-head-warn {
    background: #fffbeb;
    border-color: #fef3c7;
    color: #92400e;
    cursor: default;
}
.dark .pq-head-warn { background: rgb(245 158 11 / .12); border-color: rgb(245 158 11 / .25); color: #fcd34d; }
.pq-badge-warn { background: #fde68a; color: #92400e; border-color: transparent; }
.dark .pq-badge-warn { background: rgb(245 158 11 / .25); color: #fde68a; }

.pq-row {
    display: flex;
    align-items: center;
    gap: .4rem .75rem;
    padding: .5rem 1.1rem;
    border-top: 1px solid var(--sf-border-subtle, var(--gray-100));
    font-size: .82rem;
    flex-wrap: wrap;
}
.pq-sp { font-weight: 700; color: var(--gray-900); }
.dark .pq-sp { color: #fff; }
.pq-ly { color: var(--gray-500); font-size: .78rem; }
.pq-luc { margin-inline-start: auto; color: var(--gray-400); font-size: .75rem; font-variant-numeric: tabular-nums; }
.pq-hint {
    padding: .5rem 1.1rem;
    font-size: .76rem;
    color: var(--gray-500);
    border-top: 1px solid var(--sf-border-subtle, var(--gray-100));
    line-height: 1.5;
}
.pq-alert-btn {
    margin-inline-start: auto;
    display: inline-flex;
    align-items: center;
    gap: .3rem;
    padding: .28rem .68rem;
    border-radius: .5rem;
    border: 1px solid #f59e0b;
    background: #fff;
    color: #92400e;
    font-size: .76rem;
    font-weight: 700;
    cursor: pointer;
    transition: background .15s, border-color .15s;
}
.pq-alert-btn:hover { background: #fef3c7; border-color: #d97706; }
.dark .pq-alert-btn { background: rgb(245 158 11 / .15); color: #fde68a; border-color: rgb(245 158 11 / .4); }
.dark .pq-alert-btn:hover { background: rgb(245 158 11 / .25); }
.pq-diff {
    font-size: .74rem;
    font-weight: 700;
    padding: .1rem .48rem;
    border-radius: 999px;
    background: #fef3c7;
    color: #92400e;
}
.dark .pq-diff { background: rgb(245 158 11 / .22); color: #fde68a; }
</style>

<div class="pq">
    @if (! empty($rules))
        @php $giaiDoanDau = $rules[0]['giai_doan'] ?? ''; @endphp
        <details class="pq-box" open>
            <summary class="pq-head">
                <span class="pq-head-ico" aria-hidden="true">
                    <svg viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M14 6a2.5 2.5 0 0 0-4-3 2.5 2.5 0 0 0-4 3H3.25C2.56 6 2 6.56 2 7.25v.5C2 8.44 2.56 9 3.25 9H4v6.75C4 16.99 5.01 18 6.25 18h7.5c1.24 0 2.25-1.01 2.25-2.25V9h.75c.69 0 1.25-.56 1.25-1.25v-.5C18 6.56 17.44 6 16.75 6H14Zm-4.5-1.5a1 1 0 1 0-2 0V6h2V4.5Zm3 0a1 1 0 1 0-2 0V6h2V4.5ZM9.25 9H5.5v6.75c0 .41.34.75.75.75h3V9Zm1.5 0v7.5h3c.41 0 .75-.34.75-.75V9h-3.75Z" clip-rule="evenodd"/></svg>
                </span>
                <span>Quà tặng đang áp dụng</span>
                @if ($giaiDoanDau)
                    <span class="pq-badge">{{ $giaiDoanDau }}</span>
                @endif
            </summary>
            <div class="pq-chips">
                @foreach ($rules as $r)
                    @php
                        $slMua = (int) ($r['so_luong_mua'] ?? 1);
                        $dsQua = $r['qua_tang'] ?? [['san_pham' => $r['qua'], 'so_luong' => $r['so_luong']]];
                    @endphp
                    <div class="pq-chip">
                        <span class="pq-chinh">{{ $sp[$r['chinh']]['ten'] ?? $r['chinh'] }}</span>
                        <span class="pq-qty-buy">×{{ $slMua }}</span>
                        <span class="pq-arrow">→</span>
                        @foreach ($dsQua as $idx => $q)
                            @if ($idx > 0)
                                <span class="pq-plus">+</span>
                            @endif
                            <span class="pq-qua">{{ $sp[$q['san_pham']]['ten'] ?? $q['san_pham'] }}</span>
                            <span class="pq-qty">×{{ $q['so_luong'] }}</span>
                        @endforeach
                    </div>
                @endforeach
            </div>
        </details>
    @endif

    @if (! empty($canhBaoQua) && ! $daChotNgay)
        <div class="pq-box pq-box-warn">
            <div class="pq-head pq-head-warn">
                <span>Nghi ngờ có đơn không hiện quà · Phiên {{ $soPhien }}</span>
                <span class="pq-badge pq-badge-warn">{{ count($canhBaoQua) }} sản phẩm lệch</span>
            </div>
            @foreach ($canhBaoQua as $cb)
                <div class="pq-row">
                    <span class="pq-sp">{{ $cb['ten_qua'] }}</span>
                    <span class="pq-diff">Trong file: {{ $cb['hien_co'] }} / Dự kiến: {{ $cb['du_kien'] }} (lệch tối đa {{ $cb['thieu'] }})</span>
                    <span class="pq-ly">Từ: {{ implode(', ', $cb['tu_sp']) }}</span>
                    <button
                        type="button"
                        class="pq-alert-btn"
                        wire:click="mountAction('themNgoaiFile', { qua: '{{ $cb['qua'] }}' })"
                    >
                        + Bù quà ngay
                    </button>
                </div>
            @endforeach
            <div class="pq-hint">
                <strong>Đã biết đơn thiếu quà:</strong> bấm <em>+ Bù quà ngay</em> để ghi vào Phiên {{ $soPhien }}.
                <strong>Chưa kịp kiểm tra:</strong> vẫn bấm <em>Nộp phiên {{ $soPhien }}</em> rồi chọn <em>gắn cờ "Cần kiểm tra quà"</em> để kiểm và bổ sung sau trong Lịch sử phiên.
            </div>
        </div>
    @endif

    @if (! empty($pending))
        <div class="pq-box pq-box-warn">
            <div class="pq-head pq-head-warn">
                <span>Quà & hàng ngoài file của Phiên {{ $soPhien }}</span>
                <span class="pq-badge pq-badge-warn">{{ count($pending) }} dòng</span>
            </div>
            @foreach ($pending as $item)
                <div class="pq-row">
                    <span class="pq-sp">{{ $sp[$item['san_pham']]['ten'] ?? $item['san_pham'] }} ×{{ $item['so_luong'] }}</span>
                    <span class="pq-ly">· {{ $item['ly_do'] }}@if (! empty($item['ma_van_don'])) · {{ $item['ma_van_don'] }}@endif</span>
                    <span class="pq-luc">{{ $item['luc'] }}</span>
                </div>
            @endforeach
            <div class="pq-hint">Các dòng này sẽ được lưu cùng Phiên {{ $soPhien }} khi nộp phiên và gộp vào phiếu xác nhận trong ngày.</div>
        </div>
    @endif
</div>
