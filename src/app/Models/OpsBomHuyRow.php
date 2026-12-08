<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Một dòng của màn Bắn đơn hoàn (tab Bom-Hủy của sheet ĐƠN HÀNG). Xem App\Support\Kho\BomHuy. */
final class OpsBomHuyRow extends Model
{
    protected $table = 'ops_bom_huy_rows';

    protected $guarded = [];

    protected $casts = [
        'dong_sheet' => 'integer',
        'cot_khac' => 'array',
    ];
}
