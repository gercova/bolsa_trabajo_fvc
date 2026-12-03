<?php

namespace Tests\Feature;

use App\Models\Certificate;
use App\Models\CertificateSignature;
use App\Models\Course;
use App\Models\DocumentType;
use App\Models\StudyProgram;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminCertificateSignatureTest extends TestCase
{
    use DatabaseTransactions;

    protected User $admin;

    protected User $student;

    protected StudyProgram $program;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'Admin']);
        Role::firstOrCreate(['name' => 'Estudiante']);

        $docType = DocumentType::firstOrCreate(
            ['abreviation' => 'DNI'],
            ['name' => 'Documento Nacional de Identidad', 'is_active' => true]
        );

        $this->admin = User::firstOrCreate(
            ['email' => 'admin_cert_sig_test@iestpfvc.edu.pe'],
            [
                'dni' => '77889911',
                'names' => 'Admin Signature Tester',
                'password' => bcrypt('password123'),
                'document_type_id' => $docType->id,
                'role' => 'Admin',
                'is_active' => true,
            ]
        );

        if (! $this->admin->hasRole('Admin')) {
            $this->admin->assignRole('Admin');
        }

        $this->student = User::firstOrCreate(
            ['email' => 'student_cert_sig_test@iestpfvc.edu.pe'],
            [
                'dni' => '77889912',
                'names' => 'ALUMNO PRUEBA FIRMA',
                'password' => bcrypt('password123'),
                'document_type_id' => $docType->id,
                'role' => 'Estudiante',
                'is_active' => true,
            ]
        );

        $this->program = StudyProgram::firstOrCreate(
            ['slug' => 'programa-test-firmas'],
            ['name' => 'Programa Test Firmas', 'is_active' => true]
        );
    }

    public function test_guest_cannot_access_certificate_signatures(): void
    {
        $response = $this->get(route('admin.certificate-signatures.index'));

        $response->assertRedirect('/login');
    }

    public function test_admin_can_view_certificate_signatures_index(): void
    {
        $response = $this->actingAs($this->admin)
            ->get(route('admin.certificate-signatures.index'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Admin/CertificateSignatures/Index')
            ->has('signatures')
            ->has('courses')
            ->has('totalSignatures')
            ->has('activeSignatures')
            ->has('globalSignatures')
            ->has('coursesCoveredCount')
        );
    }

    public function test_store_requires_both_signature_and_official_seal_images(): void
    {
        $response = $this->actingAs($this->admin)
            ->post(route('admin.certificate-signatures.store'), [
                'signer_name' => 'Mg. Autoridad Sin Sello',
                'position_title' => 'JEFE DE UNIDAD ACADÉMICA',
                'institution_label' => 'I.E.S.T.P. “F.V.C”',
                'seal_position' => 'left',
                'display_order' => 1,
                'is_active' => true,
            ]);

        $response->assertSessionHasErrors(['seal_image', 'signature_image']);
    }

    public function test_admin_can_create_signature_with_seal_and_apply_to_course_certificates(): void
    {
        Storage::fake('public');

        $course = Course::create([
            'name' => 'CURSO ESPECIALIZADO TEST CON FIRMA '.uniqid(),
            'study_program_id' => $this->program->id,
            'certificate_type' => 'capacitacion',
            'event_name' => 'Jornada Tecnológica 2026',
            'is_active' => true,
        ]);

        $certificate = Certificate::create([
            'user_id' => $this->student->id,
            'course_id' => $course->id,
            'certificate_type' => 'capacitacion',
            'participation_type' => 'ASISTENTE',
            'event_name' => 'Jornada Tecnológica 2026',
            'study_program_id' => $this->program->id,
            'certificate_code' => '901-2026-SIG-'.mt_rand(100, 999),
            'issue_date' => '2026-10-15',
            'is_active' => true,
        ]);

        $sealFile = UploadedFile::fake()->image('sello_unidad.png', 200, 200);
        $sigFile = UploadedFile::fake()->image('firma_jefe.png', 260, 120);

        $response = $this->actingAs($this->admin)
            ->post(route('admin.certificate-signatures.store'), [
                'signer_name' => 'Ing. Carla Mendoza Rojas',
                'position_title' => 'JEFA DE ÁREA ACADÉMICA',
                'institution_label' => 'I.E.S.T.P. “F.V.C”',
                'seal_position' => 'left',
                'display_order' => 3,
                'applies_to_all_courses' => false,
                'course_ids' => [$course->id],
                'is_active' => true,
                'seal_image' => $sealFile,
                'signature_image' => $sigFile,
            ]);

        $response->assertRedirect(route('admin.certificate-signatures.index'));
        $response->assertSessionHas('success');

        $record = CertificateSignature::where('signer_name', 'Ing. Carla Mendoza Rojas')->firstOrFail();
        Storage::disk('public')->assertExists($record->seal_path);
        Storage::disk('public')->assertExists($record->signature_path);
        $this->assertTrue($record->courses()->where('courses.id', $course->id)->exists());

        // Certificate resolves dynamic signatory and renders it in printable sheet
        $certificate->refresh();
        $signatories = $certificate->getSignatoriesData();
        $this->assertCount(1, $signatories);
        $this->assertSame('Ing. Carla Mendoza Rojas', $signatories[0]['name']);
        $this->assertSame('JEFA DE ÁREA ACADÉMICA', $signatories[0]['title']);

        $printResponse = $this->actingAs($this->admin)
            ->get(route('admin.certificates.print', $certificate));
        $printResponse->assertOk()
            ->assertSee('Ing. Carla Mendoza Rojas', false)
            ->assertSee('JEFA DE ÁREA ACADÉMICA', false)
            ->assertSee('class="cert-signatures-group', false);

        // Optional toggle via include_signatures=0 still works dynamically
        $hiddenResponse = $this->actingAs($this->admin)
            ->get(route('admin.certificates.print', [
                'certificate' => $certificate->id,
                'include_signatures' => 0,
            ]));
        $hiddenResponse->assertOk()
            ->assertSee('hide-signatures', false)
            ->assertSee('display: none;', false);
    }

    public function test_admin_can_update_certificate_signature_and_toggle_status(): void
    {
        Storage::fake('public');

        $course = Course::create([
            'name' => 'CURSO ACTUALIZACIÓN FIRMA '.uniqid(),
            'study_program_id' => $this->program->id,
            'certificate_type' => 'capacitacion',
            'event_name' => 'Seminario 2026',
            'is_active' => true,
        ]);

        $certificate = Certificate::create([
            'user_id' => $this->student->id,
            'course_id' => $course->id,
            'certificate_type' => 'capacitacion',
            'participation_type' => 'ASISTENTE',
            'event_name' => 'Seminario 2026',
            'study_program_id' => $this->program->id,
            'certificate_code' => '902-2026-SIG-'.mt_rand(100, 999),
            'issue_date' => '2026-10-15',
            'is_active' => true,
        ]);

        $oldSealPath = UploadedFile::fake()->image('old_seal.png', 150, 150)->store('certificate-signatures/seals', 'public');
        $oldSigPath = UploadedFile::fake()->image('old_sig.png', 200, 100)->store('certificate-signatures/signatures', 'public');

        $record = CertificateSignature::create([
            'role_key' => 'secretaria_test',
            'signer_name' => 'Lic. Elena Vega',
            'position_title' => 'SECRETARIA ACADÉMICA',
            'institution_label' => 'I.E.S.T.P. “F.V.C”',
            'seal_path' => $oldSealPath,
            'signature_path' => $oldSigPath,
            'seal_position' => 'left',
            'applies_to_all_courses' => false,
            'display_order' => 4,
            'is_active' => true,
        ]);
        $record->courses()->sync([$course->id]);

        // Update via POST with _method=put (Inertia multipart pattern)
        $newSeal = UploadedFile::fake()->image('new_seal.png', 160, 160);
        $updateResponse = $this->actingAs($this->admin)
            ->post(route('admin.certificate-signatures.update', $record), [
                '_method' => 'put',
                'signer_name' => 'Mg. Elena Vega Torres',
                'position_title' => 'SECRETARIA GENERAL',
                'institution_label' => 'I.E.S.T.P. “F.V.C”',
                'seal_position' => 'right',
                'display_order' => 2,
                'applies_to_all_courses' => false,
                'course_ids' => [$course->id],
                'is_active' => true,
                'seal_image' => $newSeal,
            ]);

        $updateResponse->assertRedirect(route('admin.certificate-signatures.index'));

        $record->refresh();
        $this->assertSame('Mg. Elena Vega Torres', $record->signer_name);
        $this->assertSame('right', $record->seal_position);
        Storage::disk('public')->assertMissing($oldSealPath);
        Storage::disk('public')->assertExists($record->seal_path);
        Storage::disk('public')->assertExists($oldSigPath);

        // Toggle inactive removes signature from printed certificate
        $toggleResponse = $this->actingAs($this->admin)
            ->patch(route('admin.certificate-signatures.toggle-status', $record));
        $toggleResponse->assertRedirect();

        $record->refresh();
        $this->assertFalse($record->is_active);
        $this->assertEmpty($certificate->fresh()->getSignatoriesData());

        $printResponse = $this->actingAs($this->admin)
            ->get(route('admin.certificates.print', $certificate));
        $printResponse->assertOk()
            ->assertDontSee('Mg. Elena Vega Torres', false);
    }

    public function test_admin_can_delete_certificate_signature(): void
    {
        Storage::fake('public');

        $sealPath = UploadedFile::fake()->image('del_seal.png', 150, 150)->store('certificate-signatures/seals', 'public');
        $sigPath = UploadedFile::fake()->image('del_sig.png', 200, 100)->store('certificate-signatures/signatures', 'public');

        $record = CertificateSignature::create([
            'role_key' => 'delete_test',
            'signer_name' => 'Mg. Eliminable Test',
            'position_title' => 'COORDINADOR TEST',
            'institution_label' => 'I.E.S.T.P. “F.V.C”',
            'seal_path' => $sealPath,
            'signature_path' => $sigPath,
            'seal_position' => 'left',
            'applies_to_all_courses' => false,
            'display_order' => 9,
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->admin)
            ->delete(route('admin.certificate-signatures.destroy', $record));

        $response->assertRedirect(route('admin.certificate-signatures.index'));
        $this->assertDatabaseMissing('certificate_signatures', ['id' => $record->id]);
        Storage::disk('public')->assertMissing($sealPath);
        Storage::disk('public')->assertMissing($sigPath);
    }

    public function test_legacy_dot_fallback_url_redirects_and_frontend_routes_map_contains_signature_routes(): void
    {
        $response = $this->actingAs($this->admin)
            ->get('/admin/certificate-signatures/index');

        $response->assertRedirect('/admin-firmas-certificados');

        $routeJs = file_get_contents(resource_path('js/route.js'));
        $this->assertNotFalse($routeJs);
        $this->assertStringContainsString("'admin.certificate-signatures.index': '/admin-firmas-certificados'", $routeJs);
        $this->assertStringContainsString("'admin.certificate-signatures.store': '/admin-firmas-certificados'", $routeJs);
        $this->assertStringContainsString("'admin.certificate-signatures.update': '/admin-firmas-certificados/{certificateSignature}'", $routeJs);
        $this->assertStringContainsString("'admin.certificate-signatures.destroy': '/admin-firmas-certificados/{certificateSignature}'", $routeJs);
        $this->assertStringContainsString("'admin.certificate-signatures.toggle-status': '/admin-firmas-certificados/estado/{certificateSignature}'", $routeJs);
    }

    public function test_uploaded_seal_and_signature_assets_trim_excess_empty_margins(): void
    {
        Storage::fake('public');

        // Build a 200x200 white PNG with only a 60x60 dark mark centered inside
        $sealCanvas = imagecreatetruecolor(200, 200);
        $white = imagecolorallocate($sealCanvas, 255, 255, 255);
        $black = imagecolorallocate($sealCanvas, 15, 23, 42);
        imagefilledrectangle($sealCanvas, 0, 0, 199, 199, $white);
        imagefilledrectangle($sealCanvas, 70, 70, 129, 129, $black);
        $tmpSeal = tempnam(sys_get_temp_dir(), 'seal_').'.png';
        imagepng($sealCanvas, $tmpSeal);
        imagedestroy($sealCanvas);

        $sigCanvas = imagecreatetruecolor(240, 160);
        $sigWhite = imagecolorallocate($sigCanvas, 255, 255, 255);
        $blue = imagecolorallocate($sigCanvas, 37, 73, 140);
        imagefilledrectangle($sigCanvas, 0, 0, 239, 159, $sigWhite);
        imagefilledrectangle($sigCanvas, 60, 50, 179, 109, $blue);
        $tmpSig = tempnam(sys_get_temp_dir(), 'sig_').'.png';
        imagepng($sigCanvas, $tmpSig);
        imagedestroy($sigCanvas);

        try {
            $sealUpload = new UploadedFile($tmpSeal, 'padded_seal.png', 'image/png', null, true);
            $sigUpload = new UploadedFile($tmpSig, 'padded_sig.png', 'image/png', null, true);

            $response = $this->actingAs($this->admin)
                ->post(route('admin.certificate-signatures.store'), [
                    'signer_name' => 'Mg. Margen Limpio',
                    'position_title' => 'COORDINADOR ACADÉMICO',
                    'institution_label' => 'I.E.S.T.P. “F.V.C”',
                    'seal_position' => 'left',
                    'display_order' => 5,
                    'applies_to_all_courses' => false,
                    'is_active' => true,
                    'seal_image' => $sealUpload,
                    'signature_image' => $sigUpload,
                ]);

            $response->assertRedirect(route('admin.certificate-signatures.index'));

            $record = CertificateSignature::where('signer_name', 'Mg. Margen Limpio')->firstOrFail();
            $storedSeal = Storage::disk('public')->get($record->seal_path);
            $storedSig = Storage::disk('public')->get($record->signature_path);
            [$sealW, $sealH] = getimagesizefromstring($storedSeal);
            [$sigW, $sigH] = getimagesizefromstring($storedSig);

            // Outer 70px / 50px blank margins are trimmed down to the 60px mark + 2px padding (64px)
            $this->assertLessThan(80, $sealW);
            $this->assertLessThan(80, $sealH);
            $this->assertLessThan(140, $sigW);
            $this->assertLessThan(80, $sigH);
        } finally {
            @unlink($tmpSeal);
            @unlink($tmpSig);
        }
    }
}
