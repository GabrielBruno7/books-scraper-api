<?php

namespace App\Exceptions;

use App\Http\Resources\ScrapeRunResource;
use App\Models\ScrapeRun;
use Illuminate\Http\JsonResponse;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

final class ScrapeAlreadyInProgress extends RuntimeException
{
    public function __construct(public readonly ScrapeRun $run)
    {
        parent::__construct('A scrape is already in progress.');
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'scrape_run' => ScrapeRunResource::make($this->run),
        ], Response::HTTP_CONFLICT);
    }
}
