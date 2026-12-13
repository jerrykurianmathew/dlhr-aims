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
            $table->string('zoho_invoice_id')->nullable()->after('payment_date');
            $table->string('zoho_payment_id')->nullable()->after('zoho_invoice_id');
            $table->string('zoho_split_payment_id')->nullable()->after('zoho_payment_id');
            $table->timestamp('zoho_synced_at')->nullable()->after('zoho_split_payment_id');
            $table->text('zoho_sync_error')->nullable()->after('zoho_synced_at');
        });

        Schema::table('invoice_payments', function (Blueprint $table) {
            $table->string('zoho_payment_id')->nullable()->after('notes');
        });

        Schema::table('clients', function (Blueprint $table) {
            $table->string('zoho_contact_id')->nullable()->after('company_name');
        });

        Schema::table('accounts', function (Blueprint $table) {
            $table->string('zoho_account_id')->nullable()->after('type');
            $table->string('zoho_payment_mode')->nullable()->after('zoho_account_id');
        });

        Schema::table('gst_rates', function (Blueprint $table) {
            $table->string('zoho_tax_id')->nullable()->after('rate_percentage');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn([
                'zoho_invoice_id',
                'zoho_payment_id',
                'zoho_split_payment_id',
                'zoho_synced_at',
                'zoho_sync_error',
            ]);
        });

        Schema::table('invoice_payments', function (Blueprint $table) {
            $table->dropColumn('zoho_payment_id');
        });

        Schema::table('clients', function (Blueprint $table) {
            $table->dropColumn('zoho_contact_id');
        });

        Schema::table('accounts', function (Blueprint $table) {
            $table->dropColumn(['zoho_account_id', 'zoho_payment_mode']);
        });

        Schema::table('gst_rates', function (Blueprint $table) {
            $table->dropColumn('zoho_tax_id');
        });
    }
};
