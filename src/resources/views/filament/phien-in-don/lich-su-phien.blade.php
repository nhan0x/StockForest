@php
    use App\Filament\Pages\PhienInDon;
    use App\Support\DuLieuMau;

    $ngay = $ngay ?? null;
    $chiXem = $chiXem ?? false;
    $lichSu = PhienInDon::lichSuPhien($ngay);
    $daChotNgay = ! $chiXem && PhienInDon::daChotNgay();
    $soPhienHienTai = PhienInDon::soPhienHienTai($ngay);
    $soChoKiemQua = PhienInDon::soPhienChoKiemQua($ngay);
    $sanPham = DuLieuMau::sanPham();
    // Số phiên thật sự có hàng: các phiên đã nộp, cộng phiên đang mở nếu đã có sản phẩm.
    $soPhienCoHang = count($lichSu) + (array_sum(array_map('array_sum', PhienInDon::theoSanPhamPhienHienTai($ngay))) > 0 ? 1 : 0);

    $dongTongNgay = collect(PhienInDon::theoSanPhamCaNgay($ngay))
        ->map(fn (array $so, string $khoa): array => [
            'ten' => $sanPham[$khoa]['ten'] ?? $khoa,
            'shopee' => (int) ($so['Shopee'] ?? 0),
            'tiktok' => (int) ($so['TikTok'] ?? 0),
            'tong' => (int) ($so['tong'] ?? 0),
        ])
        ->filter(fn (array $r): bool => $r['tong'] > 0)
        ->values();
    $tongShopeeNgay = (int) $dongTongNgay->sum('shopee');
    $tongTiktokNgay = (int) $dongTongNgay->sum('tiktok');
    $tongCaNgay = $tongShopeeNgay + $tongTiktokNgay;
@endphp

<style>
.lsp { height: 100%; }
.lsp-box {
    height: 100%;
    display: flex;
    flex-direction: column;
    border-radius: var(--sf-radius, .875rem);
    border: 1px solid var(--sf-border, var(--gray-200));
    background: var(--sf-surface, #fff);
    box-shadow: var(--sf-shadow);
    overflow: hidden;
}

.lsp-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: .5rem;
    padding: 1rem 1.25rem;
    border-bottom: 1px solid var(--sf-border-subtle, var(--gray-100));
}

