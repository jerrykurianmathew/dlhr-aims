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
            $table->string('status', 20)->default('active')->after('balance_due');
            $table->timestamp('cancelled_at')->nullable()->after('status');
            $table->string('cancel_reason', 500)->nullable()->after('cancelled_at');
        });

        Schema::table('invoice_items', function (Blueprint $table) {
            $table->string('item_type', 20)->default('room')->after('invoice_id');
            $table->string('description', 255)->nullable()->after('room_id');
            $table->string('sac_code', 20)->default('996311')->after('description');
        });

        Schema::table('expenses', function (Blueprint $table) {
            $table->string('vendor_name', 255)->nullable()->after('expense_category_id');
            $table->string('vendor_gstin', 20)->nullable()->after('vendor_name');
            $table->decimal('gst_amount', 10, 2)->default(0)->after('amount');
            $table->string('invoice_reference', 100)->nullable()->after('utr_number');
        });

        Schema::table('accounts', function (Blueprint $table) {
            $table->decimal('opening_balance', 12, 2)->default(0)->after('type');
            $table->date('opening_balance_date')->nullable()->after('opening_balance');
        });

        Schema::create('account_transfers', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->foreignId('from_account_id')->constrained('accounts')->restrictOnDelete();
            $table->foreignId('to_account_id')->constrained('accounts')->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('reference_number', 100)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('account_transfers');

        Schema::table('accounts', function (Blueprint $table) {
            $table->dropColumn(['opening_balance', 'opening_balance_date']);
        });

        Schema::table('expenses', function (Blueprint $table) {
            $table->dropColumn(['vendor_name', 'vendor_gstin', 'gst_amount', 'invoice_reference']);
        });

        Schema::table('invoice_items', function (Blueprint $table) {
            $table->dropColumn(['item_type', 'description', 'sac_code']);
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn(['status', 'cancelled_at', 'cancel_reason']);
        });
    }
};
