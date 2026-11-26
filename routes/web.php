<?php

use App\Http\Controllers\BookingController;
use App\Models\Event;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return Event::query()->orderBy('starts_at')->simplePaginate(20);
});

Route::get('/events/{event}', fn (Event $event) => view('events.show', compact('event')))->name('events.show');
Route::post('/events/{event}/bookings', [BookingController::class, 'store'])
    ->middleware('throttle:booking-write')
    ->name('events.bookings.store');
