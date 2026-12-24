<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** That an administrator downloaded the records of a collection: who, which collection, how many rows, and from which address. */
class DataExportLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'collection', 'format', 'filter', 'rows', 'ip'];

    protected $casts = ['filter' => 'array'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
