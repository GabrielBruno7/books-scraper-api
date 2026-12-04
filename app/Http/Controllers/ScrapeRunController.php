<?php

namespace App\Http\Controllers;

use App\Actions\StartScrape;
use App\Http\Resources\ScrapeRunResource;
use App\Models\ScrapeRun;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class ScrapeRunController extends Controller
{
    public function store(StartScrape $startScrape): JsonResponse
    {
        $run = $startScrape->handle();

        return ScrapeRunResource::make($run->refresh())
            ->response()
            ->setStatusCode(Response::HTTP_ACCEPTED)
            ->header('Location', route('scrape-runs.show', $run));
    }

    public function show(ScrapeRun $scrapeRun): ScrapeRunResource
    {
        return ScrapeRunResource::make($scrapeRun->load('failures'));
    }
}
