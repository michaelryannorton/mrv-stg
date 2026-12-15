<?php

namespace App\Support\Events;

/**
 * What the event forms call each column. The editors' history and the validation messages use these names, so a
 * person reads "Short description" and "end time" instead of `short_description` and "end at".
 */
class EventFieldLabels
{
    /** The label beside the field on the form. */
    private const LABELS = [
        'title' => 'Title',
        'short_description' => 'Short description',
        'description' => 'Description',
        'start_at' => 'Starts',
        'end_at' => 'Ends',
        'timezone' => 'Time zone',
        'all_day' => 'All-day event',
        'venue_id' => 'Place',
        'organizer_id' => 'Organizer',
        'location_name_override' => 'Place name of your own',
        'address_override' => 'Address',
        'canonical_url' => 'Event link',
        'ticket_url' => 'Ticket link',
        'price_min' => 'Lowest price',
        'price_max' => 'Highest price',
        'currency' => 'Currency',
        'is_free' => 'Free',
        'age_restriction' => 'Age limit',
        'accessibility_notes' => 'Accessibility notes',
        'editorial_status' => 'Status',
    ];

    /** The administrators' form uses two other words. */
    private const ADMIN = ['timezone' => 'Timezone', 'venue_id' => 'Venue'];

    /**
     * A history entry's changed fields as labels. The stored value is a list of column names or, for a status change,
     * a map keyed by column name.
     *
     * @param  array<int|string, mixed>  $fields
     * @return list<string>
     */
    public static function names(array $fields, bool $admin = false): array
    {
        $columns = array_is_list($fields) ? $fields : array_keys($fields);

        return array_values(array_map(fn ($column) => self::label((string) $column, $admin), $columns));
    }

    public static function label(string $column, bool $admin = false): string
    {
        return ($admin ? self::ADMIN[$column] ?? null : null) ?? self::LABELS[$column] ?? $column;
    }

    /**
     * Names for validation messages: "The end time field must be…". Lower case, as Laravel writes its own.
     *
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        $names = array_map('mb_strtolower', self::LABELS);

        return [...$names, 'start_at' => 'start time', 'end_at' => 'end time', 'is_free' => 'free setting'];
    }
}
