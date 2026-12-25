<?php

namespace Tests\Feature\Groups;

use App\Models\CommunityGroup;
use App\Models\GroupPhoto;
use App\Models\Report;
use App\Models\User;
use App\Support\Groups\Invitations;
use App\Support\Groups\PublicPhotos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class GroupPublicPhotoTest extends TestCase
{
    use RefreshDatabase;

    private CommunityGroup $group;

    private User $owner;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['administrator', 'resident'] as $role) {
            Role::findOrCreate($role);
        }
        config(['app.invite_only' => false, 'groups.enabled' => true]);
        Storage::fake('local');
        $this->group = CommunityGroup::create(['name' => 'Walkers', 'slug' => 'walkers', 'status' => 'active']);
        $this->owner = $this->person('owner');
        $this->member = $this->person('member');
    }

    private function person(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole('resident');
        Invitations::recordTerms($user);
        $this->group->appoint($user, $role);

        return $user;
    }

    private function add(bool $public): GroupPhoto
    {
        $this->actingAs($this->member)->post('/groups/walkers/photos', [
            'no_ai' => true, 'picture' => UploadedFile::fake()->image('walk.jpg', 800, 600),
            'caption' => 'Pat at the trailhead',
            'consent' => true,
            'public' => $public,
        ])->assertSessionHasNoErrors();

        return GroupPhoto::latest('id')->firstOrFail();
    }

    private function show(GroupPhoto $photo, User $as, ?string $description = 'A dirt trail at dawn')
    {
        return $this->actingAs($as)->post("/groups/walkers/photos/{$photo->uuid}/public", ['description' => $description]);
    }

    private function visitorPhotos(): array
    {
        auth()->logout();

        return PublicPhotos::of($this->group->fresh());
    }

    private function image(GroupPhoto $photo): string
    {
        return "/groups/walkers/public-photos/{$photo->uuid}/small";
    }

    public function test_only_a_consented_photo_picked_by_a_leader_reaches_the_public_page(): void
    {
        $private = $this->add(public: false);
        $photo = $this->add(public: true);

        $this->show($private, $this->owner)->assertForbidden();
        $this->show($photo, $this->member)->assertForbidden();
        $this->assertSame([], $this->visitorPhotos());
        $this->get($this->image($photo))->assertNotFound();

        $this->show($photo, $this->owner)->assertSessionHas('success');

        $this->assertSame(['A dirt trail at dawn'], array_column($this->visitorPhotos(), 'description'));
        $this->get($this->image($photo))->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->get($this->image($private))->assertNotFound();
        $this->get('/groups/walkers')->assertOk()->assertSee('A dirt trail at dawn')->assertDontSee('Pat at the trailhead');
    }

    public function test_it_comes_off_when_taken_off_reported_removed_or_the_group_stops_being_public(): void
    {
        $photo = $this->add(public: true);
        $this->show($photo, $this->owner);

        $this->group->update(['visibility' => 'listed']);
        auth()->logout();
        $this->get($this->image($photo))->assertNotFound();
        $this->group->update(['visibility' => 'public']);

        $report = Report::create([
            'community_group_id' => $this->group->id, 'group_photo_id' => $photo->id, 'reporter_id' => $this->owner->id,
            'category' => 'photo_of_me', 'status' => 'open', 'admin_only' => false, 'snapshot' => [], 'subject_type' => 'member', 'subject_id' => $this->member->id,
        ]);
        $this->assertSame([], $this->visitorPhotos());
        $report->update(['status' => 'dismissed']);
        $this->assertCount(1, $this->visitorPhotos());

        // The person who added it takes their agreement back.
        $this->actingAs($this->member)->delete("/groups/walkers/photos/{$photo->uuid}/public")->assertSessionHas('success');
        $this->assertSame([], $this->visitorPhotos());

        $this->show($photo, $this->owner);
        $photo->fresh()->update(['removed_at' => now()]);
        $photo->fresh()->update(['removed_at' => null]);
        $this->assertSame([], $this->visitorPhotos(), 'A restored photo waits to be picked again.');
    }

    public function test_the_page_takes_only_so_many_and_says_so_without_the_number(): void
    {
        foreach (range(1, PublicPhotos::MOST) as $i) {
            $this->show($this->add(public: true), $this->owner)->assertSessionHas('success');
        }
        $this->show($this->add(public: true), $this->owner)->assertSessionHas('error');

        $this->assertDoesNotMatchRegularExpression('/\d/', session('error'));
        $this->assertCount(PublicPhotos::MOST, $this->visitorPhotos());
    }
}
