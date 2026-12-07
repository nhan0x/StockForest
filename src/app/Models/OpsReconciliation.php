<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class OpsReconciliation extends Model
{
    protected $table = 'ops_reconciliations';

    protected $guarded = [];

    protected $casts = [
        'excel_slips' => 'array',
        'unmapped_lines' => 'array',
        'discrepancy_reasons' => 'array',
        'is_closed' => 'boolean',
        'closed_at' => 'datetime',
    ];
}
