<?php

use App\Http\Api\V1\ProductController;
use Illuminate\Support\Facades\Route;

// Vitrin API (salt okunur katalog). Yalnız aktif ürünler; iç alanlar (maliyet, tedarikçi) dönmez.
Route::get('products', [ProductController::class, 'index'])->name('products.index');
Route::get('products/{id}', [ProductController::class, 'show'])->name('products.show');
