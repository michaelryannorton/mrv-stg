<?php

namespace App\Support\Pictures;

use App\Models\User;
use App\Support\Collections\CollectionAccess;
use App\Support\Collections\Revisions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The rights record of a picture (logs/2026 1224 1338 Plan For Per Image Rights Tracking And A Picture Requirement Before Make Public.md).
 * A picture is on a public page only when it is ticked for the page (`approved`) and its rights are Cleared and not past their end date.
 */
final class PictureRights
{
    public const STATUSES = [
        'not_checked' => 'Not checked',
        'cleared' => 'Cleared',
        'waiting' => 'Waiting for permission',
        'refused' => 'Refused or removed',
    ];

    public const BASES = [
        'public_domain' => 'Public domain',
        'cc0' => 'CC0',
        'open_license' => 'Open license (a Creative Commons license)',
        'own_work' => 'Our own photograph',
        'owner_permission' => 'The owner gave permission',
        'artist_permission' => 'The artist gave permission',
        'other' => 'Other, explained below',
    ];

    /** Bases an editor of the collection may clear; the rest are a commitment to a person and only an administrator clears them. */
    public const OPEN_BASES = ['public_domain', 'cc0', 'open_license'];

    /** The wording an artist agrees to when they send a photo, kept with the picture. */
    public const ARTIST_WORDING = 'I took this photo or I may share it, and I allow it to be shown on the site with this credit.';

    /** The wording a market's manager agrees to when they add a photo of their market, kept with the picture. */
    public const MARKET_MANAGER_WORDING = 'I took this photo, or the person who took it gave me permission to share it here, and I allow it to be shown on the site with this credit.';

    public static function statusLabel(?string $status): string
    {
        return self::STATUSES[$status ?? 'not_checked'] ?? 'Not checked';
    }

    /**
     * What the license text says about the basis and the restrictions, or null when it is not one the project knows.
     *
     * @return array{basis: string, restriction: string}|null
     */
    public static function fromLicense(string $license): ?array
    {
        $text = mb_strtolower(trim($license));
        if ($text === '') {
            return null;
        }
        if (in_array($text, ['public domain', 'public domain mark', 'public domain (u.s. government work)', 'no known restrictions (public domain collection)'], true)) {
            return ['basis' => 'public_domain', 'restriction' => ''];
        }
        if (in_array($text, ['cc0', 'cc0 1.0'], true)) {
            return ['basis' => 'cc0', 'restriction' => ''];
        }
        if (preg_match('/^cc[ -]by((?:-nc)?(?:-nd)?(?:-sa)?)(?:[ -]\d(?:\.\d)?)?(?: .*)?$/', $text, $m)) {
            return ['basis' => 'open_license', 'restriction' => self::restriction($text)];
        }
        if ($text === 'shared by the artist') {
            return ['basis' => 'artist_permission', 'restriction' => ''];
        }

        return null;
    }

    /** The restrictions a Creative Commons license text carries, as a comma list. */
    public static function restriction(string $license): string
    {
        $text = mb_strtolower($license);
        $found = [];
        foreach (['-nc' => 'noncommercial', '-sa' => 'sharealike', '-nd' => 'noderivatives'] as $mark => $name) {
            if (str_contains($text, $mark)) {
                $found[] = $name;
            }
        }

        return implode(',', $found);
    }

    /**
     * A picture whose license is on the known open list (public domain, CC0, a Creative Commons license) and that names who made it and
     * where it came from needs no person to clear it: the attribution is what clearing checks (decision of 2026-12-24 15:32).
     * Returns the basis and restriction, or null when it does not qualify. A permission-based license never qualifies.
     *
     * @return array{basis: string, restriction: string}|null
     */
    public static function qualifies(string $license, string $creator, string $source): ?array
    {
        $known = self::fromLicense($license);
        if ($known === null || ! in_array($known['basis'], self::OPEN_BASES, true) || trim($creator) === '' || trim($source) === '') {
            return null;
        }

        return $known;
    }

