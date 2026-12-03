<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('certificate_signatures')) {
            Schema::create('certificate_signatures', function (Blueprint $table) {
                $table->id();
                $table->string('role_key', 60)->nullable();
                $table->string('signer_name', 180);
                $table->string('position_title', 180);
                $table->string('institution_label', 120)->nullable()->default('I.E.S.T.P. “F.V.C”');
                $table->string('seal_path', 255)->nullable();
                $table->string('signature_path', 255)->nullable();
                $table->string('seal_position', 20)->default('left');
                $table->boolean('applies_to_all_courses')->default(false);
                $table->unsignedInteger('display_order')->default(1);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('certificate_signature_course')) {
            Schema::create('certificate_signature_course', function (Blueprint $table) {
                $table->id();
                $table->foreignId('certificate_signature_id')
                    ->constrained('certificate_signatures')
                    ->cascadeOnDelete();
                $table->foreignId('course_id')
                    ->constrained('courses')
                    ->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['certificate_signature_id', 'course_id'], 'cert_sig_course_unique');
            });
        }

        if (Schema::hasTable('certificate_signatures') && ! DB::table('certificate_signatures')->exists()) {
            $now = now();

            $directorId = DB::table('certificate_signatures')->insertGetId([
                'role_key' => 'director',
                'signer_name' => 'Mg. Teodorico Ganoza Medina',
                'position_title' => 'DIRECTOR GENERAL',
                'institution_label' => 'I.E.S.T.P. “F.V.C”',
                'seal_path' => 'images/certificates/director_seal.png',
                'signature_path' => 'images/certificates/director_signature.png',
                'seal_position' => 'left',
                'applies_to_all_courses' => false,
                'display_order' => 1,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $coordinatorId = DB::table('certificate_signatures')->insertGetId([
                'role_key' => 'coordinator',
                'signer_name' => 'Mg. Leyber Panduro Alvarado',
                'position_title' => 'COORDINADOR DE ADM. DE REDES Y COMUN',
                'institution_label' => 'I.E.S.T.P “F.V.C”',
                'seal_path' => 'images/certificates/coordinator_seal.png',
                'signature_path' => 'images/certificates/coordinator_signature.png',
                'seal_position' => 'left',
                'applies_to_all_courses' => false,
                'display_order' => 2,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if (Schema::hasTable('courses')) {
                $targetCourseIds = DB::table('courses')
                    ->get(['id', 'name', 'description', 'event_name'])
                    ->filter(function ($course) {
                        $combined = mb_strtolower(
                            trim(($course->name ?? '').' '.($course->description ?? '').' '.($course->event_name ?? '')),
                            'UTF-8'
                        );
                        $hasWeek = str_contains($combined, 'semana técnica')
                            || str_contains($combined, 'semana tecnica')
                            || str_contains($combined, 'technical week');
                        $hasNetworks = str_contains($combined, 'redes y comunicaciones')
                            || str_contains($combined, 'network and communications');

                        return $hasWeek && $hasNetworks;
                    })
                    ->pluck('id')
                    ->all();

                foreach ($targetCourseIds as $courseId) {
                    foreach ([$directorId, $coordinatorId] as $sigId) {
                        DB::table('certificate_signature_course')->insertOrIgnore([
                            'certificate_signature_id' => $sigId,
                            'course_id' => $courseId,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }
                }
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('certificate_signature_course');
        Schema::dropIfExists('certificate_signatures');
    }
};
