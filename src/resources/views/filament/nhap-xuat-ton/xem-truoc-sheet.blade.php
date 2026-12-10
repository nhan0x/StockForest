{{-- Xem trước khi nhập sheet QUẢN KHO: chưa lưu gì. $kh là kết quả SheetQuanKho::xemTruoc(). --}}
@php
    $so = fn (int $n): string => number_format($n, 0, ',', '.');
    $ngay = \Illuminate\Support\Carbon::parse($kh['ngay_chot'])->format('d/m/Y');
    $sp = collect($kh['san_pham']);
    $lech = $sp->where('khop', false)->count();
@endphp
<div class="sf-xts" data-testid="xem-truoc-sheet-quan-kho">
    <p>
        <strong>Sẽ chép y tab XUẤT, Nhập, Master</strong>: XUẤT {{ $so($kh['xuat']) }} dòng · Nhập {{ $so($kh['nhap']) }} dòng ·
        Master {{ $kh['master'] }} dòng (thay bản đã nhập lần trước).
        XUẤT lấy từ sheet tới hết ngày {{ $ngay }}@if ($kh['ngay_tu_dong'] !== []), sau đó tự lấy TỔNG của Phiên in đơn các ngày
            {{ collect($kh['ngay_tu_dong'])->map(fn ($n) => \Illuminate\Support\Carbon::parse($n)->format('d/m'))->implode(', ') }}@endif.
    </p>

    <div class="sf-xts-bang-wrap">
        <table class="sf-xts-bang">
            <thead>
                <tr>
                    <th>Tên hàng (Master)</th>
                    <th>Barcode</th>
                    <th class="sf-xts-so">Tồn trên sheet</th>
                    <th class="sf-xts-so">Web tính lại</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($sp as $d)
                    <tr>
                        <td>{{ trim($d['ten']) }}</td>
                        <td class="sf-xts-phu">{{ $d['barcode'] }}</td>
                        <td class="sf-xts-so">{{ $d['ton_sheet'] === null ? '—' : $so($d['ton_sheet']) }}</td>
                        <td class="sf-xts-so"><strong>{{ $so($d['ton_tinh']) }}</strong></td>
                        <td>
                            <x-filament::badge :color="$d['khop'] ? 'success' : 'danger'" size="sm">{{ $d['khop'] ? 'Khớp' : 'Lệch' }}</x-filament::badge>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    @if ($kh['gui_vn'] > 0)
        <p class="sf-xts-phu">
            Tồn tính cả hàng ở tab Gui VN ({{ $kh['gui_vn'] }} dòng) như cột tồn của sheet: đã check là đã nhận. Web không hiện tab Gui VN.
        </p>
    @endif

    @if ($lech > 0)
        <p class="sf-xts-loi">
            {{ $lech }} sản phẩm có tồn web tính lại khác cột tồn trên sheet. Thường do sheet tải về chưa tính xong công thức:
            mở lại sheet, chờ tính xong rồi tải lại file.
        </p>
    @endif

    @if ($kh['web_truoc_chot'] > 0)
        <p @class(['sf-xts-chu-y' => ! $xoaWeb, 'sf-xts-loi' => $xoaWeb])>
            Web có {{ $kh['web_truoc_chot'] }} dòng XUẤT / Nhập gõ trên web có ngày tới hết ngày {{ $ngay }}.
            {{ $xoaWeb ? 'Sẽ xoá các dòng này.' : 'Giữ lại: nếu sheet mới đã có các dòng đó thì bật ô xoá ở trên để không tính hai lần.' }}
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
.sf-xts-chu-y { color: var(--warning-700); }
.dark .sf-xts-chu-y { color: var(--warning-400); }
.sf-xts-loi { color: var(--danger-600); font-weight: 600; }
</style>
