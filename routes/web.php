<?php

use App\Http\Middleware\RequireAdmin;
use App\Http\Middleware\RequireVault;
use App\Livewire\Board;
use App\Livewire\Login;
use App\Livewire\Trash;
use App\Livewire\UserAdmin;
use App\Security\Vault;
use Illuminate\Support\Facades\Route;

Route::get('/login', Login::class)->name('login');

Route::middleware(RequireVault::class)->group(function () {
    Route::get('/', Board::class)->name('board');

    Route::post('/logout', function (Vault $vault) {
        $vault->close();

        return redirect()->route('login');
    })->name('logout');

    Route::middleware(RequireAdmin::class)->group(function () {
        Route::get('/users', UserAdmin::class)->name('users');
        Route::get('/trash', Trash::class)->name('trash');
    });
});
