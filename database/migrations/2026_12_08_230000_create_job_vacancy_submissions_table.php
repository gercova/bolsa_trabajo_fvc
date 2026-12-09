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
        if (! Schema::hasTable('job_vacancy_submissions')) {
            Schema::create('job_vacancy_submissions', function (Blueprint $table) {
                $table->id();
                $table->string('title');
                $table->string('company');
                $table->string('company_ruc', 20)->nullable();
                $table->string('contact_name', 180);
                $table->string('contact_email', 180);
                $table->string('contact_phone', 30)->nullable();
                $table->string('location');
                $table->foreignId('study_program_id')
                    ->nullable()
                    ->constrained('study_programs')
                    ->nullOnDelete();
                $table->string('modality', 50)->default('Presencial');
                $table->string('contract_type', 80)->nullable();
                $table->string('salary_range', 120)->nullable();
                $table->date('application_deadline')->nullable();
                $table->string('application_url', 500)->nullable();
                $table->text('description');
                $table->string('status', 30)->default('pendiente')->index();
                $table->text('review_notes')->nullable();
                $table->foreignId('reviewed_by')
                    ->nullable()
                    ->constrained('users')
                    ->nullOnDelete();
                $table->timestamp('reviewed_at')->nullable();
                $table->foreignId('job_offer_id')
                    ->nullable()
                    ->constrained('job_offers')
                    ->nullOnDelete();
                $table->timestamps();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('job_vacancy_submissions');
    }
};
