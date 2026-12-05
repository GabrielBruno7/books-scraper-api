<?php

namespace App\Http\Requests;

use App\Queries\BookFilters;
use App\Queries\BookSort;
use App\ValueObjects\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListBooksRequest extends FormRequest
{
    private const DEFAULT_PER_PAGE = 20;

    private const MAX_PER_PAGE = 100;

    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'string', 'max:255'],
            'category' => ['sometimes', 'string', 'max:255'],
            'min_price' => ['sometimes', 'bail', 'numeric', 'decimal:0,2', 'min:0'],
            'max_price' => ['sometimes', 'bail', 'numeric', 'decimal:0,2', 'min:0', Rule::when($this->has('min_price'), 'gte:min_price')],
            'min_rating' => ['sometimes', 'integer', 'between:1,5'],
            'sort' => ['sometimes', Rule::enum(BookSort::class)],
            'per_page' => ['sometimes', 'integer', 'between:1,'.self::MAX_PER_PAGE],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    public function filters(): BookFilters
    {
        return new BookFilters(
            title: $this->validated('title'),
            categorySlug: $this->validated('category'),
            minPrice: $this->money('min_price'),
            maxPrice: $this->money('max_price'),
            minRating: $this->has('min_rating') ? $this->integer('min_rating') : null,
            sort: $this->enum('sort', BookSort::class),
        );
    }

    public function perPage(): int
    {
        return $this->integer('per_page', self::DEFAULT_PER_PAGE);
    }

    private function money(string $field): ?Money
    {
        $amount = $this->validated($field);

        return $amount === null ? null : Money::fromDecimal((string) $amount);
    }
}
