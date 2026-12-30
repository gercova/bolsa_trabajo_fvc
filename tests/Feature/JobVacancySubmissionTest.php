<?php

namespace Tests\Feature;

use App\Models\DocumentType;
use App\Models\JobOffer;
use App\Models\JobVacancySubmission;
use App\Models\StudyProgram;
use App\Models\SuccessStory;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class JobVacancySubmissionTest extends TestCase
{
    use DatabaseTransactions;

    protected User $admin;

    protected User $designatedUser;

    protected User $student;

    protected StudyProgram $program;

    protected function setUp(): void
    {
        parent::setUp();

        Permission::findOrCreate('gestionar-trabajos', 'web');
        Role::findOrCreate('Admin', 'web');
        $coordRole = Role::findOrCreate('Coordinador de Empleabilidad', 'web');
        $coordRole->givePermissionTo('gestionar-trabajos');
        Role::findOrCreate('Estudiante', 'web');

        $docType = DocumentType::firstOrCreate(
            ['abreviation' => 'DNI'],
            ['name' => 'Documento Nacional de Identidad', 'is_active' => true]
        );

        $this->admin = User::firstOrCreate(
            ['email' => 'admin_vacancy_test@iestpfvc.edu.pe'],
            [
                'dni' => '70011223',
                'names' => 'Admin Vacancy Tester',
                'password' => bcrypt('password123'),
                'document_type_id' => $docType->id,
                'role' => 'Admin',
                'is_active' => true,
            ]
        );
        if (! $this->admin->hasRole('Admin')) {
            $this->admin->assignRole('Admin');
        }

        $this->designatedUser = User::firstOrCreate(
            ['email' => 'empleabilidad_test@iestpfvc.edu.pe'],
            [
                'dni' => '70011224',
                'names' => 'Coordinador Empleabilidad Tester',
                'password' => bcrypt('password123'),
                'document_type_id' => $docType->id,
                'role' => 'Coordinador de Empleabilidad',
                'is_active' => true,
            ]
        );
        if (! $this->designatedUser->hasRole('Coordinador de Empleabilidad')) {
            $this->designatedUser->assignRole('Coordinador de Empleabilidad');
        }

        $this->student = User::firstOrCreate(
            ['email' => 'student_vacancy_test@iestpfvc.edu.pe'],
            [
                'dni' => '70011225',
                'names' => 'Estudiante Sin Permiso',
                'password' => bcrypt('password123'),
                'document_type_id' => $docType->id,
                'role' => 'Estudiante',
                'is_active' => true,
            ]
        );
        if (! $this->student->hasRole('Estudiante')) {
            $this->student->assignRole('Estudiante');
        }

        $this->program = StudyProgram::firstOrCreate(
            ['slug' => 'programa-test-vacantes'],
            ['name' => 'Administración de Redes Test', 'is_active' => true]
        );
    }

    public function test_public_job_board_renders_and_route_map_includes_submissions(): void
    {
        $response = $this->get(route('bolsa-de-trabajo'));

        $response->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Services/JobBoard')
                ->has('studyPrograms')
            );

        $routeJs = file_get_contents(resource_path('js/route.js'));
        $this->assertNotFalse($routeJs);
        $this->assertStringContainsString("'job-submissions.store': '/servicios/bolsa-de-trabajo/solicitudes'", $routeJs);
        $this->assertStringContainsString("'admin.job-submissions.index': '/admin-solicitudes-vacantes'", $routeJs);
        $this->assertStringContainsString("'admin.job-submissions.approve': '/admin-solicitudes-vacantes/{submission}/aprobar'", $routeJs);
        $this->assertStringContainsString("'admin.job-submissions.reject': '/admin-solicitudes-vacantes/{submission}/rechazar'", $routeJs);
    }

    public function test_public_user_can_submit_job_vacancy_request(): void
    {
        $payload = [
            'title' => 'Soporte Técnico TI Junior',
            'company' => 'Servicios Digitales Alto Huallaga S.A.C.',
            'company_ruc' => '20601234567',
            'contact_name' => 'María Elena Ruiz',
            'contact_email' => 'seleccion@altohuallaga.pe',
            'contact_phone' => '987654321',
            'location' => 'Uchiza, San Martín',
            'study_program_id' => $this->program->id,
            'modality' => 'Presencial',
            'contract_type' => 'Tiempo Completo',
            'salary_range' => 'S/ 1,600 - S/ 1,900',
            'application_deadline' => now()->addDays(15)->format('Y-m-d'),
            'application_url' => 'https://altohuallaga.pe/empleos/soporte-ti',
            'description' => 'Mantenimiento preventivo y correctivo de redes institucionales y soporte a usuarios.',
        ];

        $response = $this->from(route('bolsa-de-trabajo'))
            ->post(route('job-submissions.store'), $payload);

        $response->assertRedirect(route('bolsa-de-trabajo'));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('job_vacancy_submissions', [
            'title' => 'Soporte Técnico TI Junior',
            'company' => 'Servicios Digitales Alto Huallaga S.A.C.',
            'company_ruc' => '20601234567',
            'contact_email' => 'seleccion@altohuallaga.pe',
            'status' => JobVacancySubmission::STATUS_PENDING,
            'job_offer_id' => null,
        ]);

        // Must NOT auto-publish until approved
        $this->assertDatabaseMissing('job_offers', [
            'title' => 'Soporte Técnico TI Junior',
            'company' => 'Servicios Digitales Alto Huallaga S.A.C.',
        ]);
    }

    public function test_public_job_submission_validates_required_and_formatted_fields(): void
    {
        $response = $this->post(route('job-submissions.store'), [
            'title' => '',
            'company' => '',
            'company_ruc' => '12345',
            'contact_name' => '',
            'contact_email' => 'correo-invalido',
            'location' => '',
            'modality' => 'HibridoInvalido',
            'application_deadline' => now()->subDays(2)->format('Y-m-d'),
            'application_url' => 'no-es-url',
            'description' => '',
        ]);

        $response->assertSessionHasErrors([
            'title',
            'company',
            'company_ruc',
            'contact_name',
            'contact_email',
            'location',
            'modality',
            'application_deadline',
            'application_url',
            'description',
        ]);
    }

    public function test_authorization_allows_admin_and_designated_user_but_forbids_students(): void
    {
        $this->get(route('admin.job-submissions.index'))
            ->assertRedirect('/login');

        $this->actingAs($this->student)
            ->get(route('admin.job-submissions.index'))
            ->assertForbidden();

        $this->actingAs($this->admin)
            ->get(route('admin.job-submissions.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/JobSubmissions/Index')
                ->has('submissions.data')
                ->has('totalSubmissions')
                ->has('pendingSubmissions')
                ->has('approvedSubmissions')
                ->has('rejectedSubmissions')
            );

        $this->actingAs($this->designatedUser)
            ->get(route('admin.job-submissions.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/JobSubmissions/Index')
            );
    }

    public function test_designated_user_and_admin_can_crud_approve_and_reject_job_submissions(): void
    {
        // 1. Designated user creates a vacancy submission
        $createResponse = $this->actingAs($this->designatedUser)
            ->post(route('admin.job-submissions.store'), [
                'title' => 'Asistente de Contabilidad Agraria',
                'company' => 'Cooperativa Agroindustrial Uchiza',
                'company_ruc' => '20489988776',
                'contact_name' => 'Carlos Paredes',
                'contact_email' => 'rrhh@coopuchiza.pe',
                'contact_phone' => '944112233',
                'location' => 'Uchiza, Tocache',
                'study_program_id' => $this->program->id,
                'modality' => 'Presencial',
                'contract_type' => 'Tiempo Completo',
                'salary_range' => 'S/ 1,800',
                'description' => 'Registro contable, control documentario y apoyo en planillas.',
            ]);

        $createResponse->assertRedirect(route('admin.job-submissions.index'));

        $submission = JobVacancySubmission::where('title', 'Asistente de Contabilidad Agraria')->firstOrFail();
        $this->assertSame(JobVacancySubmission::STATUS_PENDING, $submission->status);

        // 2. Designated user approves submission -> creates active JobOffer
        $approveResponse = $this->actingAs($this->designatedUser)
            ->patch(route('admin.job-submissions.approve', $submission), [
                'review_notes' => 'Empresa verificada y perfil acorde a nuestros egresados.',
            ]);

        $approveResponse->assertRedirect(route('admin.job-submissions.index'));

        $submission->refresh();
        $this->assertSame(JobVacancySubmission::STATUS_APPROVED, $submission->status);
        $this->assertSame($this->designatedUser->id, $submission->reviewed_by);
        $this->assertNotNull($submission->reviewed_at);
        $this->assertNotNull($submission->job_offer_id);

        $offer = JobOffer::findOrFail($submission->job_offer_id);
        $this->assertTrue((bool) $offer->is_active);
        $this->assertSame('Asistente de Contabilidad Agraria', $offer->title);
        $this->assertSame('Empresa Aliada FVC', $offer->source);

        // Approved offer now appears in public /servicios/bolsa-de-trabajo
        $this->get(route('bolsa-de-trabajo', ['search' => 'Asistente de Contabilidad Agraria']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Services/JobBoard')
                ->has('jobs.data', 1)
                ->where('jobs.data.0.title', 'Asistente de Contabilidad Agraria')
            );

        // 3. Admin updates the submission and syncs linked JobOffer
        $this->actingAs($this->admin)
            ->put(route('admin.job-submissions.update', $submission), [
                'title' => 'Asistente Administrativo y Contable',
                'company' => 'Cooperativa Agroindustrial Uchiza',
                'company_ruc' => '20489988776',
                'contact_name' => 'Carlos Paredes',
                'contact_email' => 'rrhh@coopuchiza.pe',
                'location' => 'Tocache, San Martín',
                'study_program_id' => $this->program->id,
                'modality' => 'Semipresencial',
                'contract_type' => 'Tiempo Completo',
                'salary_range' => 'S/ 2,000',
                'description' => 'Descripción actualizada de funciones administrativas.',
            ])
            ->assertRedirect(route('admin.job-submissions.index'));

        $this->assertSame('Asistente Administrativo y Contable', $offer->fresh()->title);
        $this->assertSame('Tocache, San Martín', $offer->fresh()->location);

        // 4. Rejecting a submission marks it rechazado and deactivates linked JobOffer
        $this->actingAs($this->admin)
            ->patch(route('admin.job-submissions.reject', $submission), [
                'review_notes' => 'Convocatoria cerrada por la empresa.',
            ])
            ->assertRedirect(route('admin.job-submissions.index'));

        $submission->refresh();
        $this->assertSame(JobVacancySubmission::STATUS_REJECTED, $submission->status);
        $this->assertFalse((bool) $offer->fresh()->is_active);

        // 5. Admin deletes submission record
        $this->actingAs($this->admin)
            ->delete(route('admin.job-submissions.destroy', $submission))
            ->assertRedirect(route('admin.job-submissions.index'));

        $this->assertDatabaseMissing('job_vacancy_submissions', ['id' => $submission->id]);
    }

    #[DataProvider('protectedJobBoardRoutes')]
    public function test_job_board_admin_routes_forbid_unauthorized_roles(string $method, string $uri): void
    {
        $offer = $this->createOffer('Oferta protegida');
        $story = SuccessStory::create([
            'title' => 'Historia protegida',
            'slug' => 'historia-protegida-'.uniqid(),
            'student_name' => 'Persona de Prueba',
            'content' => '<p>Relato.</p>',
            'is_published' => true,
        ]);
        $uri = str_replace(['{offer}', '{story}'], [$offer->id, $story->id], $uri);
        $teacher = User::factory()->create(['role' => 'Docente']);

        foreach ([$this->student, $teacher] as $user) {
            $this->actingAs($user)->json($method, $uri)->assertForbidden();
        }

        $this->assertTrue((bool) $offer->fresh()->is_active);
        $this->assertTrue($story->fresh()->is_published);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function protectedJobBoardRoutes(): array
    {
        return [
            'list offers' => ['GET', '/admin-trabajos'],
            'store offer' => ['POST', '/admin-trabajos/guardar'],
            'toggle offer' => ['PATCH', '/admin-trabajos/estado/{offer}'],
            'delete offer' => ['DELETE', '/admin-trabajos/{offer}'],
            'bulk delete offers' => ['POST', '/admin-trabajos/eliminar-masivo'],
            'clear offers' => ['DELETE', '/admin-trabajos/vaciar-tabla'],
            'fetch offers' => ['POST', '/admin-trabajos/buscar-automatico'],
            'list stories' => ['GET', '/admin-casos-exito'],
            'store story' => ['POST', '/admin-casos-exito/guardar'],
            'toggle story' => ['PATCH', '/admin-casos-exito/estado/{story}'],
            'delete story' => ['DELETE', '/admin-casos-exito/{story}'],
        ];
    }

    public function test_designated_user_can_open_offers_and_success_stories(): void
    {
        foreach (['/admin-trabajos', '/admin-casos-exito'] as $uri) {
            $this->actingAs($this->designatedUser)
                ->get($uri)
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page->where('auth.user.can_manage_job_board', true));
        }
    }

    public function test_clearing_offers_does_not_link_approved_submissions_to_new_offers(): void
    {
        $data = [
            'title' => 'Vacante aprobada',
            'company' => 'Empresa de Prueba',
            'contact_name' => 'Contacto de Prueba',
            'contact_email' => 'rrhh@example.com',
            'location' => 'Uchiza',
            'modality' => 'Presencial',
            'description' => 'Funciones del puesto.',
        ];
        $submission = JobVacancySubmission::create([...$data, 'status' => JobVacancySubmission::STATUS_PENDING]);
        $this->actingAs($this->admin)->patch(route('admin.job-submissions.approve', $submission));
        $clearedOfferId = $submission->fresh()->job_offer_id;
        $this->assertNotNull($clearedOfferId);

        $this->actingAs($this->admin)->deleteJson(route('admin.works.clear-all'))->assertOk();

        $this->assertNull($submission->fresh()->job_offer_id);
        $newOffer = $this->createOffer('Oferta ajena');
        $this->assertGreaterThan($clearedOfferId, $newOffer->id);

        $this->actingAs($this->admin)
            ->put(route('admin.job-submissions.update', $submission), [...$data, 'title' => 'Vacante editada'])
            ->assertRedirect(route('admin.job-submissions.index'));

        $this->assertSame('Vacante editada', $submission->fresh()->title);
        $this->assertSame('Oferta ajena', $newOffer->fresh()->title);
    }

    public function test_public_directory_does_not_expose_private_personal_data(): void
    {
        $student = User::factory()->create([
            'names' => 'Estudiante del Directorio',
            'dni' => '70998811',
            'email' => 'estudiante_70998811@example.com',
            'personal_email' => 'correo.privado@example.com',
            'birthdate' => '2001-02-03',
            'address' => 'Jirón Privado 123',
            'phone' => '900111222',
            'role' => 'Estudiante',
            'is_active' => true,
        ]);
        $graduate = User::factory()->create(['email' => 'egresado@example.com', 'role' => 'Egresado', 'is_active' => true]);

        $response = $this->get(route('bolsa-de-trabajo'))->assertOk();
        $profiles = collect($response->inertiaProps('graduates'))->keyBy('id');

        $this->assertEqualsCanonicalizing(
            ['id', 'names', 'role', 'job_position', 'email', 'phone', 'photo_profile_url', 'cv_file_url', 'primary_role_detail'],
            array_keys($profiles[$student->id])
        );
        $this->assertSame('900111222', $profiles[$student->id]['phone']);
        $this->assertNull($profiles[$student->id]['email']);
        $this->assertSame('egresado@example.com', $profiles[$graduate->id]['email']);

        foreach (['70998811', 'correo.privado@example.com', 'Jirón Privado 123'] as $privateValue) {
            $this->assertStringNotContainsString($privateValue, json_encode($profiles, JSON_UNESCAPED_UNICODE));
        }
    }

    private function createOffer(string $title): JobOffer
    {
        return JobOffer::create([
            'title' => $title,
            'company' => 'Empresa de Prueba',
            'location' => 'Uchiza',
            'description' => 'Descripción.',
            'url' => '#',
            'source' => 'Bolsa Institucional',
            'is_active' => true,
        ]);
    }
}
