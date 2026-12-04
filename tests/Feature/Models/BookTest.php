<?php

namespace Tests\Feature\Models;

use App\Models\Book;
use App\Models\PriceHistoryEntry;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BookTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_exposes_its_price_as_money(): void
    {
        $book = Book::factory()->create(['price_cents' => 5177]);

        $this->assertSame('51.77', $book->price->toDecimal());
    }

    public function test_it_lists_its_price_history_newest_first(): void
    {
        $book = Book::factory()->create();
        PriceHistoryEntry::create(['book_id' => $book->id, 'price_cents' => 1000, 'recorded_at' => now()->subDay()]);
        PriceHistoryEntry::create(['book_id' => $book->id, 'price_cents' => 1200, 'recorded_at' => now()]);

        $this->assertSame([1200, 1000], $book->priceHistory->pluck('price_cents')->all());
    }

    public function test_upc_is_unique(): void
    {
        Book::factory()->create(['upc' => 'a897fe39b1053632']);

        $this->expectException(UniqueConstraintViolationException::class);

        Book::factory()->create(['upc' => 'a897fe39b1053632']);
    }
}
