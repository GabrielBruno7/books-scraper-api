<?php

namespace App\Models;

use App\ValueObjects\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['book_id', 'scrape_run_id', 'price_cents', 'recorded_at'])]
#[WithoutTimestamps]
class PriceHistoryEntry extends Model
{
    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }

    public function scrapeRun(): BelongsTo
    {
        return $this->belongsTo(ScrapeRun::class);
    }

    protected function price(): Attribute
    {
        return Attribute::get(fn (): Money => Money::fromCents($this->price_cents));
    }

    protected function casts(): array
    {
        return [
            'price_cents' => 'integer',
            'recorded_at' => 'datetime',
        ];
    }
}
