<?php

namespace App\Services\Ingestion;

use App\Models\Event;
use App\Models\EventSource;
use App\Models\Source;
use App\Models\SourceRecord;
use App\Services\Places\FeedFacts;
use App\Services\Places\PlaceAssigner;
use App\Support\ExternalUrl;
use Carbon\Carbon;
use Illuminate\Support\Str;

/**
 * Collector-agnostic create/update pass: takes a source's already-fetched, normalized
 * occurrences (the shape every collector's fetch() returns — external_id/title/description/
 * start_at/end_at/all_day/location/url/timezone) and applies the same moderation-gate,
 * override-protection, and drift-detection logic every ingestion source needs. Extracted from
 * IngestIcsSources so a second collector (Tribe Events) doesn't duplicate this — the locking/
 * staleness behavior is the one part of this pipeline that must never drift between collectors.
 */
class EventIngestor
{
    public function __construct(private PlaceAssigner $places) {}

    /**
     * @param  list<array{external_id: string, title: string, description: ?string,
     *     start_at: Carbon, end_at: ?Carbon, all_day: bool, location: ?string,
     *     url: ?string, timezone: string, raw?: string, raw_stable?: string, partial?: bool}>  $items
     *     A partial item is one a collector could read only in part (the day, not the time or place).
     * @return array{created: int, updated: int}
     */
    public function ingest(Source $source, array $items): array
    {
        $created = 0;
        $updated = 0;
        $defaultCategoryIds = $source->defaultCategories->pluck('id');
        $defaultTagIds = $source->defaultTags->pluck('id');

        foreach ($items as $item) {
            // Cleaned once here, before the record is stored, so every collector gets the same
            // treatment and the stored raw payload agrees with the event (the editor compares them).
            $item['url'] = ExternalUrl::clean($item['url'] ?? null);

            // The item as the feed sent it, kept whole beside the normalized fields. raw_stable is
            // the same without anything that changes on every download.
            $raw = isset($item['raw']) ? mb_scrub($item['raw']) : null;
            $hash = $raw !== null ? hash('sha256', $item['raw_stable'] ?? $item['raw']) : null;
            unset($item['raw'], $item['raw_stable']);

            $payload = [
                ...$item,
                'start_at' => $item['start_at']->toIso8601String(),
                'end_at' => $item['end_at']?->toIso8601String(),
            ];

            $link = EventSource::with('sourceRecord')
                ->where('source_id', $source->id)
                ->where('external_id', $item['external_id'])
                ->first();

            $partial = $item['partial'] ?? false;

            // What is stored may be fuller than a partial item, or hold what a person added, so it is
            // only marked as still listed.
            if ($partial && $link) {
                $link->update(['last_seen_at' => now()]);

                continue;
            }

            // A record is written when the item is new or has changed, not on every run (decided
            // 2026-11-25): otherwise the link keeps pointing at the record holding what the source says.
            $record = $link?->sourceRecord;

            $rawChanged = $hash !== null && $record?->content_hash !== null && $record->content_hash !== $hash;

            // What the feed said before this run, for telling its own values from a person's.
            $before = $record;
            $isNewOrChanged = ! PayloadComparison::same($record?->raw_payload, $payload)
                || ($rawChanged && ! PayloadComparison::sameFacts(
                    $source->collector_type, $record->raw_text, $record->raw_payload['location'] ?? null, $raw, $item['location'],
                ));

            if ($isNewOrChanged) {
                $record = SourceRecord::create([
                    'source_id' => $source->id,
                    'external_id' => $item['external_id'],
                    'source_url' => $item['url'] ?? $source->feed_url,
                    'record_type' => 'event',
                    'raw_payload' => $payload,
                    'raw_text' => $raw,
                    'content_hash' => $hash,
                    'observed_at' => now(),
                    'processed_at' => now(),
                    'processing_status' => 'processed',
                ]);
            } elseif ($raw !== null && $record->content_hash !== $hash) {
                // The same item with other text around it (a count the feed keeps of its categories), or a record
                // written before full records were kept: the newest text is kept in place, not as a second record.
                $record->update(['raw_text' => $raw, 'content_hash' => $hash]);
            }

            if ($link) {
                $freshValues = [
                    'title' => $item['title'],
                    'description' => $item['description'],
                    'start_at' => $item['start_at'],
                    'end_at' => $item['end_at'],
                    'all_day' => $item['all_day'],
                    'timezone' => $item['timezone'],
                    'location_name_override' => $item['location'],
                    'canonical_url' => $item['url'],
                    'organizer_id' => $source->organization_id,
                ];

                // Fields Michael has hand-edited via the event editor are locked against being
                // silently overwritten by the next scheduled re-sync — see Event::INGESTED_FIELDS.
                $event = $link->event;
                $lockedFields = $event->overridden_fields ?? [];
                $writableValues = array_diff_key($freshValues, array_flip($lockedFields));

                $driftedFields = array_values(array_filter(
                    $lockedFields,
                    fn (string $field) => array_key_exists($field, $freshValues)
                        && Event::valuesDiffer($event->getAttribute($field), $freshValues[$field]),
                ));

                $writableValues['stale_fields'] = $driftedFields ?: null;

                $event->update($writableValues);
                $link->update(['last_seen_at' => now(), 'source_record_id' => $record->id]);

                // Only when the item changed: an unchanged one is left as it is, so nothing a person
                // cleared comes back on the next run.
                if ($isNewOrChanged && $raw !== null) {
                    $this->places->apply(
                        $event,
                        FeedFacts::from($source->collector_type, $raw, $item['location']),
                        $before?->raw_text === null ? null : FeedFacts::from($source->collector_type, $before->raw_text, $before->raw_payload['location'] ?? null),
                    );
                }

                $updated++;

                continue;
            }

            // Nothing goes public until reviewed, unless this specific source has earned that
            // trust — see community/Community Events Calendar - Phase 1 Plan.md section 4.
            // A partial item is always reviewed: someone has to supply its time and place.
            $autoPublish = ! $partial && $source->autoPublishes();

            $event = Event::create([
                'title' => $item['title'],
                'slug' => Str::slug($item['title']).'-'.Str::random(6),
                'description' => $item['description'],
                'start_at' => $item['start_at'],
                'end_at' => $item['end_at'],
                'timezone' => $item['timezone'],
                'all_day' => $item['all_day'],
                'canonical_url' => $item['url'],
                'location_name_override' => $item['location'],
                'organizer_id' => $source->organization_id,
                'access_scope' => $source->access_scope,
                'status' => $autoPublish ? 'scheduled' : 'candidate',
                'editorial_status' => $autoPublish ? 'published' : 'pending_review',
            ]);

            $event->categories()->sync($defaultCategoryIds);
            $event->tags()->sync($defaultTagIds);

            if ($raw !== null) {
                $this->places->apply($event, FeedFacts::from($source->collector_type, $raw, $item['location']));
            }

            EventSource::create([
                'event_id' => $event->id,
                'source_id' => $source->id,
                'source_record_id' => $record->id,
                'external_id' => $item['external_id'],
                'source_url' => $item['url'] ?? $source->feed_url,
                'first_seen_at' => now(),
                'last_seen_at' => now(),
                'is_primary' => true,
            ]);

            $created++;
        }

        return ['created' => $created, 'updated' => $updated];
    }
}
