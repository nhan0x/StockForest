<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Một dòng của tab "Nhập" hoặc "XUẤT" trong sheet QUẢN KHO cũ, chỉ để tra cứu. */
final class OpsStockSheetRow extends Model
{
    protected $table = 'ops_stock_sheet_rows';

    protected $guarded = [];

    protected $casts = [
        'quantity' => 'integer',
        'sheet_row' => 'integer',
    ];
}
