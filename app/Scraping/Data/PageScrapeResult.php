<?php

namespace App\Scraping\Data;

use App\Scraping\Enums\RecordOutcome;

final readonly class PageScrapeResult
{
    public function __construct(
        public array $outcomes,
        public array $failureReasonByUrl,
    ) {}

    public function count(RecordOutcome $outcome): int
    {
        return count(array_filter($this->outcomes, fn (RecordOutcome $recorded): bool => $recorded === $outcome));
    }

    public function failureCount(): int
    {
        return count($this->failureReasonByUrl);
    }
}
