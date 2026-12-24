<?php

namespace App\Support\Collections;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Bring existing records up to date from a new version of the research file, without undoing anyone's work. An import writes a snapshot of the
 * values it stored; a field is changed here only while the record still holds the snapshot's value (nobody has edited it). A field an editor
 * has changed is listed as a conflict and left alone. A record imported before snapshots existed is only filled where a field is empty.
 */
final class FileUpdate
{
    /** Never rewritten by an update: identity, the tree, and the review bookkeeping. */
    private const SKIP = ['source_id', 'slug', 'parent_id', 'is_hidden', 'review_state', 'research_shown', 'import_snapshot', 'status', 'needs_check', 'checked_on'];

    /**
     * @param  list<array<string, mixed>>  $rows  the file's rows
     * @param  callable(array<string, mixed>): array<string, mixed>  $recordFor  a row as the columns the import would write
     * @return array{updated: list<array{id: string, fields: list<string>}>, conflicts: list<array{id: string, field: string, file: string, ours: string}>, missing: list<string>, same: int}
     */
    public static function run(string $collection, array $rows, callable $recordFor, string $keyField, bool $apply, ?User $by = null): array
    {
        $model = Collections::get($collection)->model;
        $report = ['updated' => [], 'conflicts' => [], 'missing' => [], 'same' => 0];
        $batch = Review::batch();

        $work = function () use ($model, $rows, $recordFor, $keyField, $apply, $by, $batch, &$report) {
            foreach ($rows as $row) {
                $key = (string) $row[$keyField];
                /** @var Model|null $record */
                $record = $model::query()->where($keyField, $key)->first();
                if ($record === null) {
                    $report['missing'][] = $key;

                    continue;
                }
                $want = array_diff_key($recordFor($row), array_flip(self::SKIP));
                $snapshot = $record->import_snapshot;
                $changes = [];
                $newSnapshot = $snapshot ?? [];
                foreach ($want as $field => $value) {
                    $current = $record->getAttribute($field);
                    // A field the file leaves empty never blanks what the record holds.
                    if (self::empty($value) && ! self::empty($current)) {
                        continue;
                    }
                    if (self::same($current, $value)) {
                        $newSnapshot[$field] = $value;

                        continue;
                    }
                    $untouched = $snapshot !== null
                        ? array_key_exists($field, $snapshot) && self::same($snapshot[$field], $current)
                        : self::empty($current);
                    if ($untouched) {
                        $changes[$field] = $value;
                        $newSnapshot[$field] = $value;
                    } else {
                        $report['conflicts'][] = ['id' => $key, 'field' => $field, 'file' => self::show($value), 'ours' => self::show($current)];
                    }
                }
                if ($changes === []) {
                    $report['same']++;
                    if ($apply && $snapshot !== $newSnapshot) {
                        $record->forceFill(['import_snapshot' => $newSnapshot])->saveQuietly();
                    }

                    continue;
                }
                $report['updated'][] = ['id' => $key, 'fields' => array_keys($changes)];
                if ($apply) {
                    Revisions::save($record, [...$changes, 'import_snapshot' => $newSnapshot], $by, 'file_update', 'Updated from the research file', $batch);
                }
            }
        };
        $apply ? DB::transaction($work) : $work();

        return $report;
    }

    private static function same(mixed $a, mixed $b): bool
    {
        return self::norm($a) === self::norm($b);
    }

    private static function empty(mixed $v): bool
    {
        return $v === null || $v === '' || $v === [];
    }

    private static function norm(mixed $v): string
    {
        if (self::empty($v)) {
            return '';
        }
        if ($v instanceof \DateTimeInterface) {
            return $v->format('Y-m-d');
        }

        return is_scalar($v) ? trim((string) $v) : (string) json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private static function show(mixed $v): string
    {
        $s = self::norm($v);

        return mb_strlen($s) > 120 ? mb_substr($s, 0, 120).'…' : $s;
    }
}
