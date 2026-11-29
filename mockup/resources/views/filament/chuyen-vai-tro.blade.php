<style>@media (max-width: 40rem) { .sf-mau { display: none; } .fi-theme-switcher .fi-theme-switcher-btn:nth-child(3) { display: none; } }</style>
<div style="display:flex; align-items:center; gap:.5rem; margin-inline-start:auto; white-space:nowrap;">
    <x-filament::badge color="gray" class="sf-mau">Dữ liệu mẫu</x-filament::badge>
    <x-filament::button tag="a" size="xs" :href="url('/vai-tro/admin')" :color="\App\Support\VaiTro::laAdmin() ? 'primary' : 'gray'" :outlined="! \App\Support\VaiTro::laAdmin()">
        Admin
    </x-filament::button>
    <x-filament::button tag="a" size="xs" :href="url('/vai-tro/nhan-vien')" :color="\App\Support\VaiTro::laAdmin() ? 'gray' : 'primary'" :outlined="\App\Support\VaiTro::laAdmin()">
        Nhân viên
    </x-filament::button>
    <x-filament-panels::theme-switcher />
</div>
