<?php

use App\Http\Controllers\ApplicationController;
use App\Http\Controllers\AdminDashboardController;
use App\Http\Controllers\AuthController;
use Illuminate\Support\Facades\Route;

Route::get('/', [ApplicationController::class, 'index'])->name('shop');
Route::get('/catalogo', [ApplicationController::class, 'catalog'])->name('catalog');
Route::get('/producto/{id}', [ApplicationController::class, 'show'])->name('product.show');

Route::get('/login', [AuthController::class, 'showLogin'])->name('login');

Route::get('/register', [AuthController::class, 'showRegister'])->name('register');

Route::get('/cart', function() {
    return view('cart.cart');
})->name('cart');

Route::get('/panel', function() {
    return view('userPanel');
})->name('panel');

Route::get('/favoritos', function() {
    return view('favorites');
})->name('favorites');

Route::middleware('admin.web')->group(function () {
    Route::get('/admin', [AdminDashboardController::class, 'index'])->name('admin.dashboard');
    Route::get('/admin/categorias', [AdminDashboardController::class, 'categories'])->name('admin.categories');
    Route::get('/admin/productos', [AdminDashboardController::class, 'products'])->name('admin.products');
});