.lsp-head-left { display: flex; flex-direction: column; gap: .12rem; }
.lsp-title {
    font-size: .95rem;
    font-weight: 700;
    letter-spacing: -.015em;
    color: var(--gray-950);
}
.dark .lsp-title { color: #fff; }
.lsp-subtitle {
    font-size: .78rem;
    color: var(--gray-500);
}
.dark .lsp-subtitle { color: var(--gray-400); }

.lsp-head-badges {
    display: flex;
    align-items: center;
    gap: .4rem;
}

.lsp-badge {
    font-size: .7rem;
    font-weight: 700;
    padding: .18rem .6rem;
    border-radius: 999px;
    background: var(--gray-100);
    color: var(--gray-600);
}
.dark .lsp-badge { background: var(--gray-800); color: var(--gray-300); }

.lsp-badge-ok {
    background: var(--primary-50);
    color: var(--primary-700);
    border: 1px solid var(--primary-200);
}
.dark .lsp-badge-ok { background: rgb(16 185 129 / .16); color: var(--primary-300); border-color: rgb(16 185 129 / .3); }

.lsp-body {
    flex: 1;
    padding: .85rem 1.15rem 1rem;
    display: flex;
    flex-direction: column;
    gap: .65rem;
}

.lsp-empty {
    margin: auto 0;
    padding: 1.4rem 1rem;
    text-align: center;
    border: 1.5px dashed var(--sf-border, var(--gray-200));
    border-radius: .75rem;
    background: var(--sf-canvas, var(--gray-50));
}
.dark .lsp-empty { background: rgb(255 255 255 / .02); }
.lsp-empty-ico {
    width: 2.35rem;
    height: 2.35rem;
    margin: 0 auto .6rem;
    border-radius: 999px;
    display: grid;
    place-items: center;
    background: var(--primary-50);
    color: var(--primary-600);
}
.dark .lsp-empty-ico { background: rgb(16 185 129 / .14); color: var(--primary-400); }
.lsp-empty-ico svg { width: 1.15rem; height: 1.15rem; }
.lsp-empty b { display: block; font-size: .86rem; color: var(--gray-800); margin-bottom: .25rem; }
.dark .lsp-empty b { color: var(--gray-100); }
.lsp-empty p { margin: 0; font-size: .78rem; color: var(--gray-500); line-height: 1.5; }
.dark .lsp-empty p { color: var(--gray-400); }

.lsp-item {
    border: 1px solid var(--sf-border, var(--gray-200));
    border-radius: .7rem;
    background: var(--sf-canvas, var(--gray-50));
    overflow: hidden;
    transition: border-color .15s, box-shadow .15s;
}
.dark .lsp-item { background: rgb(255 255 255 / .025); }
.lsp-item[open] {
    border-color: var(--primary-300);
    background: var(--sf-surface, #fff);
    box-shadow: var(--sf-shadow-xs);
}
.dark .lsp-item[open] { border-color: rgb(16 185 129 / .4); background: var(--sf-surface, #111827); }

.lsp-summary {
    display: flex;
    align-items: center;
    gap: .65rem;
    padding: .68rem .85rem;
    cursor: pointer;
    list-style: none;
    user-select: none;
}
.lsp-summary::-webkit-details-marker { display: none; }

.lsp-step-num {
    width: 1.9rem;
    height: 1.9rem;
    border-radius: .5rem;
    display: grid;
    place-items: center;
    background: linear-gradient(135deg, var(--primary-500), var(--primary-600));
    color: #fff;
    font-size: .74rem;
    font-weight: 800;
    flex: none;
    box-shadow: 0 2px 5px rgb(5 150 105 / .24);
}

.lsp-info { flex: 1; min-width: 0; }
.lsp-info-top {
    display: flex;
    align-items: center;
    gap: .4rem;
    flex-wrap: wrap;
}
.lsp-name {
    font-size: .84rem;
    font-weight: 700;
    color: var(--gray-900);
}
.dark .lsp-name { color: #fff; }
.lsp-src {
    font-size: .68rem;
    font-weight: 600;
    padding: .08rem .45rem;
    border-radius: 999px;
    background: var(--gray-200);
    color: var(--gray-700);
}
.dark .lsp-src { background: var(--gray-800); color: var(--gray-300); }

.lsp-meta {
    margin-top: .12rem;
    font-size: .75rem;
    color: var(--gray-500);
}
.dark .lsp-meta { color: var(--gray-400); }

.lsp-qty-col {
    text-align: right;
    flex: none;
}
.lsp-qty-big {
    display: block;
    font-size: .92rem;
    font-weight: 800;
    color: var(--primary-700);
    font-variant-numeric: tabular-nums;
    line-height: 1.1;
}
.dark .lsp-qty-big { color: var(--primary-400); }
.lsp-qty-sub {
    font-size: .68rem;
    color: var(--gray-400);
}

.lsp-detail {
    padding: 0 .85rem .8rem;
    border-top: 1px solid var(--sf-border-subtle, var(--gray-100));
}
.lsp-table {
    width: 100%;
    border-collapse: collapse;
    font-size: .78rem;
    margin-top: .55rem;
}
.lsp-table th, .lsp-table td {
    padding: .35rem .45rem;
    border-bottom: 1px solid var(--sf-border-subtle, var(--gray-100));
}
.lsp-table th {
    color: var(--gray-500);
    font-weight: 700;
    text-align: left;
    font-size: .68rem;
    text-transform: uppercase;
    letter-spacing: .04em;
}
.lsp-table .num { text-align: right; font-variant-numeric: tabular-nums; }
.lsp-table tr:last-child td { border-bottom: 0; }
.lsp-table .mute { color: var(--gray-400); }

.lsp-badge-warn {
    background: #fef3c7;
    color: #92400e;
    border: 1px solid #fde68a;
}
.dark .lsp-badge-warn { background: rgb(245 158 11 / .2); color: #fde68a; border-color: rgb(245 158 11 / .35); }

.lsp-item--warn { border-color: #fcd34d; }
.dark .lsp-item--warn { border-color: rgb(245 158 11 / .45); }

.lsp-item--sum {
    border-color: var(--primary-200);
    background: linear-gradient(135deg, var(--primary-50) 0%, var(--sf-surface, #fff) 75%);
}
.dark .lsp-item--sum {
    border-color: rgb(16 185 129 / .35);
    background: linear-gradient(135deg, rgb(16 185 129 / .14) 0%, var(--sf-surface, #111827) 75%);
}
.lsp-step-sum {
    background: linear-gradient(135deg, #0f172a, #334155);
    box-shadow: 0 2px 5px rgb(15 23 42 / .2);
    font-size: .86rem;
}
.dark .lsp-step-sum {
    background: linear-gradient(135deg, var(--primary-600), var(--primary-700));
}
.lsp-table tfoot td {
    padding: .42rem .45rem;
    border-top: 1.5px solid var(--sf-border, var(--gray-200));
    font-weight: 800;
    color: var(--gray-950);
}
.dark .lsp-table tfoot td { color: #fff; }
.lsp-table tfoot td.lsp-sum-grand { color: var(--primary-700); }
.dark .lsp-table tfoot td.lsp-sum-grand { color: var(--primary-400); }

.lsp-qua-bar {
    margin-top: .65rem;
    padding: .65rem .75rem;
    border-radius: .55rem;
    background: #fffbeb;
    border: 1px solid #fde68a;
    font-size: .78rem;
    color: #92400e;
    display: flex;
    flex-direction: column;
    gap: .45rem;
}
.dark .lsp-qua-bar { background: rgb(245 158 11 / .1); border-color: rgb(245 158 11 / .3); color: #fde68a; }
.lsp-qua-actions {
    display: flex;
    flex-wrap: wrap;
    gap: .45rem;
    margin-top: .1rem;
}
.lsp-btn {
    display: inline-flex;
    align-items: center;
    gap: .25rem;
    padding: .28rem .65rem;
    border-radius: .45rem;
    font-size: .74rem;
    font-weight: 700;
    cursor: pointer;
    border: 1px solid transparent;
}
.lsp-btn-primary {
    background: #f59e0b;
    color: #fff;
}
.lsp-btn-primary:hover { background: #d97706; }
.lsp-btn-ghost {
    background: #fff;
    border-color: var(--gray-300);
    color: var(--gray-700);
}
.lsp-btn-ghost:hover { background: var(--gray-50); }
.dark .lsp-btn-ghost { background: rgb(255 255 255 / .06); border-color: rgb(255 255 255 / .18); color: var(--gray-200); }

.lsp-don-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: .5rem;
    flex-wrap: wrap;
}
.lsp-don-list {
    max-height: 15rem;
    overflow: auto;
    border: 1px solid #fde68a;
    border-radius: .45rem;
    background: #fff;
}
.dark .lsp-don-list { background: rgb(0 0 0 / .2); border-color: rgb(245 158 11 / .3); }
.lsp-don-table {
    width: 100%;
    border-collapse: collapse;
    font-size: .74rem;
    color: var(--gray-700);
}
.dark .lsp-don-table { color: var(--gray-200); }
.lsp-don-table th {
    position: sticky;
    top: 0;
    background: #fef3c7;
    color: #92400e;
    text-align: left;
    font-size: .66rem;
    text-transform: uppercase;
    letter-spacing: .04em;
    padding: .3rem .45rem;
}
.dark .lsp-don-table th { background: rgb(66 45 10); color: #fde68a; }
.lsp-don-table td {
    padding: .3rem .45rem;
    border-top: 1px solid #fef3c7;
    vertical-align: top;
}
.dark .lsp-don-table td { border-top-color: rgb(245 158 11 / .18); }
.lsp-don-table .mono { font-family: ui-monospace, monospace; white-space: nowrap; }
.lsp-don-table .thieu { color: #b45309; font-weight: 700; }
.dark .lsp-don-table .thieu { color: #fbbf24; }
.lsp-don-table tr.done td { opacity: .5; }
.lsp-don-table tr.done .thieu { color: var(--primary-700); }
.lsp-don-note { font-size: .72rem; opacity: .85; }

.lsp-bosung {
    margin-top: .55rem;
    padding-top: .5rem;
    border-top: 1px dashed var(--sf-border, var(--gray-200));
    font-size: .76rem;
    color: var(--gray-600);
}
.dark .lsp-bosung { color: var(--gray-300); }
.lsp-bosung-row {
    display: flex;
    align-items: center;
    gap: .4rem;
    padding: .2rem 0;
    flex-wrap: wrap;
}
</style>

<div class="lsp">
    <div class="lsp-box">
        <div class="lsp-head">
            <div class="lsp-head-left">
                <span class="lsp-title">Lịch sử phiên trong ngày</span>
                <span class="lsp-subtitle">
                    @if ($chiXem)
                        Ngày {{ \Illuminate\Support\Carbon::parse($ngay)->format('d/m/Y') }} · Nhấp từng phiên để xem chi tiết
                    @elseif ($daChotNgay)
                        Đã chốt ngày · Qua ngày mới sẽ reset về Phiên 1
                    @else
                        Đang mở: Phiên {{ $soPhienHienTai }} · Nhấp từng phiên để xem chi tiết
                    @endif
                </span>
            </div>
            <div class="lsp-head-badges">
                @if ($soChoKiemQua > 0)
                    <span class="lsp-badge lsp-badge-warn">
                        {{ $soChoKiemQua }} phiên cần kiểm quà
                    </span>
                @endif
                <span class="lsp-badge {{ count($lichSu) > 0 ? 'lsp-badge-ok' : '' }}">
                    {{ count($lichSu) }} phiên đã nộp
                </span>
            </div>
        </div>

        <div class="lsp-body">
            @if (empty($lichSu))
                <div class="lsp-empty">
                    <div class="lsp-empty-ico" aria-hidden="true">
                        <svg viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm.75-13a.75.75 0 0 0-1.5 0v5c0 .414.336.75.75.75h4a.75.75 0 0 0 0-1.5h-3.25V5Z" clip-rule="evenodd"/></svg>
                    </div>
                    <b>Chưa có phiên nào được nộp</b>
                    @if ($chiXem)
                        <p>Ngày này không có phiên nào được nộp vào lịch sử.</p>
                    @else
                    <p>Nhấn <strong>Nộp phiên {{ $soPhienHienTai }}</strong> ở bảng bên trái để lưu vào lịch sử và tự động chuyển sang <strong>Phiên {{ $soPhienHienTai + 1 }}</strong>.</p>
                    @endif
                </div>
            @else
                @if ($tongCaNgay > 0)
                    <details class="lsp-item lsp-item--sum" @if ($chiXem) open @endif>
                        <summary class="lsp-summary">
                            <span class="lsp-step-num lsp-step-sum">Σ</span>
                            <div class="lsp-info">
                                <div class="lsp-info-top">
                                    <span class="lsp-name">Tổng sản phẩm · {{ $soPhienCoHang }} phiên</span>
                                    <span class="lsp-badge lsp-badge-ok">Cả ngày</span>
                                </div>
                                <div class="lsp-meta">
                                    {{ $dongTongNgay->count() }} SP · Shopee {{ $tongShopeeNgay }} · TikTok {{ $tongTiktokNgay }} · Nhấp để xem
                                </div>
                            </div>
                            <div class="lsp-qty-col">
                                <span class="lsp-qty-big">{{ number_format($tongCaNgay) }}</span>
                                <span class="lsp-qty-sub">sản phẩm</span>
                            </div>
                        </summary>
                        <div class="lsp-detail">
                            <table class="lsp-table">
                                <thead>
                                    <tr>
                                        <th>Sản phẩm</th>
                                        <th class="num">Shopee</th>
                                        <th class="num">TikTok</th>
                                        <th class="num">Tổng</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($dongTongNgay as $r)
                                        <tr>
                                            <td>{{ $r['ten'] }}</td>
                                            <td class="num {{ $r['shopee'] === 0 ? 'mute' : '' }}">{{ $r['shopee'] === 0 ? '–' : $r['shopee'] }}</td>
                                            <td class="num {{ $r['tiktok'] === 0 ? 'mute' : '' }}">{{ $r['tiktok'] === 0 ? '–' : $r['tiktok'] }}</td>
                                            <td class="num"><strong>{{ $r['tong'] }}</strong></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                                <tfoot>
                                    <tr>
                                        <td>Tổng cộng ({{ $soPhienCoHang }} phiên)</td>
                                        <td class="num">{{ $tongShopeeNgay === 0 ? '–' : $tongShopeeNgay }}</td>
                                        <td class="num">{{ $tongTiktokNgay === 0 ? '–' : $tongTiktokNgay }}</td>
                                        <td class="num lsp-sum-grand">{{ number_format($tongCaNgay) }}</td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </details>
                @endif

                @foreach ($lichSu as $item)
                    @php
                        $dongSp = collect($item['theo_san_pham'] ?? [])
                            ->map(fn (array $so, string $khoa): array => [
                                'ten' => $sanPham[$khoa]['ten'] ?? $khoa,
                                'shopee' => (int) ($so['Shopee'] ?? 0),
                                'tiktok' => (int) ($so['TikTok'] ?? 0),
                                'tong' => (int) ($so['Shopee'] ?? 0) + (int) ($so['TikTok'] ?? 0),
                            ])
                            ->filter(fn (array $r): bool => $r['tong'] > 0)
                            ->values();
                        $ktQua = $item['kiem_tra_qua'] ?? [];
                        $ttQua = $ktQua['trang_thai'] ?? 'binh_thuong';
                        $boSung = $ktQua['bo_sung'] ?? [];
                        $tongBoSung = (int) collect($boSung)->sum('so_luong');
                        $canhBaoPhien = $ktQua['canh_bao'] ?? [];
                        $quaGoiY = $canhBaoPhien[0]['qua'] ?? '';
                        $maDaBoSung = collect($boSung)->pluck('ma_van_don')->filter()->map(fn ($m): string => strtoupper(trim((string) $m)))->all();
                        $donNghiThieu = collect($ktQua['don_nghi_thieu'] ?? [])
                            ->map(fn (array $d): array => $d + ['da_bo_sung' => in_array(strtoupper((string) $d['ma_van_don']), $maDaBoSung, true)])
                            ->sortBy(fn (array $d): int => $d['da_bo_sung'] ? 1 : 0)
                            ->values();
                        $donChuaXuLy = $donNghiThieu->where('da_bo_sung', false);
                        $canKiemQua = $ttQua === 'cho_kiem_tra' && $donNghiThieu->isNotEmpty();
                        $chuoiCopy = $donChuaXuLy->map(fn (array $d): string => $d['ma_don'] ?: $d['ma_van_don'])->implode("\n");
                    @endphp
                    <details class="lsp-item {{ $canKiemQua ? 'lsp-item--warn' : '' }}" @if ($canKiemQua) open @endif>
                        <summary class="lsp-summary">
                            <span class="lsp-step-num">P{{ $item['so_phien'] }}</span>
                            <div class="lsp-info">
                                <div class="lsp-info-top">
                                    <span class="lsp-name">Phiên {{ $item['so_phien'] }} · {{ $item['ma_phien'] }}</span>
                                    <span class="lsp-src">{{ $item['nguon'] ?? 'Ghi thủ công' }}</span>
                                    @if ($canKiemQua)
                                        <span class="lsp-badge lsp-badge-warn">Cần kiểm tra quà</span>
                                    @elseif ($ttQua === 'da_bo_sung' && $tongBoSung > 0)
                                        <span class="lsp-badge lsp-badge-ok">Đã bổ sung quà (+{{ $tongBoSung }})</span>
                                    @elseif ($ttQua === 'khong_thieu')
                                        <span class="lsp-badge lsp-badge-ok">Đã kiểm · không thiếu</span>
                                    @endif
                                </div>
                                <div class="lsp-meta">
                                    {{ $item['nguoi_nop'] ?? 'Admin' }} · {{ $item['luc_nop'] ?? '' }} · {{ $item['so_don'] ?? 0 }} đơn
                                </div>
                            </div>
                            <div class="lsp-qty-col">
                                <span class="lsp-qty-big">{{ $item['so_sp'] ?? 0 }}</span>
                                <span class="lsp-qty-sub">sản phẩm</span>
                            </div>
                        </summary>
                        @if ($dongSp->isNotEmpty() || $canKiemQua || ! empty($boSung))
                            <div class="lsp-detail">
                                @if ($canKiemQua)
                                    <div class="lsp-qua-bar">
                                        <div>
                                            <strong>Cần kiểm tra quà Phiên {{ $item['so_phien'] }}:</strong>
                                            có {{ $donChuaXuLy->count() }}/{{ $donNghiThieu->count() }} đơn thoả quy tắc quà tặng nhưng thiếu quà trong file.
                                            @if (! empty($ktQua['ghi_chu']))
                                                <br><span>Ghi chú: {{ $ktQua['ghi_chu'] }}</span>
                                            @endif
                                        </div>

                                        @if ($donNghiThieu->isNotEmpty())
                                            <div class="lsp-don-head" x-data="{ daCopy: false }">
                                                <strong>
                                                    {{ $donChuaXuLy->count() }} đơn nghi thiếu quà
                                                    @if ($donNghiThieu->count() > $donChuaXuLy->count())
                                                        <span style="font-weight:500">· {{ $donNghiThieu->count() - $donChuaXuLy->count() }} đã bổ sung</span>
                                                    @endif
                                                </strong>
                                                @if ($donChuaXuLy->isNotEmpty())
                                                    <button
                                                        type="button"
                                                        class="lsp-btn lsp-btn-ghost"
                                                        x-on:click="navigator.clipboard.writeText(@js($chuoiCopy)); daCopy = true; setTimeout(() => daCopy = false, 1800)"
                                                        x-text="daCopy ? 'Đã copy ✓' : 'Copy {{ $donChuaXuLy->count() }} mã đơn'"
                                                    >Copy {{ $donChuaXuLy->count() }} mã đơn</button>
                                                @endif
                                            </div>
                                            <div class="lsp-don-list">
                                                <table class="lsp-don-table">
                                                    <thead>
                                                        <tr>
                                                            <th>Mã đơn</th>
                                                            <th>Mã vận đơn</th>
                                                            <th>Kênh</th>
                                                            <th>Sản phẩm trong đơn</th>
                                                            <th>Thiếu</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        @foreach ($donNghiThieu as $d)
                                                            <tr class="{{ $d['da_bo_sung'] ? 'done' : '' }}">
                                                                <td class="mono">{{ $d['ma_don'] ?? '—' }}</td>
                                                                <td class="mono">{{ $d['ma_van_don'] }}</td>
                                                                <td>{{ $d['kenh'] }}</td>
                                                                <td>{{ $d['san_pham'] }}</td>
                                                                <td class="thieu">{{ $d['da_bo_sung'] ? 'Đã bổ sung' : $d['thieu'] }}</td>
                                                            </tr>
                                                        @endforeach
                                                    </tbody>
                                                </table>
                                            </div>
                                            <div class="lsp-don-note">
                                                Tra từng mã trên Salework để xác minh. Đơn thật sự thiếu: bấm <strong>Bổ sung quà</strong> và nhập mã vận đơn của đơn đó — dòng sẽ tự chuyển sang "Đã bổ sung".
                                            </div>
                                        @else
                                            <div class="lsp-don-note">
                                                Phiên này bot chưa gửi sản phẩm theo từng đơn nên chưa lọc được mã đơn thiếu quà — bấm <strong>Xem mã vận đơn của Phiên {{ $item['so_phien'] }}</strong> bên dưới để xem toàn bộ mã.
                                            </div>
                                        @endif
                                        @if (! $daChotNgay && ! $chiXem)
                                            <div class="lsp-qua-actions">
                                                <button
                                                    type="button"
                                                    class="lsp-btn lsp-btn-primary"
                                                    wire:click="mountAction('boSungQuaPhien', { soPhien: {{ $item['so_phien'] }}, qua: '{{ $quaGoiY }}' })"
                                                >
                                                    + Bổ sung quà cho Phiên {{ $item['so_phien'] }}
                                                </button>
                                                <button
                                                    type="button"
                                                    class="lsp-btn lsp-btn-ghost"
                                                    wire:click="xacNhanKhongThieuQua({{ $item['so_phien'] }})"
                                                >
                                                    Xác nhận không thiếu quà
                                                </button>
                                            </div>
                                        @endif
                                    </div>
                                @endif

                                @if ($dongSp->isNotEmpty())
                                    <table class="lsp-table">
                                        <thead>
                                            <tr>
                                                <th>Sản phẩm</th>
                                                <th class="num">Shopee</th>
                                                <th class="num">TikTok</th>
                                                <th class="num">Tổng</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach ($dongSp as $r)
                                                <tr>
                                                    <td>{{ $r['ten'] }}</td>
                                                    <td class="num {{ $r['shopee'] === 0 ? 'mute' : '' }}">{{ $r['shopee'] === 0 ? '–' : $r['shopee'] }}</td>
                                                    <td class="num {{ $r['tiktok'] === 0 ? 'mute' : '' }}">{{ $r['tiktok'] === 0 ? '–' : $r['tiktok'] }}</td>
                                                    <td class="num"><strong>{{ $r['tong'] }}</strong></td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                @endif

                                @if (! empty($boSung))
                                    <div class="lsp-bosung">
                                        <strong>Quà & hàng bổ sung của Phiên {{ $item['so_phien'] }}:</strong>
                                        @foreach ($boSung as $b)
                                            <div class="lsp-bosung-row">
                                                <span><strong>{{ $sanPham[$b['san_pham']]['ten'] ?? $b['san_pham'] }} ×{{ $b['so_luong'] }}</strong></span>
                                                <span>· {{ $b['ly_do'] ?? 'Quà không hiện' }}</span>
                                                @if (! empty($b['ma_van_don']))<span>· {{ $b['ma_van_don'] }}</span>@endif
                                                @if (! empty($b['ghi_chu']))<span>· {{ $b['ghi_chu'] }}</span>@endif
                                            </div>
                                        @endforeach
                                    </div>
                                @endif

                                @if (! $canKiemQua && ! $daChotNgay && ! $chiXem)
                                    <div class="lsp-qua-actions" style="margin-top:.55rem">
                                        <button
                                            type="button"
                                            class="lsp-btn lsp-btn-ghost"
                                            wire:click="mountAction('boSungQuaPhien', { soPhien: {{ $item['so_phien'] }}, qua: '{{ $quaGoiY }}' })"
                                        >
                                            + Bổ sung quà cho Phiên {{ $item['so_phien'] }}
                                        </button>
                                    </div>
                                @endif

                                <div class="lsp-qua-actions" style="margin-top:.55rem">
                                    <button
                                        type="button"
                                        class="lsp-btn lsp-btn-ghost"
                                        wire:click="mountAction('xemMaVanDon', { soPhien: {{ $item['so_phien'] }} })"
                                    >
                                        Xem mã vận đơn của Phiên {{ $item['so_phien'] }}
                                    </button>
                                </div>
                            </div>
                        @endif
                    </details>
                @endforeach
            @endif
        </div>
    </div>
</div>
