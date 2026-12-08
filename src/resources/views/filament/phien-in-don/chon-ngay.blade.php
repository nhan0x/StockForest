{{-- Ô chọn ngày: xem thống kê phiên in đơn của ngày cũ (chỉ xem). --}}
<div class="sf-chon-ngay" data-testid="chon-ngay-phien">
    <label for="sf-chon-ngay-select" class="sf-chon-ngay-label">Xem ngày</label>

    <div class="sf-chon-ngay-select">
        <x-filament::input.wrapper>
            <x-filament::input.select id="sf-chon-ngay-select" wire:model.live="ngayXem">
                @foreach ($dsNgay as $giaTri => $nhan)
                    <option value="{{ $loop->first ? '' : $giaTri }}">{{ $nhan }}</option>
                @endforeach
            </x-filament::input.select>
        </x-filament::input.wrapper>
    </div>

    @if ($chiXem)
        <x-filament::badge color="gray" icon="heroicon-o-eye">Chỉ xem</x-filament::badge>
        <x-filament::link tag="button" wire:click="$set('ngayXem', null)" icon="heroicon-o-arrow-uturn-left">
            Về hôm nay
        </x-filament::link>
    @endif
</div>

<style>
.sf-chon-ngay {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: .6rem .9rem;
}
.sf-chon-ngay-label {
    font-size: .875rem;
    font-weight: 600;
    color: var(--gray-700);
}
.dark .sf-chon-ngay-label { color: var(--gray-200); }
.sf-chon-ngay-select { min-width: 15rem; }
</style>
