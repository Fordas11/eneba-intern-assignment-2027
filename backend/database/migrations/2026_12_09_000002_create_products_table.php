<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('title');
            // One product = one game on one platform in one region (like a store listing).
            $table->string('platform')->index();
            $table->string('region')->index();
            $table->string('genre')->index();
            $table->string('image_url')->nullable();
            $table->text('description');
            $table->date('release_date');
            $table->unsignedInteger('msrp_cents'); // list price, used to compute deals
            $table->timestamps();
        });

        // Trigram GIN index: makes `title ILIKE '%x%'` and `'x' <% title` (word similarity)
        // use an index instead of scanning every row. Needs the pg_trgm extension (earlier migration).
        DB::statement('CREATE INDEX products_title_trgm_idx ON products USING gin (title gin_trgm_ops)');
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
