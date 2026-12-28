<?php

namespace Tests\Feature\Collections;

use App\Models\Artwork;
use App\Models\HelpResource;
use App\Support\ArtDirectory;
use App\Support\Collections\Visibility;
use App\Support\FindHelp\HelpDirectory;
use App\Support\Leaders\LeaderGuides;
use Illuminate\Database\Eloquent\Model;
use Inertia\Testing\AssertableInertia as Assert;

/** The Review panel's sentence says what the public pages do, while the site is private and once it is open. */
class VisibilityTest extends CollectionTestCase
{
    private const SEEN = 'Visitors can see it.';

    private const UNSEEN = 'Visitors cannot see it.';

    private function public(Model $record): Model
    {
        $record->forceFill(['is_hidden' => false, 'review_state' => 'public'])->save();

        return $record->fresh();
    }

    private function says(Model $record, string $private, string $open): void
    {
        config(['app.invite_only' => true]);
        $this->assertSame($private, Visibility::sentence($record));
        config(['app.invite_only' => false]);
        $this->assertSame($open, Visibility::sentence($record));
    }

    public function test_a_record_that_is_not_public_is_not_seen(): void
    {
        $this->says($this->outing()->fresh(), self::UNSEEN, self::UNSEEN);
    }

    public function test_a_public_record_with_a_cleared_picture_is_seen_and_one_without_only_while_the_site_is_private(): void
    {
        $this->says($this->public($this->readyOuting()), self::SEEN, self::SEEN);
        $this->says($this->public($this->outing()),
            'It is on the page only while the site is private. Once the site is open, visitors see it when it has a picture whose rights are cleared.',
            'Visitors cannot see it until it has a picture whose rights are cleared.');
        $this->says($this->public($this->outing('On Hold', ['access' => 'hold'])), self::UNSEEN, self::UNSEEN);
    }

    public function test_a_draft_guide_and_an_unconfirmed_listing_agree_with_their_pages(): void
    {
        $guides = app(LeaderGuides::class);
        $draft = $this->public($this->guide());
        $this->says($draft,
            'It is on the page only while the site is private. Once the site is open, visitors see it when an editor has reviewed it.',
            'Visitors cannot see it until an editor has reviewed it.');
        $this->assertFalse($guides->shows($draft));
        $this->says($this->public($this->guide('Reviewed', ['status' => 'ready'])), self::SEEN, self::SEEN);

        $help = app(HelpDirectory::class);
        $pending = $this->public($this->help());
        $this->says($pending,
            'It is on the page only while the site is private. Once the site is open, visitors see it when it has been confirmed with the provider.',
            'Visitors cannot see it until it has been confirmed with the provider.');
        $this->assertFalse($help->shows($pending));
        $this->says($this->public($this->help('Closed', ['status' => 'closed'])), self::UNSEEN, self::UNSEEN);
        $this->assertFalse($help->shows(HelpResource::where('name', 'Closed')->sole()));
    }

    public function test_a_withheld_artwork_names_each_thing_it_needs(): void
    {
        $work = Artwork::create(['code' => 'T1', 'title' => 'A Mural', 'type' => 'Mural', 'town' => 'Barstow', 'is_withheld' => true]);
        $this->says($this->public($work),
            'It is on the page only while the site is private. Once the site is open, visitors see it when it is no longer withheld and it has a picture whose rights are cleared.',
            'Visitors cannot see it until it is no longer withheld and it has a picture whose rights are cleared.');
        $this->assertFalse(app(ArtDirectory::class)->isPrivate());
    }

    public function test_the_edit_screens_send_the_sentence(): void
    {
        config(['app.invite_only' => true]);
        $this->actingAs($this->person('administrator'));
        $guide = $this->public($this->guide());

        $this->get(route('lead.manage.edit', $guide->id))->assertInertia(fn (Assert $page) => $page->where('guide.visibility', Visibility::sentence($guide)));
        $outing = $this->public($this->readyOuting());
        $this->get(route('outdoors.manage.edit', $outing->id))->assertInertia(fn (Assert $page) => $page->where('outing.visibility', self::SEEN));
    }
}
