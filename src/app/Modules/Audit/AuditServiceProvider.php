<?php

namespace App\Modules\Audit;

use App\Modules\Audit\Infrastructure\Persistence\Trail\DbAuditRecorder;
use App\Modules\Audit\Presentation\Http\Controllers\HealthController;
use App\Modules\SharedKernel\Application\Port\AuditRecorder;
use App\Modules\SharedKernel\Infrastructure\ModuleServiceProvider;
use Illuminate\Support\Facades\Route;

final class AuditServiceProvider extends ModuleServiceProvider
{
    protected function moduleDir(): string
    {
        return __DIR__;
    }

    protected function moduleKey(): string
    {
        return 'audit';
    }

    public function register(): void
    {
        $this->app->singleton(DbAuditRecorder::class);
        $this->app->singleton(AuditRecorder::class, static fn ($app): DbAuditRecorder => $app->make(DbAuditRecorder::class));
    }

    public function boot(): void
    {
        parent::boot();

        Route::get('/health/live', [HealthController::class, 'live'])->name('health.live');
        Route::get('/health/ready', [HealthController::class, 'ready'])->name('health.ready');
    }
}
