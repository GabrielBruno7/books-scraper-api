<?php

namespace App\Health;

use App\Models\ScrapeRun;
use Symfony\Component\HttpFoundation\Response;

final readonly class HealthReport
{
    private function __construct(
        public bool $databaseReachable,
        public ?int $pendingJobs = null,
        public ?int $failedJobs = null,
        public ?ScrapeRun $lastScrapeRun = null,
    ) {}

    public static function healthy(int $pendingJobs, int $failedJobs, ?ScrapeRun $lastScrapeRun): self
    {
        return new self(true, $pendingJobs, $failedJobs, $lastScrapeRun);
    }

    public static function databaseUnreachable(): self
    {
        return new self(false);
    }

    public function httpStatus(): int
    {
        return $this->databaseReachable ? Response::HTTP_OK : Response::HTTP_SERVICE_UNAVAILABLE;
    }

    public function toArray(): array
    {
        return [
            'status' => $this->databaseReachable ? 'ok' : 'unavailable',
            'database' => $this->databaseReachable ? 'ok' : 'unreachable',
            'queue' => [
                'pending_jobs' => $this->pendingJobs,
                'failed_jobs' => $this->failedJobs,
            ],
            'last_scrape_run' => $this->lastScrapeRun ? [
                'id' => $this->lastScrapeRun->id,
                'status' => $this->lastScrapeRun->status,
                'finished_at' => $this->lastScrapeRun->finished_at,
            ] : null,
        ];
    }
}
