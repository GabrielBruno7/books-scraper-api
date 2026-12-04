<?php

namespace Tests\Feature\Scraping;

use App\Models\Book;
use App\Models\Category;
use App\Models\PriceHistoryEntry;
use App\Models\ScrapeRun;
use App\Scraping\Data\ScrapedBook;
use App\Scraping\Enums\RecordOutcome;
use App\Scraping\Persistence\ScrapedBookRecorder;
use App\ValueObjects\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ScrapedBookRecorderTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_a_new_book_with_its_category_and_first_price(): void
    {
        $run = ScrapeRun::factory()->running()->create();

        $outcome = $this->recorder()->record($this->scrapedBook(), $run);

        $this->assertSame(RecordOutcome::Created, $outcome);
        $book = Book::sole();
        $this->assertSame('A Light in the Attic', $book->title);
        $this->assertSame(5177, $book->price_cents);
        $this->assertSame('poetry', $book->category->slug);
        $this->assertNotNull($book->last_seen_at);
        $this->assertSame([5177], $book->priceHistory->pluck('price_cents')->all());
        $this->assertSame($run->id, $book->priceHistory->first()->scrape_run_id);
    }

    public function test_recording_the_same_book_again_does_not_duplicate_it(): void
    {
        $this->recorder()->record($this->scrapedBook(), ScrapeRun::factory()->create());

        $outcome = $this->recorder()->record($this->scrapedBook(), ScrapeRun::factory()->create());

        $this->assertSame(RecordOutcome::Unchanged, $outcome);
        $this->assertSame(1, Book::count());
        $this->assertSame(1, Category::count());
        $this->assertSame(1, PriceHistoryEntry::count());
    }

    public function test_a_new_price_updates_the_book_and_is_added_to_its_history(): void
    {
        $this->recorder()->record($this->scrapedBook(price: '51.77'), ScrapeRun::factory()->create());

        $outcome = $this->recorder()->record($this->scrapedBook(price: '45.00'), ScrapeRun::factory()->create());

        $this->assertSame(RecordOutcome::Updated, $outcome);
        $this->assertSame(4500, Book::sole()->price_cents);
        $this->assertEqualsCanonicalizing([5177, 4500], PriceHistoryEntry::pluck('price_cents')->all());
    }

    public function test_a_change_other_than_price_updates_the_book_without_adding_history(): void
    {
        $this->recorder()->record($this->scrapedBook(stock: 22), ScrapeRun::factory()->create());

        $outcome = $this->recorder()->record($this->scrapedBook(stock: 3), ScrapeRun::factory()->create());

        $this->assertSame(RecordOutcome::Updated, $outcome);
        $this->assertSame(3, Book::sole()->stock);
        $this->assertSame(1, PriceHistoryEntry::count());
    }

    public function test_books_of_the_same_category_share_it(): void
    {
        $run = ScrapeRun::factory()->create();

        $this->recorder()->record($this->scrapedBook(upc: 'first'), $run);
        $this->recorder()->record($this->scrapedBook(upc: 'second'), $run);

        $this->assertSame(1, Category::count());
        $this->assertSame(2, Category::sole()->books()->count());
    }

    private function recorder(): ScrapedBookRecorder
    {
        return $this->app->make(ScrapedBookRecorder::class);
    }

    private function scrapedBook(string $upc = 'a897fe39b1053632', string $price = '51.77', int $stock = 22): ScrapedBook
    {
        return new ScrapedBook(
            upc: $upc,
            title: 'A Light in the Attic',
            price: Money::fromDecimal($price),
            stock: $stock,
            rating: 3,
            category: 'Poetry',
            url: "https://books.toscrape.com/catalogue/{$upc}/index.html",
        );
    }
}
