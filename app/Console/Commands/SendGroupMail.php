<?php

namespace App\Console\Commands;

use App\Support\Groups\GroupNotices;
use Illuminate\Console\Command;

/** Sends what is waiting about group events, a few at a time and within the daily limit. */
class SendGroupMail extends Command
{
    protected $signature = 'groups:send-mail';

    protected $description = 'Send waiting email about group events';

    public function handle(): int
    {
        $sent = GroupNotices::send();
        $this->info("{$sent} sent.");

        return self::SUCCESS;
    }
}
