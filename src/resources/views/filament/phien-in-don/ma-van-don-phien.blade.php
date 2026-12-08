@php
    $chuaGan = collect($maVanDon)->whereNull('qua')->count();
    // Tách theo đơn vị vận chuyển (SHOPEE EX, J&T, BEST...) để copy và tra từng nhà vận chuyển riêng
    $theoDonVi = collect($maVanDon)
        ->groupBy('don_vi')
        ->sortByDesc(fn ($ds) => $ds->count());
@endphp

<div style="display:flex;flex-direction:column;gap:.75rem;font-size:.85rem">
    @if (! empty($donNghiThieu ?? []))
        <div style="padding:.6rem .8rem;border-radius:.6rem;background:rgb(245 158 11 / .12);border:1px solid rgb(245 158 11 / .35)">
            <strong>Đơn nghi thiếu quà theo quy tắc:</strong>
            {{ count($donNghiThieu) }} đơn
        </div>
    @elseif (! empty($canhBao))
        <div style="padding:.6rem .8rem;border-radius:.6rem;background:rgb(245 158 11 / .12);border:1px solid rgb(245 158 11 / .35)">
            <strong>Còn thiếu quà:</strong>
            {{ collect($canhBao)->map(fn (array $c): string => "{$c['ten_qua']} (file {$c['hien_co']} / dự kiến {$c['du_kien']})")->implode('; ') }}
        </div>
    @else
        <div style="padding:.6rem .8rem;border-radius:.6rem;background:rgb(16 185 129 / .12);border:1px solid rgb(16 185 129 / .3)">
            Phiên này không có đơn thiếu quà.
        </div>
    @endif

    @if (empty($maVanDon))
        <div style="padding:1rem;text-align:center;opacity:.7">Phiên này chưa có mã vận đơn nào.</div>
    @else
        <div style="opacity:.75">
            {{ count($maVanDon) }} mã · {{ count($maVanDon) - $chuaGan }} đã gắn quà bổ sung · {{ $chuaGan }} chưa gắn
            · {{ $theoDonVi->map(fn ($ds, $dv): string => "{$dv} {$ds->count()}")->implode(' · ') }}
        </div>

        <div style="display:grid;grid-template-columns:repeat({{ min(max($theoDonVi->count(), 1), 3) }}, minmax(0, 1fr));gap:.75rem">
            @foreach ($theoDonVi as $donVi => $ds)
                @php
                    $chuoiCopy = $ds->pluck('ma')->implode("\n");
                @endphp
                <div
                    x-data="{ daCopy: false }"
                    style="display:flex;flex-direction:column;border:1px solid rgb(128 128 128 / .25);border-radius:.6rem;overflow:hidden;min-width:0"
                >
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:.5rem;padding:.5rem .7rem;background:rgb(128 128 128 / .1)">
                        <div>
                            <strong>{{ $donVi }}</strong>
                            <span style="opacity:.7">· {{ $ds->count() }} mã</span>
                        </div>
                        <button
                            type="button"
                            x-on:click="navigator.clipboard.writeText(@js($chuoiCopy)); daCopy = true; setTimeout(() => daCopy = false, 1800)"
                            x-text="daCopy ? 'Đã copy ✓' : 'Copy {{ $ds->count() }} mã'"
                            style="padding:.25rem .6rem;border-radius:.45rem;border:1px solid rgb(128 128 128 / .35);font-size:.75rem;font-weight:700;white-space:nowrap;cursor:pointer"
                        >Copy {{ $ds->count() }} mã</button>
                    </div>

                    <div style="max-height:22rem;overflow:auto">
                        <table style="width:100%;border-collapse:collapse">
                            <thead>
                                <tr style="text-align:left;position:sticky;top:0;background:rgb(128 128 128 / .12);backdrop-filter:blur(6px)">
                                    <th style="padding:.4rem .7rem;width:2rem">#</th>
                                    <th style="padding:.4rem .7rem">Mã vận đơn</th>
                                    <th style="padding:.4rem .7rem">Quà bổ sung</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($ds->values() as $i => $r)
                                    <tr style="border-top:1px solid rgb(128 128 128 / .2)">
                                        <td style="padding:.35rem .7rem;opacity:.5">{{ $i + 1 }}</td>
                                        <td style="padding:.35rem .7rem;font-family:monospace">{{ $r['ma'] }}</td>
                                        <td style="padding:.35rem .7rem">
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
                </div>
            @endforeach
        </div>
    @endif
</div>
