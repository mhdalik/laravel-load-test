<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Event;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BookingController extends Controller
{
    public function store(Request $request, Event $event): JsonResponse
    {
        $data = $request->validate([
            // DNS checks are better handled asynchronously; doing them here adds a network
            // dependency and unpredictable latency to every high-traffic write.
            'email' => ['required', 'email:rfc', 'max:255'],
            'seats' => ['required', 'integer', 'min:1', 'max:10'],
            'idempotency_key' => ['required', 'uuid'],
        ]);

        $booking = DB::transaction(function () use ($data, $event): Booking {
            // This row lock prevents overselling when requests arrive concurrently.
            $lockedEvent = Event::query()->lockForUpdate()->findOrFail($event->id);

            $existing = Booking::query()
                ->where('event_id', $lockedEvent->id)
                ->where('idempotency_key', $data['idempotency_key'])
                ->first();

            if ($existing) {
                return $existing;
            }

            if (($lockedEvent->capacity - $lockedEvent->booked_seats) < $data['seats']) {
                throw ValidationException::withMessages(['seats' => 'Not enough seats remain.']);
            }

            $booking = $lockedEvent->bookings()->create([
                ...$data,
                'status' => 'confirmed',
            ]);

            $lockedEvent->increment('booked_seats', $data['seats']);

            return $booking;
        }, attempts: 3);

        return response()->json([
            'booking_id' => $booking->id,
            'status' => $booking->status,
            'event_id' => $booking->event_id,
            'seats' => $booking->seats,
        ], 201);
    }
}
