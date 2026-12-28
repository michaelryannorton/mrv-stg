<?php

namespace App\Support\Details;

use App\Models\Market;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/** Farmers markets: asked of the people assigned to look after the market's page. */
class MarketKind implements DetailKind
{
    public function key(): string
    {
        return 'market';
    }

    public function noun(): string
    {
        return 'farmers market';
    }

    public function find(int $id): ?Model
    {
        return Market::find($id);
    }

    public function name(Model $record): string
    {
        return $record->name;
    }

    public function due(string $today): array
    {
        $cutoff = CarbonImmutable::parse($today)->subDays((int) config('details.stale_days'))->toDateString();
        $due = [];

        Market::query()
            ->where('is_hidden', false)
            ->where(fn ($query) => $query->whereNull('checked_on')->orWhere('checked_on', '<', $cutoff))
            ->orderBy('name')
            ->get()
            ->each(function (Market $market) use (&$due) {
                $this->managersOf($market)->each(function (User $user) use (&$due, $market) {
                    $due[] = ['record' => $market, 'user' => $user];
                });
            });

        return $due;
    }

    public function managersOf(Model $record): Collection
    {
        return $record->assignments()->where('status', 'active')->with('user')->get()
            ->map(fn ($assignment) => $assignment->user)
            ->filter(fn (?User $user) => $user !== null && $user->email && ! $user->isSuspended() && $this->manages($user, $record))
            ->unique('id')->values();
    }

    public function manages(User $user, Model $record): bool
    {
        return $user->managedMarkets()->whereKey($record->getKey())->exists();
    }

    public function editPath(Model $record): string
    {
        return route('my-markets.edit', $record, absolute: false);
    }
}
