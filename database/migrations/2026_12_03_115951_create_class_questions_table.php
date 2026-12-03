<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('class_questions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('class_id')->constrained('classes')->restrictOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->restrictOnDelete();
            $table->text('body');
            $table->text('answer')->nullable();
            $table->foreignUuid('answered_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('answered_at')->nullable();
            $table->timestamps();
            $table->index(['class_id', 'created_at', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('class_questions');
    }
};
