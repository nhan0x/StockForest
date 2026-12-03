<?php

namespace App\Modules\Fulfillment;

use App\Modules\Fulfillment\Infrastructure\Contract\EloquentBusinessDayLock;
use App\Modules\Fulfillment\Presentation\Http\Controllers\SkillSessionController;
use App\Modules\SharedKernel\Application\Port\BusinessDayLock;
use App\Modules\SharedKernel\Infrastructure\ModuleServiceProvider;
use Illuminate\Support\Facades\Route;

final class FulfillmentServiceProvider extends ModuleServiceProvider
{
    protected function moduleDir(): string
    {
        return __DIR__;
    }

    protected function moduleKey(): string
    {
        return 'fulfillment';
    }

    public function register(): void
    {
        $this->app->singleton(EloquentBusinessDayLock::class);
        $this->app->singleton(BusinessDayLock::class, static fn ($app): EloquentBusinessDayLock => $app->make(EloquentBusinessDayLock::class));
    }

    public function boot(): void
    {
        parent::boot();

        Route::prefix('api/v1/skill')->group(function (): void {
            Route::get('/catalog', [SkillSessionController::class, 'catalog'])->name('api.skill.catalog');
            Route::post('/sessions', [SkillSessionController::class, 'store'])->name('api.skill.sessions.store');
            Route::post('/phien', [SkillSessionController::class, 'store'])->name('api.skill.phien.store');
            Route::post('/trackings', [SkillSessionController::class, 'storeTrackings'])->name('api.skill.trackings.store');
        });
    }
}
