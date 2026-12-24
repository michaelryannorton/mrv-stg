<?php

namespace Tests\Feature\Collections;

use App\Models\DataExportLog;
use App\Support\Collections\Collections;

/** Downloads of a collection: administrators only, after confirming a password, logged, and limited in number. */
class ExportTest extends CollectionTestCase
{
    public function test_no_role_but_administrator_may_download_even_with_every_collection_ticked(): void
    {
        $this->outing('Alpha', ['internal_notes' => 'Private words']);
        $people = [
            $this->person('editor'), $this->person('curator'), $this->person('market_manager'), $this->person('resident'),
            $this->collectionEditor(Collections::keys()),
        ];

        foreach ($people as $person) {
            foreach (Collections::keys() as $key) {
                $this->actingAs($person)->withSession(['auth.password_confirmed_at' => time()])->get("/manage/{$key}/export")->assertForbidden();
                $this->actingAs($person)->withSession(['auth.password_confirmed_at' => time()])->get("/manage/{$key}/export?whole=1&format=json")->assertForbidden();
            }
        }
        $this->assertSame(0, DataExportLog::count());
    }

    public function test_an_administrator_must_confirm_the_password_first(): void
    {
        $this->actingAs($this->person('administrator'))->get('/manage/outdoors/export')->assertRedirect(route('password.confirm'));
        $this->assertSame(0, DataExportLog::count());
    }

    public function test_an_administrator_downloads_csv_and_json_with_private_notes_and_each_download_is_logged(): void
    {
        $this->outing('Alpha', ['internal_notes' => 'Private words', 'summary' => '=HYPERLINK("x")']);
        $this->outing('Beta');
        $admin = $this->person('administrator');
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()]);

        $csv = $this->get('/manage/outdoors/export?status=all')->assertOk();
        $csv->assertHeader('Cache-Control', 'no-store, private');
        $body = $csv->streamedContent();
        $this->assertStringContainsString('internal_notes', $body);
        $this->assertStringContainsString('Private words', $body);
        $this->assertStringContainsString("'=HYPERLINK", $body, 'a formula is neutralised');
        $this->assertStringNotContainsString('import_snapshot', $body);

        $json = json_decode($this->get('/manage/outdoors/export?status=all&format=json')->assertOk()->streamedContent(), true);
        $this->assertCount(2, $json);

        $log = DataExportLog::orderBy('id')->get();
        $this->assertCount(2, $log);
        $this->assertSame([$admin->id, 'outdoors', 'csv', 2], [$log[0]->user_id, $log[0]->collection, $log[0]->format, $log[0]->rows]);
        $this->assertSame('json', $log[1]->format);
    }

    public function test_the_filter_narrows_the_download_and_whole_ignores_it(): void
    {
        $this->outing('Alpha', ['summary' => 'Words']);
        $this->outing('Beta');
        $this->actingAs($this->person('administrator'))->withSession(['auth.password_confirmed_at' => time()]);

        $filtered = json_decode($this->get('/manage/outdoors/export?status=all&attention=no_wording&format=json')->streamedContent(), true);
        $whole = json_decode($this->get('/manage/outdoors/export?whole=1&format=json')->streamedContent(), true);

        $this->assertSame(['Beta'], array_column($filtered, 'name'));
        $this->assertCount(2, $whole);
    }

    public function test_downloads_are_limited_each_hour(): void
    {
        $this->outing();
        $this->actingAs($this->person('administrator'))->withSession(['auth.password_confirmed_at' => time()]);

        for ($i = 0; $i < 10; $i++) {
            $this->get('/manage/outdoors/export?status=all')->assertOk()->streamedContent();
        }
        $this->get('/manage/outdoors/export?status=all')->assertStatus(429);
        $this->assertSame(10, DataExportLog::count());
    }

    public function test_the_staff_lists_have_no_download_of_their_own_and_show_the_links_only_to_an_administrator(): void
    {
        $this->outing();
        $this->actingAs($this->person('editor'))->get('/manage/outdoors?status=all')->assertInertia(fn ($p) => $p->where('review.canExport', false));
        $this->actingAs($this->person('administrator'))->get('/manage/outdoors?status=all')->assertInertia(fn ($p) => $p->where('review.canExport', true));
        $this->actingAs($this->person('editor'))->get('/manage/outdoors/export')->assertForbidden();
    }
}
