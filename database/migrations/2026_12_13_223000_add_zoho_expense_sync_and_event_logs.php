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
        Schema::table('expenses', function (Blueprint $table) {
            $table->string('zoho_expense_id')->nullable()->after('receipt_image');
            $table->string('zoho_sync_type', 32)->nullable()->after('zoho_expense_id');
            $table->timestamp('zoho_synced_at')->nullable()->after('zoho_sync_type');
            $table->text('zoho_sync_error')->nullable()->after('zoho_synced_at');
        });

        Schema::table('expense_categories', function (Blueprint $table) {
            $table->string('zoho_account_id')->nullable()->after('is_operational');
        });

        Schema::create('event_logs', function (Blueprint $table) {
            $table->id();
            $table->string('source', 32);
            $table->string('level', 16)->default('info');
            $table->string('event', 100);
            $table->string('entity_type', 50)->nullable();
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->string('entity_label', 120)->nullable();
            $table->text('message');
            $table->json('context')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index('created_at');
            $table->index(['source', 'level']);
            $table->index(['entity_type', 'entity_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('event_logs');

        Schema::table('expense_categories', function (Blueprint $table) {
            $table->dropColumn('zoho_account_id');
        });

        Schema::table('expenses', function (Blueprint $table) {
            $table->dropColumn([
                'zoho_expense_id',
                'zoho_sync_type',
                'zoho_synced_at',
                'zoho_sync_error',
            ]);
        });
    }
};
