<?php

namespace Tests\Feature\Listeners;

use App\Enums\ScrapeRunStatus;
use App\Events\CataloguePageFailed;
use App\Events\CataloguePageScraped;
use App\Events\ScrapeRunFinished;
use App\Listeners\LogScrapeActivity;
use App\Models\ScrapeRun;
use App\Scraping\Data\PageScrapeResult;
use App\Scraping\Enums\RecordOutcome;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class LogScrapeActivityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Log::spy();
    }

    public function test_a_scraped_page_is_logged_with_its_counters_and_failed_books(): void
    {
        $result = new PageScrapeResult(
            [RecordOutcome::Created, RecordOutcome::Created, RecordOutcome::Unchanged],
            ['https://books.test/broken' => 'HTTP status 500'],
        );

        $this->listener()->handlePageScraped(new CataloguePageScraped(3, $result, 840));

        Log::shouldHaveReceived('info')->with('scrape.page_scraped', Mockery::subset([
            'page' => 3,
            'books_created' => 2,
            'books_unchanged' => 1,
            'books_failed' => 1,
            'duration_ms' => 840,
        ]));
        Log::shouldHaveReceived('warning')->with('scrape.book_failed', ['url' => 'https://books.test/broken', 'reason' => 'HTTP status 500']);
    }

    public function test_a_failed_page_is_logged_as_an_error(): void
    {
        $this->listener()->handlePageFailed(new CataloguePageFailed(7, new RuntimeException('Site is down')));

        Log::shouldHaveReceived('error')->with('scrape.page_failed', ['page' => 7, 'reason' => 'Site is down']);
    }

    public function test_a_completed_run_is_logged_as_info(): void
    {
        $run = ScrapeRun::factory()->create(['status' => ScrapeRunStatus::Completed, 'books_created' => 1000]);

        $this->listener()->handleRunFinished(new ScrapeRunFinished($run));

        Log::shouldHaveReceived('log')->with('info', 'scrape.finished', Mockery::subset(['status' => 'completed', 'books_created' => 1000]));
    }

    public function test_a_run_with_errors_is_logged_as_a_warning(): void
    {
        $run = ScrapeRun::factory()->create(['status' => ScrapeRunStatus::CompletedWithErrors]);

        $this->listener()->handleRunFinished(new ScrapeRunFinished($run));

        Log::shouldHaveReceived('log')->with('warning', 'scrape.finished', Mockery::subset(['status' => 'completed_with_errors']));
    }

    private function listener(): LogScrapeActivity
    {
        return $this->app->make(LogScrapeActivity::class);
    }
}
