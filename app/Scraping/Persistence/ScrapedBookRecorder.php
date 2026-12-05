<?php

namespace App\Scraping\Persistence;

use App\Models\Book;
use App\Models\Category;
use App\Models\ScrapeRun;
use App\Scraping\Data\ScrapedBook;
use App\Scraping\Enums\RecordOutcome;
use Illuminate\Support\Facades\DB;

final class ScrapedBookRecorder
{
    public function __construct(
        private readonly CategoryResolver $categories,
        private readonly PriceHistoryRecorder $priceHistory,
    ) {}

    public function record(ScrapedBook $scraped, ScrapeRun $run): RecordOutcome
    {
        $category = $this->categories->resolve($scraped->category);

        return DB::transaction(function () use ($scraped, $category, $run): RecordOutcome {
            $book = Book::firstOrNew(['upc' => $scraped->upc]);
            $book->fill($this->attributesFrom($scraped, $category));

            $outcome = $this->outcomeOf($book);
            $priceChanged = $book->isDirty('price_cents');

            $book->last_seen_at = now();
            $book->save();

            if ($priceChanged) {
                $this->priceHistory->record($book, $run);
            }

            return $outcome;
        });
    }

    private function attributesFrom(ScrapedBook $scraped, Category $category): array
    {
        return [
            'category_id' => $category->id,
            'title' => $scraped->title,
            'price_cents' => $scraped->price->cents,
            'stock' => $scraped->stock,
            'rating' => $scraped->rating,
            'url' => $scraped->url,
        ];
    }

    private function outcomeOf(Book $book): RecordOutcome
    {
        return match (true) {
            ! $book->exists => RecordOutcome::Created,
            $book->isDirty() => RecordOutcome::Updated,
            default => RecordOutcome::Unchanged,
        };
    }
}
