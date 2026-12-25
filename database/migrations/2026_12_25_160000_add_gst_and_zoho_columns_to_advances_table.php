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
        Schema::table('advances', function (Blueprint $table) {
            $table->string('receipt_number', 32)->nullable()->unique()->after('id');
            $table->foreignId('client_id')->nullable()->after('customer_name')->constrained()->nullOnDelete();
            $table->foreignId('gst_rate_id')->nullable()->after('amount')->constrained('gst_rates')->nullOnDelete();
            $table->decimal('taxable_amount', 10, 2)->nullable()->after('gst_rate_id');
            $table->decimal('gst_amount', 10, 2)->nullable()->after('taxable_amount');
            $table->string('zoho_payment_id')->nullable()->after('payment_method_id');
            $table->timestamp('zoho_synced_at')->nullable()->after('zoho_payment_id');
            $table->text('zoho_sync_error')->nullable()->after('zoho_synced_at');
            $table->timestamp('zoho_applied_at')->nullable()->after('zoho_sync_error');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('advances', function (Blueprint $table) {
            $table->dropForeign(['client_id']);
            $table->dropForeign(['gst_rate_id']);
            $table->dropColumn([
                'receipt_number',
                'client_id',
                'gst_rate_id',
                'taxable_amount',
                'gst_amount',
                'zoho_payment_id',
                'zoho_synced_at',
                'zoho_sync_error',
                'zoho_applied_at',
            ]);
        });
    }
};
