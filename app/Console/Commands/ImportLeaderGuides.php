<?php

namespace App\Console\Commands;

use App\Models\LeaderGuide;
use App\Support\Leaders\LeaderGuides;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Adds the guides in resources/data/leader-guides/*.md to the leader_guides table. Each file starts with a block of
 * "key: value" lines between two lines of three dashes (slug, title, summary, stage, position, and optionally tool),
 * then the guide's text in Markdown. It only adds: a guide whose slug is already there is left exactly as it is, so
 * running it again does not undo an edit. Every guide comes in as a draft; only an editor's review makes it ready.
 */
class ImportLeaderGuides extends Command
{
    protected $signature = 'leader-guides:import
        {--dry-run : Say what would be added and write nothing}
        {--dir= : Read another folder instead of resources/data/leader-guides}';

    protected $description = 'Add the leader guides that the app does not have yet';

    public function handle(): int
    {
        $dir = $this->option('dir') ?: resource_path('data/leader-guides');
        $files = glob(rtrim($dir, '/').'/*.md') ?: [];
        sort($files);
        if ($files === []) {
            $this->error("No guides were found in {$dir}.");

            return self::FAILURE;
        }

        $rows = [];
        foreach ($files as $file) {
            $row = $this->parse((string) file_get_contents($file));
            if ($row === null) {
                $this->error(basename($file).': the top block or a required line is missing or wrong (slug, title, summary, stage, position).');

                return self::FAILURE;
            }
            $rows[] = $row;
        }

        $have = LeaderGuide::pluck('id', 'slug');
        $new = array_values(array_filter($rows, fn (array $row) => ! $have->has($row['slug'])));

        if (! $this->option('dry-run')) {
            DB::transaction(function () use ($new) {
                foreach ($new as $row) {
                    LeaderGuide::create([...$row, 'status' => 'draft', 'is_hidden' => false]);
                }
            });
        }

        $this->info(($this->option('dry-run') ? 'Would add ' : 'Added ').count($new).' guides as drafts. '.(count($rows) - count($new)).' were already there.');
        if ($this->option('dry-run')) {
            $this->line('Nothing was written.');
        }

        return self::SUCCESS;
    }

    /** @return array<string, mixed>|null */
    private function parse(string $text): ?array
    {
        if (preg_match('/\A---\R(.*?)\R---\R(.*)\z/s', $text, $m) !== 1) {
            return null;
        }
        $meta = [];
        foreach (preg_split('/\R/', $m[1]) ?: [] as $line) {
            if (preg_match('/^([a-z]+):\s*(.*)$/', trim($line), $kv) === 1) {
                $meta[$kv[1]] = trim($kv[2]);
            }
        }
        foreach (['slug', 'title', 'summary', 'stage', 'position'] as $key) {
            if (($meta[$key] ?? '') === '') {
                return null;
            }
        }
        $tool = $meta['tool'] ?? '';
        if (! array_key_exists($meta['stage'], LeaderGuides::STAGES) || ! ctype_digit($meta['position']) || ($tool !== '' && ! array_key_exists($tool, LeaderGuides::TOOLS))
            || preg_match('/^[a-z0-9-]{1,110}$/', $meta['slug']) !== 1) {
            return null;
        }

        return [
            'slug' => $meta['slug'], 'title' => $meta['title'], 'summary' => $meta['summary'], 'stage' => $meta['stage'],
            'position' => (int) $meta['position'], 'tool' => $tool === '' ? null : $tool, 'body' => trim($m[2]),
        ];
    }
}
