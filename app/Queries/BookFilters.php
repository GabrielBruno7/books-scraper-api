<?php

namespace App\Queries;

use App\ValueObjects\Money;
use Illuminate\Database\Eloquent\Builder;

final readonly class BookFilters
{
    public function __construct(
        public ?string $title = null,
        public ?string $categorySlug = null,
        public ?Money $minPrice = null,
        public ?Money $maxPrice = null,
        public ?int $minRating = null,
        public ?BookSort $sort = null,
    ) {}

    public function apply(Builder $query): Builder
    {
        $query
            ->when($this->title, fn (Builder $query, string $title) => $query->whereRaw("title LIKE ? ESCAPE '!'", ['%'.$this->escapeLike($title).'%']))
            ->when($this->categorySlug, fn (Builder $query, string $slug) => $query->whereRelation('category', 'slug', $slug))
            ->when($this->minPrice, fn (Builder $query, Money $price) => $query->where('price_cents', '>=', $price->cents))
            ->when($this->maxPrice, fn (Builder $query, Money $price) => $query->where('price_cents', '<=', $price->cents))
            ->when($this->minRating, fn (Builder $query, int $rating) => $query->where('rating', '>=', $rating));

        return $this->sort?->apply($query) ?? $query->orderBy('id');
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
    }
}
