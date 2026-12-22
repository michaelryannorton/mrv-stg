<?php

namespace App\Console\Commands;

use App\Support\Details\Kinds;
use App\Support\Details\Reminders;
use App\Support\Markets\MarketSeasons;
use Illuminate\Console\Command;

/**
 * Lists, or sends, the "confirm your details" emails (decisions/2026-12-21-details-reminder-email.md). Without --send it
 * only lists. It is not scheduled: marking it as a scheduled job is Michael's decision.
 */
class RemindAboutDetails extends Command
{
    protected $signature = 'details:remind {--send : send the emails (without it, only list who would be asked)}
        {--kind= : only this kind of record (market)}
        {--limit= : the most to send in this run (default from config/details.php)}';

    protected $description = 'Ask the people who look after a record to confirm that its details are current';

    public function handle(): int
    {
        $only = $this->option('kind') ?: null;
        if ($only !== null && Kinds::get($only) === null) {
            $this->error('Kinds: '.implode(', ', array_keys(Kinds::all())).'.');

            return self::FAILURE;
        }

        $rows = Reminders::due(MarketSeasons::today(), $this->option('limit') !== null ? (int) $this->option('limit') : null, $only);
        if ($rows === []) {
            $this->info('Nobody is due a reminder.');

            return self::SUCCESS;
        }

        $this->line(count($rows).($this->option('send') ? ' to send:' : ' would be asked:'));
        foreach ($rows as ['kind' => $kind, 'record' => $record, 'user' => $user]) {
            $this->line("  {$kind->noun()} {$kind->name($record)}: user {$user->id}");
            if ($this->option('send')) {
                Reminders::send($kind, $record, $user);
            }
        }
        $this->info($this->option('send') ? 'Sent.' : 'Nothing was sent. Add --send to send.');

        return self::SUCCESS;
    }
}
