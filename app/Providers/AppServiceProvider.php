<?php

namespace App\Providers;

use App\Scraping\Contracts\PageFetcher;
use App\Scraping\Http\HttpPageFetcher;
use Dedoc\Scramble\Scramble;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Client\Factory as HttpClient;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\RateLimiter;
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

    public function boot(): void
    {
        RateLimiter::for('api', fn (Request $request): Limit => Limit::perMinute(60)->by($request->ip()));

        Scramble::configure()->routes(fn (Route $route): bool => in_array('api', $route->gatherMiddleware(), true));
    }
}
