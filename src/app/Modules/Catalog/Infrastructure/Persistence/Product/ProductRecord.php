<?php

namespace App\Modules\Catalog\Infrastructure\Persistence\Product;

use Illuminate\Database\Eloquent\Model;

final class ProductRecord extends Model
{
    protected $table = 'catalog_products';

    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = [
        'in_statistics' => 'boolean',
        'deduct_stock' => 'boolean',
        'is_active' => 'boolean',
    ];
}
