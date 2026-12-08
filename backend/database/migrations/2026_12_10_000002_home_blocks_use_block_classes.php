<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // `type` now names the PHP class that builds the block, so each old source path maps to a type.
        $types = ['/blocks/banners' => 'banner', '/blocks/bestsellers' => 'bestsellers', '/blocks/deals' => 'deals'];
        foreach ($types as $source => $type) {
            DB::table('home_blocks')->where('source', $source)->update(['type' => $type]);
        }

        Schema::table('home_blocks', function (Blueprint $table) {
            $table->dropColumn('source');
        });

        // Databases that were seeded before this step get the new block too. A fresh database is empty
        // here and gets its blocks from HomeSeeder instead.
        $count = DB::table('home_blocks')->count();
        if ($count > 0 && ! DB::table('home_blocks')->where('type', 'new_releases')->exists()) {
            DB::table('home_blocks')->insert([
                'position' => (int) DB::table('home_blocks')->max('position') + 1,
                'type' => 'new_releases',
                'title' => 'New releases',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('home_blocks', function (Blueprint $table) {
            $table->string('source')->default('');
        });
    }
};
