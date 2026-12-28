<?php

namespace App\Console\Commands;

use App\Models\Report;
use App\Notifications\OpenReportsDigest;
use App\Support\Emails\StaffNotices;
use App\Support\Groups\MailText;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/** Emails each administrator the reports that are still waiting; sends nothing when there are none. */
class NotifyOpenReports extends Command
{
    protected $signature = 'groups:notify-open-reports';

    protected $description = 'Email the administrators the reports that are still waiting';

    public function handle(): int
    {
        $reports = Report::with('group:id,name')->whereIn('status', Report::WAITING)->orderByDesc('urgent')->oldest()->get();

        if ($reports->isEmpty()) {
            $this->info('No report is waiting.');

            return self::SUCCESS;
        }

        $lines = $reports->take(20)->map(fn (Report $r) => ($r->urgent ? 'URGENT. ' : '')
            .Report::categoryLabel($r->category).', in '.MailText::plain($r->group?->name ?? 'a removed group')
            .', made '.$r->created_at->setTimezone('America/Los_Angeles')->format('F j').'.')->all();

        $failed = 0;
        foreach (StaffNotices::recipients(StaffNotices::REPORTS) as $administrator) {
            try {
                $administrator->notify(new OpenReportsDigest($lines, $reports->where('urgent', true)->count()));
            } catch (\Throwable $e) {
                $failed++;
                Log::error("Open-reports email failed for user {$administrator->id}: {$e->getMessage()}");
            }
        }

        $this->info("{$reports->count()} waiting.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
