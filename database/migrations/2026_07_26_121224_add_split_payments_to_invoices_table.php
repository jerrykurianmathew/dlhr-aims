<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->decimal('split_payment_amount', 10, 2)->nullable()->after('payment_method_id');
            $table->foreignId('split_payment_method_id')->nullable()->after('split_payment_amount')->constrained('accounts');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropForeign(['split_payment_method_id']);
            $table->dropColumn(['split_payment_amount', 'split_payment_method_id']);
        });
    }
};
