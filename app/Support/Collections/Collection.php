<?php

namespace App\Support\Collections;

use Closure;
use Illuminate\Database\Eloquent\Model;

/** One curated collection: its key, its model and the rules that decide whether a record may be marked Complete. */
final class Collection
{
    /**
     * @param  class-string<Model>  $model
     * @param  Closure(Model): list<string>  $unmet  what is still missing before the record may be marked Complete
     * @param  Closure(Model): list<string>  $blockers  what keeps the record from being made Public
     */
    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly string $model,
        public readonly string $manageRoute,
        private readonly Closure $unmet,
        private readonly Closure $blockers,
        public readonly string $recordName = 'name',
    ) {}

    /** @return list<string> */
    public function unmet(Model $record): array
    {
        return ($this->unmet)($record);
    }

    /** What keeps a record from ever being Public (a place on hold, a provider on hold). @return list<string> */
    public function blockers(Model $record): array
    {
        return ($this->blockers)($record);
    }

    public function editPermission(): string
    {
        return "collection.{$this->key}.edit";
    }

    public function publishPermission(): string
    {
        return "collection.{$this->key}.publish";
    }

    public function table(): string
    {
        return (new $this->model)->getTable();
    }
}
