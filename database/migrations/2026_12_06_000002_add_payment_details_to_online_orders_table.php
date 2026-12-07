<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('online_orders', function (Blueprint $table) {
            $table->text('mp_ticket_url')->nullable()->after('mp_payment_id');
            $table->text('mp_barcode')->nullable()->after('mp_ticket_url');
            $table->string('mp_payment_method_id', 30)->nullable()->after('mp_barcode');
            $table->string('mp_payment_status_detail', 100)->nullable()->after('mp_payment_method_id');
        });
    }

    public function down(): void
    {
        Schema::table('online_orders', function (Blueprint $table) {
            $table->dropColumn([
                'mp_ticket_url',
                'mp_barcode',
                'mp_payment_method_id',
                'mp_payment_status_detail',
            ]);
        });
    }
};
