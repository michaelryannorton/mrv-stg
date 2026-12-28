<?php

namespace App\Support\Account;

use App\Models\ContentHold;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * What the site holds about one person, for them to download. It has what they wrote and did, and what was decided
 * about them; other people's names, addresses and words are left out.
 *
 * A table that points at a user belongs in SECTIONS or in LEFT_OUT. PersonalDataTest fails for one that is in neither.
 */
class PersonalData
{
    /** heading => [table, the column that holds this person, the columns they are given] */
    private const SECTIONS = [
        'account' => ['users', 'id', ['name', 'email', 'email_verified_at', 'pending_email', 'invited_at', 'invitation_accepted_at', 'deletion_requested_at', 'suspended_at', 'created_at']],
        'profile' => ['user_profiles', 'user_id', ['bio', 'city', 'event_email', 'quiet_from', 'quiet_until', 'email_digest', 'staff_email_off', 'calendar_on', 'created_at', 'updated_at']],
        'terms_accepted' => ['terms_acceptances', 'user_id', ['version', 'adult_confirmed_at', 'accepted_at']],
        'group_memberships' => ['group_memberships', 'user_id', ['community_group_id', 'role', 'title', 'nickname', 'introduction', 'member_tag', 'status', 'joined_at', 'ended_at', 'event_email', 'announcement_email', 'new_event_email', 'reply_email', 'posting_paused_until', 'named_publicly']],
        'event_answers' => ['event_responses', 'user_id', ['event_id', 'answer', 'hide_name', 'guests', 'answers', 'admission', 'guest_admissions', 'guest_answers', 'waitlisted_at', 'offered_at', 'offer_expires_at', 'approved_at', 'refused_at', 'created_at', 'updated_at']],
        'waivers_accepted' => ['event_waiver_acceptances', 'user_id', ['event_id', 'name', 'version', 'body', 'accepted_at']],
        'saved_events' => ['saved_events', 'user_id', ['event_id', 'created_at']],
        'check_ins' => ['event_checkins', 'user_id', ['event_id', 'created_at']],
        'guest_check_ins' => ['event_guest_checkins', 'user_id', ['event_id', 'position', 'created_at']],
        'online_events_opened' => ['event_joins', 'user_id', ['event_id', 'created_at']],
        'hosting' => ['event_hosts', 'user_id', ['event_id', 'role', 'status', 'created_at']],
        'event_invitations' => ['event_invites', 'user_id', ['event_id', 'created_at']],
        'events_created' => ['events', 'created_by_user_id', ['community_group_id', 'title', 'description', 'start_at', 'status', 'created_at']],
        'repeating_events_created' => ['group_event_series', 'created_by', ['community_group_id', 'frequency', 'anchor_date', 'created_at']],
        'event_templates_created' => ['group_event_templates', 'created_by', ['community_group_id', 'name', 'created_at']],
        'messages_sent' => ['group_messages', 'author_id', ['community_group_id', 'event_id', 'subject', 'body', 'created_at', 'cancelled_at', 'removed_at']],
        'topics' => ['group_topics', 'author_id', ['community_group_id', 'event_id', 'title', 'body', 'created_at', 'removed_at']],
        'scheduled_topics' => ['group_topic_schedules', 'author_id', ['community_group_id', 'title', 'body', 'tag', 'frequency', 'next_at', 'ends_on', 'active', 'created_at']],
        'replies' => ['group_replies', 'author_id', ['group_topic_id', 'body', 'created_at', 'removed_at']],
        'reactions' => ['group_reactions', 'user_id', ['group_topic_id', 'group_reply_id', 'kind', 'created_at']],
        'poll_votes' => ['group_poll_votes', 'user_id', ['group_poll_option_id', 'created_at']],
        'photos_added' => ['group_photos', 'author_id', ['community_group_id', 'event_id', 'caption', 'created_at', 'removed_at', 'public_consent_at', 'public_at', 'public_note']],
        'photos_put_on_a_public_page' => ['group_photos', 'public_by', ['community_group_id', 'public_at', 'public_note']],
        'files_added' => ['group_files', 'uploaded_by', ['community_group_id', 'name', 'bytes', 'created_at']],
        'guides_edited' => ['group_guides', 'updated_by', ['community_group_id', 'title', 'updated_at']],
        'event_feedback' => ['event_feedback', 'user_id', ['event_id', 'rating', 'comment', 'anonymous', 'created_at', 'removed_at']],
        'questions_sent' => ['group_questions', 'user_id', ['community_group_id', 'event_id', 'body', 'reply', 'replied_at', 'created_at']],
        'questions_answered' => ['group_questions', 'replied_by', ['community_group_id', 'reply', 'replied_at']],
        'reports_sent' => ['reports', 'reporter_id', ['community_group_id', 'category', 'description', 'wants_contact', 'status', 'created_at']],
        'appeals' => ['group_appeals', 'user_id', ['community_group_id', 'body', 'status', 'note', 'created_at', 'decided_at']],
        'conversations_you_opened' => ['group_topic_reads', 'user_id', ['group_topic_id', 'read_at']],
        'decisions_about_you' => ['moderation_log', 'target_user_id', ['community_group_id', 'action', 'created_at']],
        'people_you_blocked' => ['user_blocks', 'blocker_id', ['blocked_id', 'created_at']],
        'invitations_to_you' => ['group_invitations', 'email', ['community_group_id', 'role', 'created_at', 'expires_at']],
        'invitations_you_made' => ['group_invitations', 'issued_by', ['community_group_id', 'kind', 'role', 'uses', 'created_at', 'expires_at']],
        'lists_you_downloaded' => ['group_export_logs', 'user_id', ['community_group_id', 'event_id', 'kind', 'rows', 'created_at']],
        'events_you_suggested' => ['public_submissions', 'email', ['submission_type', 'name', 'source_url', 'submitted_data', 'status', 'created_at']],
        'curator_profile' => ['curator_profiles', 'user_id', ['display_name', 'blurb', 'is_public']],
        'market_assignments' => ['market_assignments', 'user_id', ['market_id', 'status', 'started_at', 'ended_at']],
        'organization_assignments' => ['organization_assignments', 'user_id', ['organization_id', 'status', 'started_at', 'ended_at']],
        'event_edits_for_an_organization' => ['event_edit_log', 'user_id', ['event_id', 'organization_id', 'action', 'changed_fields', 'created_at']],
        'curator_assignments' => ['curator_assignments', 'user_id', ['channel_id', 'role', 'status', 'started_at', 'ended_at']],
        'channel_picks' => ['event_channels', 'added_by_user_id', ['channel_id', 'event_id', 'created_at']],
        'artist_page' => ['artists', 'user_id', ['name', 'role', 'based_in', 'website', 'links', 'bio']],
        'artist_changes' => ['artist_changes', 'user_id', ['changes', 'status', 'note', 'created_at']],
        'art_shows_sent' => ['art_shows', 'sent_by', ['title', 'venue', 'town', 'starts_on', 'ends_on', 'details', 'url', 'status', 'created_at']],
        'reminders_to_confirm_details' => ['detail_reminders', 'user_id', ['subject_type', 'subject_id', 'sent_at', 'confirmed_at']],
        'signed_in_devices' => ['sessions', 'user_id', ['ip_address', 'user_agent', 'last_activity']],
    ];

