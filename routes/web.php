<?php

use Illuminate\Support\Facades\Route;

Route::redirect('/', '/users')->name('home');
Route::get('/users', [App\Http\Controllers\UserController::class, 'index'])->name('users.index');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');
});

require __DIR__.'/settings.php';
