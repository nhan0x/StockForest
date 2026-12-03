<?php

namespace App\Modules\Catalog\Infrastructure\Persistence\Combo;

use Illuminate\Database\Eloquent\Model;

final class ComboRecord extends Model
{
    protected $table = 'catalog_combos';

    protected $guarded = [];

    protected $casts = [
        'components' => 'array',
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];
}
