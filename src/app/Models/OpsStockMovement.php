<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Một dòng phiếu nhập hoặc xuất ghi tay. Xoá là xoá mềm: giữ lại người xoá và lý do. */
final class OpsStockMovement extends Model
{
    use SoftDeletes;

    protected $table = 'ops_stock_movements';

    protected $guarded = [];

    protected $casts = [
        'quantity' => 'integer',
        'created_by_id' => 'integer',
    ];
}
