<?php

namespace Tests\Feature\Wording;

use App\Models\Gallery;
use App\Models\Outing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The drafts of visitor wording: what the files hold, and what applying them does and does not change. */
class ApplyWordingTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, string> */
    private function drafts(string $name): array
    {
        return json_decode((string) file_get_contents(resource_path("data/wording/{$name}.json")), true);
    }

    public function test_the_draft_files_name_real_public_records_in_short_plain_text(): void
    {
        $outings = array_column(json_decode((string) file_get_contents(resource_path('data/outdoors/outings.json')), true), null, 'source_id');
        $galleries = array_column(json_decode((string) file_get_contents(resource_path('data/galleries/galleries.json')), true), null, 'source_id');

        foreach ($this->drafts('outings-1') as $id => $text) {
            $this->assertTrue($outings[$id]['public'] ?? false, "{$id} is not a public place");
            $this->assertSame('', (string) ($outings[$id]['parent'] ?? ''), "{$id} is inside another place and has no card of its own");
            $this->check($id, $text);
        }
        foreach ($this->drafts('galleries-1') as $id => $text) {
            $this->assertTrue($galleries[$id]['public'] ?? false, "{$id} is not a public gallery");
            $this->check($id, $text);
        }
    }

    private function check(string $id, string $text): void
    {
        $this->assertLessThanOrEqual(500, mb_strlen($text), $id);
        $this->assertGreaterThan(30, mb_strlen($text), $id);
        $this->assertStringNotContainsString('<', $text, $id);
        $this->assertStringNotContainsString('—', $text, "{$id} has a long dash");
        $this->assertDoesNotMatchRegularExpression('/\b(plainly|quietly|genuinely|deliberately|precisely|merely|outright|seam|lever|rung|strain|wedge)\b/i', $text, $id);
        $this->assertDoesNotMatchRegularExpression('/\bfree\b/i', preg_replace('/which it describes as free/', '', $text), "{$id} says free");
    }

    public function test_it_writes_nothing_without_apply_and_never_overwrites_wording(): void
    {
        $this->artisan('outings:import')->assertSuccessful();
        Outing::where('source_id', 'VV0006')->update(['summary' => 'Written by an editor.']);

        $this->artisan('wording:apply', ['collection' => 'outings'])->expectsOutputToContain('Nothing was written')->assertSuccessful();
        $this->assertSame(0, Outing::where('source_id', 'VV0001')->where('summary', '!=', '')->count());

        $this->artisan('wording:apply', ['collection' => 'outings', '--apply' => true])->expectsOutputToContain('1 already had wording')->assertSuccessful();
        $this->assertSame('Written by an editor.', Outing::where('source_id', 'VV0006')->value('summary'));
        $this->assertStringStartsWith('A paved route', (string) Outing::where('source_id', 'VV0001')->value('summary'));
        $this->assertSame(88, Outing::whereIn('source_id', array_keys($this->drafts('outings-1')))->where('summary', '!=', 'Written by an editor.')->where('summary', '!=', '')->count());

        $this->artisan('wording:apply', ['collection' => 'outings', '--apply' => true])->expectsOutputToContain('Wrote wording for 0 records')->assertSuccessful();
    }

    public function test_galleries_and_a_bad_file_are_handled(): void
    {
        $this->artisan('galleries:import')->assertSuccessful();
        $this->artisan('wording:apply', ['collection' => 'galleries', '--apply' => true])->expectsOutputToContain('Wrote wording for 30 records')->assertSuccessful();
        $this->assertSame(30, Gallery::where('summary', '!=', '')->count());

        $this->artisan('wording:apply', ['collection' => 'nonsense'])->assertFailed();
        $this->artisan('wording:apply', ['collection' => 'outings', '--file' => '/no/such/file.json'])->assertFailed();
    }
}
