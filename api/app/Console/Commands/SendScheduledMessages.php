<?php

namespace App\Console\Commands;

use App\Services\ScheduledMessages;
use Illuminate\Console\Command;

class SendScheduledMessages extends Command
{
    protected $signature = 'messages:send';

    protected $description = 'Send scheduled coach messages whose time has come';

    public function handle(ScheduledMessages $messages): int
    {
        $this->info('Sent '.$messages->sendDue().' messages.');

        return self::SUCCESS;
    }
}
