{{-- Danh sách xuất khác (ghi tay) của ngày đang xem, dưới bảng Xuất. --}}
<x-filament::section
    heading="Xuất khác (ghi tay)"
    description="Hàng ra kho ngoài đơn in: gửi kho Shopee, mẫu · KOC · live, hỏng · đổ vỡ. Bấm “Ghi xuất khác” ở trên để thêm."
    compact
    data-testid="nxt-xuat-khac"
>
    @if ($dong->isEmpty())
        <p class="sf-nxt-trong">Ngày này chưa có dòng xuất khác.</p>
    @else
        <div class="sf-nxt-bang-wrap">
            <table class="sf-nxt-bang">
                <thead>
                    <tr>
                        <th>Giờ ghi</th>
                        <th>Loại</th>
                        <th>Sản phẩm</th>
                        <th class="sf-nxt-so">Số lượng</th>
                        <th>Ghi chú</th>
                        <th>Người ghi</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($dong as $d)
                        <tr wire:key="xuat-khac-{{ $d['id'] }}">
                            <td class="sf-nxt-mo">{{ $d['gio'] }}</td>
                            <td><x-filament::badge color="gray">{{ $d['ten_loai'] }}</x-filament::badge></td>
                            <td>
                                <div class="sf-nxt-ten">{{ $d['ten_sp'] }}</div>
                                @if ($d['barcode'])
                                    <div class="sf-nxt-mo">{{ $d['barcode'] }}</div>
                                @endif
                            </td>
                            <td class="sf-nxt-so sf-nxt-ten">−{{ number_format($d['so_luong'], 0, ',', '.') }}</td>
                            <td>{{ $d['ghi_chu'] ?? '—' }}</td>
                            <td class="sf-nxt-mo">{{ $d['nguoi'] }}</td>
                            <td class="sf-nxt-so">{{ ($this->xoaPhieuAction)(['id' => $d['id']]) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-filament::section>

<style>
.sf-nxt-trong { font-size: .875rem; color: var(--gray-500); }
.sf-nxt-bang-wrap { overflow-x: auto; }
.sf-nxt-bang { width: 100%; font-size: .875rem; border-collapse: collapse; }
.sf-nxt-bang th {
    text-align: left;
    font-weight: 600;
    color: var(--gray-600);
    padding: .5rem .75rem;
    border-bottom: 1px solid var(--gray-200);
    white-space: nowrap;
}
.sf-nxt-bang td {
    padding: .55rem .75rem;
    border-bottom: 1px solid var(--gray-100);
    vertical-align: middle;
}
.dark .sf-nxt-bang th { color: var(--gray-300); border-color: rgb(255 255 255 / .1); }
.dark .sf-nxt-bang td { border-color: rgb(255 255 255 / .05); }
.sf-nxt-so { text-align: right; white-space: nowrap; }
.sf-nxt-ten { font-weight: 600; }
.sf-nxt-mo { color: var(--gray-500); font-size: .8rem; }
</style>
