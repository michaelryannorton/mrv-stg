<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GroupFile extends Model
{
    protected $fillable = ['uuid', 'community_group_id', 'uploaded_by', 'name', 'key', 'bytes'];

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
