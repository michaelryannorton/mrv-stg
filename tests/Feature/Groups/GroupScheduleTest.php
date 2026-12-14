<?php

namespace Tests\Feature\Groups;

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The scheduled Groups jobs: they wait for the switch, and a run with nothing to do is not a failure. */
class GroupScheduleTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_jobs_run_only_with_groups_on_and_do_not_report_failure(): void
    {
        foreach (['group-reminders', 'group-series'] as $name) {
            $job = $this->job($name);

            config(['groups.enabled' => false]);
            $this->assertFalse($job->filtersPass($this->app), "{$name} with Groups off");

            config(['groups.enabled' => true]);
            $this->assertTrue($job->filtersPass($this->app), "{$name} with Groups on");
            $job->run($this->app);
            $this->assertSame(0, $job->exitCode, "{$name} with nothing to do");
        }
    }

    private function job(string $name): Event
    {
        $job = collect($this->app->make(Schedule::class)->events())->first(fn (Event $event) => $event->description === $name);
        $this->assertNotNull($job, $name);

        return $job;
    }
}
