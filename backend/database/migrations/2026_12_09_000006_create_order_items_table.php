<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('offer_id')->constrained();
            $table->foreignId('product_key_id')->constrained('product_keys');
            $table->unsignedInteger('price_cents'); // price at purchase time, copied from the offer
            $table->timestamps();

            // Deliberately NOT unique on product_key_id: after an order expires its key can be
            // reserved by another order. product_keys.order_id says who really holds it.
            $table->index('order_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_items');
    }
};
