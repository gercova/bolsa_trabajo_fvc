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
        Schema::create('success_stories', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('slug')->unique();
            $table->string('student_name');
            $table->foreignId('study_program_id')
                ->nullable()
                ->constrained('study_programs')
                ->nullOnDelete();
            $table->string('graduation_year', 20)->nullable();
            $table->string('current_position')->nullable();
            $table->string('company')->nullable();
            $table->text('quote')->nullable();
            $table->longText('content');
            $table->longText('details')->nullable();
            $table->boolean('is_featured')->default(false);
            $table->boolean('is_published')->default(true);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('success_stories');
    }
};
