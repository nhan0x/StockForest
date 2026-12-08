{{-- Xem trước khi nhập sheet QUẢN KHO: chưa lưu gì. $kh là kết quả SheetQuanKho::xemTruoc(). --}}
@php
    $so = fn (int $n): string => number_format($n, 0, ',', '.');
    $ngay = \Illuminate\Support\Carbon::parse($kh['tu_ngay'])->format('d/m/Y');
    $sp = collect($kh['san_pham']);
    $nhan = [
        'khop' => ['Khớp', 'success'],
        'them_moi' => ['Sẽ thêm vào danh mục', 'info'],
        'da_ngung' => ['Đã ngưng bán, bỏ qua', 'gray'],
        'bo_qua' => ['Chưa có trên web, bỏ qua', 'warning'],
    ];
    $sePhat = $sp->whereIn('trang_thai', ['khop', 'them_moi'])->count();
@endphp
<div class="sf-xts" data-testid="xem-truoc-sheet-quan-kho">
    <p>
        <strong>Sẽ đặt số ban đầu cho {{ $sePhat }} sản phẩm</strong>, tính từ đầu ngày {{ $ngay }}.
        Số ban đầu = tồn trên tab Master
        @if ($kh['tu_ngay_nhap'] + $kh['tu_ngay_xuat'] > 0)
            trừ ngược {{ $so($kh['tu_ngay_nhap']) }} dòng Nhập và {{ $so($kh['tu_ngay_xuat']) }} dòng XUẤT ghi trên sheet từ ngày {{ $ngay }}
            (từ ngày này web tự tính: xuất theo Phiên in đơn, nhập ghi ở tab Nhập).
        @else
            (sheet chưa có dòng nào từ ngày {{ $ngay }}).
        @endif
    </p>

    <div class="sf-xts-bang-wrap">
        <table class="sf-xts-bang">
            <thead>
                <tr>
                    <th>Tên hàng trên sheet</th>
                    <th>Barcode</th>
                    <th class="sf-xts-so">Tồn Master</th>
                    <th class="sf-xts-so">Từ {{ \Illuminate\Support\Carbon::parse($kh['tu_ngay'])->format('d/m') }}</th>
                    <th class="sf-xts-so">Số ban đầu</th>
                    <th>Trên web</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($sp as $d)
                    @php [$chu, $mau] = $nhan[$d['trang_thai']]; @endphp
                    <tr @class(['sf-xts-mo' => in_array($d['trang_thai'], ['da_ngung', 'bo_qua'], true)])>
                        <td>{{ $d['ten'] }}</td>
                        <td class="sf-xts-phu">{{ $d['barcode'] }}</td>
                        <td class="sf-xts-so">{{ $so($d['ton_sheet']) }}</td>
                        <td class="sf-xts-so sf-xts-phu">{{ $d['sau_ngay'] === 0 ? '—' : ($d['sau_ngay'] > 0 ? '−' : '+').$so(abs($d['sau_ngay'])) }}</td>
                        <td class="sf-xts-so"><strong @class(['sf-xts-am' => $d['so_ban_dau'] < 0])>{{ $so($d['so_ban_dau']) }}</strong></td>
                        <td>
                            <x-filament::badge :color="$mau" size="sm">{{ $chu }}</x-filament::badge>
                            @if ($d['trang_thai'] === 'khop' && $d['ten_web'] !== $d['ten'])
                                <span class="sf-xts-phu">{{ $d['ten_web'] }}</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <p>
        Chép {{ $so($kh['dong_nhap']) }} dòng tab Nhập và {{ $so($kh['dong_xuat']) }} dòng tab XUẤT vào web (thay bản đã chép lần trước),
        xem theo ngày ở tab Nhập và Xuất. Các dòng này chỉ để tra cứu, không cộng lại vào tồn.
    </p>

    @if ($kh['bo_qua'] > 0)
        <p class="sf-xts-chu-y">{{ $kh['bo_qua'] }} dòng trên tab Nhập / XUẤT thiếu số lượng, ngày giờ hoặc barcode nên không chép.</p>
    @endif

    @if ($kh['ma_la'] !== [])
        <p class="sf-xts-chu-y">
            Có trên tab Nhập / XUẤT nhưng không có trên Master (chỉ chép lịch sử, không có tồn):
            {{ collect($kh['ma_la'])->map(fn ($ten, $ma) => "{$ten} ({$ma})")->implode(', ') }}.
        </p>
    @endif

    @if ($kh['web_truoc_ngay'] > 0)
        <p class="sf-xts-loi">
            Web đang có {{ $kh['web_truoc_ngay'] }} dòng nhập / xuất ghi trước ngày {{ $ngay }}: sau khi nhập sẽ không còn tính vào tồn
            (số ban đầu mới đã gồm hết phần trước ngày đó theo sheet).
        </p>
    @endif
</div>

<style>
.sf-xts { display: grid; gap: .6rem; font-size: .875rem; }
.sf-xts-bang-wrap { overflow-x: auto; max-height: 22rem; border: 1px solid var(--gray-200); border-radius: .5rem; }
.dark .sf-xts-bang-wrap { border-color: rgb(255 255 255 / .1); }
.sf-xts-bang { width: 100%; border-collapse: collapse; }
.sf-xts-bang th {
    position: sticky; top: 0; background: var(--gray-50);
    text-align: left; font-weight: 600; color: var(--gray-600);
    padding: .45rem .65rem; border-bottom: 1px solid var(--gray-200); white-space: nowrap;
}
.dark .sf-xts-bang th { background: var(--gray-900); color: var(--gray-300); border-color: rgb(255 255 255 / .1); }
.sf-xts-bang td { padding: .4rem .65rem; border-bottom: 1px solid var(--gray-100); vertical-align: middle; }
.dark .sf-xts-bang td { border-color: rgb(255 255 255 / .05); }
.sf-xts-so { text-align: right; white-space: nowrap; }
.sf-xts-phu { color: var(--gray-500); font-size: .8rem; }
.sf-xts-mo td { opacity: .6; }
.sf-xts-am { color: var(--danger-600); }
.sf-xts-chu-y { color: var(--warning-700); }
.dark .sf-xts-chu-y { color: var(--warning-400); }
.sf-xts-loi { color: var(--danger-600); font-weight: 600; }
</style>
