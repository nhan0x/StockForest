@php
    use App\Filament\Pages\PhienInDon;

    $ngay = $ngay ?? null;
    $chiXem = $chiXem ?? false;
    $soPhien = PhienInDon::soPhienHienTai($ngay);
    $maPhien = PhienInDon::maPhienHienTai($ngay);
    $daChot = ! $chiXem && PhienInDon::daChotNgay();
    $lichSu = PhienInDon::lichSuPhien($ngay);
    $phieuHienTai = collect(PhienInDon::thongTinPhieuPhienHienTai($ngay));
    $soDonHienTai = (int) $phieuHienTai->sum('so_don');
    $soSpHienTai = (int) $phieuHienTai->sum('so_sp');

    $soPhienDaNop = count($lichSu);
    $tongSpDaNop = (int) collect($lichSu)->sum('so_sp');

    $tongShopee = 0;
    $tongTiktok = 0;
    foreach ($lichSu as $item) {
        foreach ($item['theo_san_pham'] ?? [] as $spSo) {
            $tongShopee += (int) ($spSo['Shopee'] ?? 0);
            $tongTiktok += (int) ($spSo['TikTok'] ?? 0);
        }
    }
    foreach (PhienInDon::theoSanPhamPhienHienTai($ngay) as $spSo) {
        $tongShopee += (int) ($spSo['Shopee'] ?? 0);
        $tongTiktok += (int) ($spSo['TikTok'] ?? 0);
    }

    $tongCaNgay = $tongShopee + $tongTiktok;
    $pctShopee = $tongCaNgay > 0 ? round(($tongShopee / $tongCaNgay) * 100) : 0;
    $pctTiktok = $tongCaNgay > 0 ? 100 - $pctShopee : 0;
@endphp

