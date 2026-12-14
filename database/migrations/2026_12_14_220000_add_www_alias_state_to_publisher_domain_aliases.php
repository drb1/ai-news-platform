<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('publisher_domain_aliases', function (Blueprint $table) {
            $table->string('www_state', 16)->nullable();
            $table->string('www_token', 48)->nullable();
            $table->timestamp('www_verified_at')->nullable();
            $table->string('www_origin_ipv4', 15)->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('publisher_domain_aliases')->whereNotNull('www_state')->exists()) {
            throw new RuntimeException('Disconnect and release www aliases before removing their state.');
        }
        Schema::table('publisher_domain_aliases', function (Blueprint $table) {
            $table->dropColumn(['www_state', 'www_token', 'www_verified_at', 'www_origin_ipv4']);
        });
    }
};
