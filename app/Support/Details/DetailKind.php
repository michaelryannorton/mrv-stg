<?php

namespace App\Support\Details;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/** One kind of record whose managers are asked to confirm that its details are current. */
interface DetailKind
{
    /** The short name used in addresses and the reminder log, such as market. */
    public function key(): string;

    /** What the email and the page call it, such as farmers market. */
    public function noun(): string;

    public function find(int $id): ?Model;

    public function name(Model $record): string;

    /**
     * The people to ask about records that are due, as of this date: each one an active manager of a visible record whose
     * details were last checked before the cutoff, or never.
     *
     * @return list<array{record: Model, user: User}>
     */
    public function due(string $today): array;

    /**
     * The people who can be asked about this record: its active managers with an email address, an account that is not
     * suspended and the role that opens the record.
     *
     * @return Collection<int, User>
     */
    public function managersOf(Model $record): Collection;

    /** Does this person look after this record? */
    public function manages(User $user, Model $record): bool;

    /** The page where this person changes the record, as an address on this site. */
    public function editPath(Model $record): string;
}
