<?php

use App\Http\Controllers\ProductSearchController;
use Illuminate\Support\Facades\Route;

Route::get('/health', [ProductSearchController::class, 'health']);
Route::get('/products/search', [ProductSearchController::class, 'search']);
Route::get('/products/search-ranked', [ProductSearchController::class, 'searchRanked']);
Route::get('/products/{id}', [ProductSearchController::class, 'show'])->whereNumber('id');
