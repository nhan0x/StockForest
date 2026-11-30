@php
    $laAdmin = \App\Support\VaiTro::laAdmin();
    $ten = \App\Support\VaiTro::ten();
@endphp
<div class="sf-topbar-tools">
    <span class="sf-pill sf-pill--demo" title="Dữ liệu trên màn hình là dữ liệu mẫu để xem thử">● Chế độ demo</span>

    <button type="button" class="sf-help-btn" x-data x-on:click="$dispatch('open-modal', { id: 'sf-huong-dan' })" data-testid="mo-huong-dan">
        <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zM8.94 7.2a1.5 1.5 0 112.1 1.9c-.6.5-1.04.97-1.04 1.9v.2a.75.75 0 001.5 0v-.2c0-.15.05-.25.4-.55A3 3 0 107.5 7.2a.75.75 0 101.44.4zM10 14.5a.9.9 0 100-1.8.9.9 0 000 1.8z" clip-rule="evenodd"/></svg>
        <span>Hướng dẫn</span>
    </button>

    <div class="sf-user" x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape.window="open = false">
        <button type="button" class="sf-user-btn" x-on:click="open = !open" :aria-expanded="open" data-testid="menu-nguoi-dung">
            <span class="sf-avatar">{{ mb_substr($ten, 0, 1) }}</span>
            <span class="sf-user-text"><b>{{ $ten }}</b><span>{{ $laAdmin ? 'Toàn quyền' : 'Làm việc hằng ngày' }}</span></span>
            <svg width="14" height="14" viewBox="0 0 20 20" fill="currentColor" style="color:var(--gray-400)" aria-hidden="true"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.17l3.71-3.94a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd"/></svg>
        </button>
        <div class="sf-menu" x-show="open" x-cloak x-transition.opacity.duration.100ms>
            <div class="sf-menu-title">Xem thử với vai trò</div>
            <a href="{{ url('/vai-tro/admin') }}" @if ($laAdmin) aria-current="true" @endif data-testid="vai-tro-admin">
                <span><b>Admin</b><small>Duyệt, chốt ngày, quản lý tài khoản và danh mục</small></span>
            </a>
            <a href="{{ url('/vai-tro/nhan-vien') }}" @if (! $laAdmin) aria-current="true" @endif data-testid="vai-tro-nhan-vien">
                <span><b>Nhân viên kho</b><small>Nhận đơn, xác nhận xuất, đếm kho, hàng hoàn</small></span>
            </a>
            <hr>
            <button type="button" x-on:click="open = false; $dispatch('open-modal', { id: 'sf-huong-dan' })">
                <span><b>Hướng dẫn làm việc trong ngày</b></span>
            </button>
        </div>
    </div>

    <x-filament-panels::theme-switcher />
</div>
