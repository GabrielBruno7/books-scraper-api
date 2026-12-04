<?php

namespace App\Scraping;

use App\Models\ScrapeRun;
use App\Scraping\Contracts\PageFetcher;
use App\Scraping\Data\PageScrapeResult;
use App\Scraping\Exceptions\PageParsingException;
use App\Scraping\Parsers\BookPageParser;
use App\Scraping\Parsers\CataloguePageParser;
use App\Scraping\Persistence\ScrapedBookRecorder;

final class CataloguePageScraper
{
    public function __construct(
        private readonly PageFetcher $fetcher,
        private readonly CataloguePageParser $catalogueParser,
        private readonly BookPageParser $bookParser,
        private readonly ScrapedBookRecorder $recorder,
    ) {}

    public function totalPages(): int
    {
        $url = CataloguePageUrl::for(1);

        return $this->catalogueParser->parse($this->fetcher->fetch($url), $url)->totalPages;
    }

    public function scrape(ScrapeRun $run, int $page): PageScrapeResult
    {
        $url = CataloguePageUrl::for($page);
        $catalogue = $this->catalogueParser->parse($this->fetcher->fetch($url), $url);
        $bookPages = $this->fetcher->fetchMany($catalogue->bookUrls);

        $outcomes = [];
        $failureReasonByUrl = $bookPages->failureReasonByUrl;

        foreach ($bookPages->htmlByUrl as $bookUrl => $html) {
            try {
                $outcomes[] = $this->recorder->record($this->bookParser->parse($html, $bookUrl), $run);
            } catch (PageParsingException $failure) {
                $failureReasonByUrl[$bookUrl] = $failure->getMessage();
            }
        }

        return new PageScrapeResult($outcomes, $failureReasonByUrl);
    }
}
