<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A record that needs a picture before it can be Complete or Public, and is not shown to a visitor without one.
 * A model using it has a `pictures()` relation of pictures with rights (HasPictureRights). It may name a parent
 * relation, whose picture then counts for it (a trail in a park), and the records the rule does not apply to.
 */
trait RequiresPicture
{
    /** The relation to the record whose picture counts when this one has none, or null. */
    public static function pictureParentRelation(): ?string
    {
        return null;
    }

    /** Narrows a query to the records the picture rule does not apply to (never shown, or not a place). */
    public static function exemptFromPicture(Builder $query): void
    {
        $query->whereRaw('0 = 1');
    }

    /** True when the rule applies to this record. */
    public function needsPicture(): bool
    {
        return true;
    }

    /** A picture that is ticked, Cleared and not expired, on this record or on its parent. */
    public function hasShownPicture(): bool
    {
        if ($this->pictures()->shown()->exists()) {
            return true;
        }
        $relation = static::pictureParentRelation();
        $parent = $relation === null ? null : $this->{$relation};

        return $parent instanceof Model && method_exists($parent, 'hasShownPicture') && $parent->hasShownPicture();
    }

    /** True when the rule applies and nothing satisfies it. */
    public function lacksPicture(): bool
    {
        return $this->needsPicture() && ! $this->hasShownPicture();
    }

    /** @param Builder<static> $query */
    public function scopeWithoutShownPicture(Builder $query): Builder
    {
        $query->whereNot(fn (Builder $w) => static::exemptFromPicture($w))
            ->whereDoesntHave('pictures', fn ($p) => $p->shown());
        if ($relation = static::pictureParentRelation()) {
            $query->whereDoesntHave($relation, fn ($parent) => $parent->whereHas('pictures', fn ($p) => $p->shown()));
        }

        return $query;
    }

    /** What a visitor may be shown once the site is open: the records that satisfy the rule or are exempt from it. @param Builder<static> $query */
    public function scopeMeetingPictureRule(Builder $query): Builder
    {
        return $query->whereNot(fn (Builder $w) => $w->withoutShownPicture());
    }
}
