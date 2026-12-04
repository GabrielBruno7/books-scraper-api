<?php

namespace App\Scraping;

final class CataloguePageUrl
{
    public static function for(int $page): string
    {
        return str_replace('{page}', (string) $page, config('scraper.catalogue_page_url'));
    }
}
