<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PageVersion extends Model
{
    protected $fillable = [
        'page_id', 'locale', 'title', 'description', 'data', 'prepared', 'block_versions', 'revision',
        'publish_at', 'created_by', 'updated_by', 'published_by',
    ];

    protected $casts = [
        'data' => 'array',
        'prepared' => 'array',
        'block_versions' => 'array',
        'revision' => 'integer',
        'publish_at' => 'datetime',
    ];

    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class);
    }

    /** What an editor sends back with a save, so that a save made from an older copy is refused. */
    public function token(): string
    {
        return "{$this->id}:{$this->revision}";
    }
}
