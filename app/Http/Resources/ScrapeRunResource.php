<?php

namespace App\Http\Resources;

use App\Models\ScrapeFailure;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ScrapeRunResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status,
            'progress' => [
                'total_pages' => $this->total_pages,
                'processed_pages' => $this->processed_pages,
                'percentage' => $this->progressPercentage(),
            ],
            'books' => [
                'created' => $this->books_created,
                'updated' => $this->books_updated,
                'unchanged' => $this->books_unchanged,
                'failed' => $this->books_failed,
            ],
            'failures' => $this->whenLoaded('failures', fn () => $this->failures->map(fn (ScrapeFailure $failure): array => [
                'url' => $failure->url,
                'reason' => $failure->reason,
            ])),
            'error_message' => $this->error_message,
            'started_at' => $this->started_at,
            'finished_at' => $this->finished_at,
            'duration_seconds' => $this->durationInSeconds(),
            'created_at' => $this->created_at,
        ];
    }
}
