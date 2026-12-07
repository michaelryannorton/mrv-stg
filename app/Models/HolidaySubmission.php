<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A signup, change request or question sent to the Holiday Light Tour. */
class HolidaySubmission extends Model
{
    public const WAITING = 'waiting';

    public const PUBLISHED = 'published';

    public const CLOSED = 'closed';

    protected $fillable = [
        'kind', 'status', 'contact_name', 'contact_email', 'data', 'latitude', 'longitude', 'reviewed_by', 'reviewed_at',
    ];

    protected $casts = ['data' => 'array', 'latitude' => 'float', 'longitude' => 'float', 'reviewed_at' => 'datetime'];

    public function isListing(): bool
    {
        return in_array($this->kind, ['display', 'event'], true);
    }

    public function value(string $key): string
    {
        return trim((string) ($this->data[$key] ?? ''));
    }
}
