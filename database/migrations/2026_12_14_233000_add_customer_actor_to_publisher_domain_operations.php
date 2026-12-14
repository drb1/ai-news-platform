<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('publisher_domain_operations', function (Blueprint $table) {
            $table->string('actor_kind', 16)->default('platform');
            $table->unsignedBigInteger('actor_version')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('publisher_domain_operations')->where('actor_kind', 'customer')->exists()
            || DB::table('publisher_domain_operations')->where('state', 'waiting_dns')->exists()) {
            throw new RuntimeException('Retain or explicitly reconcile self-service domain approvals before downgrading.');
        }
        Schema::table('publisher_domain_operations', function (Blueprint $table) {
            $table->dropColumn(['actor_kind', 'actor_version']);
        });
    }
};
