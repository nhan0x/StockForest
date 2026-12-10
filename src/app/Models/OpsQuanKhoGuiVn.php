<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class OpsQuanKhoGuiVn extends Model
{
    protected $table = 'ops_quan_kho_gui_vn';

    protected $guarded = [];

    protected $casts = ['position' => 'integer', 'quantity' => 'integer', 'checked' => 'boolean', 'style' => 'array'];
}
