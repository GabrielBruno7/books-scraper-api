<?php

namespace App\Scraping\Contracts;

use App\Scraping\Data\FetchedPages;

interface PageFetcher
{
    public function fetch(string $url): string;

    public function fetchMany(array $urls): FetchedPages;
}
