<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class OpsQuanKhoImport extends Model
{
    protected $table = 'ops_quan_kho_imports';

    protected $guarded = [];

    protected $casts = ['counts' => 'array', 'styles' => 'array'];
}
