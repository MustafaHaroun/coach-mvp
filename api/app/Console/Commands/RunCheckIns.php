<?php

namespace App\Console\Commands;

use App\Services\CheckInScheduler;
use Illuminate\Console\Command;

class RunCheckIns extends Command
{
    protected $signature = 'checkins:run';

    protected $description = 'Create due weekly check-ins, send requests and reminders, mark missed ones';

    public function handle(CheckInScheduler $scheduler): int
    {
        $result = $scheduler->run();

        $this->info(sprintf(
            'Created %d, reminded %d, marked missed %d.',
            $result['created'], $result['reminded'], $result['missed'],
        ));

        return self::SUCCESS;
    }
}
