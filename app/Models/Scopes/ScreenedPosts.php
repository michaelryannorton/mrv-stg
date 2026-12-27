<?php

namespace App\Models\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * A topic, reply, photo, question, piece of feedback or request to join that the site holds for review (screened_at is set) is returned only to the person who wrote it, in the author's own
 * request. Mail, counts, jobs and every other person's request never receive it. The review screens take this scope off.
 */
class ScreenedPosts implements Scope
{
    /** @param  string  $owner  the column that names the person who wrote the row */
    public function __construct(private string $owner = 'author_id') {}

    public function apply(Builder $builder, Model $model): void
    {
        $table = $model->getTable();
        $own = auth()->id();

        $builder->where(fn (Builder $any) => $any->whereNull("$table.screened_at")
            ->when($own !== null, fn (Builder $q) => $q->orWhere("$table.{$this->owner}", $own)));
    }
}
