<?php

namespace App\Queries;

use Illuminate\Database\Eloquent\Builder;

enum BookSort: string
{
    case PriceAscending = 'price';
    case PriceDescending = '-price';
    case RatingAscending = 'rating';
    case RatingDescending = '-rating';
    case Title = 'title';

    public function apply(Builder $query): Builder
    {
        return $query
            ->orderBy($this->column(), $this->direction())
            ->orderBy('id');
    }

    private function column(): string
    {
        return match ($this) {
            self::PriceAscending, self::PriceDescending => 'price_cents',
            self::RatingAscending, self::RatingDescending => 'rating',
            self::Title => 'title',
        };
    }

    private function direction(): string
    {
        return str_starts_with($this->value, '-') ? 'desc' : 'asc';
    }
}
