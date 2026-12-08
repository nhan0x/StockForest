{{-- Dòng đã ghi ở sheet QUẢN KHO cũ trong ngày đang xem (chỉ để tra cứu, không tính vào tồn). --}}
@php
    $so = fn (int $n): string => number_format($n, 0, ',', '.');
    $dau = $chieu === 'nhap' ? '+' : '−';
    $tenTab = $chieu === 'nhap' ? 'Nhập' : 'XUẤT';
@endphp
<x-filament::section
    :heading="'Sheet QUẢN KHO cũ · tab '.$tenTab.' · '.\Illuminate\Support\Carbon::parse($ngay)->format('d/m/Y')"
    :description="$dong->count().' dòng, tổng '.$dau.$so(abs($dong->sum('so'))).' · chép từ sheet để tra cứu, không cộng vào tồn (tồn tính từ số ban đầu)'"
    compact
    collapsible
    data-testid="nxt-sheet-cu"
>
    <div class="sf-nxt-bang-wrap">
        <table class="sf-nxt-bang">
            <thead>
                <tr>
                    <th>Giờ</th>
                    <th>Tên hàng</th>
                    <th class="sf-nxt-so">Số lượng</th>
                    <th>Ghi chú</th>
                    <th class="sf-nxt-so">Dòng sheet</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($dong as $d)
                    <tr>
                        <td class="sf-nxt-mo">{{ $d['gio'] }}</td>
                        <td>
                            <div class="sf-nxt-ten">{{ $d['ten'] }}</div>
                            <div class="sf-nxt-mo">{{ $d['barcode'] }}</div>
                        </td>
                        <td class="sf-nxt-so sf-nxt-ten">{{ $d['so'] < 0 ? '−' : $dau }}{{ $so(abs($d['so'])) }}</td>
                        <td>{{ $d['ghi_chu'] ?? '—' }}</td>
                        <td class="sf-nxt-so sf-nxt-mo">{{ $d['dong'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</x-filament::section>

<style>
.sf-nxt-bang-wrap { overflow-x: auto; }
.sf-nxt-bang { width: 100%; font-size: .875rem; border-collapse: collapse; }
.sf-nxt-bang th {
    text-align: left; font-weight: 600; color: var(--gray-600);
    padding: .5rem .75rem; border-bottom: 1px solid var(--gray-200); white-space: nowrap;
}
.sf-nxt-bang td { padding: .55rem .75rem; border-bottom: 1px solid var(--gray-100); vertical-align: middle; }
.dark .sf-nxt-bang th { color: var(--gray-300); border-color: rgb(255 255 255 / .1); }
.dark .sf-nxt-bang td { border-color: rgb(255 255 255 / .05); }
.sf-nxt-so { text-align: right; white-space: nowrap; }
.sf-nxt-ten { font-weight: 600; }
.sf-nxt-mo { color: var(--gray-500); font-size: .8rem; }
</style>
