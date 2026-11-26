<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ScaleLabController extends Controller
{
    public function catalog(Request $request): JsonResponse
    {
        $data = $request->validate(['category' => ['nullable', 'string', 'max:80'], 'page' => ['nullable', 'integer', 'min:1']]);
        $cacheVersion = Cache::get('catalog-version', 1);
        $cacheKey = 'catalog:'.$cacheVersion.':'.sha1(json_encode($data));

        $payload = Cache::remember($cacheKey, now()->addSeconds(30), function () use ($data): array {
            $query = DB::table('products')->select('id', 'sku', 'name', 'category', 'price_cents', 'stock_on_hand');
            if (! empty($data['category'])) {
                $query->where('category', $data['category']);
            }

            return $query->orderBy('id')->paginate(30)->toArray();
        });

        return response()->json($payload);
    }

    public function checkout(Request $request): JsonResponse
    {
        $data = $request->validate([
            'customer_email' => ['required', 'email:rfc', 'max:255'],
            'idempotency_key' => ['required', 'uuid'],
            'lines' => ['required', 'array', 'min:1', 'max:20'],
            'lines.*.product_id' => ['required', 'integer', 'distinct', 'exists:products,id'],
            'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:20'],
        ]);

        $order = DB::transaction(function () use ($data) {
            // Lock in stable order: reduces deadlocks when carts contain multiple products.
            $ids = collect($data['lines'])->pluck('product_id')->sort()->values();
            $products = DB::table('products')->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $existing = DB::table('orders')->where('idempotency_key', $data['idempotency_key'])->first();
            if ($existing) {
                return $existing;
            }

            $total = 0;
            foreach ($data['lines'] as $line) {
                $product = $products[$line['product_id']];
                if ($product->stock_on_hand < $line['quantity']) {
                    throw ValidationException::withMessages(['lines' => "Insufficient stock for {$product->sku}."]);
                }
                $total += $product->price_cents * $line['quantity'];
            }

            $orderId = DB::table('orders')->insertGetId([
                'customer_email' => $data['customer_email'], 'idempotency_key' => $data['idempotency_key'],
                'status' => 'pending_payment', 'total_cents' => $total, 'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ($data['lines'] as $line) {
                $product = $products[$line['product_id']];
                DB::table('products')->where('id', $product->id)->decrement('stock_on_hand', $line['quantity']);
                DB::table('order_items')->insert(['order_id' => $orderId, 'product_id' => $product->id, 'sku' => $product->sku, 'quantity' => $line['quantity'], 'unit_price_cents' => $product->price_cents, 'created_at' => now(), 'updated_at' => now()]);
            }

            DB::table('outbox_messages')->insert(['topic' => 'order.created', 'payload' => json_encode(['order_id' => $orderId]), 'created_at' => now(), 'updated_at' => now()]);

            return DB::table('orders')->find($orderId);
        }, attempts: 3);

        // Do not flush the cache: that could erase shared rate-limit counters or unrelated data.
        Cache::add('catalog-version', 1, now()->addYear());
        Cache::increment('catalog-version');

        return response()->json(['order_id' => $order->id, 'status' => $order->status, 'total_cents' => $order->total_cents], 201);
    }

    public function paymentWebhook(Request $request): JsonResponse
    {
        $data = $request->validate([
            'provider_event_id' => ['required', 'string', 'max:120'],
            'provider_payment_id' => ['required', 'string', 'max:120'],
            'order_id' => ['required', 'integer', 'exists:orders,id'],
            'event_type' => ['required', 'in:payment.succeeded,payment.failed'],
        ]);

        $result = DB::transaction(function () use ($data) {
            if (DB::table('payment_webhooks')->where('provider_event_id', $data['provider_event_id'])->exists()) {
                return 'duplicate';
            }

            DB::table('payment_webhooks')->insert([...$data, 'payload' => json_encode($data), 'created_at' => now(), 'updated_at' => now()]);
            $order = DB::table('orders')->where('id', $data['order_id'])->lockForUpdate()->first();
            if ($data['event_type'] === 'payment.succeeded' && $order->status === 'pending_payment') {
                DB::table('orders')->where('id', $order->id)->update(['status' => 'paid', 'updated_at' => now()]);
                DB::table('outbox_messages')->insert(['topic' => 'payment.received', 'payload' => json_encode(['order_id' => $order->id]), 'created_at' => now(), 'updated_at' => now()]);
            }

            return 'processed';
        }, attempts: 3);

        return response()->json(['result' => $result]);
    }

    public function importLeads(Request $request): JsonResponse
    {
        $data = $request->validate([
            'records' => ['required', 'array', 'min:1', 'max:500'],
            'records.*.external_id' => ['required', 'string', 'max:100'],
            'records.*.email' => ['nullable', 'email:rfc', 'max:255'],
            'records.*.company' => ['nullable', 'string', 'max:255'],
            'records.*.stage' => ['required', 'in:new,qualified,won,lost'],
        ]);
        $now = now();
        $records = collect($data['records'])->map(fn (array $record) => [...$record, 'created_at' => $now, 'updated_at' => $now])->all();

        DB::table('crm_leads')->upsert($records, ['external_id'], ['email', 'company', 'stage', 'updated_at']);

        return response()->json(['upserted' => count($records)], 202);
    }

    public function postJournal(Request $request): JsonResponse
    {
        $data = $request->validate([
            'reference' => ['required', 'string', 'max:100'], 'posted_on' => ['required', 'date'], 'description' => ['nullable', 'string', 'max:500'],
            'lines' => ['required', 'array', 'min:2', 'max:100'], 'lines.*.account_code' => ['required', 'string', 'max:40'],
            'lines.*.debit' => ['required', 'numeric', 'min:0'], 'lines.*.credit' => ['required', 'numeric', 'min:0'],
        ]);
        $debits = collect($data['lines'])->sum('debit');
        $credits = collect($data['lines'])->sum('credit');
        if (round($debits, 2) !== round($credits, 2) || $debits <= 0) {
            throw ValidationException::withMessages(['lines' => 'Journal debits and credits must balance and be positive.']);
        }

        $entryId = DB::transaction(function () use ($data) {
            $id = DB::table('journal_entries')->insertGetId(['reference' => $data['reference'], 'posted_on' => $data['posted_on'], 'description' => $data['description'] ?? null, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('journal_lines')->insert(collect($data['lines'])->map(fn (array $line) => [...$line, 'journal_entry_id' => $id, 'created_at' => now(), 'updated_at' => now()])->all());
            DB::table('outbox_messages')->insert(['topic' => 'journal.posted', 'payload' => json_encode(['journal_entry_id' => $id]), 'created_at' => now(), 'updated_at' => now()]);

            return $id;
        });

        return response()->json(['journal_entry_id' => $entryId], 201);
    }
}
