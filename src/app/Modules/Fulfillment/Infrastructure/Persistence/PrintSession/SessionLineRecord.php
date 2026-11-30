<?php

namespace App\Modules\Fulfillment\Infrastructure\Persistence\PrintSession;

use Illuminate\Database\Eloquent\Model;

final class SessionLineRecord extends Model
{
    protected $table = 'fulfillment_session_lines';

    protected $guarded = [];

    protected $casts = [
        'units' => 'integer',
    ];
}
