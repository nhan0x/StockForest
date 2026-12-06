@php
    $chuaGan = collect($maVanDon)->whereNull('qua')->count();
@endphp

<div style="display:flex;flex-direction:column;gap:.75rem;font-size:.85rem">
    @if (! empty($canhBao))
        <div style="padding:.6rem .8rem;border-radius:.6rem;background:rgb(245 158 11 / .12);border:1px solid rgb(245 158 11 / .35)">
            <strong>Còn thiếu quà:</strong>
            {{ collect($canhBao)->map(fn (array $c): string => "{$c['ten_qua']} (file {$c['hien_co']} / dự kiến {$c['du_kien']})")->implode('; ') }}
        </div>
    @else
        <div style="padding:.6rem .8rem;border-radius:.6rem;background:rgb(16 185 129 / .12);border:1px solid rgb(16 185 129 / .3)">
            Phiên này không còn thiếu quà.
        </div>
    @endif

    @if (empty($maVanDon))
        <div style="padding:1rem;text-align:center;opacity:.7">Phiên này chưa có mã vận đơn nào.</div>
    @else
        <div style="opacity:.75">
            {{ count($maVanDon) }} mã · {{ count($maVanDon) - $chuaGan }} đã gắn quà bổ sung · {{ $chuaGan }} chưa gắn
        </div>

        <div style="max-height:22rem;overflow:auto;border:1px solid rgb(128 128 128 / .25);border-radius:.6rem">
            <table style="width:100%;border-collapse:collapse">
                <thead>
                    <tr style="text-align:left;position:sticky;top:0;background:rgb(128 128 128 / .12)">
                        <th style="padding:.45rem .7rem">Mã vận đơn</th>
                        <th style="padding:.45rem .7rem">Kênh</th>
                        <th style="padding:.45rem .7rem">Đơn vị</th>
                        <th style="padding:.45rem .7rem">Quà bổ sung</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($maVanDon as $r)
                        <tr style="border-top:1px solid rgb(128 128 128 / .2)">
                            <td style="padding:.4rem .7rem;font-family:monospace">{{ $r['ma'] }}</td>
                            <td style="padding:.4rem .7rem">{{ $r['kenh'] }}</td>
                            <td style="padding:.4rem .7rem">{{ $r['don_vi'] }}</td>
                            <td style="padding:.4rem .7rem">
                                @if ($r['qua'] !== null)
                                    <strong style="color:rgb(5 150 105)">{{ $r['qua'] }}</strong>
                                @else
                                    <span style="opacity:.55">Chưa gắn</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
