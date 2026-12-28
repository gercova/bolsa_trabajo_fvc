<?php

namespace Tests\Feature;

use App\Models\Admission;
use App\Models\Area;
use App\Models\EnrollmentSchedule;
use App\Models\StudyProgram;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class AdmissionAndEnrollmentExcelImportTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * @param  array<int, array<int, mixed>>  $rows
     */
    private function createXlsxUploadedFile(array $rows, string $filename = 'import.xlsx'): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();

        foreach ($rows as $rIdx => $row) {
            foreach ($row as $cIdx => $value) {
                $sheet->setCellValue([$cIdx + 1, $rIdx + 1], $value);
            }
        }

        $tempPath = tempnam(sys_get_temp_dir(), 'xlsx_test_').'.xlsx';
        $writer = new Xlsx($spreadsheet);
        $writer->save($tempPath);

        return new UploadedFile(
            $tempPath,
            $filename,
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );
    }

    public function test_guest_cannot_access_excel_template_or_import_endpoints(): void
    {
        $this->get('/admin-exams/plantilla')->assertRedirect('/login');
        $this->post('/admin-exams/importar', [])->assertRedirect('/login');
        $this->get('/admin-matriculas/plantilla')->assertRedirect('/login');
        $this->post('/admin-matriculas/importar', [])->assertRedirect('/login');
    }

    public function test_admin_can_download_admission_and_enrollment_excel_templates(): void
    {
        $user = User::factory()->create();

        $examTemplateResponse = $this->actingAs($user)->get('/admin-exams/plantilla');
        $examTemplateResponse->assertOk();
        $examTemplateResponse->assertHeader('content-disposition', 'attachment; filename=plantilla-admision-cepre.xlsx');

        $enrollmentTemplateResponse = $this->actingAs($user)->get('/admin-matriculas/plantilla');
        $enrollmentTemplateResponse->assertOk();
        $enrollmentTemplateResponse->assertHeader('content-disposition', 'attachment; filename=plantilla-matriculas.xlsx');
    }

    public function test_file_upload_validation_rejects_missing_and_invalid_file_formats(): void
    {
        $user = User::factory()->create();
        $badFile = UploadedFile::fake()->create('documento.pdf', 100, 'application/pdf');

        $this->actingAs($user)
            ->from('/admin-exams')
            ->post('/admin-exams/importar', [])
            ->assertRedirect('/admin-exams')
            ->assertSessionHasErrors('file');

        $this->actingAs($user)
            ->from('/admin-exams')
            ->post('/admin-exams/importar', ['file' => $badFile])
            ->assertRedirect('/admin-exams')
            ->assertSessionHasErrors('file');

        $this->actingAs($user)
            ->from('/admin-matriculas')
            ->post('/admin-matriculas/importar', [])
            ->assertRedirect('/admin-matriculas')
            ->assertSessionHasErrors('file');

        $this->actingAs($user)
            ->from('/admin-matriculas')
            ->post('/admin-matriculas/importar', ['file' => $badFile])
            ->assertRedirect('/admin-matriculas')
            ->assertSessionHasErrors('file');
    }

    public function test_admin_can_import_valid_admission_exam_and_cepre_preparatory_course_from_excel(): void
    {
        $user = User::factory()->create();
        $program = StudyProgram::where('is_active', true)->first() ?? StudyProgram::create([
            'name' => 'Producción Agropecuaria',
            'slug' => 'produccion-agropecuaria-'.uniqid(),
            'is_active' => true,
        ]);
        $area = Area::first() ?? Area::create(['name' => 'Jefatura de Unidad Académica']);

        $uniquePeriod = '2099-I';

        $file = $this->createXlsxUploadedFile([
            [
                'Periodo',
                'Proceso',
                'Tipo',
                'Actividad',
                'Fecha Examen',
                'Inicio Inscripción',
                'Fin Inscripción',
                'Costo Inscripción (S/)',
                'Costo Matrícula (S/)',
                'Cuota Mensual (S/)',
                'Duración',
                'Área Responsable',
                'Total Vacantes',
                'Indicaciones',
                'Estado',
                "Vacantes: {$program->name}",
            ],
            [
                $uniquePeriod,
                'admisión',
                'ordinario',
                'Examen Ordinario Test Excel',
                '2026-04-12',
                '01/03/2026',
                '10/04/2026',
                150.00,
                0,
                0,
                'Día único',
                $area->name,
                0, // should auto-sum from program vacancies
                'Presentarse con DNI.',
                'SI',
                35,
            ],
            [
                $uniquePeriod,
                'cepre',
                'ordinario',
                'Ciclo Preparatorio CEPRE Test Excel',
                '2026-03-28',
                '2026-01-05',
                '2026-02-05',
                50.00,
                100.00,
                120.00,
                '12 semanas',
                $area->name,
                30,
                'Incluye material académico.',
                'SI',
                30,
            ],
        ], 'admision_cepre.xlsx');

        $response = $this->actingAs($user)
            ->post('/admin-exams/importar', ['file' => $file]);

        $response->assertRedirect(route('admin.exams.index'));
        $response->assertSessionHas('success');
        $response->assertSessionMissing('import_errors');

        $exam = Admission::where('period', $uniquePeriod)->where('process', 'admisión')->first();
        $this->assertNotNull($exam);
        $this->assertSame(35, $exam->total_vacancies);
        $this->assertSame($area->id, $exam->area_id);
        $this->assertSame('2026-04-12', $exam->exam_date);
        $this->assertSame('2026-03-01', $exam->inscription_start_date);
        $this->assertSame('2026-04-10', $exam->inscription_end_date);
        $this->assertDatabaseHas('admission_details', [
            'admission_id' => $exam->id,
            'program_id' => $program->id,
            'vacancies' => 35,
        ]);

        $cepre = Admission::where('period', $uniquePeriod)->where('process', 'cepre')->first();
        $this->assertNotNull($cepre);
        $this->assertSame('12 semanas', $cepre->duration);
        $this->assertSame('100.00', (string) $cepre->tuition_fee);
        $this->assertSame('120.00', (string) $cepre->monthly_fee);
        $this->assertDatabaseHas('admission_details', [
            'admission_id' => $cepre->id,
            'program_id' => $program->id,
            'vacancies' => 30,
        ]);
    }

    public function test_admission_import_enforces_validations_for_exams_and_preparatory_courses(): void
    {
        $user = User::factory()->create();
        $program = StudyProgram::where('is_active', true)->first() ?? StudyProgram::create([
            'name' => 'Enfermería Técnica',
            'slug' => 'enfermeria-tecnica-'.uniqid(),
            'is_active' => true,
        ]);

        $file = $this->createXlsxUploadedFile([
            [
                'Periodo',
                'Proceso',
                'Tipo',
                'Actividad',
                'Fecha Examen',
                'Inicio Inscripción',
                'Fin Inscripción',
                'Costo Inscripción (S/)',
                'Costo Matrícula (S/)',
                'Cuota Mensual (S/)',
                'Duración',
                'Área Responsable',
                'Total Vacantes',
                'Indicaciones',
                'Estado',
                "Vacantes: {$program->name}",
            ],
            // Row 2: CEPRE missing duration, tuition_fee, monthly_fee + inverted dates + unknown area
            [
                '2099-II',
                'cepre',
                'ordinario',
                'Ciclo CEPRE Inválido',
                '2026-05-10',
                '2026-05-20',
                '2026-05-01', // earlier than start
                50,
                '', // required for cepre
                '', // required for cepre
                '', // required for cepre
                'Área Inexistente XYZ',
                20,
                '',
                'SI',
                30, // exceeds total_vacancies (20)
            ],
            // Row 3: Admission with invalid process, negative price, and invalid type
            [
                '2099-II',
                'desconocido',
                'especial_xyz',
                'Examen Inválido',
                'fecha-mala',
                '2026-04-01',
                '2026-04-10',
                -25,
                0,
                0,
                '',
                '',
                10,
                '',
                'SI',
                5,
            ],
        ], 'admision_invalido.xlsx');

        $response = $this->actingAs($user)
            ->post('/admin-exams/importar', ['file' => $file]);

        $response->assertRedirect(route('admin.exams.index'));
        $response->assertSessionHasErrors('file');
        $response->assertSessionHas('import_errors', function (array $errors): bool {
            $joined = implode("\n", $errors);

            return str_contains($joined, 'Fila 2:')
                && str_contains($joined, 'Duración del ciclo es obligatoria')
                && str_contains($joined, 'Costo de Matrícula es obligatorio')
                && str_contains($joined, 'Cuota Mensual es obligatoria')
                && str_contains($joined, 'igual o posterior')
                && str_contains($joined, 'excede el Total de Vacantes')
                && str_contains($joined, 'Fila 3:')
                && str_contains($joined, 'Proceso inválido')
                && str_contains($joined, 'Tipo de convocatoria inválido')
                && str_contains($joined, 'Costo de Inscripción');
        });

        $this->assertDatabaseMissing('admission', ['period' => '2099-II']);
    }

    public function test_admission_import_allows_blank_inscription_end_date_and_price(): void
    {
        $file = $this->createXlsxUploadedFile([
            ['Periodo', 'Proceso', 'Tipo', 'Actividad', 'Fecha Examen', 'Inicio Inscripción', 'Fin Inscripción', 'Costo Inscripción (S/)'],
            ['2099-IV', 'admisión', 'ordinario', 'Examen sin cierre ni costo', '2026-04-12', '2026-03-01', '', ''],
        ]);

        $this->actingAs(User::factory()->create())
            ->post('/admin-exams/importar', ['file' => $file])
            ->assertRedirect(route('admin.exams.index'))
            ->assertSessionHas('success')
            ->assertSessionMissing('import_errors');

        $exam = Admission::where('period', '2099-IV')->sole();
        $this->assertNull($exam->inscription_end_date);
        $this->assertSame('0.00', $exam->price);
    }

    public function test_admission_import_saves_cepre_mock_exam_dates_and_keeps_them_when_column_is_missing(): void
    {
        $user = User::factory()->create();
        $header = ['Periodo', 'Proceso', 'Tipo', 'Actividad', 'Fecha Examen', 'Costo Matrícula (S/)', 'Cuota Mensual (S/)', 'Duración'];
        $row = ['2099-IV', 'cepre', 'ordinario', 'Ciclo con simulacros', '2026-04-12', 100, 120, '12 semanas'];

        $withMocks = $this->createXlsxUploadedFile([
            [...$header, 'Fechas Simulacros (CEPRE)'],
            [...$row, '07/03/2026; 2026-02-07'],
        ]);
        $this->actingAs($user)->post('/admin-exams/importar', ['file' => $withMocks])->assertSessionMissing('import_errors');

        $cepre = Admission::where('period', '2099-IV')->sole();
        $this->assertSame(['2026-02-07', '2026-03-07'], $cepre->mock_exam_dates);
        $this->assertNull($cepre->inscription_start_date);

        $withoutMocks = $this->createXlsxUploadedFile([$header, $row]);
        $this->actingAs($user)->post('/admin-exams/importar', ['file' => $withoutMocks])->assertSessionMissing('import_errors');

        $this->assertSame(['2026-02-07', '2026-03-07'], $cepre->refresh()->mock_exam_dates);
    }

    public function test_admission_import_rejects_mock_exam_dates_that_are_invalid_or_not_for_cepre(): void
    {
        $file = $this->createXlsxUploadedFile([
            ['Periodo', 'Proceso', 'Tipo', 'Actividad', 'Fecha Examen', 'Fechas Simulacros (CEPRE)'],
            ['2099-IV', 'admisión', 'ordinario', 'Examen con simulacro', '2026-04-12', '2026-02-07; ayer'],
        ]);

        $this->actingAs(User::factory()->create())
            ->post('/admin-exams/importar', ['file' => $file])
            ->assertSessionHas('import_errors', function (array $errors): bool {
                $joined = implode("\n", $errors);

                return str_contains($joined, 'solo aplican a cursos preparatorios')
                    && str_contains($joined, "Fecha de simulacro inválida 'ayer'");
            });
    }

    public function test_admission_import_rejects_malformed_inscription_end_date_and_price(): void
    {
        $file = $this->createXlsxUploadedFile([
            ['Periodo', 'Proceso', 'Tipo', 'Actividad', 'Fecha Examen', 'Inicio Inscripción', 'Fin Inscripción', 'Costo Inscripción (S/)'],
            ['2099-IV', 'admisión', 'ordinario', 'Examen inválido', '2026-04-12', '2026-03-01', 'fecha-mala', 'abc'],
        ]);

        $this->actingAs(User::factory()->create())
            ->post('/admin-exams/importar', ['file' => $file])
            ->assertSessionHas('import_errors', function (array $errors): bool {
                $joined = implode("\n", $errors);

                return str_contains($joined, 'Fecha de Fin de Inscripción')
                    && str_contains($joined, 'Costo de Inscripción');
            });

        $this->assertDatabaseMissing('admission', ['period' => '2099-IV']);
    }

    public function test_admin_can_import_and_upsert_enrollment_schedules_with_program_slots(): void
    {
        $user = User::factory()->create();
        $program = StudyProgram::where('is_active', true)->first() ?? StudyProgram::create([
            'name' => 'Asistencia Administrativa',
            'slug' => 'asistencia-administrativa-'.uniqid(),
            'is_active' => true,
        ]);

        $period = '2099-II';

        $file = $this->createXlsxUploadedFile([
            [
                'Período Académico',
                'Tipo Matrícula',
                'Costo Matrícula (S/)',
                'Fecha Inicio',
                'Fecha Cierre',
                'Observaciones',
                'Estado',
                "Cupos: {$program->name}",
            ],
            [
                $period,
                'ordinaria',
                120.50,
                '2026-08-01',
                '2026-08-25',
                'Matrícula regular ciclo II',
                'SI',
                45,
            ],
            [
                $period,
                'extraordinaria',
                150.00,
                '26/08/2026',
                '05/09/2026',
                'Con trámite FUT',
                'Activo',
                12,
            ],
        ], 'matriculas_validas.xlsx');

        $response = $this->actingAs($user)
            ->post('/admin-matriculas/importar', ['file' => $file]);

        $response->assertRedirect(route('admin.enrollments.index'));
        $response->assertSessionHas('success');
        $response->assertSessionMissing('import_errors');

        $ordinary = EnrollmentSchedule::where('academic_period', $period)
            ->where('enrollment_type', 'ordinaria')
            ->first();
        $this->assertNotNull($ordinary);
        $this->assertSame('120.50', (string) $ordinary->enrollment_fee);
        $this->assertSame('2026-08-01', $ordinary->start_date->format('Y-m-d'));
        $this->assertSame('2026-08-25', $ordinary->end_date->format('Y-m-d'));
        $this->assertDatabaseHas('enrollment_schedule_details', [
            'enrollment_schedule_id' => $ordinary->id,
            'program_id' => $program->id,
            'available_slots' => 45,
        ]);

        // Re-import updated slots to verify upsert behavior without duplicates
        $updateFile = $this->createXlsxUploadedFile([
            [
                'Período Académico',
                'Tipo Matrícula',
                'Costo Matrícula (S/)',
                'Fecha Inicio',
                'Fecha Cierre',
                'Observaciones',
                'Estado',
                "Cupos: {$program->name}",
            ],
            [
                $period,
                'ordinaria',
                130.00,
                '2026-08-01',
                '2026-08-28',
                'Ampliación de matrícula regular',
                'SI',
                50,
            ],
        ], 'matriculas_update.xlsx');

        $this->actingAs($user)
            ->post('/admin-matriculas/importar', ['file' => $updateFile])
            ->assertRedirect(route('admin.enrollments.index'))
            ->assertSessionHas('success');

        $this->assertSame(1, EnrollmentSchedule::where('academic_period', $period)->where('enrollment_type', 'ordinaria')->count());
        $ordinary->refresh();
        $this->assertSame('130.00', (string) $ordinary->enrollment_fee);
        $this->assertDatabaseHas('enrollment_schedule_details', [
            'enrollment_schedule_id' => $ordinary->id,
            'program_id' => $program->id,
            'available_slots' => 50,
        ]);
    }

    public function test_enrollment_import_validates_dates_types_fees_and_program_slots(): void
    {
        $user = User::factory()->create();
        $program = StudyProgram::where('is_active', true)->first() ?? StudyProgram::create([
            'name' => 'Manejo Forestal',
            'slug' => 'manejo-forestal-'.uniqid(),
            'is_active' => true,
        ]);

        $file = $this->createXlsxUploadedFile([
            [
                'Período Académico',
                'Tipo Matrícula',
                'Costo Matrícula (S/)',
                'Fecha Inicio',
                'Fecha Cierre',
                'Observaciones',
                'Estado',
                "Cupos: {$program->name}",
            ],
            [
                '2099-III',
                'tipo_incorrecto',
                -10,
                '2026-09-20',
                '2026-09-10', // before start_date
                'Obs',
                'NO_VALIDO',
                'abc',
            ],
        ], 'matriculas_invalidas.xlsx');

        $response = $this->actingAs($user)
            ->post('/admin-matriculas/importar', ['file' => $file]);

        $response->assertRedirect(route('admin.enrollments.index'));
        $response->assertSessionHasErrors('file');
        $response->assertSessionHas('import_errors', function (array $errors): bool {
            $joined = implode("\n", $errors);

            return str_contains($joined, 'Fila 2:')
                && str_contains($joined, 'Tipo de matrícula inválido')
                && str_contains($joined, 'Costo de Matrícula')
                && str_contains($joined, 'igual o posterior')
                && str_contains($joined, 'Estado debe ser')
                && str_contains($joined, 'entero mayor o igual a 0');
        });

        $this->assertDatabaseMissing('enrollment_schedules', ['academic_period' => '2099-III']);
    }
}
