<?php

namespace App\Providers;

use App\Scraping\Contracts\PageFetcher;
use App\Scraping\Http\HttpPageFetcher;
use Illuminate\Http\Client\Factory as HttpClient;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(PageFetcher::class, fn ($app): HttpPageFetcher => new HttpPageFetcher(
            http: $app->make(HttpClient::class),
            concurrency: config('scraper.concurrency'),
            timeoutSeconds: config('scraper.timeout_seconds'),
            tries: config('scraper.tries'),
            retryDelayMs: config('scraper.retry_delay_ms'),
            userAgent: config('scraper.user_agent'),
        ));
    }

    public function boot(): void {}
}
