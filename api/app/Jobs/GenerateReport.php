<?php

namespace App\Jobs;

use App\Models\Report;
use App\Services\ReportBuilder;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/** Builds a report's PDF in the background (photos make it slow-ish). */
class GenerateReport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 120;

    public function __construct(public Report $report)
    {
        $this->afterCommit();
    }

    public function handle(ReportBuilder $builder): void
    {
        $builder->build($this->report);
    }

    public function failed(?Throwable $e): void
    {
        $this->report->forceFill(['status' => 'failed'])->save();
    }
}
