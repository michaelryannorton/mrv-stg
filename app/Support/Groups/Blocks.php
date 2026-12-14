<?php

namespace App\Support\Groups;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Blocking works both ways: neither person is shown to the other. */
class Blocks
{
    public static function add(User $blocker, int $blockedId): void
    {
        if ($blocker->id !== $blockedId) {
            DB::table('user_blocks')->insertOrIgnore(['blocker_id' => $blocker->id, 'blocked_id' => $blockedId, 'created_at' => now()]);
        }
    }

    /** @return list<int> the people this person does not see */
    public static function hiddenFrom(User $user): array
    {
        return DB::table('user_blocks')->where('blocker_id', $user->id)->pluck('blocked_id')
            ->merge(DB::table('user_blocks')->where('blocked_id', $user->id)->pluck('blocker_id'))
            ->unique()->values()->all();
    }
}
