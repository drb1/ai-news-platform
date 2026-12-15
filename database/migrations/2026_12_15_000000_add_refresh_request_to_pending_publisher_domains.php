<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('pending_publisher_domains', function (Blueprint $table) {
            $table->timestamp('refresh_requested_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pending_publisher_domains', function (Blueprint $table) {
            $table->dropColumn('refresh_requested_at');
        });
    }
};
