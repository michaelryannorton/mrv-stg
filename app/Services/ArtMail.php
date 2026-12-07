<?php

namespace App\Services;

use App\Models\Artist;
use App\Models\ArtPicture;
use App\Models\ArtShow;
use App\Models\User;
use App\Notifications\ArtReviewed;
use App\Notifications\ArtWaitingForReview;

/**
 * The emails around an artist's submissions. A send that fails is reported and does not undo or block what the person
 * was doing.
 */
class ArtMail
{
    /** Whether something from this artist is already waiting; ask before saving the new thing. */
    public function waiting(Artist $artist, User $sender): bool
    {
        return $artist->changes()->where('status', 'pending')->exists()
            || $this->photosWaiting($sender->id)
            || ArtShow::awaiting()->where('sent_by', $sender->id)->exists();
    }

    /** Administrators and editors who have set a password, other than the sender. */
    public function tellReviewers(Artist $artist, User $sender): void
    {
        User::permission('art.manage')->whereKeyNot($sender->id)->get()
            ->reject(fn (User $user) => $user->isPending())
            ->each(fn (User $user) => rescue(fn () => $user->notify(new ArtWaitingForReview($artist->name))));
    }

    public function tellArtist(?User $artist, User $reviewer, string $result, string $note = '', string $show = ''): void
    {
        if ($artist && ! $artist->is($reviewer)) {
            rescue(fn () => $artist->notify(new ArtReviewed($result, $note, $show)));
        }
    }

    /** Called after one of an artist's waiting photos is dealt with: one email when none are left, not one per photo. */
    public function photoReviewed(?int $senderId, User $reviewer): void
    {
        if ($senderId && ! $this->photosWaiting($senderId)) {
            $this->tellArtist(User::find($senderId), $reviewer, ArtReviewed::PHOTOS);
        }
    }

    private function photosWaiting(int $senderId): bool
    {
        return ArtPicture::where('added_by', $senderId)->where('in_review', true)->exists();
    }
}
