<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'pending_email',
        'deletion_requested_at',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'invited_at' => 'datetime',
            'suspended_at' => 'datetime',
            'invitation_accepted_at' => 'datetime',
            'deletion_requested_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /** Invited and has not yet set a password. Accounts that were never invited (the owner) are not pending. */
    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    public function isPending(): bool
    {
        return $this->invited_at !== null && $this->invitation_accepted_at === null;
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->whereNotNull('invited_at')->whereNull('invitation_accepted_at');
    }

    public function profile(): HasOne
    {
        return $this->hasOne(UserProfile::class);
    }

    public function curatorProfile(): HasOne
    {
        return $this->hasOne(CuratorProfile::class);
    }

    public function curatorAssignments(): HasMany
    {
        return $this->hasMany(CuratorAssignment::class);
    }

    public function marketAssignments(): HasMany
    {
        return $this->hasMany(MarketAssignment::class);
    }

    /**
     * Markets this person looks after: an active assignment and the market manager role, both. An administrator or
     * editor reaches every market through their own screens and is not listed here.
     */
    public function managedMarkets(): BelongsToMany
    {
        return $this->belongsToMany(Market::class, 'market_assignments')
            ->wherePivot('status', 'active')
            ->when(! $this->hasRole('market_manager'), fn ($query) => $query->whereRaw('1 = 0'));
    }

    /**
     * Organizations this person looks after: an active assignment and the organization manager role, both. An
     * administrator reaches every event through the administrator screens and is not listed here.
     */
    public function managedOrganizations(): BelongsToMany
    {
        return $this->belongsToMany(Organization::class, 'organization_assignments')
            ->wherePivot('status', 'active')
            ->when(! $this->hasRole('organization_manager'), fn ($query) => $query->whereRaw('1 = 0'));
    }

    public function organizationAssignments(): HasMany
    {
        return $this->hasMany(OrganizationAssignment::class);
    }

    /** Channels this user has an active curator assignment to (not the channels an administrator may reach). */
    public function curatedChannels(): BelongsToMany
    {
        return $this->belongsToMany(Channel::class, 'curator_assignments')
            ->wherePivot('status', 'active')
            ->withPivot(['role']);
    }

    public function invitedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by_user_id');
    }
}
