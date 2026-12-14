<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('pending_publisher_domains', function (Blueprint $table) {
            $table->timestamp('tls_verified_at')->nullable();
            $table->string('tls_origin_ipv4', 15)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pending_publisher_domains', function (Blueprint $table) {
            $table->dropColumn(['tls_verified_at', 'tls_origin_ipv4']);
        });
    }
};
