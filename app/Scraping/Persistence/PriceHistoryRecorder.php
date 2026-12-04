<?php

namespace App\Scraping\Persistence;

use App\Models\Book;
use App\Models\ScrapeRun;

final class PriceHistoryRecorder
{
    public function record(Book $book, ScrapeRun $run): void
    {
        $book->priceHistory()->create([
            'scrape_run_id' => $run->id,
            'price_cents' => $book->price_cents,
            'recorded_at' => now(),
        ]);
    }
}
