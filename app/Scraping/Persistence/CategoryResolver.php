<?php

namespace App\Scraping\Persistence;

use App\Models\Category;
use Illuminate\Support\Str;

final class CategoryResolver
{
    private array $resolvedBySlug = [];

    public function resolve(string $name): Category
    {
        $slug = Str::slug($name);

        return $this->resolvedBySlug[$slug] ??= Category::firstWhere('slug', $slug)
            ?? Category::createOrFirst(['slug' => $slug], ['name' => $name]);
    }
}
