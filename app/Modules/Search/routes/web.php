<?php

declare(strict_types=1);

use App\Modules\Search\Http\Controllers\SearchController;
use Illuminate\Support\Facades\Route;

Route::get('/recherche', [SearchController::class, 'index'])->name('search');
// Appelé à chaque frappe : débit borné par IP.
Route::get('/recherche/suggest', [SearchController::class, 'suggest'])->middleware('throttle:120,1')->name('search.suggest');
