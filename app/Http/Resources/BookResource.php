<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BookResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'upc' => $this->upc,
            'title' => $this->title,
            'price' => $this->price->toDecimal(),
            'currency' => config('scraper.currency'),
            'stock' => $this->stock,
            'rating' => $this->rating,
            'category' => CategoryResource::make($this->whenLoaded('category')),
            'url' => $this->url,
            'price_history' => PriceHistoryEntryResource::collection($this->whenLoaded('priceHistory')),
            'last_seen_at' => $this->last_seen_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
