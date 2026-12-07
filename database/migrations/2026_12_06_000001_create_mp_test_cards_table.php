<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mp_test_cards', function (Blueprint $table) {
            $table->id();
            $table->string('brand', 20);
            $table->string('card_type', 20);
            $table->string('status', 10)->default('APRO');

            // Datos sensibles cifrados con la APP_KEY de la aplicación.
            $table->text('number');
            $table->text('security_code');
            // Huella para detectar duplicados sin poder consultar el número cifrado.
            $table->string('fingerprint', 64)->unique();

            $table->string('holder_name', 80);
            $table->unsignedTinyInteger('expiration_month');
            $table->unsignedSmallInteger('expiration_year');

            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mp_test_cards');
    }
};