    /** table.column => why it is not in the file. */
    public const LEFT_OUT = [
        'image_declarations.user_id' => 'the site’s own record that the person declared an image was not made with AI tools',
        'art_pictures.added_by' => 'the site’s own content',
        'art_pictures.rights_checked_by' => 'the site’s own record of who cleared a picture',
        'art_pictures.rights_given_by' => 'the site’s own record that the artist confirmed they may share the photo',
        'art_shows.added_by' => 'the site’s own content',
        'artist_changes.reviewed_by' => 'work done on another person’s item',
        'artworks.commissioned_by' => 'not an account',
        'artworks.hosted_by' => 'not an account',
        'artworks.funded_by' => 'not an account',
        'community_groups.created_by' => 'the group’s own record',
        'community_groups.closing_by' => 'the group’s own record, of who set its closing day',
        'galleries.published_by' => 'the site’s own content record of who made it Public',
        'galleries.checked_by' => 'work done on the site’s own content',
        'help_resources.published_by' => 'the site’s own content record of who made it Public',
        'help_resources.checked_by' => 'work done on the site’s own content',
        'leader_guides.published_by' => 'the site’s own content record of who made it Public',
        'leader_guides.checked_by' => 'work done on the site’s own content',
        'outings.published_by' => 'the site’s own content record of who made it Public',
        'outings.checked_by' => 'work done on the site’s own content',
        'listings.published_by' => 'the site’s own content record of who made it Public',
        'listings.checked_by' => 'work done on the site’s own content',
        'markets.published_by' => 'the site’s own content record of who made it Public',
        'markets.checked_by' => 'work done on the site’s own content',
        'artworks.published_by' => 'the site’s own content record of who made it Public',
        'artworks.checked_by' => 'work done on the site’s own content',
        'artworks.updated_by' => 'the site’s own content',
        'galleries.confirmed_by' => 'work done on the site’s own content',
        'outings.confirmed_by' => 'work done on the site’s own content',
        'data_export_logs.user_id' => 'the site’s own record of which administrator downloaded a collection',
        'record_revisions.user_id' => 'the site’s own history of changes to its records, made by staff',
        'event_attendance_marks.user_id' => 'administrators’ record of who came, which the person is not shown (decision of 2026-12-22)',
        'event_attendance_notes.noted_by' => 'another person’s note',
        'event_checkins.checked_by' => 'another person’s check-in',
        'event_guest_checkins.checked_by' => 'another person’s check-in',
        'event_guests.added_by' => 'the event’s own list of guests a leader named, who are not account holders',
        'event_guests.checked_by' => 'the event’s own list of guests a leader named, who are not account holders',
        'posting_limit_hits.user_id' => 'the site’s own note that a person was asked to wait before posting again',
        'content_holds.reviewed_by' => 'work done on another person’s post',
        'safety_log.actor_id' => 'the site’s own history of who reviewed held posts and changed the safety settings',
        'event_hosts.invited_by' => 'another person’s request',
        'event_invites.invited_by' => 'another person’s invitation',
        'group_appeals.decided_by' => 'another person’s appeal',
        'group_applications.user_id' => 'the site’s own record of requests to join',
        'group_applications.decided_by_user_id' => 'the site’s own record of requests to join',
        'group_application_events.user_id' => 'the site’s own record of requests to join',
        'group_application_events.actor_user_id' => 'the site’s own record of requests to join',
        'group_notices.user_id' => 'the queue of messages to send',
        'group_signups.email' => 'held for hours, until an address is confirmed',
        'holiday_submissions.reviewed_by' => 'work done on another person’s item',
        'invitation_tokens.email' => 'a one-time sign-up code',
        'organization_assignments.assigned_by_user_id' => 'another person’s assignment',
        'market_assignments.assigned_by_user_id' => 'another person’s assignment',
        'listings.email' => 'a museum’s published contact',
        'listings.updated_by' => 'the site’s own content',
        'galleries.email' => 'a gallery’s published contact, from the research; not a site account’s',
        'galleries.updated_by' => 'the site’s own content',
        'help_resources.email' => 'a provider’s published contact, from the research; not a site account’s',
        'help_reports.handled_by' => 'the editor who handled a visitor’s note',
        'help_resources.updated_by' => 'the site’s own content',
        'help_resources.confirmed_by' => 'the editor who confirmed a listing with the provider',
        'leader_guides.updated_by' => 'the site’s own content',
        'leader_guides.reviewed_by' => 'the editor who reviewed a guide',
        'outings.updated_by' => 'the site’s own content',
        'listing_pictures.added_by' => 'the site’s own content',
        'listing_pictures.rights_checked_by' => 'the site’s own record of who cleared a picture',
        'place_pictures.added_by' => 'the site’s own content',
        'place_pictures.rights_checked_by' => 'the site’s own record of who cleared a picture',
        'place_pictures.rights_given_by' => 'the site’s own record that a market manager confirmed they may share the photo',
        'markets.email' => 'a market’s published contact',
        'markets.updated_by' => 'the site’s own content',
        'media.uploaded_by' => 'the site’s own content',
        'moderation_log.actor_id' => 'the record of other people’s cases',
        'organizations.email' => 'an organization’s published contact',
        'page_versions.created_by' => 'the site’s own content',
        'page_versions.updated_by' => 'the site’s own content',
        'page_versions.published_by' => 'the site’s own content',
        'pages.created_by' => 'the site’s own content',
        'password_reset_tokens.email' => 'a one-time reset code',
        'public_submissions.reviewed_by' => 'work done on another person’s item',
        'reports.subject_user_id' => 'a report about a person could show who sent it',
        'site_settings.updated_by' => 'the site’s own content',
        'email_wordings.updated_by' => 'the site’s own content',
        'email_wordings.published_by' => 'the site’s own content',
        'users.invited_by_user_id' => 'names another person',
        'users.suspended_by' => 'names another person',
    ];

