<?php

namespace App\Scraping\Exceptions;

use RuntimeException;

final class PageParsingException extends RuntimeException
{
    public static function missing(string $field, string $url): self
    {
        return new self("Could not find the {$field} on page [{$url}].");
    }
}
