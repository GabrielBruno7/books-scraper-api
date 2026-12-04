<?php

namespace App\Jobs;

use App\Events\CataloguePageFailed;
use App\Events\CataloguePageScraped;
use App\Models\ScrapeRun;
use App\Scraping\CataloguePageScraper;
use App\Scraping\CataloguePageUrl;
use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Context;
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

        Context::add('page', $this->page);
        $run = ScrapeRun::findOrFail($this->scrapeRunId);
        $startedAt = hrtime(true);

        try {
            $result = $scraper->scrape($run, $this->page);
        } catch (Throwable $reason) {
            $run->registerFailedPage(CataloguePageUrl::for($this->page), $reason->getMessage());
            CataloguePageFailed::dispatch($this->page, $reason);

            throw $reason;
        }

        $run->registerPageResult($result);
        CataloguePageScraped::dispatch($this->page, $result, $this->millisecondsSince($startedAt));
    }

    private function millisecondsSince(int $startedAt): int
    {
        return intdiv(hrtime(true) - $startedAt, 1_000_000);
    }
}