<style>
.sf-kpi-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: .875rem;
}
@media (max-width: 68rem) {
    .sf-kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
@media (max-width: 34rem) {
    .sf-kpi-grid { grid-template-columns: 1fr; }
}

.sf-kpi {
    position: relative;
    background: var(--sf-surface, #fff);
    border: 1px solid var(--sf-border, var(--gray-200));
    border-radius: var(--sf-radius, .875rem);
    padding: 1rem 1.15rem;
    box-shadow: var(--sf-shadow);
    display: flex;
    flex-direction: column;
    gap: .35rem;
    transition: transform .18s ease, box-shadow .18s ease, border-color .18s ease;
    overflow: hidden;
}
.sf-kpi:hover {
    transform: translateY(-2px);
    box-shadow: var(--sf-shadow-lg);
}
.sf-kpi--accent {
    border-color: var(--primary-200);
    background: linear-gradient(145deg, var(--primary-50) 0%, var(--sf-surface, #fff) 65%);
}
.dark .sf-kpi--accent {
    border-color: rgb(16 185 129 / .3);
    background: linear-gradient(145deg, rgb(16 185 129 / .14) 0%, var(--sf-surface, #111827) 68%);
}

.sf-kpi-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: .5rem;
}
.sf-kpi-label {
    font-size: .74rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .05em;
    color: var(--gray-500);
}
.dark .sf-kpi-label { color: var(--gray-400); }

.sf-kpi-val {
    font-size: 1.6rem;
    font-weight: 800;
    letter-spacing: -.03em;
    line-height: 1.15;
    color: var(--gray-950);
    font-variant-numeric: tabular-nums;
}
.dark .sf-kpi-val { color: #fff; }
.sf-kpi-val small {
    font-size: .82rem;
    font-weight: 600;
    color: var(--gray-500);
    margin-inline-start: .25rem;
}

.sf-kpi-sub {
    font-size: .78rem;
    color: var(--gray-500);
    display: flex;
    align-items: center;
    gap: .4rem;
    flex-wrap: wrap;
}
.dark .sf-kpi-sub { color: var(--gray-400); }

.sf-live-pill {
    display: inline-flex;
    align-items: center;
    gap: .35rem;
    font-size: .68rem;
    font-weight: 700;
    padding: .15rem .55rem;
    border-radius: 999px;
    background: var(--primary-100);
    color: var(--primary-800);
}
.dark .sf-live-pill { background: rgb(16 185 129 / .22); color: var(--primary-300); }
.sf-live-dot {
    width: .45rem;
    height: .45rem;
    border-radius: 999px;
    background: var(--primary-600);
    box-shadow: 0 0 0 3px rgb(16 185 129 / .25);
}
.sf-live-pill--locked {
    background: var(--gray-200);
    color: var(--gray-700);
}
.dark .sf-live-pill--locked { background: var(--gray-800); color: var(--gray-300); }

.sf-split-bar {
    display: flex;
    height: .38rem;
    border-radius: 999px;
    overflow: hidden;
    background: var(--gray-100);
    margin-top: .2rem;
}
.dark .sf-split-bar { background: var(--gray-800); }
.sf-split-shopee { background: linear-gradient(90deg, #f97316, #fb923c); transition: width .25s ease; }
.sf-split-tiktok { background: linear-gradient(90deg, #334155, #64748b); transition: width .25s ease; }
.dark .sf-split-tiktok { background: linear-gradient(90deg, #64748b, #94a3b8); }

.sf-dot-ch {
    display: inline-block;
    width: .45rem;
    height: .45rem;
    border-radius: 999px;
    margin-inline-end: .2rem;
    vertical-align: middle;
}
</style>

<div class="sf-kpi-grid">
    {{-- Card 1: Phiên đang mở (ngày cũ: ngày đang xem) --}}
    @if ($chiXem)
    <div class="sf-kpi sf-kpi--accent">
        <div class="sf-kpi-top">
            <span class="sf-kpi-label">Ngày đang xem</span>
            <span class="sf-live-pill sf-live-pill--locked">Chỉ xem</span>
        </div>
        <div class="sf-kpi-val">{{ \Illuminate\Support\Carbon::parse($ngay)->format('d/m') }}</div>
        <div class="sf-kpi-sub">
            <span>{{ \Illuminate\Support\Carbon::parse($ngay)->format('d/m/Y') }}</span>
            <span>·</span>
            <span>Ngày đã qua</span>
        </div>
    </div>
    @else
    <div class="sf-kpi sf-kpi--accent">
        <div class="sf-kpi-top">
            <span class="sf-kpi-label">Phiên hiện tại</span>
            @if ($daChot)
                <span class="sf-live-pill sf-live-pill--locked">Đã chốt ngày</span>
            @else
                <span class="sf-live-pill"><span class="sf-live-dot"></span>Đang mở</span>
            @endif
        </div>
        <div class="sf-kpi-val">Phiên {{ $soPhien }}</div>
        <div class="sf-kpi-sub">
            <span>Mã: <strong>{{ $maPhien }}</strong></span>
            <span>·</span>
            <span>Tự tăng khi nộp</span>
        </div>
    </div>
    @endif

    {{-- Card 2: Sản phẩm phiên này (ngày cũ: phần còn lại chưa nộp) --}}
    <div class="sf-kpi">
        <div class="sf-kpi-top">
            <span class="sf-kpi-label">{{ $chiXem ? 'Phiên chưa nộp' : 'Sản phẩm phiên này' }}</span>
        </div>
        <div class="sf-kpi-val">{{ number_format($soSpHienTai) }}<small>sp</small></div>
        <div class="sf-kpi-sub">
            <span>{{ $soDonHienTai }} đơn</span>
            <span>·</span>
            <span>{{ $phieuHienTai->count() }} phiếu</span>
        </div>
    </div>

    {{-- Card 3: Lịch sử đã nộp --}}
    <div class="sf-kpi">
        <div class="sf-kpi-top">
            <span class="sf-kpi-label">Đã nộp trong ngày</span>
        </div>
        <div class="sf-kpi-val">{{ $soPhienDaNop }}<small>phiên</small></div>
        <div class="sf-kpi-sub">
            @if ($soPhienDaNop > 0)
                <span>Tổng <strong>{{ number_format($tongSpDaNop) }}</strong> sản phẩm đã lưu</span>
            @else
                <span>Chưa có phiên nào được nộp</span>
            @endif
        </div>
    </div>

    {{-- Card 4: Tổng cả ngày + tỉ lệ kênh --}}
    <div class="sf-kpi">
        <div class="sf-kpi-top">
            <span class="sf-kpi-label">Tổng cả ngày</span>
        </div>
        <div class="sf-kpi-val">{{ number_format($tongCaNgay) }}<small>sp</small></div>
        <div class="sf-kpi-sub">
            <span><i class="sf-dot-ch" style="background:#f97316"></i>Shopee <strong>{{ $tongShopee }}</strong></span>
            <span>·</span>
            <span><i class="sf-dot-ch" style="background:#475569"></i>TikTok <strong>{{ $tongTiktok }}</strong></span>
        </div>
        @if ($tongCaNgay > 0)
            <div class="sf-split-bar" title="Shopee {{ $pctShopee }}% · TikTok {{ $pctTiktok }}%">
                <div class="sf-split-shopee" style="width: {{ $pctShopee }}%"></div>
                <div class="sf-split-tiktok" style="width: {{ $pctTiktok }}%"></div>
            </div>
        @endif
    </div>
</div>
