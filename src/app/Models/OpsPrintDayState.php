<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class OpsPrintDayState extends Model
{
    protected $table = 'ops_print_day_states';

    protected $guarded = [];

    protected $casts = [
        'current_session_no' => 'integer',
        'is_new_day_reset' => 'boolean',
        'draft_manual_entries' => 'array',
        'pending_extra_items' => 'array',
        'submitted_sessions' => 'array',
        'sheet_extra_columns' => 'array',
        'gift_shortage_notes' => 'array',
        'confirmed_export_slip' => 'array',
    ];
}
