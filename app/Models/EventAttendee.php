<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'event_id',
    'name',
    'email',
    'three_day_reminder_sent_at',
    'day_before_reminder_sent_at',
])]
class EventAttendee extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'three_day_reminder_sent_at' => 'datetime',
            'day_before_reminder_sent_at' => 'datetime',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }
}
