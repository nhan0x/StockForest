<?php

namespace App\Providers\Filament;

use App\Modules\SharedKernel\Infrastructure\Security\EnsureAccountActive;
use App\Modules\SharedKernel\Infrastructure\Security\SecureHeaders;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->userMenu(false)
            ->brandName('StockForest')
            ->brandLogo(fn () => view('stockforest.brand'))
            ->brandLogoHeight('2.4rem')
            ->colors([
                'primary' => [
                    50 => '#ecfdf5', 100 => '#d1fae5', 200 => '#a7f3d0', 300 => '#6ee7b7', 400 => '#34d399', 500 => '#10b981',
                    600 => '#059669', 700 => '#047857', 800 => '#065f46', 900 => '#064e3b', 950 => '#022c22',
                ],
                'gray' => Color::Slate,
                'warning' => Color::Amber,
                'danger' => Color::Rose,
            ])
            ->sidebarCollapsibleOnDesktop()
            ->maxContentWidth('full')
            ->navigationGroups(['Làm việc hằng ngày', 'Báo cáo và quản trị'])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            // Font nạp bằng thẻ link song song với CSS (trước đây @import trong CSS bắt trình duyệt tải lần lượt, chậm hiện trang).
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): string => '<link rel="preconnect" href="https://fonts.googleapis.com">'
                .'<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>'
                .'<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Libre+Barcode+39&amp;family=Plus+Jakarta+Sans:wght@400;500;600;700;800&amp;display=swap">'
                .'<link rel="stylesheet" href="'.e(asset('css/stockforest.css')).'?v='.@filemtime(public_path('css/stockforest.css')).'">')
            ->renderHook(PanelsRenderHook::TOPBAR_END, fn (): string => view('stockforest.topbar')->render())
            ->renderHook(PanelsRenderHook::PAGE_HEADER_WIDGETS_BEFORE, fn (): string => view('stockforest.trang-huong-dan')->render())
            ->renderHook(PanelsRenderHook::BODY_END, fn (): string => view('stockforest.huong-dan-chung')->render())
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                EnsureAccountActive::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
                SecureHeaders::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
