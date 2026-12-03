<?php

namespace App\Modules\Catalog\Infrastructure\Persistence\GiftRule;

use Illuminate\Database\Eloquent\Model;

final class GiftRuleRecord extends Model
{
    protected $table = 'catalog_gift_rules';

    protected $guarded = [];

    protected $casts = [
        'min_buy_qty' => 'integer',
        'gift_items' => 'array',
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];
}
