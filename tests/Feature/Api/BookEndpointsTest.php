<?php

namespace Tests\Feature\Api;

use App\Models\Book;
use App\Models\Category;
use App\Models\PriceHistoryEntry;
use App\Models\ScrapeRun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BookEndpointsTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_lists_books_paginated(): void
    {
        Book::factory()->count(25)->create();

        $this->getJson('/books')
            ->assertOk()
            ->assertJsonCount(20, 'data')
            ->assertJsonPath('meta.total', 25)
            ->assertJsonPath('meta.per_page', 20)
            ->assertJsonStructure(['data' => [['id', 'upc', 'title', 'price', 'currency', 'stock', 'rating', 'category' => ['id', 'name', 'slug'], 'url']], 'links', 'meta']);
    }

    public function test_the_page_size_can_be_chosen(): void
    {
        Book::factory()->count(5)->create();

        $this->getJson('/books?per_page=2&page=3')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.current_page', 3);
    }

    public function test_prices_are_exposed_as_decimal_strings_with_their_currency(): void
    {
        Book::factory()->create(['price_cents' => 5177]);

        $this->getJson('/books')
            ->assertJsonPath('data.0.price', '51.77')
            ->assertJsonPath('data.0.currency', 'GBP');
    }

    public function test_it_searches_by_part_of_the_title_ignoring_case(): void
    {
        $match = Book::factory()->create(['title' => 'A Light in the Attic']);
        Book::factory()->create(['title' => 'Tipping the Velvet']);

        $this->getJson('/books?title=LIGHT')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $match->id);
    }

    public function test_the_title_search_treats_wildcards_as_plain_text(): void
    {
        $match = Book::factory()->create(['title' => '100% Happy']);
        Book::factory()->create(['title' => '1000 Places to See']);

        $this->getJson('/books?title=100%25')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $match->id);
    }

    public function test_the_title_search_combines_with_other_filters(): void
    {
        $poetry = Category::factory()->create(['slug' => 'poetry']);
        $match = Book::factory()->for($poetry)->create(['title' => 'Love Poems']);
        Book::factory()->create(['title' => 'Love in Paris']);

        $this->getJson('/books?title=love&category=poetry')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $match->id);
    }

    public function test_it_filters_by_category_slug(): void
    {
        $poetry = Category::factory()->create(['slug' => 'poetry']);
        $poem = Book::factory()->for($poetry)->create();
        Book::factory()->count(3)->create();

        $this->getJson('/books?category=poetry')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $poem->id);
    }

    public function test_it_filters_by_price_range_inclusively(): void
    {
        Book::factory()->create(['price_cents' => 999]);
        $cheapest = Book::factory()->create(['price_cents' => 1000]);
        $priciest = Book::factory()->create(['price_cents' => 2050]);
        Book::factory()->create(['price_cents' => 2051]);

        $this->getJson('/books?min_price=10&max_price=20.50')
            ->assertOk()
            ->assertJsonPath('data.*.id', [$cheapest->id, $priciest->id]);
    }

    public function test_either_price_bound_can_be_used_alone(): void
    {
        Book::factory()->create(['price_cents' => 1000]);
        Book::factory()->create(['price_cents' => 3000]);

        $this->getJson('/books?max_price=15')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/books?min_price=15')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_it_filters_by_minimum_rating(): void
    {
        Book::factory()->create(['rating' => 3]);
        $four = Book::factory()->create(['rating' => 4]);
        $five = Book::factory()->create(['rating' => 5]);

        $this->getJson('/books?min_rating=4')
            ->assertOk()
            ->assertJsonPath('data.*.id', [$four->id, $five->id]);
    }

    public function test_filters_can_be_combined(): void
    {
        $poetry = Category::factory()->create(['slug' => 'poetry']);
        $match = Book::factory()->for($poetry)->create(['price_cents' => 1500, 'rating' => 5]);
        Book::factory()->for($poetry)->create(['price_cents' => 1500, 'rating' => 2]);
        Book::factory()->for($poetry)->create(['price_cents' => 5000, 'rating' => 5]);
        Book::factory()->create(['price_cents' => 1500, 'rating' => 5]);

        $this->getJson('/books?category=poetry&max_price=20&min_rating=4')
            ->assertOk()
            ->assertJsonPath('data.*.id', [$match->id]);
    }

    public function test_it_sorts_by_price_descending(): void
    {
        $cheap = Book::factory()->create(['price_cents' => 1000]);
        $expensive = Book::factory()->create(['price_cents' => 5000]);
        $middle = Book::factory()->create(['price_cents' => 3000]);

        $this->getJson('/books?sort=-price')
            ->assertJsonPath('data.*.id', [$expensive->id, $middle->id, $cheap->id]);
    }

    public function test_pagination_links_keep_the_filters(): void
    {
        Book::factory()->count(3)->create(['rating' => 5]);

        $this->getJson('/books?min_rating=5&per_page=1')
            ->assertJsonPath('links.next', url('/books').'?min_rating=5&per_page=1&page=2');
    }

    #[DataProvider('invalidFilters')]
    public function test_it_rejects_invalid_filters(string $query, string $field): void
    {
        $this->getJson("/books?{$query}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);
    }

    public static function invalidFilters(): array
    {
        return [
            'price with three decimals' => ['min_price=10.555', 'min_price'],
            'price that is not a number' => ['max_price=cheap', 'max_price'],
            'negative price' => ['min_price=-1', 'min_price'],
            'max price below min price' => ['min_price=20&max_price=10', 'max_price'],
            'rating above five' => ['min_rating=6', 'min_rating'],
            'unknown sort' => ['sort=stock', 'sort'],
            'title longer than 255 characters' => ['title='.str_repeat('a', 256), 'title'],
            'page size above the limit' => ['per_page=101', 'per_page'],
        ];
    }

    public function test_it_shows_a_book_with_its_price_history(): void
    {
        $book = Book::factory()->create(['price_cents' => 4500]);
        $run = ScrapeRun::factory()->create();
        PriceHistoryEntry::create(['book_id' => $book->id, 'scrape_run_id' => $run->id, 'price_cents' => 5177, 'recorded_at' => now()->subDay()]);
        PriceHistoryEntry::create(['book_id' => $book->id, 'scrape_run_id' => $run->id, 'price_cents' => 4500, 'recorded_at' => now()]);

        $this->getJson("/books/{$book->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $book->id)
            ->assertJsonPath('data.price', '45.00')
            ->assertJsonPath('data.price_history.*.price', ['45.00', '51.77'])
            ->assertJsonPath('data.price_history.0.scrape_run_id', $run->id);
    }

    public function test_an_unknown_book_is_not_found(): void
    {
        $this->getJson('/books/999')->assertNotFound();
    }
}
