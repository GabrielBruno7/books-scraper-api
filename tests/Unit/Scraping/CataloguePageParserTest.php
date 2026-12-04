<?php

namespace Tests\Unit\Scraping;

use App\Scraping\Data\CataloguePage;
use App\Scraping\Parsers\CataloguePageParser;
use PHPUnit\Framework\TestCase;

class CataloguePageParserTest extends TestCase
{
    private const FIRST_PAGE_URL = 'https://books.toscrape.com/catalogue/page-1.html';

    public function test_it_extracts_the_absolute_url_of_every_book_on_the_page(): void
    {
        $page = $this->parse('catalogue-page-1.html', self::FIRST_PAGE_URL);

        $this->assertCount(20, $page->bookUrls);
        $this->assertSame(
            'https://books.toscrape.com/catalogue/a-light-in-the-attic_1000/index.html',
            $page->bookUrls[0],
        );
    }

    public function test_it_reads_the_total_number_of_pages(): void
    {
        $this->assertSame(50, $this->parse('catalogue-page-1.html', self::FIRST_PAGE_URL)->totalPages);
    }

    public function test_it_reads_the_total_number_of_pages_on_the_last_page(): void
    {
        $page = $this->parse('catalogue-page-50.html', 'https://books.toscrape.com/catalogue/page-50.html');

        $this->assertSame(50, $page->totalPages);
        $this->assertCount(20, $page->bookUrls);
    }

    public function test_a_catalogue_without_pager_has_a_single_page(): void
    {
        $page = (new CataloguePageParser)->parse('<html><body></body></html>', self::FIRST_PAGE_URL);

        $this->assertSame(1, $page->totalPages);
        $this->assertSame([], $page->bookUrls);
    }

    private function parse(string $fixture, string $url): CataloguePage
    {
        return (new CataloguePageParser)->parse(file_get_contents(__DIR__."/../../Fixtures/{$fixture}"), $url);
    }
}
