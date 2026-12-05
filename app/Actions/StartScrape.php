<?php

namespace App\Actions;

use App\Exceptions\ScrapeAlreadyInProgress;
use App\Jobs\StartScrapeRun;
use App\Models\ScrapeRun;
use Illuminate\Contracts\Cache\Repository as Cache;

final class StartScrape
{
    private const LOCK_NAME = 'scrape-runs:start';

    private const LOCK_SECONDS = 10;

    public function __construct(private readonly Cache $cache) {}

    public function handle(): ScrapeRun
    {
        return $this->cache
            ->lock(self::LOCK_NAME, self::LOCK_SECONDS)
            ->block(self::LOCK_SECONDS, fn (): ScrapeRun => $this->start());
    }

    private function start(): ScrapeRun
    {
        $this->makeWayForNewRun();

        $run = ScrapeRun::create();
        StartScrapeRun::dispatch($run);

        return $run;
    }

    private function makeWayForNewRun(): void
    {
        $runInProgress = ScrapeRun::inProgress()->latest('id')->first();

        if ($runInProgress === null) {
            return;
        }

        if (! $runInProgress->isStale($this->staleAfterMinutes())) {
            throw new ScrapeAlreadyInProgress($runInProgress);
        }

        $runInProgress->abandon($this->staleAfterMinutes());
    }

    private function staleAfterMinutes(): int
    {
        return config('scraper.stale_after_minutes');
    }
}