    /** Columns that hold JSON. */
    private const JSON = ['guests', 'answers', 'submitted_data', 'links', 'changes'];

    /** @return list<string> "table.column" for everything the file is filled from */
    public static function covered(): array
    {
        return [...array_values(array_map(fn (array $section) => "{$section[0]}.{$section[1]}", self::SECTIONS)), 'users.email'];
    }

    /** @return array<string, mixed> */
    public static function for(User $user): array
    {
        $data = [
            'about_this_file' => 'What Mojave River Valley holds about your account, made '.now('America/Los_Angeles')->toDayDateTimeString().' Pacific time. Times in it are the server’s. Other people’s details are not in it. Pictures and files you added are on the site and are not copied here.',
            'roles' => $user->getRoleNames()->all(),
        ];
        $names = [];
        // What the person last wrote in an introduction, also where the site holds it for review: they are shown it, so they get it.
        $waiting = ContentHold::where('person_id', $user->id)->whereIn('kind', ContentHold::FIELDS)->whereIn('status', [ContentHold::PENDING, ContentHold::REJECTED])->get();
        foreach (self::SECTIONS as $heading => [$table, $column, $columns]) {
            $data[$heading] = DB::table($table)->where($column, $column === 'email' ? $user->email : $user->id)->get($columns)
                ->map(function (object $row) use (&$names, $heading, $waiting) {
                    $row = (array) $row;
                    if ($heading === 'profile' && ($text = $waiting->firstWhere('kind', 'bio')?->snapshot) !== null) {
                        $row['bio'] = $text;
                    }
                    if ($heading === 'group_memberships' && ($text = $waiting->where('kind', 'intro')->firstWhere('community_group_id', $row['community_group_id'] ?? null)?->snapshot) !== null) {
                        $row['introduction'] = $text;
                    }

                    return self::row($row, $names);
                })->all();
        }

        return $data;
    }

