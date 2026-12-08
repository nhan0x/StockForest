<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Số ban đầu (tồn đầu ngày `as_of_date`) của một sản phẩm. */
final class OpsStockOpening extends Model
{
    protected $table = 'ops_stock_openings';

    protected $primaryKey = 'product_key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = [
        'quantity' => 'integer',
    ];
}
