<?php

namespace App\Modules\Ledger\Contracts;

interface StockQuery
{
    /** @return array<string, int> product_key => derived stock */
    public function currentStockAll(): array;

    public function currentStock(string $productKey): int;

    public function invalidateCache(): void;
}
