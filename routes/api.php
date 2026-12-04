<?php

use App\Http\Controllers\ScrapeRunController;
use Illuminate\Support\Facades\Route;

Route::post('/scrape', [ScrapeRunController::class, 'store'])->name('scrape-runs.store');
Route::get('/scrape/{scrapeRun}', [ScrapeRunController::class, 'show'])->name('scrape-runs.show');
