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
            $table->string('source', 40)->nullable()->after('notes');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->string('source', 40)->nullable()->after('customer_notes');
            $table->decimal('igst_amount', 10, 2)->default(0)->after('gst_amount');
        });

        Schema::table('invoice_items', function (Blueprint $table) {
            $table->decimal('igst', 10, 2)->default(0)->after('sgst');
        });

        Schema::create('recurring_expenses', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->foreignId('expense_category_id')->constrained('expense_categories')->cascadeOnDelete();
            $table->decimal('amount', 10, 2);
            $table->foreignId('payment_method_id')->nullable()->constrained('accounts')->nullOnDelete();
            $table->unsignedTinyInteger('day_of_month')->default(1);
            $table->text('notes')->nullable();
            $table->string('last_logged_month', 7)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('recurring_expenses');

        Schema::table('invoice_items', function (Blueprint $table) {
            $table->dropColumn('igst');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn(['source', 'igst_amount']);
        });

        Schema::table('advances', function (Blueprint $table) {
            $table->dropColumn('source');
        });
    }
};