    /** The rights columns for a picture the research file supplied: cleared at import when its license is known and the file approved it. */
    public static function forImport(string $license, bool $approved, string $creator = '', string $source = ''): array
    {
        $known = self::fromLicense($license);
        // A complete attribution on the known open list needs no one to approve it (decision of 2026-12-24 15:32).
        $cleared = ($approved && $known !== null) || self::qualifies($license, $creator, $source) !== null;

        return [
            'rights_status' => $cleared ? 'cleared' : 'not_checked',
            'rights_basis' => $known['basis'] ?? null,
            'rights_restriction' => $known['restriction'] ?? self::restriction($license),
            'rights_source' => $cleared ? 'import' : '',
        ];
    }

    /** Validation rules for the rights part of a picture form. @return array<string, mixed> */
    public static function rules(): array
    {
        return [
            'rights_status' => ['nullable', Rule::in(array_keys(self::STATUSES))],
            'rights_basis' => ['nullable', Rule::in(array_keys(self::BASES))],
            'rights_evidence' => 'nullable|string|max:500',
            'rights_expires_on' => 'nullable|date_format:Y-m-d',
            'rights_confirm' => 'boolean',
        ];
    }

    /**
     * The rights columns to store, from what the form sent. Refuses (as a validation error) a clearing that lacks what the basis needs
     * or that this person may not make.
     *
     * @param  array<string, mixed>  $data  validated input, with the picture's license, credit and source address
     * @param  array{license: string, credit: string, source: string}  $facts
     * @return array<string, mixed>
     */
    public static function resolve(array $data, array $facts, ?Model $current, User $by): array
    {
        $status = $data['rights_status'] ?? $current?->rights_status ?? 'not_checked';
        $basis = ($data['rights_basis'] ?? null) ?: ($current?->rights_basis ?? null) ?: (self::fromLicense($facts['license'])['basis'] ?? null);
        $evidence = trim((string) ($data['rights_evidence'] ?? $current?->rights_evidence ?? ''));
        $expires = ($data['rights_expires_on'] ?? null) ?: null;
        if (! array_key_exists('rights_expires_on', $data) && $current !== null) {
            $expires = $current->rights_expires_on?->toDateString();
        }
        // Nobody has acted on this picture yet and its attribution is complete and on the known list: it is cleared without a person.
        $auto = false;
        if ($status === 'not_checked' && ($current === null || $current->rights_checked_by === null) && ($current === null || ! in_array($current->rights_status, ['waiting', 'refused'], true))
            && ($known = self::qualifies($facts['license'], $facts['credit'], $facts['source'])) !== null) {
            $status = 'cleared';
            $basis = $basis ?: $known['basis'];
            $auto = true;
        }
        $confirm = (bool) ($data['rights_confirm'] ?? false) && $status === 'cleared';
        $same = $current !== null && ! $confirm && $status === $current->rights_status && $basis === $current->rights_basis
            && $evidence === (string) $current->rights_evidence && $expires === $current->rights_expires_on?->toDateString();
        $problems = [];

        // A picture left as it was is not asked again for what clearing needs.
        if ($status === 'cleared' && ! $same) {
            if ($basis === null) {
                $problems['rights_basis'] = 'Choose the basis on which this picture may be used.';
            } else {
                if (trim($facts['license']) === '' && $basis !== 'own_work') {
                    $problems['rights_status'] = 'Write the license or permission before clearing it.';
                }
                if (trim($facts['credit']) === '') {
                    $problems['rights_status'] = 'Say who made the picture before clearing it.';
                }
                if (in_array($basis, self::OPEN_BASES, true) && trim($facts['source']) === '') {
                    $problems['rights_status'] = 'Give the web page the picture came from before clearing it.';
                }
                if (! in_array($basis, self::OPEN_BASES, true) && $evidence === '') {
                    $problems['rights_evidence'] = 'Say what shows the permission, for example "email from J. Smith, 2026-12-10".';
                }
                if (! in_array($basis, self::OPEN_BASES, true) && ! CollectionAccess::isAdministrator($by)) {
                    $problems['rights_basis'] = 'Only an administrator clears a picture on this basis.';
                }
                if (! empty($facts['admin_only']) && ! CollectionAccess::isAdministrator($by)) {
                    $problems['rights_basis'] = 'Only an administrator clears a picture of a work of art, because the artist\'s rights apply as well as the photographer\'s.';
                }
            }
        }
        // An editor leaves a picture an administrator cleared on a permission basis as it is.
        $held = $current !== null && $current->rights_status === 'cleared' && ! in_array($current->rights_basis, self::OPEN_BASES, true) && ! CollectionAccess::isAdministrator($by);
        if ($held && ($status !== $current->rights_status || $basis !== $current->rights_basis || $evidence !== (string) $current->rights_evidence || $expires !== $current->rights_expires_on?->toDateString())) {
            $problems['rights_status'] = 'Only an administrator changes a picture cleared on this basis.';
        }
        if ($problems !== []) {
            throw ValidationException::withMessages($problems);
        }

        $columns = [
            'rights_status' => $status,
            'rights_basis' => $basis,
            'rights_evidence' => $evidence,
            'rights_expires_on' => $expires,
            'rights_restriction' => self::restriction($facts['license']),
        ];
        $changed = $confirm || ($current === null
            ? $status !== 'not_checked'
            : ($status !== $current->rights_status || $basis !== $current->rights_basis || $evidence !== (string) $current->rights_evidence || $expires !== $current->rights_expires_on?->toDateString()));
        if ($changed && $auto) {
            $columns += ['rights_checked_by' => null, 'rights_checked_on' => now('America/Los_Angeles')->toDateString(), 'rights_source' => 'import'];
        } elseif ($changed && $status === 'cleared') {
            $columns += ['rights_checked_by' => $by->id, 'rights_checked_on' => now('America/Los_Angeles')->toDateString(), 'rights_source' => 'person'];
        } elseif ($changed) {
            $columns += ['rights_checked_by' => $by->id, 'rights_checked_on' => now('America/Los_Angeles')->toDateString(), 'rights_source' => $status === 'not_checked' ? '' : 'person'];
        }

        return $columns;
    }

