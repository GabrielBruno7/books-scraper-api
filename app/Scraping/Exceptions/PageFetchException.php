<?php

namespace App\Scraping\Exceptions;

use RuntimeException;
use Throwable;

final class PageFetchException extends RuntimeException
{
    public static function unsuccessfulStatus(string $url, int $status): self
    {
        return new self("Page [{$url}] answered with HTTP status {$status}.");
    }

    public static function unreachable(string $url, Throwable $reason): self
    {
        return new self("Page [{$url}] could not be fetched: {$reason->getMessage()}", previous: $reason);
    }
}
