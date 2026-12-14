<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('publisher_domain_aliases', function (Blueprint $table) {
            $table->uuid('cutover_id')->nullable()->unique();
            $table->text('rollback_snapshot')->nullable();
        });
    }

    public function down(): void
    {
        if (\Illuminate\Support\Facades\DB::table('publisher_domain_aliases')->whereNotNull('cutover_id')->exists()) {
            throw new \RuntimeException('Roll back active domain cutovers before removing their recovery metadata.');
        }
        Schema::table('publisher_domain_aliases', function (Blueprint $table) {
            $table->dropUnique(['cutover_id']);
            $table->dropColumn(['cutover_id', 'rollback_snapshot']);
        });
    }
};
