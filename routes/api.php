<?php

use App\Http\Controllers\BookController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\ScrapeRunController;
use Illuminate\Support\Facades\Route;

Route::post('/scrape', [ScrapeRunController::class, 'store'])->name('scrape-runs.store');
Route::get('/scrape/{scrapeRun}', [ScrapeRunController::class, 'show'])->name('scrape-runs.show');

Route::get('/books', [BookController::class, 'index'])->name('books.index');
Route::get('/books/{book}', [BookController::class, 'show'])->name('books.show');

Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');

Route::get('/health', HealthController::class)->name('health');
