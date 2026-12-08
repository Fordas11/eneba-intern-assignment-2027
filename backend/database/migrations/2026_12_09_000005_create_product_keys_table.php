<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('offer_id')->constrained()->cascadeOnDelete();
            $table->string('code')->unique(); // the digital key itself; unique so it can never be stocked twice
            $table->string('status')->default('available');
            // Which order currently holds / bought this key. Authoritative owner; order_items is the receipt.
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            // Reservation deadline. A 'reserved' key past this time counts as available again (lazy expiry).
            $table->timestamp('reserved_until')->nullable();
            $table->timestamps();

            // Checkout hot path: "free keys of this offer".
            $table->index(['offer_id', 'status']);
        });

        DB::statement("ALTER TABLE product_keys ADD CONSTRAINT product_keys_status_check CHECK (status IN ('available','reserved','sold'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('product_keys');
    }
};
