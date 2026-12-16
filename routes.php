<?php

declare(strict_types=1);
use Illuminate\Support\Facades\Route;
use Logingrupa\CustomerCards\Classes\PrivateResponse;
use Logingrupa\CustomerCards\Classes\WalletController;

Route::middleware([PrivateResponse::class.':wallet', 'web'])->group(static function (): void {
    Route::get('/customer-cards/apple', WalletController::class)->name('customercards.apple');
    Route::get('/customer-cards/google', WalletController::class)->name('customercards.google');
});
