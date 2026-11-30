<?php

namespace App\Modules\Fulfillment\Infrastructure\Persistence\Day;

use Illuminate\Database\Eloquent\Model;

final class BusinessDayRecord extends Model
{
    protected $table = 'fulfillment_business_days';

    protected $primaryKey = 'business_date';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = [
        'closed_at' => 'datetime',
    ];
}
