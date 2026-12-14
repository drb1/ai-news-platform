<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('website_editorial_roles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('website_id')->constrained()->cascadeOnDelete();
            $table->string('role_key', 20);
            $table->string('name', 100);
            $table->json('permissions');
            $table->timestamps();
            $table->unique(['website_id', 'role_key']);
            $table->unique(['website_id', 'name']);
        });
    }

    public function down(): void
    {
        if (DB::table('website_members')->where('role', 'like', 'custom-%')->exists()
            || DB::table('website_editorial_roles')->exists()) {
            throw new RuntimeException('Reconcile custom newsroom roles before downgrading.');
        }
        Schema::dropIfExists('website_editorial_roles');
    }
};
