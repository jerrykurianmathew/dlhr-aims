<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('expense_categories', function (Blueprint $table) {
            $table->boolean('is_operational')->default(true)->after('name');
        });

        // Automatically seed "Owner Drawings" as a non-operational category if it doesn't exist
        $exists = DB::table('expense_categories')
            ->where('name', 'Owner Drawings')
            ->exists();

        if (!$exists) {
            DB::table('expense_categories')->insert([
                'name' => 'Owner Drawings',
                'is_operational' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('expense_categories', function (Blueprint $table) {
            $table->dropColumn('is_operational');
        });
    }
};

