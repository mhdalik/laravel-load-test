<?php

namespace Database\Seeders;

use App\Models\Event;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        Event::query()->create([
            'name' => 'High Traffic Booking Lab',
            'starts_at' => now()->addWeek(),
            'capacity' => 1000,
        ]);

        $now = now();
        $categories = ['electronics', 'office', 'home', 'fitness', 'software'];
        $products = [];
        foreach (range(1, 500) as $number) {
            $products[] = [
                'sku' => sprintf('LAB-%05d', $number), 'name' => "Lab product {$number}",
                'category' => $categories[$number % count($categories)], 'price_cents' => 500 + ($number * 37),
                'stock_on_hand' => 5000, 'created_at' => $now, 'updated_at' => $now,
            ];
        }
        DB::table('products')->insert($products);

        $leads = [];
        foreach (range(1, 1000) as $number) {
            $leads[] = [
                'external_id' => "seed-{$number}", 'email' => "lead{$number}@example.test",
                'company' => "Company {$number}", 'stage' => 'new', 'created_at' => $now, 'updated_at' => $now,
            ];
        }
        DB::table('crm_leads')->insert($leads);
    }
}
