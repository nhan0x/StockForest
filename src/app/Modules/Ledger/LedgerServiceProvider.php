<?php

namespace App\Modules\Ledger;

use App\Modules\Ledger\Contracts\LedgerPosting;
use App\Modules\Ledger\Contracts\StockQuery;
use App\Modules\Ledger\Infrastructure\Contract\CachedStockQuery;
use App\Modules\Ledger\Infrastructure\Contract\LedgerWriter;
use App\Modules\SharedKernel\Infrastructure\ModuleServiceProvider;

final class LedgerServiceProvider extends ModuleServiceProvider
{
    protected function moduleDir(): string
    {
        return __DIR__;
    }

    protected function moduleKey(): string
    {
        return 'ledger';
    }

    public function register(): void
    {
        $this->app->singleton(LedgerPosting::class, LedgerWriter::class);
        $this->app->singleton(StockQuery::class, CachedStockQuery::class);
    }
}
