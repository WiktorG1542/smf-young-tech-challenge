<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\ReceiptController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'index')->name('login');
Route::view('/dashboard', 'dashboard');
Route::view('/api/docs', 'docs');

Route::prefix('api')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);

    Route::middleware('auth')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'me']);

        Route::get('/receipts', [ReceiptController::class, 'index']);
        Route::post('/receipts', [ReceiptController::class, 'store']);
        Route::get('/receipts/{id}', [ReceiptController::class, 'show'])->whereNumber('id');
        Route::delete('/receipts/{id}', [ReceiptController::class, 'destroy'])->whereNumber('id');
        Route::post('/receipts/{id}/process', [ReceiptController::class, 'process'])->whereNumber('id');
        Route::get('/receipts/{id}/status', [ReceiptController::class, 'status'])->whereNumber('id');
        Route::get('/receipts/{id}/json', [ReceiptController::class, 'json'])->whereNumber('id');

        Route::get('/invoices', [InvoiceController::class, 'index']);
        Route::post('/invoices', [InvoiceController::class, 'store']);
        Route::get('/invoices/{id}', [InvoiceController::class, 'show'])->whereNumber('id');
        Route::put('/invoices/{id}', [InvoiceController::class, 'update'])->whereNumber('id');
        Route::delete('/invoices/{id}', [InvoiceController::class, 'destroy'])->whereNumber('id');
    });
});
