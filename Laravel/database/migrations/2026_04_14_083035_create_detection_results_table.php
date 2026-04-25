<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('detection_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('class_name');
            $table->decimal('confidence', 6, 4);
            $table->string('image_path');
            $table->string('risk_level');
            $table->json('all_probabilities')->nullable();
            $table->json('recommendations')->nullable();
            $table->timestamp('detected_at');
            $table->timestamps();

            $table->index(['user_id', 'detected_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('detection_results');
    }
};
