<?php

namespace App\Jobs;

use App\Enums\ScrapeRunStatus;
use App\Models\ScrapeRun;
use App\Scraping\CataloguePageScraper;
use Illuminate\Bus\Batch;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Context;
use Throwable;

class StartScrapeRun implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public ScrapeRun $run) {}

    public function handle(CataloguePageScraper $scraper): void
    {
        Context::add('scrape_run_id', $this->run->id);

        if ($this->run->refresh()->status !== ScrapeRunStatus::Pending) {
            return;
        }

        $totalPages = $scraper->totalPages();
        $this->run->markAsRunning($totalPages);

        $runId = $this->run->id;

        $batch = Bus::batch($this->pageJobs($totalPages))
            ->name("scrape-run-{$runId}")
            ->allowFailures()
            ->finally(function (Batch $batch) use ($runId): void {
                Context::forget('page');
                ScrapeRun::find($runId)?->finish();
            })
            ->dispatch();

        $this->run->update(['batch_id' => $batch->id]);
    }

    public function failed(Throwable $reason): void
    {
        $this->run->markAsFailed($reason->getMessage());
    }

    private function pageJobs(int $totalPages): array
    {
        return array_map(
            fn (int $page): ScrapeCataloguePage => new ScrapeCataloguePage($this->run->id, $page),
            range(1, $totalPages),
        );
    }
}
