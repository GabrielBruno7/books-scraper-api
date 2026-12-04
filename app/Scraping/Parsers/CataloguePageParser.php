<?php

namespace App\Scraping\Parsers;

use App\Scraping\Data\CataloguePage;
use App\Scraping\Exceptions\PageParsingException;
use Symfony\Component\DomCrawler\Crawler;

final class CataloguePageParser
{
    private const TOTAL_PAGES_PATTERN = '/Page \d+ of (?<total>\d+)/';

    public function parse(string $html, string $pageUrl): CataloguePage
    {
        $page = new Crawler($html, $pageUrl);

        return new CataloguePage(
            bookUrls: $this->bookUrls($page),
            totalPages: $this->totalPages($page, $pageUrl),
        );
    }

    private function bookUrls(Crawler $page): array
    {
        return $page
            ->filter('article.product_pod h3 a')
            ->each(fn (Crawler $link): string => $link->link()->getUri());
    }

    private function totalPages(Crawler $page, string $pageUrl): int
    {
        $pager = $page->filter('ul.pager li.current');

        if ($pager->count() === 0) {
            return 1;
        }

        if (! preg_match(self::TOTAL_PAGES_PATTERN, $pager->text(), $matches)) {
            throw PageParsingException::missing('page count', $pageUrl);
        }

        return (int) $matches['total'];
    }
}
