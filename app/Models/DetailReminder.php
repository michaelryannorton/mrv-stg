<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A "confirm your details" email sent to one person about one record. */
class DetailReminder extends Model
{
    protected $fillable = ['subject_type', 'subject_id', 'user_id', 'sent_at', 'confirmed_at'];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime', 'confirmed_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
