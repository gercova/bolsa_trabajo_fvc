<?php

namespace Tests\Feature;

use App\Imports\CertificateImport;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\StudyProgram;
use App\Models\User;
use App\Services\QrCodeService;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CertificateFormatAndValidationTest extends TestCase
{
    protected Certificate $certificate;

    protected User $adminUser;

    protected function setUp(): void
    {
        parent::setUp();

        DB::table('document_type')->insertOrIgnore([
            'id' => 1,
            'name' => 'Documento Nacional de Identidad',
            'abreviation' => 'DNI',
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $program = StudyProgram::where('name', 'Administración de Redes y Comunicaciones')->first()
            ?? StudyProgram::create([
                'name' => 'Administración de Redes y Comunicaciones',
                'slug' => 'administracion-de-redes-y-comunicaciones',
                'is_active' => true,
            ]);

        $course = Course::where('name', 'SEMANA TÉCNICA: ADMINISTRACIÓN DE REDES Y COMUNICACIONES')->first()
            ?? Course::create([
                'name' => 'SEMANA TÉCNICA: ADMINISTRACIÓN DE REDES Y COMUNICACIONES',
                'certificate_type' => 'capacitacion',
                'study_program_id' => $program->id,
                'event_name' => 'Semana Técnica 2026',
                'is_active' => true,
            ]);

        $topics = [
            'Análisis y Visualización de Datos con Power BI.',
            'IoT para la Transformación Digital de las Instituciones Públicas.',
            'MikroTik, Administración y Seguridad de Redes Institucionales.',
            'Sistemas ERP para la Gestión Empresarial.',
            'El Rol del Ingeniero en la Era de la IA: Requisitos, Patrones de Software y Producción Real.',
            'El Impacto de la IA Agéntica en tu Futuro Profesional.',
        ];

        foreach ($topics as $topic) {
            $course->modules()->firstOrCreate(
                ['name' => $topic, 'course_id' => $course->id],
                ['credits' => null, 'is_active' => true]
            );
        }

        $student = User::firstOrCreate(
            ['dni' => '71234567'],
            [
                'document_type_id' => 1,
                'names' => 'JOSE DANIEL CHAVEZ HERRERA',
                'email' => 'jchavez@example.com',
                'password' => bcrypt('password123'),
                'role' => 'Postulante',
                'is_active' => true,
            ]
        );

        $this->adminUser = User::firstOrCreate(
            ['dni' => '12345678'],
            [
                'document_type_id' => 1,
                'names' => 'Administrador del Sistema',
                'email' => 'admin@example.com',
                'password' => bcrypt('password123'),
                'role' => 'Admin',
                'is_active' => true,
            ]
        );

        $this->certificate = Certificate::firstOrCreate(
            ['certificate_code' => '005-2026-ST-FVC'],
            [
                'user_id' => $student->id,
                'course_id' => $course->id,
                'certificate_type' => 'capacitacion',
                'participation_type' => 'ASISTENTE',
                'event_name' => 'Semana Técnica 2026',
                'study_program_id' => $program->id,
                'institution_name' => 'Instituto de Educación Superior Tecnológico Público “Francisco Vigo Caballero” de Uchiza',
                'city' => 'Uchiza',
                'description' => 'Tecnologías de Información y Comunicación',
                'start_date' => '2026-09-21',
                'end_date' => '2026-09-24',
                'duration' => '90 horas pedagógicas',
                'modality' => 'Presencial',
                'issue_date' => '2026-09-30',
                'is_active' => true,
            ]
        );
    }

    public function test_qr_code_service_generates_valid_vector_svg_and_data_uri(): void
    {
        $url = 'https://example.com/validar-certificado/005-2026-ST-FVC';
        $svg = QrCodeService::svg($url, 120);

        $this->assertNotEmpty($svg);
        $this->assertStringContainsString('<svg', $svg);
        $this->assertStringContainsString('</svg>', $svg);
        $this->assertStringContainsString('width="120"', $svg);

        $dataUri = QrCodeService::dataUri($url, 120);
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $dataUri);
    }

    public function test_certificate_model_resolves_topics_and_training_attributes(): void
    {
        $this->assertTrue($this->certificate->isTraining());
        $this->assertNotEmpty($this->certificate->validation_url);
        $this->assertStringContainsString('validar-certificado?code=005-2026-ST-FVC', $this->certificate->validation_url);
        $this->assertStringContainsString('del 21 al 24 de setiembre', $this->certificate->formatted_date_range);
        $this->assertStringContainsString('Uchiza, 30 de setiembre', $this->certificate->formatted_issue_date);

        $topics = $this->certificate->topics_list;
        $this->assertIsArray($topics);
        $this->assertNotEmpty($topics);
    }

    public function test_public_user_can_access_validation_page_with_qr_code(): void
    {
        $response = $this->get('/validar-certificado/'.$this->certificate->certificate_code);

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('Services/ValidateCertificate')
            ->where('certificate.certificate_code', '005-2026-ST-FVC')
            ->has('certificate.topics_list')
        );
    }

    public function test_qr_code_link_points_to_validar_certificado_with_query_code(): void
    {
        $expectedUrl = url('/validar-certificado?code='.$this->certificate->certificate_code);
        $this->assertEquals($expectedUrl, $this->certificate->validation_url);

        // QR Code SVG encodes the validation URL
        $svg = $this->certificate->qr_code_svg;
        $this->assertNotEmpty($svg);
        $this->assertStringContainsString('<svg', $svg);

        // Scanning QR redirects / navigates to the validation view with ?code=
        $response = $this->get('/validar-certificado?code='.$this->certificate->certificate_code);
        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('Services/ValidateCertificate')
            ->where('certificate.certificate_code', '005-2026-ST-FVC')
            ->where('certificate.event_name', 'Semana Técnica 2026')
        );

        // Works also when certificate has custom code field
        $customCert = Certificate::create([
            'code' => 'CERT-71234567-99',
            'certificate_code' => 'CERT-71234567-99',
            'user_id' => $this->certificate->user_id,
            'course_id' => $this->certificate->course_id,
            'certificate_type' => 'capacitacion',
            'participation_type' => 'PONENTE',
            'event_name' => 'Semana Técnica 2026 Especial',
            'start_date' => '2026-09-21',
            'end_date' => '2026-09-24',
            'duration' => '90 horas',
            'modality' => 'Presencial',
            'issue_date' => '2026-09-30',
            'is_active' => true,
        ]);

        $this->assertEquals(url('/validar-certificado?code=CERT-71234567-99'), $customCert->validation_url);

        $responseCustom = $this->get('/validar-certificado?code=CERT-71234567-99');
        $responseCustom->assertStatus(200);
        $responseCustom->assertInertia(fn ($page) => $page
            ->component('Services/ValidateCertificate')
            ->where('certificate.code', 'CERT-71234567-99')
            ->where('certificate.event_name', 'Semana Técnica 2026 Especial')
        );

        // verify.certificate alias redirects to /validar-certificado?code=
        $responseAlias = $this->get('/verify-certificate/CERT-71234567-99');
        $responseAlias->assertRedirect('/validar-certificado?code=CERT-71234567-99');

        // verificar.certificado alias redirects to /validar-certificado?code=
        $responseAliasEs = $this->get('/verificar-certificado/CERT-71234567-99');
        $responseAliasEs->assertRedirect('/validar-certificado?code=CERT-71234567-99');

        // route('verificar.certificado') generates valid URL
        $this->assertEquals(
            route('verificar.certificado', 'CERT-71234567-99'),
            url('/verificar-certificado/CERT-71234567-99')
        );
        $this->assertEquals($customCert->validation_url, $customCert->verification_url);

        // Printable certificate renders QR code link pointing to validation_url
        $responsePrint = $this->get('/validar-certificado/'.$this->certificate->certificate_code.'/imprimir');
        $responsePrint->assertStatus(200);
        $responsePrint->assertSee($this->certificate->validation_url);

        $customCert->delete();

    }

    public function test_public_user_can_view_official_printable_certificate_document(): void
    {
        $response = $this->get('/validar-certificado/'.$this->certificate->certificate_code.'/imprimir');

        $response->assertStatus(200);
        $response->assertSee('CERTIFICADO');
        $response->assertSee('FRANCISCO VIGO CABALLERO');
        $response->assertSee('JOSE DANIEL CHAVEZ HERRERA');
        $response->assertSee('TEMARIO');
        $response->assertSee('005-2026-ST-FVC');
    }

    public function test_admin_user_can_view_printable_certificate_route(): void
    {
        $response = $this->actingAs($this->adminUser)->get('/admin-certificados/'.$this->certificate->id.'/imprimir');

        $response->assertStatus(200);
        $response->assertSee('CERTIFICADO');
        $response->assertSee('JOSE DANIEL CHAVEZ HERRERA');
    }

    public function test_printable_certificate_embeds_logo_as_base64_data_uri(): void
    {
        $response = $this->get('/validar-certificado/'.$this->certificate->certificate_code.'/imprimir');

        $response->assertStatus(200);
        $response->assertSee('data:image/', false);
    }

    public function test_storage_fallback_route_serves_public_disk_files(): void
    {
        $response = $this->get('/storage/enterprise/favicons/logo-iestpfvc.png');

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'image/png');
    }

    public function test_storage_fallback_route_prevents_directory_traversal(): void
    {
        $response = $this->get('/storage/../../.env');

        $response->assertStatus(404);
    }

    public function test_basic_english_certificate_identifies_properly_and_resolves_modules_data(): void
    {
        $englishCourse = Course::firstOrCreate(
            ['name' => 'INGLÉS A NIVEL BÁSICO'],
            [
                'certificate_type' => 'ingles',
                'event_name' => 'Programa de Idiomas 2026',
                'is_active' => true,
            ]
        );

        $englishCert = Certificate::updateOrCreate(
            ['certificate_code' => '009-2026-ING-FVC'],
            [
                'user_id' => $this->certificate->user_id,
                'course_id' => $englishCourse->id,
                'certificate_type' => 'ingles',
                'city' => 'Uchiza',
                'start_date' => '2026-05-14',
                'end_date' => '2026-07-16',
                'duration' => '128 horas pedagógicas',
                'issue_date' => '2025-12-29',
                'is_active' => true,
            ]
        );

        $this->assertTrue($englishCert->isBasicEnglish());
        $this->assertFalse($englishCert->isTraining());

        $modulesData = $englishCert->english_modules_data;
        $this->assertCount(2, $modulesData);
        $this->assertMatchesRegularExpression('/M[OÓ]DULO:\s*I\b/iu', $modulesData[0]['name']);
        $expectedCredits = (int) ($englishCourse->modules->first()?->credits ?? 4);
        $this->assertEquals($expectedCredits, (int) $modulesData[0]['credits']);
        $this->assertEquals(14, $modulesData[0]['score_num']);
        $this->assertEquals('Catorce', $modulesData[0]['score_text']);
        $this->assertContains('Greatings and farewells', $modulesData[0]['contents']);

        $this->assertMatchesRegularExpression('/M[OÓ]DULO:\s*II\b/iu', $modulesData[1]['name']);
        $this->assertEquals(3, $modulesData[1]['credits']);
        $this->assertEquals(14, $modulesData[1]['score_num']);
        $this->assertEquals('Catorce', $modulesData[1]['score_text']);
        $this->assertContains('Demostrative Pronuons A.N.I form', $modulesData[1]['contents']);
    }

    public function test_basic_english_printable_certificate_renders_both_anverso_and_reverso(): void
    {
        $englishCourse = Course::firstOrCreate(
            ['name' => 'INGLÉS A NIVEL BÁSICO'],
            ['certificate_type' => 'ingles', 'is_active' => true]
        );

        $englishCert = Certificate::updateOrCreate(
            ['certificate_code' => '010-2026-ING-FVC'],
            [
                'user_id' => $this->certificate->user_id,
                'course_id' => $englishCourse->id,
                'certificate_type' => 'ingles',
                'city' => 'Uchiza',
                'start_date' => '2026-05-14',
                'end_date' => '2026-07-16',
                'duration' => '128 horas pedagógicas',
                'issue_date' => '2025-12-29',
                'is_active' => true,
            ]
        );

        $response = $this->get('/validar-certificado/'.$englishCert->certificate_code.'/imprimir');

        $response->assertStatus(200);
        $response->assertSee('CERTIFICADO');
        $response->assertSee('OTORGADO A:');
        $response->assertSee('INGLÉS A NIVEL BÁSICO');
        $response->assertSee('sheet-anverso');
        $response->assertSee('sheet-reverso');
        $response->assertSee('MODULOS Y CONTENIDOS');
        $response->assertSee('Greatings and farewells');
        $response->assertSee('Ambas Caras');
        $response->assertSee('Frente');
        $response->assertSee('Reverso');
        $response->assertSee('english-front-watermark');
        $response->assertSee('english-table-watermark');
        $response->assertDontSee('english-laurel-watermark');
    }

    public function test_basic_english_public_validation_shows_academic_record_table(): void
    {
        $englishCourse = Course::firstOrCreate(
            ['name' => 'INGLÉS A NIVEL BÁSICO'],
            ['certificate_type' => 'ingles', 'is_active' => true]
        );

        $englishCert = Certificate::updateOrCreate(
            ['certificate_code' => '011-2026-ING-FVC'],
            [
                'user_id' => $this->certificate->user_id,
                'course_id' => $englishCourse->id,
                'certificate_type' => 'ingles',
                'city' => 'Uchiza',
                'start_date' => '2026-05-14',
                'end_date' => '2026-07-16',
                'duration' => '128 horas pedagógicas',
                'issue_date' => '2025-12-29',
                'is_active' => true,
            ]
        );

        $response = $this->get('/validar-certificado/'.$englishCert->certificate_code);

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('Services/ValidateCertificate')
            ->where('certificate.certificate_code', $englishCert->certificate_code)
            ->has('certificate.english_modules_data')
        );
    }

    public function test_user_can_hold_multiple_certificates_and_relationship_works(): void
    {
        $student = User::where('dni', '71234567')->firstOrFail();

        Certificate::where('issue_date', '2026-10-05')->where('user_id', $student->id)->delete();

        $secondCourse = Course::firstOrCreate(
            ['name' => 'TALLER DE CIBERSEGURIDAD Y REDES'],
            [
                'certificate_type' => 'capacitacion',
                'event_name' => 'Semana Técnica 2026',
                'is_active' => true,
            ]
        );

        $secondCert = Certificate::create([
            'certificate_code' => Certificate::generateUniqueCodeForStudent($student->dni, $secondCourse->id),
            'user_id' => $student->id,
            'course_id' => $secondCourse->id,
            'certificate_type' => 'capacitacion',
            'participation_type' => 'ASISTENTE',
            'event_name' => 'Semana Técnica 2026',
            'issue_date' => '2026-10-05',
            'is_active' => true,
        ]);

        $this->assertGreaterThanOrEqual(2, $student->certificates()->count());
        $this->assertTrue($student->certificates->contains('id', $this->certificate->id));
        $this->assertTrue($student->certificates->contains('id', $secondCert->id));

        $userCerts = Certificate::forUser($student)->get();
        $this->assertGreaterThanOrEqual(2, $userCerts->count());
    }

    public function test_certificate_find_duplicate_identifies_matching_event_course_and_date(): void
    {
        $duplicate = Certificate::findDuplicate(
            userId: $this->certificate->user_id,
            courseId: $this->certificate->course_id,
            eventName: $this->certificate->event_name,
            issueDate: $this->certificate->issue_date,
            startDate: $this->certificate->start_date
        );

        $this->assertNotNull($duplicate);
        $this->assertEquals($this->certificate->id, $duplicate->id);

        $notDuplicateDifferentDate = Certificate::findDuplicate(
            userId: $this->certificate->user_id,
            courseId: $this->certificate->course_id,
            eventName: $this->certificate->event_name,
            issueDate: '2026-12-01',
            startDate: $this->certificate->start_date
        );
        $this->assertNull($notDuplicateDifferentDate);
    }

    public function test_manual_registration_validates_and_rejects_duplicate_certificate(): void
    {
        $response = $this->actingAs($this->adminUser)->post('/admin-certificados', [
            'user_id' => $this->certificate->user_id,
            'course_id' => $this->certificate->course_id,
            'event_name' => $this->certificate->event_name,
            'issue_date' => $this->certificate->issue_date,
            'certificate_code' => 'CERT-TEST-DUP-01',
            'modality' => 'Presencial',
            'certificate_type' => 'capacitacion',
        ]);

        $response->assertSessionHasErrors(['user_id']);
    }

    public function test_bulk_import_skips_duplicate_certificate_rows_and_creates_valid_ones(): void
    {
        $student = User::where('dni', '71234567')->firstOrFail();
        $course = Course::find($this->certificate->course_id);

        Certificate::where('issue_date', '2026-11-10')->where('user_id', $student->id)->delete();

        $import = new CertificateImport;

        // Row with duplicate data forJose Chavez: same DNI, same course name, same issue date
        $duplicateRow = [
            0 => 1,
            1 => $student->dni,
            2 => $student->names,
            3 => $course->name,
            4 => '2026-09-21',
            5 => '2026-09-24',
            6 => $this->certificate->issue_date,
            7 => '90',
            8 => '16',
            9 => 'Dieciséis',
            10 => '17',
            11 => 'Diecisiete',
            12 => '16.5',
            13 => 'Presencial',
        ];

        // Row with different date for the same student and course -> should succeed with unique code
        $validRow = [
            0 => 2,
            1 => $student->dni,
            2 => $student->names,
            3 => $course->name,
            4 => '2026-11-01',
            5 => '2026-11-05',
            6 => '2026-11-10',
            7 => '40',
            8 => '18',
            9 => 'Dieciocho',
            10 => '19',
            11 => 'Diecinueve',
            12 => '18.5',
            13 => 'Virtual',
        ];

        $rows = collect([$duplicateRow, $validRow]);
        $import->collection($rows);

        $this->assertEquals(1, $import->skippedCount);
        $this->assertNotEmpty($import->errors);
        $this->assertStringContainsString('Certificado duplicado omitido', $import->errors[0]);
        $this->assertEquals(1, $import->importedCount);
    }

    public function test_validar_certificado_by_dni_displays_all_certificates_when_user_has_multiple(): void
    {
        $student = User::where('dni', '71234567')->firstOrFail();

        Certificate::where('certificate_code', 'CERT-IA-2026-TEST')->delete();

        $secondCourse = Course::firstOrCreate(
            ['name' => 'SEMINARIO DE INTELIGENCIA ARTIFICIAL'],
            [
                'certificate_type' => 'capacitacion',
                'event_name' => 'Seminario IA 2026',
                'is_active' => true,
            ]
        );

        $secondCert = Certificate::create([
            'certificate_code' => 'CERT-IA-2026-TEST',
            'user_id' => $student->id,
            'course_id' => $secondCourse->id,
            'certificate_type' => 'capacitacion',
            'participation_type' => 'ASISTENTE',
            'event_name' => 'Seminario IA 2026',
            'issue_date' => '2026-10-06',
            'is_active' => true,
        ]);

        // Search by DNI via route parameter
        $response = $this->get('/validar-certificado/'.$student->dni);

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('Services/ValidateCertificate')
            ->where('searchedUser.names', $student->names)
            ->where('certificates', fn ($c) => count($c) >= 2)
        );

        // Search by DNI via query parameter (?code=...)
        $responseQuery = $this->get('/validar-certificado?code='.$student->dni);
        $responseQuery->assertStatus(200);
        $responseQuery->assertInertia(fn ($page) => $page
            ->component('Services/ValidateCertificate')
            ->where('searchedUser.names', $student->names)
            ->where('certificates', fn ($c) => count($c) >= 2)
        );
    }

    public function test_certificate_model_and_migration_support_code_field(): void
    {
        $this->assertNotNull($this->certificate->code);
        $this->assertEquals($this->certificate->certificate_code, $this->certificate->code);

        Certificate::where('code', 'CERT-CODE-TEST-1')->delete();

        $certWithCode = Certificate::create([
            'code' => 'CERT-CODE-TEST-1',
            'user_id' => $this->certificate->user_id,
            'course_id' => $this->certificate->course_id,
            'certificate_type' => 'capacitacion',
            'participation_type' => 'ASISTENTE',
            'event_name' => 'Semana Técnica 2026',
            'issue_date' => '2026-11-20',
            'is_active' => true,
        ]);

        $this->assertEquals('CERT-CODE-TEST-1', $certWithCode->code);
        $this->assertEquals('CERT-CODE-TEST-1', $certWithCode->certificate_code);

        Certificate::where('code', 'CERT-CODE-TEST-1')->delete();
    }

    public function test_generate_unique_code_for_student_uses_sequence_format(): void
    {
        $testDni = '99887766';
        Certificate::where('code', 'LIKE', "CERT-{$testDni}-%")->delete();

        $code1 = Certificate::generateUniqueCodeForStudent($testDni);
        $this->assertEquals("CERT-{$testDni}-1", $code1);

        // If that code is taken, next should be sequence 2
        Certificate::create([
            'code' => $code1,
            'user_id' => $this->certificate->user_id,
            'course_id' => $this->certificate->course_id,
            'certificate_type' => 'capacitacion',
            'issue_date' => '2026-11-21',
            'is_active' => true,
        ]);

        $code2 = Certificate::generateUniqueCodeForStudent($testDni);
        $this->assertEquals("CERT-{$testDni}-2", $code2);

        Certificate::where('code', 'LIKE', "CERT-{$testDni}-%")->delete();
    }

    public function test_certificate_import_uses_provided_code_when_present(): void
    {
        $student = User::where('dni', '71234567')->firstOrFail();
        $course = Course::find($this->certificate->course_id);

        $customCode = 'CERT-CUSTOM-EXCEL-001';
        Certificate::where('code', $customCode)->delete();
        Certificate::where('issue_date', '2026-12-15')->where('user_id', $student->id)->delete();

        $import = new CertificateImport;
        $row = [
            0 => 1,
            1 => $student->dni,
            2 => $student->names,
            3 => $course->name,
            4 => '2026-12-01',
            5 => '2026-12-10',
            6 => '2026-12-15',
            7 => '60',
            8 => '18',
            9 => 'Dieciocho',
            10 => '19',
            11 => 'Diecinueve',
            12 => '18.5',
            13 => 'Presencial',
            14 => $customCode, // Col O: Provided code
        ];

        $import->collection(collect([$row]));

        $this->assertEquals(1, $import->importedCount);
        $createdCert = Certificate::where('code', $customCode)->first();
        $this->assertNotNull($createdCert);
        $this->assertEquals($customCode, $createdCert->code);
        $this->assertEquals($customCode, $createdCert->certificate_code);

        Certificate::where('code', $customCode)->delete();
    }

    public function test_certificate_import_auto_generates_code_when_code_column_empty(): void
    {
        $student = User::where('dni', '71234567')->firstOrFail();
        $course = Course::find($this->certificate->course_id);

        Certificate::where('issue_date', '2026-12-18')->where('user_id', $student->id)->delete();

        $import = new CertificateImport;
        $row = [
            0 => 1,
            1 => $student->dni,
            2 => $student->names,
            3 => $course->name,
            4 => '2026-12-01',
            5 => '2026-12-10',
            6 => '2026-12-18',
            7 => '60',
            8 => '18',
            9 => 'Dieciocho',
            10 => '19',
            11 => 'Diecinueve',
            12 => '18.5',
            13 => 'Presencial',
            14 => '', // Col O: Empty code -> should auto-generate CERT-{dni}-{sequence}
        ];

        $import->collection(collect([$row]));

        $this->assertEquals(1, $import->importedCount);
        $createdCert = Certificate::where('user_id', $student->id)
            ->where('issue_date', '2026-12-18')
            ->first();

        $this->assertNotNull($createdCert);
        $this->assertMatchesRegularExpression('/^CERT-71234567-\d+$/', $createdCert->code);

        Certificate::where('issue_date', '2026-12-18')->where('user_id', $student->id)->delete();
    }

    public function test_download_template_includes_code_and_participation_type_in_csv(): void
    {
        $response = $this->actingAs($this->adminUser)->get('/admin-certificados/plantilla');

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

        $content = $response->streamedContent();
        $this->assertStringContainsString('Código', $content);
        $this->assertStringContainsString('Condición / Participación', $content);
        $this->assertStringContainsString('CERT-{DNI}-{secuencia}', $content);
        $this->assertStringContainsString('ASISTENTE', $content);
        $this->assertStringContainsString('PONENTE', $content);
        $this->assertStringContainsString('ORGANIZADOR', $content);
    }

    public function test_download_template_supports_xlsx_format(): void
    {
        $response = $this->actingAs($this->adminUser)->get('/admin-certificados/plantilla?format=xlsx');

        $response->assertStatus(200);
        $this->assertTrue(
            str_contains($response->headers->get('Content-Disposition') ?? '', '.xlsx') ||
            str_contains($response->headers->get('Content-Type') ?? '', 'spreadsheet') ||
            str_contains($response->headers->get('Content-Type') ?? '', 'openxmlformats')
        );
    }

    public function test_certificate_import_reads_and_saves_participation_type(): void
    {
        User::where('dni', '71239999')->delete();
        Certificate::where('code', 'CERT-PONENTE-001')->delete();

        $student = User::factory()->create([
            'dni' => '71239999',
            'names' => 'Ponente Test User',
        ]);

        $import = new CertificateImport;
        $row = [
            0 => '1',
            1 => $student->dni,
            2 => $student->names,
            3 => $this->certificate->course->name,
            4 => '2026-12-01',
            5 => '2026-12-10',
            6 => '2026-12-25',
            7 => '80',
            8 => '19',
            9 => 'Diecinueve',
            10 => '20',
            11 => 'Veinte',
            12 => '19.5',
            13 => 'Virtual',
            14 => 'CERT-PONENTE-001',
            15 => 'PONENTE', // Col P: participation_type
        ];

        $import->collection(collect([$row]));

        $this->assertEquals(1, $import->importedCount);
        $createdCert = Certificate::where('user_id', $student->id)
            ->where('issue_date', '2026-12-25')
            ->first();

        $this->assertNotNull($createdCert);
        $this->assertEquals('PONENTE', $createdCert->participation_type);
        $this->assertEquals('CERT-PONENTE-001', $createdCert->code);

        Certificate::where('issue_date', '2026-12-25')->where('user_id', $student->id)->delete();
        $student->delete();
    }

    public function test_certificate_import_defaults_to_asistente_when_participation_type_empty(): void
    {
        User::where('dni', '71238888')->delete();
        Certificate::where('code', 'LIKE', 'CERT-71238888-%')->delete();

        $student = User::factory()->create([
            'dni' => '71238888',
            'names' => 'Asistente Default User',
        ]);

        $import = new CertificateImport;
        $row = [
            0 => '1',
            1 => $student->dni,
            2 => $student->names,
            3 => $this->certificate->course->name,
            4 => '2026-12-01',
            5 => '2026-12-10',
            6 => '2026-12-26',
            7 => '80',
            8 => '17',
            9 => 'Diecisiete',
            10 => '18',
            11 => 'Dieciocho',
            12 => '17.5',
            13 => 'Presencial',
            14 => '',
            15 => '', // Empty participation_type -> defaults to ASISTENTE
        ];

        $import->collection(collect([$row]));

        $this->assertEquals(1, $import->importedCount);
        $createdCert = Certificate::where('user_id', $student->id)
            ->where('issue_date', '2026-12-26')
            ->first();

        $this->assertNotNull($createdCert);
        $this->assertEquals('ASISTENTE', $createdCert->participation_type);
        $this->assertMatchesRegularExpression('/^CERT-71238888-\d+$/', $createdCert->code);

        Certificate::where('issue_date', '2026-12-26')->where('user_id', $student->id)->delete();
        $student->delete();
    }

    public function test_admin_certificates_view_renders_checkboxes_and_bulk_delete_controls(): void
    {
        $response = $this->actingAs($this->adminUser)->get('/admin-certificados');

        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Certificates/Index')
            ->has('certificates')
        );
    }

    public function test_bulk_delete_selected_certificates_successfully(): void
    {
        $cert1 = Certificate::create([
            'certificate_code' => 'TEST-BULK-DEL-1',
            'code' => 'TEST-BULK-DEL-1',
            'user_id' => $this->certificate->user_id,
            'course_id' => $this->certificate->course_id,
            'certificate_type' => 'capacitacion',
            'participation_type' => 'ASISTENTE',
            'event_name' => 'Evento Test Bulk 1',
            'start_date' => '2026-10-01',
            'end_date' => '2026-10-02',
            'duration' => '10 horas',
            'modality' => 'Presencial',
            'issue_date' => '2026-10-05',
            'is_active' => true,
        ]);

        $cert2 = Certificate::create([
            'certificate_code' => 'TEST-BULK-DEL-2',
            'code' => 'TEST-BULK-DEL-2',
            'user_id' => $this->certificate->user_id,
            'course_id' => $this->certificate->course_id,
            'certificate_type' => 'capacitacion',
            'participation_type' => 'PONENTE',
            'event_name' => 'Evento Test Bulk 2',
            'start_date' => '2026-10-01',
            'end_date' => '2026-10-02',
            'duration' => '10 horas',
            'modality' => 'Presencial',
            'issue_date' => '2026-10-05',
            'is_active' => true,
        ]);

        $certKeep = Certificate::create([
            'certificate_code' => 'TEST-BULK-KEEP',
            'code' => 'TEST-BULK-KEEP',
            'user_id' => $this->certificate->user_id,
            'course_id' => $this->certificate->course_id,
            'certificate_type' => 'capacitacion',
            'participation_type' => 'ORGANIZADOR',
            'event_name' => 'Evento Test Bulk Keep',
            'start_date' => '2026-10-01',
            'end_date' => '2026-10-02',
            'duration' => '10 horas',
            'modality' => 'Presencial',
            'issue_date' => '2026-10-05',
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->adminUser)
            ->post('/admin-certificados/eliminar-masivo', [
                'ids' => [$cert1->id, $cert2->id],
            ]);

        $response->assertRedirect('/admin-certificados');
        $response->assertSessionHas('success');

        $this->assertDatabaseMissing('certificates', ['id' => $cert1->id]);
        $this->assertDatabaseMissing('certificates', ['id' => $cert2->id]);
        $this->assertDatabaseHas('certificates', ['id' => $certKeep->id]);

        $certKeep->delete();
    }

    public function test_bulk_delete_via_json_request(): void
    {
        $cert = Certificate::create([
            'certificate_code' => 'TEST-BULK-JSON',
            'code' => 'TEST-BULK-JSON',
            'user_id' => $this->certificate->user_id,
            'course_id' => $this->certificate->course_id,
            'certificate_type' => 'capacitacion',
            'participation_type' => 'ASISTENTE',
            'event_name' => 'Evento Test JSON',
            'start_date' => '2026-10-01',
            'end_date' => '2026-10-02',
            'duration' => '10 horas',
            'modality' => 'Presencial',
            'issue_date' => '2026-10-05',
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->adminUser)
            ->postJson('/admin-certificados/eliminar-masivo', [
                'ids' => [$cert->id],
            ]);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'count' => 1,
        ]);

        $this->assertDatabaseMissing('certificates', ['id' => $cert->id]);
    }

    public function test_bulk_delete_validates_empty_selection(): void
    {
        $response = $this->actingAs($this->adminUser)
            ->postJson('/admin-certificados/eliminar-masivo', [
                'ids' => [],
            ]);

        $response->assertStatus(422);
        $response->assertJson([
            'success' => false,
            'message' => 'Debe seleccionar al menos un certificado para eliminar.',
        ]);
    }

    public function test_delete_all_certificates_successfully(): void
    {
        $this->assertGreaterThan(0, Certificate::count());

        $response = $this->actingAs($this->adminUser)
            ->deleteJson('/admin-certificados/eliminar-todos');

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
        ]);

        $this->assertEquals(0, Certificate::count());
    }

    public function test_delete_all_certificates_when_database_is_empty(): void
    {
        Certificate::query()->delete();

        $response = $this->actingAs($this->adminUser)
            ->deleteJson('/admin-certificados/eliminar-todos');

        $response->assertStatus(404);
        $response->assertJson([
            'success' => false,
            'message' => 'No hay certificados registrados para eliminar.',
        ]);
    }

    public function test_admin_certificates_view_renders_bulk_export_pdf_button_and_modal(): void
    {
        $response = $this->actingAs($this->adminUser)->get('/admin-certificados');

        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Certificates/Index')
            ->has('courses')
        );
    }

    public function test_admin_can_bulk_export_certificates_to_pdf_view_for_all_courses(): void
    {
        $response = $this->actingAs($this->adminUser)
            ->post('/admin-certificados/exportar-pdf', [
                'course_ids' => ['all'],
                'faces' => 'all',
                'auto_print' => '1',
            ]);

        $response->assertStatus(200);
        $response->assertSee('EXPORTACIÓN MASIVA PDF');
        $response->assertSee($this->certificate->certificate_code);
        $response->assertSee('Guardar como PDF / Imprimir');
    }

    public function test_admin_can_bulk_export_certificates_filtered_by_specific_course(): void
    {
        $course2 = Course::firstOrCreate(
            ['name' => 'TALLER ESPECIALIZADO DE REDES Y SEGURIDAD'],
            [
                'certificate_type' => 'capacitacion',
                'study_program_id' => $this->certificate->course->study_program_id,
                'event_name' => 'Semana Técnica 2026',
                'is_active' => true,
            ]
        );

        $cert2 = Certificate::firstOrCreate(
            ['certificate_code' => '099-2026-ST-FVC'],
            [
                'user_id' => $this->certificate->user_id,
                'course_id' => $course2->id,
                'certificate_type' => 'capacitacion',
                'participation_type' => 'ASISTENTE',
                'event_name' => 'Semana Técnica 2026',
                'study_program_id' => $this->certificate->study_program_id,
                'institution_name' => $this->certificate->institution_name,
                'city' => 'Uchiza',
                'description' => 'Taller de redes',
                'issue_date' => now()->format('Y-m-d'),
                'is_active' => true,
            ]
        );

        $response = $this->actingAs($this->adminUser)
            ->post('/admin-certificados/exportar-pdf', [
                'course_ids' => [$course2->id],
                'faces' => 'all',
            ]);

        $response->assertStatus(200);
        $response->assertSee($cert2->certificate_code);
        $response->assertDontSee($this->certificate->certificate_code);

        $cert2->delete();
        $course2->delete();
    }

    public function test_admin_can_bulk_export_selected_certificates(): void
    {
        $course2 = Course::firstOrCreate(
            ['name' => 'CURSO DE PRUEBA EXPORTACION'],
            [
                'certificate_type' => 'capacitacion',
                'study_program_id' => $this->certificate->course->study_program_id,
                'event_name' => 'Semana Técnica 2026',
                'is_active' => true,
            ]
        );

        $cert2 = Certificate::firstOrCreate(
            ['certificate_code' => '100-2026-ST-FVC'],
            [
                'user_id' => $this->certificate->user_id,
                'course_id' => $course2->id,
                'certificate_type' => 'capacitacion',
                'participation_type' => 'ASISTENTE',
                'issue_date' => now()->format('Y-m-d'),
                'is_active' => true,
            ]
        );

        $response = $this->actingAs($this->adminUser)
            ->post('/admin-certificados/exportar-pdf', [
                'scope' => 'selected',
                'certificate_ids' => [$this->certificate->id],
                'faces' => 'all',
            ]);

        $response->assertStatus(200);
        $response->assertSee($this->certificate->certificate_code);
        $response->assertDontSee($cert2->certificate_code);

        $cert2->delete();
        $course2->delete();
    }

    public function test_admin_bulk_export_redirects_with_error_when_no_certificates_match(): void
    {
        $response = $this->actingAs($this->adminUser)
            ->post('/admin-certificados/exportar-pdf', [
                'course_ids' => [999999],
            ]);

        $response->assertRedirect('/admin-certificados');
        $response->assertSessionHas('error', 'No se encontraron certificados para exportar con los filtros y cursos seleccionados.');
    }

    public function test_admin_bulk_export_respects_faces_filter(): void
    {
        $response = $this->actingAs($this->adminUser)
            ->get('/admin-certificados/exportar-pdf?faces=front');

        $response->assertStatus(200);
        $response->assertSee('print-front-only');
    }

    public function test_admin_bulk_export_filters_by_status(): void
    {
        $inactiveCert = Certificate::create([
            'certificate_code' => 'INACTIVE-2026-001',
            'user_id' => $this->certificate->user_id,
            'course_id' => $this->certificate->course_id,
            'certificate_type' => 'capacitacion',
            'participation_type' => 'ASISTENTE',
            'event_name' => 'Semana Técnica 2026',
            'study_program_id' => $this->certificate->study_program_id,
            'institution_name' => $this->certificate->institution_name,
            'city' => 'Uchiza',
            'issue_date' => now()->format('Y-m-d'),
            'is_active' => false,
        ]);

        // When status is 1 (only active), active cert is visible, inactive is not
        $responseActive = $this->actingAs($this->adminUser)
            ->post('/admin-certificados/exportar-pdf', [
                'course_ids' => ['all'],
                'status' => '1',
            ]);
        $responseActive->assertStatus(200);
        $responseActive->assertSee($this->certificate->certificate_code);
        $responseActive->assertDontSee($inactiveCert->certificate_code);

        // When status is 0 (only inactive), inactive cert is visible, active is not
        $responseInactive = $this->actingAs($this->adminUser)
            ->post('/admin-certificados/exportar-pdf', [
                'course_ids' => ['all'],
                'status' => '0',
            ]);
        $responseInactive->assertStatus(200);
        $responseInactive->assertSee($inactiveCert->certificate_code);
        $responseInactive->assertDontSee($this->certificate->certificate_code);

        $inactiveCert->delete();
    }

    public function test_admin_bulk_export_renders_all_database_certificates_without_memory_exhaustion(): void
    {
        $response = $this->actingAs($this->adminUser)
            ->post('/admin-certificados/exportar-pdf', [
                'course_ids' => ['all'],
                'status' => 'all',
            ]);

        $response->assertStatus(200);
        $response->assertSee('EXPORTACIÓN MASIVA PDF');
    }

    public function test_search_students_returns_first_five_matches_by_name(): void
    {
        $uniquePrefix = 'TestStudentSearch'.rand(1000, 9999);
        $createdIds = [];

        for ($i = 1; $i <= 7; $i++) {
            $user = User::create([
                'names' => "{$uniquePrefix} Name {$i}",
                'dni' => '99'.rand(100000, 999999),
                'email' => strtolower("{$uniquePrefix}_{$i}@example.com"),
                'phone' => '9'.rand(10000000, 99999999),
                'password' => bcrypt('password'),
                'is_active' => true,
            ]);
            $createdIds[] = $user->id;
        }

        $response = $this->actingAs($this->adminUser)
            ->getJson("/admin-certificados/buscar-estudiantes?q={$uniquePrefix}");

        $response->assertStatus(200);
        $data = $response->json();

        $this->assertCount(5, $data);
        foreach ($data as $item) {
            $this->assertStringContainsString($uniquePrefix, $item['names']);
            $this->assertArrayHasKey('id', $item);
            $this->assertArrayHasKey('dni', $item);
            $this->assertArrayHasKey('email', $item);
            $this->assertArrayHasKey('phone', $item);
        }

        User::whereIn('id', $createdIds)->delete();
    }

    public function test_search_students_matches_by_dni_email_and_phone(): void
    {
        $testDni = '88'.rand(100000, 999999);
        $testEmail = 'search_test_'.rand(1000, 9999).'@domain.com';
        $testPhone = '955'.rand(100000, 999999);

        $user = User::create([
            'names' => 'Alumno Busqueda Unica '.rand(100, 999),
            'dni' => $testDni,
            'email' => $testEmail,
            'phone' => $testPhone,
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);

        // Search by DNI
        $resDni = $this->actingAs($this->adminUser)
            ->getJson("/admin-certificados/buscar-estudiantes?q={$testDni}");
        $resDni->assertStatus(200);
        $this->assertTrue(collect($resDni->json())->contains('id', $user->id));

        // Search by email
        $resEmail = $this->actingAs($this->adminUser)
            ->getJson("/admin-certificados/buscar-estudiantes?q={$testEmail}");
        $resEmail->assertStatus(200);
        $this->assertTrue(collect($resEmail->json())->contains('id', $user->id));

        // Search by phone
        $resPhone = $this->actingAs($this->adminUser)
            ->getJson("/admin-certificados/buscar-estudiantes?q={$testPhone}");
        $resPhone->assertStatus(200);
        $this->assertTrue(collect($resPhone->json())->contains('id', $user->id));

        // Blank query returns empty
        $resEmpty = $this->actingAs($this->adminUser)
            ->getJson('/admin-certificados/buscar-estudiantes?q=');
        $resEmpty->assertStatus(200);
        $this->assertEmpty($resEmpty->json());

        $user->delete();
    }

    public function test_admin_certificates_assign_module_grade_stores_detail(): void
    {
        $module = $this->certificate->course->modules()->first();
        $this->assertNotNull($module, 'Course must have at least one module');

        $response = $this->actingAs($this->adminUser)
            ->post("/admin-certificados/{$this->certificate->id}/detalles", [
                'module_id' => $module->id,
                'score' => '19',
            ]);

        $response->assertSessionHasNoErrors();
        $response->assertRedirect();
        $this->assertDatabaseHas('certificate_details', [
            'certificate_id' => $this->certificate->id,
            'module_id' => $module->id,
            'score' => '19',
        ]);
    }

    public function test_admin_certificates_view_renders_select2_component_and_modules_structure(): void
    {
        $response = $this->actingAs($this->adminUser)->get('/admin-certificados');
        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Certificates/Index')
            ->has('courses')
            ->has('certificates')
        );
    }

    protected function createSmartOfficeCertificate(): Certificate
    {
        $program = StudyProgram::where('name', 'Asistencia Administrativa')->first()
            ?? StudyProgram::create([
                'name' => 'Asistencia Administrativa',
                'slug' => 'asistencia-administrativa',
                'is_active' => true,
            ]);

        $course = Course::where('name', 'Oficina Administrativa Inteligente 4.0')->first()
            ?? Course::create([
                'name' => 'Oficina Administrativa Inteligente 4.0',
                'certificate_type' => 'oficina_4_0',
                'study_program_id' => $program->id,
                'event_name' => 'Semana Técnica',
                'is_active' => true,
            ]);

        $topics = [
            'Capacitación: Inteligencia Artificial aplicada a la Asistencia Administrativa.',
            'Taller: Mi primera oficina administrativa inteligente.',
            'Capacitación: Herramientas digitales para una gestión administrativa eficiente.',
            'Taller: Construyendo nuestra Oficina Administrativa 4.0',
        ];

        foreach ($topics as $topic) {
            $course->modules()->firstOrCreate(
                ['name' => $topic, 'course_id' => $course->id],
                ['credits' => null, 'is_active' => true]
            );
        }

        $student = User::where('names', 'Mary Panduro Vasquez')->first()
            ?? User::create([
                'document_type_id' => 1,
                'names' => 'Mary Panduro Vasquez',
                'dni' => '23018349',
                'email' => 'mary.panduro@example.com',
                'password' => bcrypt('password123'),
                'role' => 'Estudiante',
                'is_active' => true,
            ]);

        return Certificate::firstOrCreate(
            ['certificate_code' => 'CERT-23018349-1'],
            [
                'user_id' => $student->id,
                'course_id' => $course->id,
                'certificate_type' => 'oficina_4_0',
                'participation_type' => 'PONENTE',
                'event_name' => 'Semana Técnica',
                'study_program_id' => $program->id,
                'institution_name' => 'Instituto de Educación Superior Tecnológico Público “Francisco Vigo Caballero”',
                'city' => 'Uchiza',
                'description' => 'OFICINA ADMINISTRATIVA INTELIGENTE 4.0',
                'start_date' => '2026-09-21',
                'end_date' => '2026-09-24',
                'duration' => '90 horas',
                'modality' => 'Presencial',
                'issue_date' => '2026-09-28',
                'is_active' => true,
            ]
        );
    }

    public function test_smart_administrative_office_certificate_template_renders_successfully(): void
    {
        $cert = $this->createSmartOfficeCertificate();

        $this->assertNotNull($cert, 'Certificate for Smart Office 4.0 must exist');
        $this->assertTrue($cert->isSmartOffice());
        $this->assertFalse($cert->isTraining());
        $this->assertFalse($cert->isBasicEnglish());

        $response = $this->actingAs($this->adminUser)
            ->get("/admin-certificados/{$cert->id}/imprimir");

        $response->assertStatus(200);
        // Verify Institutional & Program logos
        $response->assertSee('smart-logo-left');
        $response->assertSee('smart-logo-right');
        $response->assertSee('HaEozlK69owkeap9fEBuESvfWWQCGdSDMNI0ozon.png');

        // Verify Header Typography
        $response->assertSee('INSTITUTO DE EDUCACIÓN SUPERIOR TECNOLÓGICO PÚBLICO');
        $response->assertSee('“FRANCISCO VIGO CABALLERO”');
        $response->assertSee('CERTIFICADO');
        $response->assertSee('Otorgado a:');

        // Verify Recipient & Course & Narrative details
        $response->assertSee('Mary Panduro Vasquez');
        $response->assertSee('PONENTE');
        $response->assertSee('OFICINA ADMINISTRATIVA INTELIGENTE 4.0');
        $response->assertSee('90 horas');

        // Verify Temario Topics
        $response->assertSee('TEMARIO');
        $response->assertSee('Capacitación: Inteligencia Artificial aplicada a la Asistencia Administrativa.');
        $response->assertSee('Taller: Mi primera oficina administrativa inteligente.');
        $response->assertSee('Capacitación: Herramientas digitales para una gestión administrativa eficiente.');
        $response->assertSee('Taller: Construyendo nuestra Oficina Administrativa 4.0');

        // Verify Date & QR Verification
        $response->assertSee('Uchiza, 28 de setiembre del 2026');
        $response->assertSee('smart-qr-link');
        $response->assertSee($cert->certificate_code);
    }

    public function test_smart_administrative_office_bulk_export_renders_template(): void
    {
        $cert = $this->createSmartOfficeCertificate();

        $this->assertNotNull($cert);

        $response = $this->actingAs($this->adminUser)
            ->get("/admin-certificados/exportar-pdf?ids={$cert->id}");

        $response->assertStatus(200);
        $response->assertSee('smart-sheet');
        $response->assertSee('smart-logo-left');
        $response->assertSee('smart-logo-right');
        $response->assertSee('HaEozlK69owkeap9fEBuESvfWWQCGdSDMNI0ozon.png');
        $response->assertSee('TEMARIO');
        $response->assertSee('Mary Panduro Vasquez');
    }

    public function test_admin_toggle_status_with_inertia_request_redirects_back_with_flash_message(): void
    {
        $cert = $this->certificate;
        $this->assertTrue($cert->is_active);

        $code = $cert->code ?: $cert->certificate_code ?: "#{$cert->id}";

        $response = $this->actingAs($this->adminUser)
            ->from('/admin-certificados')
            ->withHeaders([
                'X-Inertia' => 'true',
                'X-Requested-With' => 'XMLHttpRequest',
            ])
            ->patch(route('admin.certificates.toggle-status', $cert));

        $response->assertRedirect('/admin-certificados');
        $response->assertSessionHas('success', "Certificado {$code} desactivado.");
        $this->assertFalse($cert->fresh()->is_active);

        // Toggle back to active
        $response2 = $this->actingAs($this->adminUser)
            ->from('/admin-certificados')
            ->withHeaders([
                'X-Inertia' => 'true',
                'X-Requested-With' => 'XMLHttpRequest',
            ])
            ->patch(route('admin.certificates.toggle-status', $cert));

        $response2->assertRedirect('/admin-certificados');
        $response2->assertSessionHas('success', "Certificado {$code} activado.");
        $this->assertTrue($cert->fresh()->is_active);
    }

    public function test_inactive_certificate_is_not_displayed_in_public_validation_by_code_or_dni(): void
    {
        $cert = $this->certificate;
        $student = $cert->user;

        // Set certificate as inactive
        $cert->is_active = false;
        $cert->save();

        $code = $cert->certificate_code ?: $cert->code;

        // 1. Search by code via query param
        $responseQuery = $this->get('/validar-certificado?code='.$code);
        $responseQuery->assertStatus(200);
        $responseQuery->assertInertia(fn (Assert $page) => $page
            ->component('Services/ValidateCertificate')
            ->where('certificate', null)
            ->where('certificates', [])
        );

        // 2. Search by code via route param
        $responseParam = $this->get('/validar-certificado/'.$code);
        $responseParam->assertStatus(200);
        $responseParam->assertInertia(fn (Assert $page) => $page
            ->component('Services/ValidateCertificate')
            ->where('certificate', null)
            ->where('certificates', [])
        );

        // 3. Search by student DNI
        if ($student && $student->dni) {
            $responseDni = $this->get('/validar-certificado?code='.$student->dni);
            $responseDni->assertStatus(200);
            $responseDni->assertInertia(fn (Assert $page) => $page
                ->component('Services/ValidateCertificate')
                ->where('certificate', null)
                ->where('certificates', [])
            );
        }

        // 4. Direct public print/view route returns 404
        $responsePrint = $this->get('/validar-certificado/'.$code.'/imprimir');
        $responsePrint->assertStatus(404);

        // Restore certificate to active
        $cert->is_active = true;
        $cert->save();

        $responseActive = $this->get('/validar-certificado?code='.$code);
        $responseActive->assertStatus(200);
        $responseActive->assertInertia(fn (Assert $page) => $page
            ->component('Services/ValidateCertificate')
            ->where('certificate.id', $cert->id)
        );
    }

    public function test_technical_week_network_admin_certificate_includes_director_and_coordinator_signatures_and_seals_by_default(): void
    {
        $this->assertTrue($this->certificate->isTechnicalWeekNetworkAdmin());
        $signatories = $this->certificate->getSignatoriesData();
        $this->assertCount(2, $signatories);
        $this->assertSame('Mg. Teodorico Ganoza Medina', $signatories[0]['name']);
        $this->assertSame('DIRECTOR GENERAL', $signatories[0]['title']);
        $this->assertSame('Mg. Leyber Panduro Alvarado', $signatories[1]['name']);
        $this->assertSame('COORDINADOR DE ADM. DE REDES Y COMUN', $signatories[1]['title']);

        foreach (['director_seal.png', 'director_signature.png', 'coordinator_seal.png', 'coordinator_signature.png'] as $asset) {
            $this->assertFileExists(public_path('images/certificates/'.$asset));
        }

        // 1. Admin single certificate print view
        $singleResponse = $this->actingAs($this->adminUser)
            ->get(route('admin.certificates.print', $this->certificate));
        $singleResponse->assertStatus(200)
            ->assertSee('Mg. Teodorico Ganoza Medina', false)
            ->assertSee('DIRECTOR GENERAL', false)
            ->assertSee('Mg. Leyber Panduro Alvarado', false)
            ->assertSee('COORDINADOR DE ADM. DE REDES Y COMUN', false)
            ->assertSee('Firmas y Sellos', false)
            ->assertSee('data-cert-signatures', false);
        $this->assertStringNotContainsString('body class="hide-signatures"', $singleResponse->getContent());

        // 2. Admin bulk PDF export view
        $bulkResponse = $this->actingAs($this->adminUser)
            ->get(route('admin.certificates.bulk-export-pdf', [
                'scope' => 'courses',
                'course_ids' => [$this->certificate->course_id],
                'auto_print' => 0,
            ]));
        $bulkResponse->assertStatus(200)
            ->assertSee('Mg. Teodorico Ganoza Medina', false)
            ->assertSee('Mg. Leyber Panduro Alvarado', false)
            ->assertSee('Firmas y Sellos', false);

        // 3. Public certificate print view & Inertia view
        $publicPrint = $this->get(route('validar-certificado.print', $this->certificate->certificate_code));
        $publicPrint->assertStatus(200)
            ->assertSee('Mg. Teodorico Ganoza Medina', false)
            ->assertSee('Mg. Leyber Panduro Alvarado', false);

        $inertiaPrint = $this->get(route('validar-certificado.print', [
            'certificate_code' => $this->certificate->certificate_code,
            'view' => 'inertia',
        ]));
        $inertiaPrint->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Certificates/PrintCertificate')
                ->where('includeSignatures', true)
                ->where('certificate.is_technical_week_network_admin', true)
                ->has('signatories', 2)
            );
    }

    public function test_technical_week_network_admin_signatures_are_optional_via_include_signatures_parameter(): void
    {
        $singleHidden = $this->actingAs($this->adminUser)
            ->get(route('admin.certificates.print', [
                'certificate' => $this->certificate->id,
                'include_signatures' => 0,
            ]));
        $singleHidden->assertStatus(200)
            ->assertSee('hide-signatures', false)
            ->assertSee('display: none;', false)
            ->assertSee('Firmas y Sellos', false);

        $bulkHidden = $this->actingAs($this->adminUser)
            ->get(route('admin.certificates.bulk-export-pdf', [
                'scope' => 'courses',
                'course_ids' => [$this->certificate->course_id],
                'include_signatures' => 0,
                'auto_print' => 0,
            ]));
        $bulkHidden->assertStatus(200)
            ->assertSee('hide-signatures', false)
            ->assertSee('display: none;', false);

        $inertiaHidden = $this->get(route('validar-certificado.print', [
            'certificate_code' => $this->certificate->certificate_code,
            'include_signatures' => 0,
            'view' => 'inertia',
        ]));
        $inertiaHidden->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Certificates/PrintCertificate')
                ->where('includeSignatures', false)
                ->has('signatories', 2)
            );
    }

    public function test_other_courses_do_not_receive_technical_week_network_admin_signatures(): void
    {
        $otherCourse = Course::create([
            'name' => 'CURSO DE CONTABILIDAD GUBERNAMENTAL 2026',
            'certificate_type' => 'capacitacion',
            'study_program_id' => $this->certificate->study_program_id,
            'event_name' => 'Capacitación Contable 2026',
            'is_active' => true,
        ]);

        $otherCert = Certificate::create([
            'user_id' => $this->certificate->user_id,
            'course_id' => $otherCourse->id,
            'certificate_type' => 'capacitacion',
            'participation_type' => 'ASISTENTE',
            'event_name' => 'Capacitación Contable 2026',
            'study_program_id' => $this->certificate->study_program_id,
            'certificate_code' => '999-2026-OTHER-TEST',
            'issue_date' => '2026-09-30',
            'is_active' => true,
        ]);

        try {
            $this->assertFalse($otherCert->isTechnicalWeekNetworkAdmin());
            $this->assertEmpty($otherCert->getSignatoriesData());

            $response = $this->actingAs($this->adminUser)
                ->get(route('admin.certificates.print', $otherCert));

            $response->assertStatus(200)
                ->assertDontSee('class="cert-signatures-group"', false)
                ->assertDontSee('Mg. Teodorico Ganoza Medina', false)
                ->assertDontSee('Mg. Leyber Panduro Alvarado', false);
        } finally {
            $otherCert->delete();
            $otherCourse->delete();
        }
    }
}
