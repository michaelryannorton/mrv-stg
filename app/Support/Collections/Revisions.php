<?php

namespace App\Support\Collections;

use App\Models\RecordRevision;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection as Rows;

/** The history of a record. Every change made through the staff screens, bulk actions and imports writes a line here. */
final class Revisions
{
    /** Fields never listed in a history line (bookkeeping, or large). */
    private const SKIP = ['updated_at', 'created_at', 'updated_by', 'import_snapshot'];

    /** Fields only people who may read private notes see the old and new values of. */
    private const PRIVATE_FIELDS = ['internal_notes'];

    /** @param  array<string, array{0: mixed, 1: mixed}>|null  $changes field => [old, new] */
    public static function record(Model $record, string $action, ?User $by, ?array $changes = null, ?string $note = null, ?string $batch = null): RecordRevision
    {
        return RecordRevision::create([
            'collection' => Collections::forModel($record)->key,
            'record_id' => $record->getKey(),
            'user_id' => $by?->id,
            'action' => $action,
            'changes' => $changes === null || $changes === [] ? null : $changes,
            'note' => $note,
            'batch_id' => $batch,
        ]);
    }

    /**
     * The fields that differ between a record as it was and as it will be saved.
     *
     * @param  array<string, mixed>  $before  the record's attributes before
     * @param  array<string, mixed>  $after  the values about to be stored
     * @return array<string, array{0: mixed, 1: mixed}>
     */
    public static function diff(array $before, array $after): array
    {
        $changes = [];
        foreach ($after as $field => $new) {
            if (in_array($field, self::SKIP, true)) {
                continue;
            }
            $old = $before[$field] ?? null;
            if (self::normal($old) !== self::normal($new)) {
                $changes[$field] = [self::shorten($old), self::shorten($new)];
            }
        }

        return $changes;
    }

    /** Fill and save a record, writing the history line for what changed. Nothing is written when nothing changed. @param array<string, mixed> $values */
    public static function save(Model $record, array $values, ?User $by, string $action = 'updated', ?string $note = null, ?string $batch = null): bool
    {
        $before = $record->getAttributes();
        $existing = $record->exists;
        $record->fill($values);
        $after = [];
        foreach (array_keys($values) as $field) {
            $after[$field] = $record->getAttribute($field);
        }
        $changes = $existing ? self::diff(self::cast($record, $before), $after) : [];
        if ($existing && $changes === [] && ! $record->isDirty()) {
            return false;
        }
        $record->save();
        self::record($record, $existing ? $action : 'created', $by, $existing ? $changes : null, $note, $batch);

        return true;
    }

    /**
     * The last lines of a record's history, for the History panel. Lines that changed private notes show the notes only to people who may read them.
     *
     * @return list<array{id: int, action: string, who: string, when: string, note: ?string, changes: list<array{field: string, from: string, to: string}>, batch: ?string}>
     */
    public static function recent(Model $record, bool $canReadNotes, int $limit = 50): array
    {
        return RecordRevision::query()->with('user:id,name')
            ->where('collection', Collections::forModel($record)->key)->where('record_id', $record->getKey())
            ->orderByDesc('id')->limit($limit)->get()
            ->map(function (RecordRevision $r) use ($canReadNotes) {
                $changes = [];
                foreach ($r->changes ?? [] as $field => $pair) {
                    $private = in_array($field, self::PRIVATE_FIELDS, true) && ! $canReadNotes;
                    $changes[] = ['field' => $field, 'from' => $private ? '(private)' : self::show($pair[0] ?? null), 'to' => $private ? '(private)' : self::show($pair[1] ?? null)];
                }

                return [
                    'id' => $r->id, 'action' => $r->action, 'who' => $r->user?->name ?? 'The import', 'when' => $r->created_at?->timezone('America/Los_Angeles')->format('M j, Y g:i a') ?? '',
                    'note' => $r->note, 'changes' => $changes, 'batch' => $r->batch_id,
                ];
            })->values()->all();
    }

    /** @param  Rows<int, mixed>|array<string, mixed>  $attributes @return array<string, mixed> */
    private static function cast(Model $record, array $attributes): array
    {
        $copy = $record->replicate();
        $copy->setRawAttributes($attributes);
        $out = [];
        foreach (array_keys($attributes) as $field) {
            $out[$field] = $copy->getAttribute($field);
        }

        return $out;
    }

    private static function normal(mixed $v): string
    {
        if ($v === null || $v === '') {
            return '';
        }
        if ($v instanceof \DateTimeInterface) {
            return $v->format('Y-m-d H:i:s');
        }
        if (is_bool($v)) {
            return $v ? '1' : '0';
        }

        return is_scalar($v) ? trim((string) $v) : (string) json_encode($v);
    }

    private static function shorten(mixed $v): mixed
    {
        if ($v instanceof \DateTimeInterface) {
            return $v->format('Y-m-d');
        }
        $s = is_scalar($v) || $v === null ? $v : json_encode($v);

        return is_string($s) && mb_strlen($s) > 600 ? mb_substr($s, 0, 600).'…' : $s;
    }

    private static function show(mixed $v): string
    {
        return $v === null || $v === '' ? '(empty)' : (is_bool($v) ? ($v ? 'yes' : 'no') : (string) $v);
    }
}
