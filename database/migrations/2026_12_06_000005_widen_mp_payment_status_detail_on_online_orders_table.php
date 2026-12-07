<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * El detalle de estado guarda también los mensajes de error de Mercado Pago
     * cuando el pago falla, y pueden superar los 100 caracteres.
     */
    public function up(): void
    {
        Schema::table('online_orders', function (Blueprint $table) {
            $table->text('mp_payment_status_detail')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('online_orders', function (Blueprint $table) {
            $table->string('mp_payment_status_detail', 100)->nullable()->change();
        });
    }
};