    /** One line for a history entry: "Cleared, open license, on the page". */
    public static function summary(?string $status, ?string $basis, bool $approved = false): string
    {
        $text = self::statusLabel($status);
        if ($basis !== null && $basis !== '') {
            $text .= ', '.mb_strtolower(self::BASES[$basis] ?? $basis);
        }

        return $text.($approved ? ', ticked for the page' : ', not ticked for the page');
    }

    /** The rights of a picture as an edit screen shows them. @return array<string, mixed> */
    public static function row(Model $picture): array
    {
        return [
            'status' => $picture->rights_status,
            'basis' => $picture->rights_basis ?? '',
            'evidence' => (string) $picture->rights_evidence,
            'expires_on' => $picture->rights_expires_on?->toDateString() ?? '',
            'restriction' => (string) $picture->rights_restriction,
            'source' => (string) $picture->rights_source,
            'checked_by' => $picture->rightsChecker?->name,
            'checked_on' => $picture->rights_checked_on?->toDateString(),
            'shown' => $picture->isShown(),
            'confirm' => false,
        ];
    }

    /** A line in the history of the record the picture belongs to, when its rights or its tick changed. */
    public static function history(?Model $parent, int $pictureId, string $before, string $after, ?User $by): void
    {
        if ($parent === null || $before === $after) {
            return;
        }
        Revisions::record($parent, 'updated', $by, ["picture {$pictureId} rights" => [$before, $after]], 'Picture rights');
    }
}
