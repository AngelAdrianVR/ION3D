<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('service_packages', 'video_url')) {
            return;
        }

        Schema::table('service_packages', function (Blueprint $table) {
            $table->string('video_url')->nullable()->after('is_active');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('service_packages', 'video_url')) {
            return;
        }

        Schema::table('service_packages', function (Blueprint $table) {
            $table->dropColumn('video_url');
        });
    }
};
