@php
    $user = \App\Support\VaiTro::nguoiDung();
    $laAdmin = \App\Support\VaiTro::laAdmin();
    $ten = $user?->name ?? 'Khách';
    $email = $user?->email ?? '';
    $vaiTroNhan = $user?->roleLabel() ?? 'Chưa đăng nhập';
@endphp

@if ($user !== null)
<div class="sf-topbar-tools">
    <button type="button" class="sf-help-btn" x-data x-on:click="$dispatch('open-modal', { id: 'sf-huong-dan' })" data-testid="mo-huong-dan">
        <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zM8.94 7.2a1.5 1.5 0 112.1 1.9c-.6.5-1.04.97-1.04 1.9v.2a.75.75 0 001.5 0v-.2c0-.15.05-.25.4-.55A3 3 0 107.5 7.2a.75.75 0 101.44.4zM10 14.5a.9.9 0 100-1.8.9.9 0 000 1.8z" clip-rule="evenodd"/></svg>
        <span>Hướng dẫn</span>
    </button>

    <div class="sf-user" x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape.window="open = false">
        <button type="button" class="sf-user-btn" x-on:click="open = !open" :aria-expanded="open" data-testid="menu-nguoi-dung">
            <span class="sf-avatar">{{ mb_strtoupper(mb_substr($ten, 0, 1)) }}</span>
            <span class="sf-user-text"><b>{{ $ten }}</b><span>{{ $vaiTroNhan }}</span></span>
            <svg width="14" height="14" viewBox="0 0 20 20" fill="currentColor" style="color:var(--gray-400)" aria-hidden="true"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.17l3.71-3.94a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd"/></svg>
        </button>
        <div class="sf-menu" x-show="open" x-cloak x-transition.opacity.duration.100ms>
            <div class="sf-menu-title">Tài khoản đang đăng nhập</div>
            <div style="padding:.35rem .65rem .5rem">
                <div style="font-size:.84rem;font-weight:700;color:var(--gray-900)" class="dark:text-white">{{ $ten }}</div>
                <div style="font-size:.74rem;color:var(--gray-500);word-break:break-all">{{ $email }}</div>
                <div style="margin-top:.35rem">
                    <span class="sf-pill" style="{{ $laAdmin ? 'background:var(--primary-50);color:var(--primary-700)' : '' }}">
                        {{ $laAdmin ? 'Admin · Toàn quyền' : 'Nhân viên kho' }}
                    </span>
                </div>
            </div>
            <hr>
            <button type="button" x-on:click="open = false; $dispatch('open-modal', { id: 'sf-huong-dan' })">
                <span><b>Hướng dẫn làm việc trong ngày</b></span>
            </button>
            <hr>
            <form method="POST" action="{{ filament()->getLogoutUrl() }}">
                @csrf
                <button type="submit" style="color:var(--sf-bad)" data-testid="dang-xuat">
                    <span><b>Đăng xuất</b></span>
                </button>
            </form>
        </div>
    </div>

    <x-filament-panels::theme-switcher />
</div>
@endif
