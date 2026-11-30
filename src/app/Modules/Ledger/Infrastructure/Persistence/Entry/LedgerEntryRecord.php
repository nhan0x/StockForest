<?php

namespace App\Modules\Ledger\Infrastructure\Persistence\Entry;

use App\Modules\SharedKernel\Infrastructure\Persistence\AppendOnlyRecord;
use Illuminate\Database\Eloquent\Model;

final class LedgerEntryRecord extends Model
{
    use AppendOnlyRecord;

    protected $table = 'ledger_entries';

    protected $primaryKey = 'seq';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'signed_units' => 'integer',
        'is_history' => 'boolean',
        'after_close' => 'boolean',
        'effective_at' => 'datetime',
    ];
}
