<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Homepage layout: which blocks, in what order, and which API path feeds each one.
        Schema::create('home_blocks', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('position');
            $table->string('type');   // how the frontend renders it: 'banner' | 'product_row'
            $table->string('title');
            $table->string('source'); // API path the frontend calls for this block's data
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Data for the banner block (its own table = its own source).
        Schema::create('banners', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('subtitle')->nullable();
            $table->string('image_url')->nullable();
            $table->string('link_url');
            $table->unsignedSmallInteger('position');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('banners');
        Schema::dropIfExists('home_blocks');
    }
};
