<?php

namespace App\Console\Commands;

use App\Models\Page;
use App\Models\PageRedirect;
use App\Support\Content\PageAddress;
use Illuminate\Console\Command;

/**
 * Lists made pages whose address a route written in the code now answers. The code's route wins, so such a page
 * cannot be reached; rename it in the editor. Reads only. Exit status 1 when any is found, so a deploy can run it.
 */
class CheckPageAddresses extends Command
{
    protected $signature = 'pages:check-addresses';

    protected $description = 'List made pages (and their earlier addresses) that a route in the code now answers';

    public function handle(): int
    {
        $found = 0;
        foreach (Page::where('made', true)->orderBy('id')->get() as $page) {
            if (PageAddress::answeredByCode($page->path)) {
                $this->line("Page {$page->id} \"{$page->name}\": /{$page->path} is answered by the code. Rename it at /content/pages.");
                $found++;
            }
        }
        foreach (PageRedirect::orderBy('id')->get() as $redirect) {
            if (PageAddress::answeredByCode($redirect->from_path)) {
                $this->line("Earlier address of page {$redirect->page_id}: /{$redirect->from_path} is answered by the code, so its redirect never runs.");
                $found++;
            }
        }
        $this->info($found === 0 ? 'No made page has an address the code answers.' : "{$found} to fix.");

        return $found === 0 ? self::SUCCESS : self::FAILURE;
    }
}
