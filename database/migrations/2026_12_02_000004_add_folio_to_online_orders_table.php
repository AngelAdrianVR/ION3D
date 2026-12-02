<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('online_orders', function (Blueprint $table) {
            $table->string('folio', 5)->nullable()->unique()->after('reference');
        });

        $used = [];

        DB::table('online_orders')
            ->whereNull('folio')
            ->orderBy('id')
            ->get(['id'])
            ->each(function ($order) use (&$used) {
                do {
                    $folio = (string) random_int(10000, 99999);
                } while (in_array($folio, $used, true) || DB::table('online_orders')->where('folio', $folio)->exists());

                DB::table('online_orders')->where('id', $order->id)->update(['folio' => $folio]);
                $used[] = $folio;
            });
    }

    public function down(): void
    {
        Schema::table('online_orders', function (Blueprint $table) {
            $table->dropUnique(['folio']);
            $table->dropColumn('folio');
        });
    }
};
