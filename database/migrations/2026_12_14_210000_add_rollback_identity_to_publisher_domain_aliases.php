<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('publisher_domain_aliases', function (Blueprint $table) {
            $table->uuid('rolled_back_cutover_id')->nullable()->unique();
        });
    }

    public function down(): void
    {
        if (DB::table('publisher_domain_aliases')->whereNotNull('rolled_back_cutover_id')->exists()) {
            throw new RuntimeException('Release verified rollback reservations before removing recovery identity.');
        }
        Schema::table('publisher_domain_aliases', function (Blueprint $table) {
            $table->dropUnique(['rolled_back_cutover_id']);
            $table->dropColumn('rolled_back_cutover_id');
        });
    }
};
