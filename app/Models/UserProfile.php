<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What a person chooses to show the people in their groups, apart from their name. */
class UserProfile extends Model
{
    protected $fillable = ['user_id', 'picture_key', 'picture_widths', 'bio', 'city', 'event_email', 'quiet_from', 'quiet_until', 'email_digest', 'staff_email_off'];

    protected $casts = ['picture_widths' => 'array', 'event_email' => 'boolean', 'quiet_from' => 'integer', 'quiet_until' => 'integer', 'email_digest' => 'boolean', 'staff_email_off' => 'array'];

    /** The address of the picture at its smallest stored size, which is enough for every place it is shown. */
    public function pictureUrl(): ?string
    {
        return $this->picture_key && $this->picture_widths
            ? "/storage/profiles/{$this->picture_key}/".min($this->picture_widths).'.webp'
            : null;
    }
}
