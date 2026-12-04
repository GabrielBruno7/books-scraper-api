<?php

namespace App\Scraping\Data;

final readonly class FetchedPages
{
    public function __construct(
        public array $htmlByUrl,
        public array $failureReasonByUrl,
    ) {}
}
