<?php

namespace App\Scraping\Http;

use App\Scraping\Contracts\PageFetcher;
use App\Scraping\Data\FetchedPages;
use App\Scraping\Exceptions\PageFetchException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpClient;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Throwable;

final class HttpPageFetcher implements PageFetcher
{
    public function __construct(
        private readonly HttpClient $http,
        private readonly int $concurrency,
        private readonly int $timeoutSeconds,
        private readonly int $tries,
        private readonly int $retryDelayMs,
        private readonly string $userAgent,
    ) {}

    public function fetch(string $url): string
    {
        try {
            $response = $this->configure($this->http->createPendingRequest())->get($url);
        } catch (Throwable $reason) {
            throw PageFetchException::unreachable($url, $reason);
        }

        return $this->htmlFrom($response, $url);
    }

    public function fetchMany(array $urls): FetchedPages
    {
        $responses = $this->http->pool(
            fn (Pool $pool): array => array_map(
                fn (string $url) => $this->configure($pool->as($url))->get($url),
                $urls,
            ),
            $this->concurrency,
        );

        $htmlByUrl = [];
        $failureReasonByUrl = [];

        foreach ($urls as $url) {
            try {
                $htmlByUrl[$url] = $this->htmlFrom($responses[$url], $url);
            } catch (PageFetchException $failure) {
                $failureReasonByUrl[$url] = $failure->getMessage();
            }
        }

        return new FetchedPages($htmlByUrl, $failureReasonByUrl);
    }

    private function configure(PendingRequest $request): PendingRequest
    {
        return $request
            ->withUserAgent($this->userAgent)
            ->timeout($this->timeoutSeconds)
            ->retry(
                $this->tries,
                fn (int $attempt): int => $this->retryDelayMs * 2 ** ($attempt - 1),
                fn (Throwable $failure): bool => $this->isTransient($failure),
                throw: false,
            );
    }

    private function isTransient(Throwable $failure): bool
    {
        if ($failure instanceof ConnectionException) {
            return true;
        }

        return $failure instanceof RequestException
            && ($failure->response->serverError() || $failure->response->tooManyRequests());
    }

    private function htmlFrom(Response|Throwable $response, string $url): string
    {
        if ($response instanceof Throwable) {
            throw PageFetchException::unreachable($url, $response);
        }

        if ($response->failed()) {
            throw PageFetchException::unsuccessfulStatus($url, $response->status());
        }

        return $response->body();
    }
}
