<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The words of one email, or of one shared phrase: the draft being worked on, or one that was published. */
class EmailWordingVersion extends Model
{
    protected $table = 'email_wordings';

    protected $fillable = ['entry', 'draft_of', 'words', 'original', 'revision', 'published_at', 'updated_by', 'published_by'];

    protected $casts = ['words' => 'array', 'revision' => 'integer', 'published_at' => 'datetime'];
}
