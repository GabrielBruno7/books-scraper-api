<?php

namespace Tests\Unit\Scraping;

use App\Scraping\Data\ScrapedBook;
use App\Scraping\Exceptions\PageParsingException;
use App\Scraping\Parsers\BookPageParser;
use PHPUnit\Framework\TestCase;

class BookPageParserTest extends TestCase
{
    private const BOOK_URL = 'https://books.toscrape.com/catalogue/a-light-in-the-attic_1000/index.html';

    public function test_it_extracts_every_field_of_the_book(): void
    {
        $book = $this->parse($this->fixture());

        $this->assertSame('a897fe39b1053632', $book->upc);
        $this->assertSame('A Light in the Attic', $book->title);
        $this->assertSame(5177, $book->price->cents);
        $this->assertSame(22, $book->stock);
        $this->assertSame(3, $book->rating);
        $this->assertSame('Poetry', $book->category);
        $this->assertSame(self::BOOK_URL, $book->url);
    }

    public function test_an_out_of_stock_book_has_zero_stock(): void
    {
        $html = str_replace('In stock (22 available)', 'Out of stock', $this->fixture());

        $this->assertSame(0, $this->parse($html)->stock);
    }

    public function test_it_reads_every_star_rating(): void
    {
        $html = str_replace('star-rating Three', 'star-rating Five', $this->fixture());

        $this->assertSame(5, $this->parse($html)->rating);
    }

    public function test_it_fails_when_the_page_is_not_a_book_page(): void
    {
        $this->expectException(PageParsingException::class);

        $this->parse('<html><body><h1>Not found</h1></body></html>');
    }

    public function test_it_fails_when_the_upc_is_missing(): void
    {
        $html = str_replace('<th>UPC</th>', '<th>Code</th>', $this->fixture());

        $this->expectException(PageParsingException::class);
        $this->expectExceptionMessage('UPC');

        $this->parse($html);
    }

    private function parse(string $html): ScrapedBook
    {
        return (new BookPageParser)->parse($html, self::BOOK_URL);
    }

    private function fixture(): string
    {
        return file_get_contents(__DIR__.'/../../Fixtures/book-detail.html');
    }
}
