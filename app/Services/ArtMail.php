<?php

namespace App\Services;

use App\Models\Artist;
use App\Models\ArtPicture;
use App\Models\ArtShow;
use App\Models\User;
use App\Notifications\ArtReviewed;
use App\Notifications\ArtWaitingForReview;
use App\Support\Emails\StaffNotices;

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

    /** Those who look after the artist pages and want to be told, other than the sender. */
    public function tellReviewers(Artist $artist, User $sender): void
    {
        StaffNotices::recipients(StaffNotices::ART, except: $sender)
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
