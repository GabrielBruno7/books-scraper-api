<?php

namespace App\Listeners;

use App\Enums\ScrapeRunStatus;
use App\Events\CataloguePageFailed;
use App\Events\CataloguePageScraped;
use App\Events\ScrapeRunFinished;
use App\Events\ScrapeRunStarted;
use App\Scraping\Enums\RecordOutcome;
use Psr\Log\LoggerInterface;

final class LogScrapeActivity
{
    public function __construct(private readonly LoggerInterface $logger) {}

    public function handleRunStarted(ScrapeRunStarted $event): void
    {
        $this->logger->info('scrape.started', [
            'total_pages' => $event->run->total_pages,
        ]);
    }

    public function handlePageScraped(CataloguePageScraped $event): void
    {
        $this->logger->info('scrape.page_scraped', [
            'page' => $event->page,
            'books_created' => $event->result->count(RecordOutcome::Created),
            'books_updated' => $event->result->count(RecordOutcome::Updated),
            'books_unchanged' => $event->result->count(RecordOutcome::Unchanged),
            'books_failed' => $event->result->failureCount(),
            'duration_ms' => $event->durationMs,
        ]);

        foreach ($event->result->failureReasonByUrl as $url => $reason) {
            $this->logger->warning('scrape.book_failed', ['url' => $url, 'reason' => $reason]);
        }
    }

    public function handlePageFailed(CataloguePageFailed $event): void
    {
        $this->logger->error('scrape.page_failed', [
            'page' => $event->page,
            'reason' => $event->reason->getMessage(),
        ]);
    }

    public function handleRunFinished(ScrapeRunFinished $event): void
    {
        $run = $event->run;
        $level = $run->status === ScrapeRunStatus::Completed ? 'info' : 'warning';

        $this->logger->log($level, 'scrape.finished', [
            'status' => $run->status->value,
            'processed_pages' => $run->processed_pages,
            'books_created' => $run->books_created,
            'books_updated' => $run->books_updated,
            'books_unchanged' => $run->books_unchanged,
            'books_failed' => $run->books_failed,
            'error_message' => $run->error_message,
            'duration_seconds' => $run->durationInSeconds(),
        ]);
    }
}
