<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('publisher_domain_aliases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('website_id')->constrained('websites')->cascadeOnDelete();
            $table->string('hostname', 253)->unique();
            $table->string('canonical_hostname', 253);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('publisher_domain_aliases');
    }
};
