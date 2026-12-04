<?php

namespace App\Jobs;

use App\Models\ScrapeRun;
use App\Scraping\CataloguePageScraper;
use App\Scraping\CataloguePageUrl;
use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class ScrapeCataloguePage implements ShouldQueue
{
    use Batchable, Queueable;

    public int $tries = 1;

    public function __construct(
        public int $scrapeRunId,
        public int $page,
    ) {}

    public function handle(CataloguePageScraper $scraper): void
    {
        if ($this->batch()?->cancelled()) {
            return;
        }

        $run = ScrapeRun::findOrFail($this->scrapeRunId);

        try {
            $run->registerPageResult($scraper->scrape($run, $this->page));
        } catch (Throwable $reason) {
            $run->registerFailedPage(CataloguePageUrl::for($this->page), $reason->getMessage());

            throw $reason;
        }
    }
}
