<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('pending_publisher_domains', function (Blueprint $table) {
            $table->string('last_check_status', 48)->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamp('next_check_at')->nullable();
        });
    }
    public function down(): void
    {
        Schema::table('pending_publisher_domains', function (Blueprint $table) {
            $table->dropColumn(['last_check_status', 'last_checked_at', 'next_check_at']);
        });
    }
};
