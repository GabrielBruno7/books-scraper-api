<?php

namespace App\Events;

use App\Scraping\Data\PageScrapeResult;
use Illuminate\Foundation\Events\Dispatchable;

final class CataloguePageScraped
{
    use Dispatchable;

    public function __construct(
        public readonly int $page,
        public readonly PageScrapeResult $result,
        public readonly int $durationMs,
    ) {}
}
