<?php

namespace App\Models;

use App\ValueObjects\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['category_id', 'upc', 'title', 'price_cents', 'stock', 'rating', 'url', 'last_seen_at'])]
class Book extends Model
{
    use HasFactory;

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function priceHistory(): HasMany
    {
        return $this->hasMany(PriceHistoryEntry::class)->latest('recorded_at');
    }

    protected function price(): Attribute
    {
        return Attribute::get(fn (): Money => Money::fromCents($this->price_cents));
    }

    protected function casts(): array
    {
        return [
            'price_cents' => 'integer',
            'stock' => 'integer',
            'rating' => 'integer',
            'last_seen_at' => 'datetime',
        ];
    }
}
