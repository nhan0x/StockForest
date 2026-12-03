<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class OpsWarehouseState extends Model
{
    protected $table = 'ops_warehouse_states';

    protected $primaryKey = 'state_key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = [
        'version' => 'integer',
        'payload' => 'array',
    ];
}
