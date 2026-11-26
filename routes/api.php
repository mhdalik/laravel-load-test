<?php

use App\Http\Controllers\ScaleLabController;
use Illuminate\Support\Facades\Route;

Route::get('/catalog', [ScaleLabController::class, 'catalog'])->middleware('throttle:catalog-read');
Route::post('/checkout', [ScaleLabController::class, 'checkout'])->middleware('throttle:checkout');
Route::post('/webhooks/payment', [ScaleLabController::class, 'paymentWebhook'])->middleware('throttle:payment-webhook');
Route::post('/crm/leads/import', [ScaleLabController::class, 'importLeads'])->middleware('throttle:crm-import');
Route::post('/erp/journals', [ScaleLabController::class, 'postJournal'])->middleware('throttle:erp-write');
