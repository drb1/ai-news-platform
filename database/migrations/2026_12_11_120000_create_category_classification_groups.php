<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up():void {
        Schema::create('category_classification_groups',function(Blueprint $table){
            $table->uuid('id')->primary();
            $table->foreignId('website_id')->constrained('websites')->cascadeOnDelete();
            $table->string('status',24);
            $table->json('snapshot');
            $table->json('results')->nullable();
            $table->json('usage')->nullable();
            $table->timestamps();
            $table->index(['website_id','status']);
        });
    }
    public function down():void {
        Schema::dropIfExists('category_classification_groups');
    }
};
