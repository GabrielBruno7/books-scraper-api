<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PriceHistoryEntryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'price' => $this->price->toDecimal(),
            'recorded_at' => $this->recorded_at,
            'scrape_run_id' => $this->scrape_run_id,
        ];
    }
}
