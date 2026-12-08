{{-- Thanh chọn ngày dùng chung cho 3 tab Nhập · Xuất · Tồn. --}}
<div class="sf-nxt-ngay" data-testid="nxt-chon-ngay">
    <label for="sf-nxt-ngay-input" class="sf-nxt-ngay-label">
        {{ $tab === 'ton' ? 'Tồn đến hết ngày' : 'Ngày' }}
    </label>

    <div class="sf-nxt-ngay-nhom">
        <x-filament::icon-button
            icon="heroicon-m-chevron-left"
            color="gray"
            wire:click="doiNgay(-1)"
            label="Ngày trước"
            tooltip="Ngày trước"
        />

        <x-filament::input.wrapper class="sf-nxt-ngay-o">
            <x-filament::input
                id="sf-nxt-ngay-input"
                type="date"
                :value="$ngay"
                :max="$homNay"
                wire:change="$set('ngay', $event.target.value)"
            />
        </x-filament::input.wrapper>

        <x-filament::icon-button
            icon="heroicon-m-chevron-right"
            color="gray"
            wire:click="doiNgay(1)"
            label="Ngày sau"
            tooltip="Ngày sau"
            :disabled="$laHomNay"
        />
    </div>

    @if ($laHomNay)
        <x-filament::badge color="success" icon="heroicon-o-calendar">Hôm nay</x-filament::badge>
    @else
        <x-filament::badge color="gray" icon="heroicon-o-calendar">
            {{ \Illuminate\Support\Carbon::parse($ngay)->locale('vi')->translatedFormat('l, d/m/Y') }}
        </x-filament::badge>
        <x-filament::link tag="button" wire:click="$set('ngay', null)" icon="heroicon-o-arrow-uturn-left">
            Về hôm nay
        </x-filament::link>
    @endif
</div>

<style>
.sf-nxt-ngay {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: .6rem .9rem;
}
.sf-nxt-ngay-label {
    font-size: .875rem;
    font-weight: 600;
    color: var(--gray-700);
}
.dark .sf-nxt-ngay-label { color: var(--gray-200); }
.sf-nxt-ngay-nhom {
    display: flex;
    align-items: center;
    gap: .25rem;
}
.sf-nxt-ngay-o { min-width: 11rem; }
</style>
