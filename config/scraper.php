<?php

return [
    'catalogue_page_url' => env('SCRAPER_CATALOGUE_PAGE_URL', 'https://books.toscrape.com/catalogue/page-{page}.html'),
    'currency' => 'GBP',
    'concurrency' => (int) env('SCRAPER_CONCURRENCY', 10),
    'timeout_seconds' => (int) env('SCRAPER_TIMEOUT_SECONDS', 10),
    'tries' => (int) env('SCRAPER_TRIES', 3),
    'retry_delay_ms' => (int) env('SCRAPER_RETRY_DELAY_MS', 500),
    'stale_after_minutes' => (int) env('SCRAPER_STALE_AFTER_MINUTES', 5),
    'user_agent' => env('SCRAPER_USER_AGENT', 'BooksScraperAPI/1.0 (technical challenge)'),
];