    /**
     * Numbers that point at other records become what a person would recognize.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private static function row(array $row, array &$names): array
    {
        $name = function (string $table, string $column, mixed $id) use (&$names) {
            return $id === null ? null : ($names["{$table}.{$id}"] ??= DB::table($table)->where('id', $id)->value($column));
        };
        foreach ([
            'community_group_id' => ['group', 'community_groups', 'name'],
            'event_id' => ['event', 'events', 'title'],
            'group_topic_id' => ['topic', 'group_topics', 'title'],
            'group_poll_option_id' => ['choice', 'group_poll_options', 'label'],
            'channel_id' => ['channel', 'channels', 'name'],
            'blocked_id' => ['person', 'users', 'name'],
        ] as $key => [$as, $table, $column]) {
            if (array_key_exists($key, $row)) {
                $row = [$as => $name($table, $column, $row[$key])] + $row;
                unset($row[$key]);
            }
        }
        unset($row['group_reply_id']);
        foreach (self::JSON as $key) {
            if (isset($row[$key]) && is_string($row[$key])) {
                $row[$key] = json_decode($row[$key], true) ?? $row[$key];
            }
        }
        if (isset($row['last_activity'])) {
            $row['last_activity'] = date('Y-m-d H:i:s', (int) $row['last_activity']);
        }

        return $row;
    }
}
