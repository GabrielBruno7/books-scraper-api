<?php

namespace Tests\Feature\Scraping;

use App\Scraping\Contracts\PageFetcher;
use App\Scraping\Exceptions\PageFetchException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class HttpPageFetcherTest extends TestCase
{
    public function test_it_returns_the_html_of_a_page(): void
    {
        Http::fake(['books.test/*' => Http::response('<html>book</html>')]);

        $this->assertSame('<html>book</html>', $this->fetcher()->fetch('https://books.test/a'));
    }

    public function test_it_identifies_itself_with_the_configured_user_agent(): void
    {
        Http::fake(['books.test/*' => Http::response('<html></html>')]);

        $this->fetcher()->fetch('https://books.test/a');

        Http::assertSent(fn (Request $request): bool => $request->hasHeader('User-Agent', config('scraper.user_agent')));
    }

    public function test_it_retries_a_failing_page_before_giving_up(): void
    {
        Http::fake(['books.test/*' => Http::sequence()->pushStatus(503)->pushStatus(503)->push('<html>ok</html>')]);

        $this->assertSame('<html>ok</html>', $this->fetcher()->fetch('https://books.test/a'));
        Http::assertSentCount(3);
    }

    public function test_it_retries_when_the_site_asks_to_slow_down(): void
    {
        Http::fake(['books.test/*' => Http::sequence()->pushStatus(429)->push('<html>ok</html>')]);

        $this->assertSame('<html>ok</html>', $this->fetcher()->fetch('https://books.test/a'));
        Http::assertSentCount(2);
    }

    public function test_it_retries_a_connection_failure(): void
    {
        $attempts = 0;
        Http::fake(function () use (&$attempts) {
            if (++$attempts === 1) {
                throw new ConnectionException('Connection timed out');
            }

            return Http::response('<html>ok</html>');
        });

        $this->assertSame('<html>ok</html>', $this->fetcher()->fetch('https://books.test/a'));
        $this->assertSame(2, $attempts);
    }

    public function test_it_does_not_retry_a_page_that_does_not_exist(): void
    {
        Http::fake(['books.test/*' => Http::response(status: 404)]);

        try {
            $this->fetcher()->fetch('https://books.test/a');
            $this->fail('A missing page should fail.');
        } catch (PageFetchException $failure) {
            $this->assertStringContainsString('HTTP status 404', $failure->getMessage());
        }

        Http::assertSentCount(1);
    }

    public function test_it_doubles_the_wait_between_tries(): void
    {
        config(['scraper.retry_delay_ms' => 500]);
        Sleep::fake();
        Http::fake(['books.test/*' => Http::response(status: 503)]);

        try {
            $this->fetcher()->fetch('https://books.test/a');
        } catch (PageFetchException) {
        }

        Sleep::assertSequence([Sleep::for(500)->milliseconds(), Sleep::for(1000)->milliseconds()]);
    }

    public function test_it_fails_after_running_out_of_tries(): void
    {
        Http::fake(['books.test/*' => Http::response(status: 500)]);

        $this->expectException(PageFetchException::class);
        $this->expectExceptionMessage('HTTP status 500');

        $this->fetcher()->fetch('https://books.test/a');
    }

    public function test_it_fails_when_the_site_is_unreachable(): void
    {
        Http::fake(fn () => throw new ConnectionException('Connection refused'));

        $this->expectException(PageFetchException::class);
        $this->expectExceptionMessage('Connection refused');

        $this->fetcher()->fetch('https://books.test/a');
    }

    public function test_it_fetches_many_pages_and_reports_the_ones_that_failed(): void
    {
        Http::fake([
            'books.test/ok' => Http::response('<html>ok</html>'),
            'books.test/missing' => Http::response(status: 404),
        ]);

        $pages = $this->fetcher()->fetchMany(['https://books.test/ok', 'https://books.test/missing']);

        $this->assertSame(['https://books.test/ok' => '<html>ok</html>'], $pages->htmlByUrl);
        $this->assertSame(['https://books.test/missing'], array_keys($pages->failureReasonByUrl));
        $this->assertStringContainsString('404', $pages->failureReasonByUrl['https://books.test/missing']);
    }

    public function test_it_retries_only_transient_failures_when_fetching_many_pages(): void
    {
        Http::fake([
            'books.test/flaky' => Http::sequence()->pushStatus(503)->push('<html>flaky</html>'),
            'books.test/missing' => Http::response(status: 404),
        ]);

        $pages = $this->fetcher()->fetchMany(['https://books.test/flaky', 'https://books.test/missing']);

        $this->assertSame(['https://books.test/flaky' => '<html>flaky</html>'], $pages->htmlByUrl);
        $this->assertSame(['https://books.test/missing'], array_keys($pages->failureReasonByUrl));
        Http::assertSentCount(3);
    }

    private function fetcher(): PageFetcher
    {
        return $this->app->make(PageFetcher::class);
    }
}
