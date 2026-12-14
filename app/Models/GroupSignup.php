<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A person who used a code and has not yet confirmed their email address. No account exists until they do. */
class GroupSignup extends Model
{
    public const HOURS = 48;

    protected $fillable = [
        'group_invitation_id', 'name', 'email', 'password', 'token_hash', 'terms_version', 'adult_confirmed_at', 'expires_at',
    ];

    protected $hidden = ['password', 'token_hash'];

    protected $casts = ['adult_confirmed_at' => 'datetime', 'expires_at' => 'datetime'];

    public function invitation(): BelongsTo
    {
        return $this->belongsTo(GroupInvitation::class, 'group_invitation_id');
    }
}
