<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Booking extends Model
{
    protected $fillable = ['event_id', 'email', 'seats', 'idempotency_key', 'status'];

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }
}
