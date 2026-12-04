<?php

namespace App\Health;

use App\Models\ScrapeRun;
use Illuminate\Database\ConnectionInterface;
use Throwable;

final class HealthCheck
{
    public function __construct(private readonly ConnectionInterface $database) {}

    public function report(): HealthReport
    {
        try {
            return HealthReport::healthy(
                pendingJobs: $this->database->table('jobs')->count(),
                failedJobs: $this->database->table('failed_jobs')->count(),
                lastScrapeRun: ScrapeRun::latest('id')->first(),
            );
        } catch (Throwable) {
            return HealthReport::databaseUnreachable();
        }
    }
}
