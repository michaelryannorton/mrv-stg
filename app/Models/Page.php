<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One public page whose content is edited in the admin. Its words and blocks are in its versions. */
class Page extends Model
{
    protected $fillable = ['path', 'name', 'offline_at', 'made', 'created_by'];

    protected $casts = ['offline_at' => 'datetime', 'made' => 'boolean'];

    public function redirects(): HasMany
    {
        return $this->hasMany(PageRedirect::class);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(PageVersion::class);
    }
}
