<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role')->default('buyer');
        });
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role IN ('buyer', 'seller'))");

        Schema::table('sellers', function (Blueprint $table) {
            // Null for the seeded sellers, which have no account. Unique: one store per seller account.
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete();
            // The seeded rating is now only a fallback for sellers without reviews; a new seller has none.
            $table->decimal('rating', 2, 1)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('sellers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
        });
        DB::statement('ALTER TABLE users DROP CONSTRAINT users_role_check');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('role');
        });
    }
};
