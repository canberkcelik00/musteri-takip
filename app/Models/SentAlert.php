<?php

namespace App\Models;

use App\Enums\AlertKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One alert that went out (U-45), so it is not sent twice. `on_date` is the date the alert was
 * about (due date, end date, certificate end, start of the outage): when it moves, the new date is
 * announced again.
 *
 * @property AlertKind $kind
 * @property int $subject_id
 * @property Carbon $on_date
 */
#[Fillable(['kind', 'subject_id', 'on_date', 'sent_at'])]
#[WithoutTimestamps]
class SentAlert extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => AlertKind::class,
            'on_date' => 'date',
            'sent_at' => 'datetime',
        ];
    }
}
