<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class OpsQuanKhoRow extends Model
{
    protected $table = 'ops_quan_kho_rows';

    protected $guarded = [];

    protected $casts = ['quantity' => 'integer', 'sheet_row' => 'integer', 'style' => 'array'];
}
