@php
    use App\Filament\Pages\PhienInDon;
    use App\Support\DuLieuMau;

    $rules = DuLieuMau::chuongTrinhQua();
    $sp    = DuLieuMau::sanPham();
    $pending   = PhienInDon::ngoaiFilePending();
    $daXacNhan = PhienInDon::phieuXuat() !== null;
@endphp

<style>
.pq { font-family: inherit; }
.pq-box {
    border-radius: .75rem;
    border: 1px solid var(--gray-200);
    overflow: hidden;
    margin-bottom: .75rem;
    background: #fff;
}
.dark .pq-box { border-color: var(--gray-700); background: var(--gray-900); }

.pq-head {
    display: flex;
    align-items: center;
    gap: .5rem;
    padding: .6rem .875rem;
    background: var(--gray-50);
    border-bottom: 1px solid var(--gray-200);
    font-size: .8125rem;
    font-weight: 600;
    cursor: pointer;
    list-style: none;
    color: var(--gray-700);
}
.dark .pq-head { background: var(--gray-800); border-color: var(--gray-700); color: var(--gray-200); }
.pq-head::-webkit-details-marker { display: none; }

.pq-badge {
    margin-inline-start: auto;
    font-size: .7rem;
    font-weight: 500;
    padding: .1rem .5rem;
    border-radius: 999px;
    background: var(--success-100);
    color: var(--success-700);
}
.dark .pq-badge { background: var(--success-900); color: var(--success-300); }

.pq-row {
    display: flex;
    align-items: center;
    gap: .375rem .75rem;
    padding: .35rem .875rem;
    border-top: 1px solid var(--gray-100);
    font-size: .8125rem;
    flex-wrap: wrap;
}
.dark .pq-row { border-color: var(--gray-800); }

.pq-chinh { font-weight: 500; min-width: 7.5rem; color: var(--gray-800); }
.dark .pq-chinh { color: var(--gray-200); }
.pq-arrow { color: var(--gray-400); font-size: .75rem; }
.pq-qua { color: var(--success-700); font-weight: 500; }
.dark .pq-qua { color: var(--success-400); }
.pq-qty { font-size: .75rem; color: var(--gray-500); min-width: 1.5rem; text-align: end; }

/* Pending box */
.pq-box-warn { border-color: var(--warning-200); }
.dark .pq-box-warn { border-color: var(--warning-700); }
.pq-head-warn {
    background: var(--warning-50);
    border-color: var(--warning-200);
    color: var(--warning-800);
}
.dark .pq-head-warn { background: var(--warning-950); border-color: var(--warning-700); color: var(--warning-300); }
.pq-badge-warn {
    background: var(--warning-200);
    color: var(--warning-800);
}
.dark .pq-badge-warn { background: var(--warning-800); color: var(--warning-200); }

.pq-sp  { font-weight: 600; color: var(--gray-800); }
.dark .pq-sp { color: var(--gray-200); }
.pq-ly  { color: var(--gray-500); font-size: .78rem; }
.pq-luc { margin-inline-start: auto; color: var(--gray-400); font-size: .75rem; }

.pq-hint {
    padding: .35rem .875rem;
    font-size: .78rem;
    color: var(--gray-500);
    border-top: 1px solid var(--gray-100);
    font-style: italic;
}
.dark .pq-hint { border-color: var(--gray-800); color: var(--gray-500); }
</style>

<div class="pq">
    {{-- Bảng quy tắc quà tặng --}}
    @if (!empty($rules))
    @php
        $giaiDoanDau = $rules[0]['giai_doan'] ?? '';
    @endphp
    <details class="pq-box" open>
        <summary class="pq-head">
            🎁 Quà tặng đang áp dụng
            @if ($giaiDoanDau)
                <span class="pq-badge">{{ $giaiDoanDau }}</span>
            @endif
        </summary>
        @foreach ($rules as $r)
            <div class="pq-row">
                <span class="pq-chinh">{{ $sp[$r['chinh']]['ten'] ?? $r['chinh'] }}</span>
                <span class="pq-arrow">→ tặng</span>
                <span class="pq-qua">{{ $sp[$r['qua']]['ten'] ?? $r['qua'] }}</span>
                <span class="pq-qty">×{{ $r['so_luong'] }}</span>
                @if (isset($r['giai_doan']) && $r['giai_doan'] !== $giaiDoanDau)
                    <span class="pq-qty" style="color:var(--warning-600)">{{ $r['giai_doan'] }}</span>
                @endif
            </div>
        @endforeach
    </details>
    @endif

    {{-- Hàng ngoài file chờ xác nhận --}}
    @if (!$daXacNhan && !empty($pending))
    <div class="pq-box pq-box-warn">
        <div class="pq-head pq-head-warn">
            ⏳ Hàng ngoài file chờ xác nhận
            <span class="pq-badge pq-badge-warn">{{ count($pending) }} dòng</span>
        </div>
        @foreach ($pending as $item)
            <div class="pq-row">
                <span class="pq-sp">{{ $sp[$item['san_pham']]['ten'] ?? $item['san_pham'] }} ×{{ $item['so_luong'] }}</span>
                <span class="pq-ly">· {{ $item['ly_do'] }}</span>
                <span class="pq-luc">{{ $item['luc'] }}</span>
            </div>
        @endforeach
        <div class="pq-hint">Những dòng này sẽ được gộp vào phiếu xuất khi bạn xác nhận.</div>
    </div>
    @endif
</div>
