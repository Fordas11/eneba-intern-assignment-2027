<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('seller_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('price_cents');
            $table->timestamps();

            // A seller lists a product once. Also serves as the index for "offers of a product".
            $table->unique(['product_id', 'seller_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offers');
    }
};
