<?php

namespace App\Scraping\Data;

final readonly class CataloguePage
{
    public function __construct(
        public array $bookUrls,
        public int $totalPages,
    ) {}
}
