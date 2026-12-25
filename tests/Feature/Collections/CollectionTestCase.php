<?php

namespace Tests\Feature\Collections;

use App\Models\Gallery;
use App\Models\HelpResource;
use App\Models\LeaderGuide;
use App\Models\Media;
use App\Models\Outing;
use App\Models\PlacePicture;
use App\Models\User;
use App\Support\Collections\CollectionGrants;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Shared helpers for the review workflow tests: people with each access, and one record of each collection. */
abstract class CollectionTestCase extends TestCase
{
    use RefreshDatabase;

    protected function person(string $role): User
    {
        Role::findOrCreate($role, 'web');
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    /** A member with exactly these collections ticked. @param list<string> $keys */
    protected function collectionEditor(array $keys): User
    {
        $user = User::factory()->create();
        $user->assignRole('resident');
        CollectionGrants::sync($user, $keys, null);

        return $user->fresh();
    }

    /** A picture ticked for the page and Cleared, on an Outdoors, Galleries or Markets record. */
    protected function shownPicture(Model $record, array $extra = []): PlacePicture
    {
        $media = Media::create(['key' => 'k'.fake()->unique()->numberBetween(1, 999999), 'original_name' => 'a.jpg', 'width' => 10, 'height' => 10, 'widths' => [480], 'bytes' => 1]);

        return $record->pictures()->create([
            'media_id' => $media->id, 'kind' => PlacePicture::defaultKind($record->getMorphClass()), 'alt' => 'a', 'creator' => 'Pat', 'license' => 'CC BY 4.0',
            'source_url' => 'https://commons.example/a', 'approved' => true, 'is_main' => true, 'rights_status' => 'cleared', 'rights_basis' => 'open_license', ...$extra,
        ]);
    }

    protected function outing(string $name = 'Mojave Narrows', array $extra = []): Outing
    {
        return Outing::create([
            'source_id' => 'T'.str_pad((string) (Outing::count() + 1), 4, '0', STR_PAD_LEFT), 'slug' => str($name)->slug()->toString(), 'name' => $name,
            'locality' => 'Victorville', 'region' => 'Victor Valley', 'reach' => 'local', 'kind' => 'Park', 'activities' => ['Walk'],
            'access' => 'listed', 'research_note' => 'A note.', ...$extra,
        ]);
    }

    /** An Outdoors record that meets every rule for being marked Complete. */
    protected function readyOuting(string $name = 'Ready Park'): Outing
    {
        $outing = $this->outing($name, [
            'summary' => 'A park with a lake.', 'confirmed_on' => '2026-12-01', 'confirmed_method' => 'page',
            'sources' => [['label' => 'County', 'url' => 'https://example.org/park']],
        ]);
        $this->shownPicture($outing);

        return $outing;
    }

    protected function gallery(string $name = 'HeyThere Projects', array $extra = []): Gallery
    {
        return Gallery::create([
            'source_id' => 'G'.str_pad((string) (Gallery::count() + 1), 4, '0', STR_PAD_LEFT), 'slug' => str($name)->slug()->toString(), 'name' => $name,
            'city' => 'Joshua Tree', 'area' => 'Morongo Basin', 'kind' => 'gallery', 'state' => 'gallery_candidate', 'visit' => 'posted', ...$extra,
        ]);
    }

    protected function guide(string $title = 'Start small', array $extra = []): LeaderGuide
    {
        return LeaderGuide::create([
            'slug' => str($title)->slug()->toString(), 'title' => $title, 'summary' => 'A summary.', 'stage' => 'start', 'position' => 1, 'tool' => '',
            'body' => "## Start\n\nAsk one person.", 'status' => 'draft', ...$extra,
        ]);
    }

    protected function help(string $name = 'Food Pantry', array $extra = []): HelpResource
    {
        return HelpResource::create([
            'source_id' => 'H'.str_pad((string) (HelpResource::count() + 1), 4, '0', STR_PAD_LEFT), 'slug' => str($name)->slug()->toString(), 'name' => $name,
            'scope' => 'local', 'type' => 'pantry', 'description' => 'Food.', 'categories' => ['FOOD'], 'areas' => ['hesperia'], 'phone' => '760-555-0100',
            'status' => 'pending', 'queue_rank' => 100, ...$extra,
        ]);
    }
}
