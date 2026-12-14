<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('pending_publisher_domains', function (Blueprint $table) {
            $table->id();
            $table->foreignId('website_id')->unique()->constrained('websites')->cascadeOnDelete();
            $table->string('hostname', 253)->unique();
            $table->string('original_hostname', 253);
            $table->string('verification_token', 48);
            $table->timestamp('expires_at');
            $table->timestamp('ownership_verified_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pending_publisher_domains');
    }
};
