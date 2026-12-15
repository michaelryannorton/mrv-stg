<?php

namespace App\Support\Events;

use App\Models\Event;
use Carbon\Carbon;

/**
 * Saving a hand edit of an event, shared by the administrator's editor and an organization manager's screen. Only
 * the keys in $data are read, so a screen that offers fewer fields never touches the rest. A changed field that the
 * feed also supplies (Event::INGESTED_FIELDS) is locked, so the next feed run keeps the person's value and flags
 * the disagreement instead of overwriting it.
 */
class EventUpdater
{
    /**
     * @param  array<string, mixed>  $data  validated columns of the events table
     * @param  bool  $resolvesStale  true when the save counts as a review of any disagreement with the feed (an administrator's
     *                               full save), false when the disagreement stays flagged until it is dealt with
     * @return list<string> the fed fields this save changed
     */
    public function update(Event $event, array $data, bool $resolvesStale): array
    {
        // The datetime-local inputs submit bare wall-clock strings with no offset; attach the form's own (possibly
        // just-edited) timezone before comparing or saving (see Event::setStartAtAttribute).
        $timezone = $data['timezone'] ?? $event->timezone;
        if (array_key_exists('start_at', $data)) {
            $data['start_at'] = Carbon::parse($data['start_at'], $timezone);
        }
        if (array_key_exists('end_at', $data)) {
            $data['end_at'] = isset($data['end_at']) ? Carbon::parse($data['end_at'], $timezone) : null;
        }

        // The forms show an unknown free setting (null) as an unticked box and always send a boolean. An unticked box on
        // an event whose setting is unknown says nothing, so it is left unknown; otherwise a title-only save would turn
        // "unknown" into "not free" and the feed's free/price information would no longer fill it in.
        if (array_key_exists('is_free', $data) && $event->is_free === null && ! filter_var($data['is_free'], FILTER_VALIDATE_BOOLEAN)) {
            unset($data['is_free']);
        }

        $changed = array_values(array_filter(
            Event::INGESTED_FIELDS,
            fn (string $field) => array_key_exists($field, $data) && Event::valuesDiffer($event->getAttribute($field), $data[$field]),
        ));

        if ($changed !== []) {
            $event->protectFields($changed);
        }

        if ($resolvesStale) {
            $data['stale_fields'] = null;
        }

        $event->update($data);

        return $changed;
    }

    /**
     * Adopts the feed's current value for one locked field and lifts its lock.
     *
     * @return bool false when the feed has no value for the field
     */
    public function useFeedValue(Event $event, string $field): bool
    {
        $event->loadMissing(['eventSources.sourceRecord', 'eventSources.source']);
        $values = $this->feedValues($event);

        if (! array_key_exists($field, $values)) {
            return false;
        }

        $event->setAttribute($field, $values[$field]);
        $event->unlockField($field);
        $event->save();

        return true;
    }

    /**
     * The freshest value the feed has reported for each INGESTED_FIELDS column, read from the record attached to the
     * event's primary link (current as of the last feed run, not a live fetch). organizer_id comes from the linked
     * source itself, since ingestion never reads it from the payload.
     *
     * @return array<string, mixed>
     */
    public function feedValues(Event $event): array
    {
        $event->loadMissing(['eventSources.sourceRecord', 'eventSources.source']);
        $link = $event->eventSources->first();
        $payload = $link?->sourceRecord?->raw_payload;

        if ($payload === null) {
            return [];
        }

        $values = [];

        foreach (Event::SOURCE_PAYLOAD_KEYS as $field => $payloadKey) {
            if (array_key_exists($payloadKey, $payload)) {
                $values[$field] = $payload[$payloadKey];
            }
        }

        if ($link?->source?->organization_id !== null) {
            $values['organizer_id'] = $link->source->organization_id;
        }

        return $values;
    }
}
