<?php

namespace Tests\Feature\Content;

use Tests\TestCase;

/** A visitor to a page made in the editor must not download the editor. Reads the committed build. */
class PublicBundleTest extends TestCase
{
    /** Strings only the two editor libraries contain. */
    private const MARKS = ['data-puck', 'puckeditor', 'lexical', 'mdxeditor'];

    private function filesFor(array $manifest, string $key, array &$seen): array
    {
        if (isset($seen[$key])) {
            return [];
        }
        $seen[$key] = true;
        $entry = $manifest[$key];
        $files = array_merge([$entry['file']], $entry['css'] ?? []);
        foreach ($entry['imports'] ?? [] as $imported) {
            $files = array_merge($files, $this->filesFor($manifest, $imported, $seen));
        }

        return $files;
    }

    public function test_public_pages_made_in_the_editor_download_no_editor_code(): void
    {
        $manifest = json_decode(file_get_contents(public_path('build/manifest.json')), true);
        $seen = [];
        $files = array_merge(
            $this->filesFor($manifest, 'resources/js/app.tsx', $seen),
            $this->filesFor($manifest, 'resources/js/pages/content/show.tsx', $seen),
        );

        $this->assertNotEmpty($files);
        foreach (array_unique($files) as $file) {
            $contents = strtolower(file_get_contents(public_path("build/{$file}")));
            foreach (self::MARKS as $mark) {
                $this->assertStringNotContainsString($mark, $contents, "{$file} holds editor code ({$mark}).");
            }
        }
    }

    public function test_the_marks_are_found_in_the_editor_itself(): void
    {
        $found = [];
        foreach (glob(public_path('build/assets/*.js')) as $file) {
            $contents = strtolower(file_get_contents($file));
            foreach (self::MARKS as $mark) {
                if (str_contains($contents, $mark)) {
                    $found[$mark] = true;
                }
            }
        }

        $this->assertSame(count(self::MARKS), count($found), 'A mark no longer appears anywhere, so the check above proves less.');
    }
}
