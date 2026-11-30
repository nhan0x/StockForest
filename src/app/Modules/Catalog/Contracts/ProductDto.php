<?php

namespace App\Modules\Catalog\Contracts;

final readonly class ProductDto
{
    public function __construct(
        public string $key,
        public string $name,
        public string $shortName,
        public ?string $barcode,
        public ?string $saleworkCode,
        public bool $inStatistics,
        public bool $deductStock,
        public bool $isActive,
    ) {}
}
