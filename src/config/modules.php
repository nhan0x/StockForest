<?php

use App\Modules\Audit\AuditModule;
use App\Modules\Catalog\CatalogModule;
use App\Modules\Fulfillment\FulfillmentModule;
use App\Modules\Ledger\LedgerModule;
use App\Modules\SharedKernel\SharedKernelModule;

/**
 * Danh sách module theo đúng thứ tự tầng phụ thuộc (CONTRACT.md mục 2.2 & 3.3).
 */
return [
    SharedKernelModule::class,
    AuditModule::class,
    CatalogModule::class,
    LedgerModule::class,
    FulfillmentModule::class,
];
