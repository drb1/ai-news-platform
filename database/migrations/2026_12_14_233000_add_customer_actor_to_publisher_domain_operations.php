<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Customers are not rows in the platform users table. Preserve the existing
        // foreign key for platform actors; customer identity is stored in audit details.
        Schema::table('platform_audits', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable()->change();
        });
        Schema::table('publisher_domain_operations', function (Blueprint $table) {
            $table->string('actor_kind', 16)->default('platform');
            $table->unsignedBigInteger('actor_version')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('publisher_domain_operations')->where('actor_kind', 'customer')->exists()
            || DB::table('publisher_domain_operations')->where('state', 'waiting_dns')->exists()
            || DB::table('platform_audits')->whereNull('user_id')->exists()) {
            throw new RuntimeException('Retain or explicitly reconcile self-service domain approvals before downgrading.');
        }
        Schema::table('publisher_domain_operations', function (Blueprint $table) {
            $table->dropColumn(['actor_kind', 'actor_version']);
        });
        Schema::table('platform_audits', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable(false)->change();
        });
    }
};
