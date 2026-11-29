<?php

namespace App\Observers;

use App\Models\Report;
use App\Support\Realtime;

class ReportObserver
{
    /**
     * Handle the Report "created" event.
     */
    public function created(Report $report): void
    {
        $this->broadcast($report);
    }

    /**
     * Handle the Report "updated" event.
     */
    public function updated(Report $report): void
    {
        $this->broadcast($report);
    }

    /**
     * Handle the Report "deleted" event.
     */
    public function deleted(Report $report): void
    {
        $this->broadcast($report);
    }

    protected function broadcast(Report $report): void
    {
        Realtime::moderation('reports.changed', ['report_id' => $report->id, 'status' => $report->status]);
    }
}
