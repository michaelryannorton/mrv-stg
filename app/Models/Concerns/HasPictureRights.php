<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The rights record of a picture (App\Support\Pictures\PictureRights): who may show it, on what basis, and until when. */
trait HasPictureRights
{
    public const RIGHTS_FILLABLE = [
        'rights_status', 'rights_basis', 'rights_evidence', 'rights_checked_by', 'rights_checked_on', 'rights_expires_on', 'rights_restriction', 'rights_source',
    ];

    public function initializeHasPictureRights(): void
    {
        $this->mergeFillable(self::RIGHTS_FILLABLE);
        $this->mergeCasts(['rights_checked_on' => 'date', 'rights_expires_on' => 'date']);
    }

    public function rightsChecker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rights_checked_by');
    }

    /** Cleared and not past its end date. */
    public function rightsCleared(): bool
    {
        return $this->rights_status === 'cleared'
            && ($this->rights_expires_on === null || $this->rights_expires_on->toDateString() >= now('America/Los_Angeles')->toDateString());
    }

    /** Ticked for the page and cleared: the only pictures a public page shows once the site is open. */
    public function isShown(): bool
    {
        return $this->approved && $this->rightsCleared();
    }

    /** @param Builder<static> $query */
    public function scopeShown(Builder $query): Builder
    {
        return $query->where('approved', true)->where('rights_status', 'cleared')
            ->where(fn (Builder $q) => $q->whereNull('rights_expires_on')->orWhere('rights_expires_on', '>=', now('America/Los_Angeles')->toDateString()));
    }
}
