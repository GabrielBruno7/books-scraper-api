<?php

namespace Tests\Feature\Scraping;

use App\Enums\ScrapeRunStatus;
use App\Events\CataloguePageFailed;
use App\Events\CataloguePageScraped;
use App\Events\ScrapeRunFinished;
use App\Events\ScrapeRunStarted;
use App\Jobs\StartScrapeRun;
use App\Models\Book;
use App\Models\PriceHistoryEntry;
use App\Models\ScrapeRun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ScrapeRunFlowTest extends TestCase
{
    use RefreshDatabase;

    private const BOOKS_PER_PAGE = 20;

    private const TOTAL_PAGES = 2;

    private array $failingUrls = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['queue.default' => 'database']);
        Http::fake(fn (Request $request) => $this->siteResponse($request->url()));
    }

    public function test_it_scrapes_every_book_of_every_page(): void
    {
        $run = $this->scrape();

        $this->assertSame(ScrapeRunStatus::Completed, $run->status);
        $this->assertSame(self::TOTAL_PAGES, $run->total_pages);
        $this->assertSame(self::TOTAL_PAGES, $run->processed_pages);
        $this->assertSame(self::TOTAL_PAGES * self::BOOKS_PER_PAGE, $run->books_created);
        $this->assertSame(self::TOTAL_PAGES * self::BOOKS_PER_PAGE, Book::count());
        $this->assertNotNull($run->batch_id);
        $this->assertNotNull($run->started_at);
        $this->assertNotNull($run->finished_at);
    }

    public function test_scraping_again_does_not_duplicate_books(): void
    {
        $this->scrape();

        $secondRun = $this->scrape();

        $this->assertSame(ScrapeRunStatus::Completed, $secondRun->status);
        $this->assertSame(0, $secondRun->books_created);
        $this->assertSame(self::TOTAL_PAGES * self::BOOKS_PER_PAGE, $secondRun->books_unchanged);
        $this->assertSame(self::TOTAL_PAGES * self::BOOKS_PER_PAGE, Book::count());
        $this->assertSame(self::TOTAL_PAGES * self::BOOKS_PER_PAGE, PriceHistoryEntry::count());
    }

    public function test_books_that_cannot_be_fetched_are_reported_as_failures(): void
    {
        $this->failingUrls = ['https://books.toscrape.com/catalogue/a-light-in-the-attic_1000/index.html'];

        $run = $this->scrape();

        $this->assertSame(ScrapeRunStatus::CompletedWithErrors, $run->status);
        $this->assertSame(1, $run->books_failed);
        $this->assertSame($this->failingUrls, $run->failures->pluck('url')->all());
        $this->assertSame(self::TOTAL_PAGES * self::BOOKS_PER_PAGE - 1, Book::count());
    }

    public function test_a_catalogue_page_that_cannot_be_fetched_is_reported_as_a_failure(): void
    {
        $this->failingUrls = ['https://books.toscrape.com/catalogue/page-2.html'];

        $run = $this->scrape();

        $this->assertSame(ScrapeRunStatus::CompletedWithErrors, $run->status);
        $this->assertSame(self::TOTAL_PAGES, $run->processed_pages);
        $this->assertSame($this->failingUrls, $run->failures->pluck('url')->all());
        $this->assertSame(self::BOOKS_PER_PAGE, Book::count());
    }

    public function test_the_run_fails_when_the_site_is_down(): void
    {
        $this->failingUrls = ['https://books.toscrape.com/catalogue/page-1.html'];

        $run = $this->scrape();

        $this->assertSame(ScrapeRunStatus::Failed, $run->status);
        $this->assertStringContainsString('page-1.html', $run->error_message);
        $this->assertSame(0, Book::count());
    }

    public function test_it_announces_the_run_lifecycle_and_each_page(): void
    {
        Event::fake([ScrapeRunStarted::class, CataloguePageScraped::class, CataloguePageFailed::class, ScrapeRunFinished::class]);
        $this->failingUrls = ['https://books.toscrape.com/catalogue/page-2.html'];

        $run = $this->scrape();

        Event::assertDispatchedTimes(ScrapeRunStarted::class, 1);
        Event::assertDispatched(CataloguePageScraped::class, fn (CataloguePageScraped $event): bool => $event->page === 1);
        Event::assertDispatched(CataloguePageFailed::class, fn (CataloguePageFailed $event): bool => $event->page === 2);
        Event::assertDispatched(ScrapeRunFinished::class, fn (ScrapeRunFinished $event): bool => $event->run->is($run));
    }

    private function scrape(): ScrapeRun
    {
        $run = ScrapeRun::create();

        StartScrapeRun::dispatch($run);
        Artisan::call('queue:work', ['--stop-when-empty' => true, '--sleep' => 0]);

        return $run->fresh();
    }

    private function siteResponse(string $url)
    {
        if (in_array($url, $this->failingUrls, true)) {
            return Http::response(status: 500);
        }

        if (preg_match('#/catalogue/page-(?<page>\d+)\.html$#', $url, $matches)) {
            return Http::response($this->cataloguePage((int) $matches['page']));
        }

        return Http::response($this->bookPage($url));
    }

    private function cataloguePage(int $page): string
    {
        $html = $this->fixture($page === 1 ? 'catalogue-page-1.html' : 'catalogue-page-50.html');

        return preg_replace('/Page \d+ of \d+/', "Page {$page} of ".self::TOTAL_PAGES, $html);
    }

    private function bookPage(string $url): string
    {
        return str_replace('a897fe39b1053632', substr(md5($url), 0, 16), $this->fixture('book-detail.html'));
    }

    private function fixture(string $name): string
    {
        return file_get_contents(base_path("tests/Fixtures/{$name}"));
    }
}
