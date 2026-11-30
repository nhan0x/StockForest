<?php

namespace App\Modules\Ledger\Contracts;

final readonly class PostingLine
{
    public function __construct(
        public string $productKey,
        public int $signedUnits,
        public string $entryType = 'order_export',
    ) {}
}
