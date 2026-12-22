<?php

namespace App\Console\Commands;

use App\Models\Category;
use App\Models\CommunityGroup;
use App\Models\User;
use App\Support\ExternalUrl;
use App\Support\Groups\GroupPictures;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Loads groups from a folder holding groups.json and its pictures, for building and checking the pages. A group
 * already present (same address) is left as it is, so changes made on screen are kept. An entry may also give a
 * summary, rules, who it is for, a cost, experience and access note, languages, and a status of draft (the default is active).
 */
class ImportSeedGroups extends Command
{
    protected $signature = 'groups:import-seed {directory : folder with groups.json}
        {--owner-id= : account to make the owner of each group}
        {--sample-members : add made-up members, on a local copy only}';

    protected $description = 'Create groups from a seed folder';

    /** The seed's topics that match a category of ours. A topic with none is left without a category. */
    private const CATEGORIES = [
        'Games' => 'Gaming',
        'Career & Business' => 'Entrepreneurship',
        'Community & Environment' => 'Outdoor Recreation',
        'Writing' => 'Writers',
        'Technology' => 'Technology',
    ];

    /** Optional entries that go into a field of the same name when the seed gives them. */
    private const OPTIONAL_FIELDS = ['summary', 'rules', 'who_for', 'cost_note', 'experience_note', 'access_note', 'languages'];

    private const LINK_LABELS = [
        'website' => 'Website', 'facebook' => 'Facebook', 'instagram' => 'Instagram', 'x' => 'X',
        'linkedin' => 'LinkedIn', 'tiktok' => 'TikTok', 'flickr' => 'Flickr', 'tumblr' => 'Tumblr',
    ];

    private const SAMPLE_NAMES = ['Sample Member A', 'Sample Member B', 'Sample Member C', 'Sample Member D', 'Sample Member E', 'Sample Member F'];

    public function handle(GroupPictures $pictures): int
    {
        if ($this->option('sample-members') && ! app()->environment('local', 'testing')) {
            $this->error('Sample members are made-up accounts and are only added to a local copy.');

            return self::FAILURE;
        }

        $directory = rtrim((string) $this->argument('directory'), '/');
        $seed = is_file("{$directory}/groups.json") ? json_decode((string) file_get_contents("{$directory}/groups.json"), true) : null;
        if (! is_array($seed['groups'] ?? null)) {
            $this->error("No readable groups.json in {$directory}.");

            return self::FAILURE;
        }

        $owner = null;
        if ($this->option('owner-id') !== null && ! $owner = User::find($this->option('owner-id'))) {
            $this->error('No account with that id.');

            return self::FAILURE;
        }

        $samples = $this->option('sample-members') ? $this->sampleMembers() : [];

        foreach (array_values($seed['groups']) as $index => $entry) {
            $group = CommunityGroup::where('slug', $entry['slug'])->first();
            if ($group) {
                $this->line("{$group->name}: already present, left as it is.");

                continue;
            }

            $group = CommunityGroup::create([
                'name' => $entry['name'],
                'slug' => $entry['slug'],
                'description' => $entry['description'] ?? null,
                'welcome_message' => $entry['welcome'] ?? null,
                'city' => $entry['city'] ?? null,
                'links' => $this->links($entry['links'] ?? []),
                ...collect(self::OPTIONAL_FIELDS)->mapWithKeys(fn (string $field) => [$field => $entry[$field] ?? null])->all(),
                'status' => in_array($entry['status'] ?? 'active', ['draft', 'active'], true) ? ($entry['status'] ?? 'active') : 'active',
                'source_url' => $entry['source_url'] ?? null,
                'created_by' => $owner?->id,
            ]);

            $category = Category::where('name', self::CATEGORIES[$entry['topic'] ?? ''] ?? '')->first();
            if ($category) {
                $group->categories()->sync([$category->id]);
            }

            $image = isset($entry['image']) ? "{$directory}/images/".basename($entry['image']) : null;
            if ($image && is_file($image)) {
                $pictures->replace($group, $image);
            }

            if ($owner) {
                $group->appoint($owner, 'owner');
            }
            // A different number in each group, so the lists can be seen short and long.
            foreach (array_slice($samples, 0, min(count($samples), $index + 2)) as $position => $sample) {
                $group->appoint($sample, match (true) {
                    $index === 0 && $position === 0 => 'co_organizer',
                    $index === 0 && $position === 1 => 'moderator',
                    default => 'member',
                });
            }

            $this->info("{$group->name}: created".($category ? " in {$category->name}" : ' with no category').'.');
        }

        return self::SUCCESS;
    }

    /** @return list<array{label: string, url: string}> */
    private function links(array $links): array
    {
        return collect($links)
            ->map(fn (mixed $url, string $name) => ['label' => self::LINK_LABELS[$name] ?? Str::headline($name), 'url' => ExternalUrl::web((string) $url)])
            ->filter(fn (array $link) => $link['url'] !== null)
            ->values()
            ->all();
    }

    /** @return list<User> residents with addresses that cannot receive mail and a password nobody is told */
    private function sampleMembers(): array
    {
        return collect(self::SAMPLE_NAMES)->map(function (string $name) {
            $user = User::firstOrCreate(
                ['email' => Str::slug($name).'@groups.test'],
                ['name' => $name, 'password' => Hash::make(Str::random(40))],
            );
            $user->assignRole('resident');

            return $user;
        })->all();
    }
}
