<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('advances', function (Blueprint $table) {
            $table->date('check_out_date')->nullable()->after('booking_date');
            $table->string('guest_phone', 30)->nullable()->after('customer_name');
            $table->text('notes')->nullable()->after('guest_phone');
            $table->string('status', 20)->default('active')->after('is_consumed');
            $table->timestamp('cancelled_at')->nullable()->after('status');
        });

        DB::table('advances')
            ->where('is_consumed', true)
            ->update(['status' => 'consumed']);

        // Fix historical typo without changing category ID or Zoho account mapping
        DB::table('expense_categories')
            ->where('name', 'Stationary and conusmables')
            ->update(['name' => 'Stationery and Consumables']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('expense_categories')
            ->where('name', 'Stationery and Consumables')
            ->update(['name' => 'Stationary and conusmables']);

        Schema::table('advances', function (Blueprint $table) {
            $table->dropColumn([
                'check_out_date',
                'guest_phone',
                'notes',
                'status',
                'cancelled_at',
            ]);
        });
    }
};
