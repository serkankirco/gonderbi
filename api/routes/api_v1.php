<?php

use App\Http\Api\V1\CategoryController;
use App\Http\Api\V1\HomeController;
use App\Http\Api\V1\ProductController;
use App\Http\Api\V1\SitemapController;
use App\Http\Api\V1\SuggestController;
use Illuminate\Support\Facades\Route;

// Vitrin API (salt okunur katalog). Yalnız aktif ürünler; iç alanlar (maliyet, tedarikçi) dönmez.
Route::get('products', [ProductController::class, 'index'])->name('products.index');
Route::get('products/{id}', [ProductController::class, 'show'])->name('products.show');
Route::get('categories', [CategoryController::class, 'index'])->name('categories.index');
Route::get('categories/{id}', [CategoryController::class, 'show'])->name('categories.show');
Route::get('home', HomeController::class)->name('home');
Route::get('search/suggest', SuggestController::class)->name('search.suggest');
Route::get('sitemap/products', [SitemapController::class, 'products'])->name('sitemap.products');
Route::get('sitemap/categories', [SitemapController::class, 'categories'])->name('sitemap.categories');
