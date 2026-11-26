<?php

namespace Tests\Feature;

use App\Models\Event;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class BookingTest extends TestCase
{
    use RefreshDatabase;

    public function test_booking_is_idempotent_and_does_not_double_count_seats(): void
    {
        $event = Event::create(['name' => 'Lab', 'starts_at' => now(), 'capacity' => 2]);
        $payload = ['email' => 'buyer@example.test', 'seats' => 2, 'idempotency_key' => (string) Str::uuid()];

        $this->postJson(route('events.bookings.store', $event), $payload)->assertCreated();
        $this->postJson(route('events.bookings.store', $event), $payload)->assertCreated();

        $this->assertDatabaseCount('bookings', 1);
        $this->assertDatabaseHas('events', ['id' => $event->id, 'booked_seats' => 2]);
    }

    public function test_it_rejects_an_oversold_event(): void
    {
        $event = Event::create(['name' => 'Sold out', 'starts_at' => now(), 'capacity' => 1, 'booked_seats' => 1]);

        $this->postJson(route('events.bookings.store', $event), [
            'email' => 'buyer@example.test', 'seats' => 1, 'idempotency_key' => (string) Str::uuid(),
        ])->assertUnprocessable()->assertJsonValidationErrors('seats');
    }
}
