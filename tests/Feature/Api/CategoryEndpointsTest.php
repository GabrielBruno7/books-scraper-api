<?php

namespace Tests\Feature\Api;

use App\Models\Book;
use App\Models\Category;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoryEndpointsTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_lists_categories_by_name_with_their_book_count(): void
    {
        $travel = Category::factory()->create(['name' => 'Travel', 'slug' => 'travel']);
        $poetry = Category::factory()->create(['name' => 'Poetry', 'slug' => 'poetry']);
        Book::factory()->count(2)->for($travel)->create();

        $this->getJson('/categories')
            ->assertOk()
            ->assertExactJson(['data' => [
                ['id' => $poetry->id, 'name' => 'Poetry', 'slug' => 'poetry', 'books_count' => 0],
                ['id' => $travel->id, 'name' => 'Travel', 'slug' => 'travel', 'books_count' => 2],
            ]]);
    }
}
