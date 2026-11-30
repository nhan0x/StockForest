<?php

namespace App\Modules\Fulfillment\Infrastructure\Persistence\PrintSession;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class PrintSessionRecord extends Model
{
    protected $table = 'fulfillment_print_sessions';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = [
        'session_number' => 'integer',
        'total_orders' => 'integer',
        'total_units' => 'integer',
        'confirmation_revision' => 'integer',
        'submitted_at' => 'datetime',
        'confirmed_at' => 'datetime',
    ];

    /** @return HasMany<SessionLineRecord, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(SessionLineRecord::class, 'session_id', 'id');
    }
}
