<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class OpsQuanKhoMaster extends Model
{
    protected $table = 'ops_quan_kho_master';

    protected $guarded = [];

    protected $casts = ['position' => 'integer', 'style' => 'array'];
}
