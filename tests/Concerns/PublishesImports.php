<?php

namespace Tests\Concerns;

use Illuminate\Database\Eloquent\Model;

/**
 * An import adds records In progress and not shown (decision 2026-12-24). Tests of the public pages need the records the research file
 * said to show, so they make those Public the way an administrator would, one record at a time through the model.
 */
trait PublishesImports
{
    /** @param  class-string<Model>  $model */
    protected function publishImported(string $model): void
    {
        $model::query()->where('research_shown', true)->get()->each(fn (Model $record) => $record->update(['review_state' => 'public']));
    }
}
