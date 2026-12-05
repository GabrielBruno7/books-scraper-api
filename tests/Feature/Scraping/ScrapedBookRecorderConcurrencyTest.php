<?php

namespace Tests\Feature\Scraping;

use App\Models\Category;
use App\Models\ScrapeRun;
use App\Scraping\Data\ScrapedBook;
use App\Scraping\Persistence\ScrapedBookRecorder;
use App\ValueObjects\Money;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ScrapedBookRecorderConcurrencyTest extends TestCase
{
    use DatabaseMigrations;

    public function test_a_new_category_is_created_outside_any_transaction(): void
    {
        $transactionLevelWhenCreatingCategory = null;
        Category::creating(function () use (&$transactionLevelWhenCreatingCategory): void {
            $transactionLevelWhenCreatingCategory = DB::transactionLevel();
        });

        $this->app->make(ScrapedBookRecorder::class)->record(new ScrapedBook(
            upc: 'a897fe39b1053632',
            title: 'A Light in the Attic',
            price: Money::fromDecimal('51.77'),
            stock: 22,
            rating: 3,
            category: 'Poetry',
            url: 'https://books.toscrape.com/catalogue/a-light-in-the-attic_1000/index.html',
        ), ScrapeRun::factory()->create());

        $this->assertSame(0, $transactionLevelWhenCreatingCategory);
    }
}
