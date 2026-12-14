<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('publisher_domain_operations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('website_id')->unique()->constrained()->cascadeOnDelete();
            $table->uuid('operation_key')->unique();
            $table->string('action', 24);
            $table->string('target_id', 36);
            $table->string('hostname', 253);
            $table->string('canonical_hostname', 253);
            $table->string('state', 20)->index();
            $table->unsignedBigInteger('requested_by');
            $table->timestamp('expires_at');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->string('result', 40)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        if (DB::table('publisher_domain_operations')->whereIn('state', ['waiting_dns', 'queued', 'running', 'review'])->exists()) {
            throw new RuntimeException('Resolve outstanding publisher domain operations before removing the queue.');
        }
        Schema::dropIfExists('publisher_domain_operations');
    }
};
