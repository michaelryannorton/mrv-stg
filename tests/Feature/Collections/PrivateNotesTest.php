<?php

namespace Tests\Feature\Collections;

use App\Support\Collections\CollectionAccess;
use App\Support\Collections\Revisions;

/** Private notes are written for staff of one collection and never reach a visitor, a person without access, or a public page. */
class PrivateNotesTest extends CollectionTestCase
{
    private const SENTINEL = 'SENTINEL-PRIVATE-NOTE-7731';

    public function test_no_public_page_or_its_data_carries_a_private_note(): void
    {
        config(['app.invite_only' => false]);
        $this->shownPicture($this->outing('Open Park', ['summary' => 'Words.', 'internal_notes' => self::SENTINEL, 'is_hidden' => false]));
        $this->shownPicture($this->gallery('Open Gallery', ['summary' => 'Words.', 'internal_notes' => self::SENTINEL, 'is_hidden' => false]));
        $this->guide('Open Guide', ['status' => 'ready', 'reviewed_on' => '2026-12-01', 'internal_notes' => self::SENTINEL, 'is_hidden' => false]);
        $this->help('Open Help', ['status' => 'ready', 'confirmed_on' => '2026-12-01', 'confirmed_method' => 'phone', 'internal_notes' => self::SENTINEL, 'is_hidden' => false]);

        foreach (['/outdoors', '/outdoors/open-park', '/galleries', '/galleries/open-gallery', '/lead-a-group', '/lead-a-group/open-guide', '/find-help', '/find-help/open-help'] as $address) {
            $response = $this->get($address)->assertOk();
            $this->assertStringNotContainsString(self::SENTINEL, (string) $response->getContent(), $address);
        }
    }

    public function test_the_notes_box_says_who_can_read_it_and_counts_them_from_the_real_rules(): void
    {
        $this->person('administrator');
        $this->collectionEditor(['outdoors']);
        $this->collectionEditor(['galleries']);
        $this->person('editor');

        $audience = CollectionAccess::notesAudience('outdoors');

        $this->assertSame(3, $audience['count']);
        $this->assertSame('Private. Visible to administrators and to editors of Outdoors (3 people). Never shown to visitors.', $audience['text']);
        $this->assertCount(3, $audience['names']);
    }

    public function test_the_edit_screen_sends_the_notes_and_the_line_to_people_who_may_read_them(): void
    {
        $o = $this->outing('Noted', ['internal_notes' => self::SENTINEL]);
        $editor = $this->collectionEditor(['outdoors']);

        $this->actingAs($editor)->get("/manage/outdoors/{$o->id}")->assertInertia(fn ($p) => $p->where('values.internal_notes', self::SENTINEL)
            ->where('review.notes.text', fn ($t) => str_contains($t, 'Never shown to visitors')));
        $other = $this->collectionEditor(['galleries']);
        $this->actingAs($other)->get("/manage/outdoors/{$o->id}")->assertForbidden();
    }

    public function test_the_history_hides_what_a_private_note_said_from_a_person_who_may_not_read_notes(): void
    {
        $o = $this->outing('Noted');
        Revisions::save($o, ['internal_notes' => self::SENTINEL], $this->person('editor'));

        $seen = json_encode(Revisions::recent($o, false));
        $this->assertStringNotContainsString(self::SENTINEL, (string) $seen);
        $this->assertStringContainsString('(private)', (string) $seen);
        $this->assertStringContainsString(self::SENTINEL, (string) json_encode(Revisions::recent($o, true)));
    }
}
