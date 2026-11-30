<?php

namespace App\Modules\Audit\Infrastructure\Persistence\Trail;

use App\Modules\SharedKernel\Infrastructure\Persistence\AppendOnlyRecord;
use Illuminate\Database\Eloquent\Model;

final class AuditEntryRecord extends Model
{
    use AppendOnlyRecord;

    protected $table = 'audit_entries';

    protected $primaryKey = 'seq';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'changes' => 'array',
        'context' => 'array',
        'after_close' => 'boolean',
        'occurred_at' => 'datetime',
    ];
}
