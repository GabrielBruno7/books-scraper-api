<?php

namespace App\Scraping\Data;

use App\ValueObjects\Money;

final readonly class ScrapedBook
{
    public function __construct(
        public string $upc,
        public string $title,
        public Money $price,
        public int $stock,
        public int $rating,
        public string $category,
        public string $url,
    ) {}
}
