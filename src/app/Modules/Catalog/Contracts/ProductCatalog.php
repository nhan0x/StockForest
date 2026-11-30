<?php

namespace App\Modules\Catalog\Contracts;

interface ProductCatalog
{
    /** @return array<string, ProductDto> keyed by product key */
    public function allActive(): array;

    public function findByKey(string $key): ?ProductDto;

    public function findBySaleworkCode(string $saleworkCode): ?ProductDto;

    public function invalidateCache(): void;
}
