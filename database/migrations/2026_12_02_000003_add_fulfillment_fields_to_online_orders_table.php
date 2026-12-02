<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('online_orders', function (Blueprint $table) {
            $table->boolean('is_test')->default(false)->after('status');
            $table->string('fulfillment_status', 30)->nullable()->index()->after('is_test');

            $table->timestamp('payment_received_at')->nullable()->after('fulfillment_status');
            $table->timestamp('in_process_at')->nullable()->after('payment_received_at');
            $table->timestamp('ready_at')->nullable()->after('in_process_at');
            $table->timestamp('shipped_at')->nullable()->after('ready_at');
            $table->timestamp('delivered_at')->nullable()->after('shipped_at');

            $table->timestamp('status_updated_at')->nullable()->after('delivered_at');
            $table->foreignId('status_updated_by')->nullable()->after('status_updated_at')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('online_orders', function (Blueprint $table) {
            $table->dropForeign(['status_updated_by']);
            $table->dropColumn([
                'is_test',
                'fulfillment_status',
                'payment_received_at',
                'in_process_at',
                'ready_at',
                'shipped_at',
                'delivered_at',
                'status_updated_at',
                'status_updated_by',
            ]);
        });
    }
};
