<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>{{ $event->name }}</title></head>
<body>
    <main>
        <h1>{{ $event->name }}</h1>
        <p>Starts {{ $event->starts_at->format('D, M j Y H:i') }} · <strong>{{ $event->capacity - $event->booked_seats }}</strong> seats left</p>
        <form id="booking-form">
            <label>Email <input name="email" type="email" required></label>
            <label>Seats <input name="seats" type="number" value="1" min="1" max="10" required></label>
            <button>Book now</button>
        </form>
        <pre id="result" aria-live="polite"></pre>
    </main>
    <script>
      document.getElementById('booking-form').addEventListener('submit', async (e) => {
        e.preventDefault();
        const form = new FormData(e.currentTarget);
        form.append('idempotency_key', crypto.randomUUID());
        const response = await fetch('{{ route('events.bookings.store', $event) }}', { method: 'POST', headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify(Object.fromEntries(form)) });
        document.getElementById('result').textContent = JSON.stringify(await response.json(), null, 2);
      });
    </script>
</body>
</html>
