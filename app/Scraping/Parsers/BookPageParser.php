<?php

namespace App\Scraping\Parsers;

use App\Scraping\Data\ScrapedBook;
use App\Scraping\Exceptions\PageParsingException;
use App\ValueObjects\Money;
use Symfony\Component\DomCrawler\Crawler;

final class BookPageParser
{
    private const RATINGS = ['One' => 1, 'Two' => 2, 'Three' => 3, 'Four' => 4, 'Five' => 5];

    private const PRICE_PATTERN = '/(?<amount>\d+(?:\.\d{1,2})?)/';

    private const STOCK_PATTERN = '/\((?<quantity>\d+) available\)/';

    private const CATEGORY_BREADCRUMB_POSITION = 2;

    public function parse(string $html, string $url): ScrapedBook
    {
        $page = new Crawler($html, $url);
        $product = $page->filter('article.product_page');

        if ($product->count() === 0) {
            throw PageParsingException::missing('product', $url);
        }

        return new ScrapedBook(
            upc: $this->productInformation($product, 'UPC', $url),
            title: $this->requiredText($product->filter('.product_main h1'), 'title', $url),
            price: $this->price($product, $url),
            stock: $this->stock($product, $url),
            rating: $this->rating($product, $url),
            category: $this->category($page, $url),
            url: $url,
        );
    }

    private function price(Crawler $product, string $url): Money
    {
        $price = $this->requiredText($product->filter('.product_main .price_color'), 'price', $url);

        if (! preg_match(self::PRICE_PATTERN, $price, $matches)) {
            throw PageParsingException::missing('price', $url);
        }

        return Money::fromDecimal($matches['amount']);
    }

    private function stock(Crawler $product, string $url): int
    {
        $availability = $this->productInformation($product, 'Availability', $url);

        if (preg_match(self::STOCK_PATTERN, $availability, $matches)) {
            return (int) $matches['quantity'];
        }

        return 0;
    }

    private function rating(Crawler $product, string $url): int
    {
        $classes = $product->filter('.product_main .star-rating')->attr('class') ?? '';

        foreach (explode(' ', $classes) as $class) {
            if (isset(self::RATINGS[$class])) {
                return self::RATINGS[$class];
            }
        }

        throw PageParsingException::missing('rating', $url);
    }

    private function category(Crawler $page, string $url): string
    {
        $breadcrumb = $page->filter('ul.breadcrumb li a');

        if ($breadcrumb->count() <= self::CATEGORY_BREADCRUMB_POSITION) {
            throw PageParsingException::missing('category', $url);
        }

        return trim($breadcrumb->eq(self::CATEGORY_BREADCRUMB_POSITION)->text());
    }

    private function productInformation(Crawler $product, string $label, string $url): string
    {
        $rows = $product
            ->filter('table tr')
            ->reduce(fn (Crawler $row): bool => trim($row->filter('th')->text('')) === $label);

        return $this->requiredText($rows->filter('td'), $label, $url);
    }

    private function requiredText(Crawler $node, string $field, string $url): string
    {
        if ($node->count() === 0) {
            throw PageParsingException::missing($field, $url);
        }

        return trim($node->first()->text());
    }
}
