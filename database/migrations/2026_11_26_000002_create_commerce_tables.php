<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('sku')->unique();
            $table->string('name');
            $table->string('category')->index();
            $table->unsignedInteger('price_cents');
            $table->unsignedInteger('stock_on_hand');
            $table->timestamps();
            $table->index(['category', 'id']);
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('customer_email')->index();
            $table->uuid('idempotency_key')->unique();
            $table->string('status')->default('pending_payment')->index();
            $table->unsignedInteger('total_cents');
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained();
            $table->string('sku');
            $table->unsignedSmallInteger('quantity');
            $table->unsignedInteger('unit_price_cents');
            $table->timestamps();
            $table->index(['product_id', 'created_at']);
        });

        Schema::create('payment_webhooks', function (Blueprint $table) {
            $table->id();
            $table->string('provider_event_id')->unique();
            $table->string('provider_payment_id')->nullable()->index();
            $table->foreignId('order_id')->nullable()->constrained();
            $table->string('event_type');
            $table->json('payload');
            $table->timestamps();
        });

        Schema::create('outbox_messages', function (Blueprint $table) {
            $table->id();
            $table->string('topic')->index();
            $table->json('payload');
            $table->timestamp('processed_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outbox_messages');
        Schema::dropIfExists('payment_webhooks');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('products');
    }
};
