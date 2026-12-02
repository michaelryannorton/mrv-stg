<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The earlier address of a made page. A visitor who uses it is sent to the page's current address. */
class PageRedirect extends Model
{
    protected $fillable = ['page_id', 'from_path'];

    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class);
    }
}
