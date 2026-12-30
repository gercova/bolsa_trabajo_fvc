<?php

namespace App\Http\Controllers;

use App\Http\Requests\ClaimValidate;
use App\Models\Admission;
use App\Models\AdmissionRequirement;
use App\Models\Blog;
use App\Models\Certificate;
use App\Models\Claim;
use App\Models\Course;
use App\Models\DegreeRecord;
use App\Models\EnrollmentSchedule;
use App\Models\Enterprise;
use App\Models\ExternalInstitutionalLink;
use App\Models\HistoricalReview;
use App\Models\Image;
use App\Models\InstitutionalCarousel;
use App\Models\JobOffer;
use App\Models\LicensingPhase;
use App\Models\ManagementDocument;
use App\Models\Partner;
use App\Models\Scholarship;
use App\Models\ScholarshipBeneficiary;
use App\Models\StudentCouncil;
use App\Models\StudentRecord;
use App\Models\StudyProgram;
use App\Models\SuccessStory;
use App\Models\Tupa;
use App\Models\TupaCategory;
use App\Models\User;
use App\Models\UserRoleDetail;
use App\Models\VisitorCounter;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class AppController extends Controller
{
    // inicio
    public function index(): Response
    {
        $programs = StudyProgram::where('is_active', true)->orderBy('order', 'asc')->orderBy('name', 'asc')->with(['meta'])->get();
        $partners = Partner::where('is_active', true)->get();
        $jobOffers = JobOffer::where('is_active', true)->get();
        $users = User::where('is_active', true)->get();
        $blogs = Blog::with('images')->where('is_published', true)->latest('created_at')->latest('id')->take(3)->get();
        $carousels = InstitutionalCarousel::with('image')->active()->ordered()->get();
        $totalVisits = VisitorCounter::getTotalVisits();
        $visitDigits = VisitorCounter::getPaddedDigits($totalVisits, 6);

        return Inertia::render('Home', compact('partners', 'jobOffers', 'users', 'programs', 'blogs', 'carousels', 'totalVisits', 'visitDigits'));
    }

    // blog / noticias listado público
    public function blogs(Request $request): Response
    {
        $search = trim((string) $request->query('q', ''));

        $blogs = Blog::with('images')
            ->where('is_published', true)
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('title', 'like', "%{$search}%")
                        ->orWhere('content', 'like', "%{$search}%")
                        ->orWhere('details', 'like', "%{$search}%");
                });
            })
            ->latest('created_at')
            ->latest('id')
            ->paginate(9)
            ->withQueryString();

        return Inertia::render('Blog/Index', compact('blogs', 'search'));
    }

    // blog/{blog:slug} detalle público
    public function blogDetail(Blog $blog): Response
    {
        if (! $blog->is_published) {
            abort(404);
        }

        $blog->load('images');

        $relatedBlogs = Blog::with('images')
            ->where('is_published', true)
            ->where('id', '!=', $blog->id)
            ->latest('created_at')
            ->latest('id')
            ->take(3)
            ->get();

        return Inertia::render('Blog/Show', compact('blog', 'relatedBlogs'));
    }

    // admision-y-matricula/cepre-fvc
    public function ceprefvc(): Response
    {
        $currentYear = now()->year;
        $projectedYear = $currentYear + 1;
        $projectedPeriod = $projectedYear.'-I';
        // Filter projected CEPRE schedule (e.g. 2027-I when in 2026)
        $exams = Admission::where('process', 'cepre')
            ->where('is_active', true)
            ->where(function ($q) use ($projectedPeriod, $projectedYear) {
                $q->where('period', $projectedPeriod)
                    ->orWhere('period', 'LIKE', "{$projectedYear}%");
            })
            ->with(['admissionDetail.program'])
            ->orderBy('id', 'desc')
            ->get();

        // Fallback to active CEPRE records if no projected period records found yet
        if ($exams->isEmpty()) {
            $exams = Admission::where('process', 'cepre')
                ->where('is_active', true)
                ->where(function ($q) use ($currentYear) {
                    $q->where('period', '>=', "{$currentYear}-I")
                        ->orWhereNull('period');
                })
                ->with(['admissionDetail.program'])
                ->orderBy('period', 'desc')
                ->orderBy('id', 'desc')
                ->get();
        }

        $requirements = AdmissionRequirement::where('is_active', true)->get();
        $enterprise = Enterprise::first();
        $cepreImage = Image::where('imageable_type', 'cepre')->where('imageable_id', 1)->first();

        return Inertia::render('Admission/CepreFvc', compact('exams', 'requirements', 'enterprise', 'cepreImage', 'projectedPeriod'));
    }

    // admision-y-matricula/examen-de-admision
    public function admissionExam(): Response
    {
        // Dinámica de período proyectado (ej. para el año 2026 proyecta 2027-I)
        $projectedPeriod = (now()->year + 1).'-I';
        // 1. Vacantes de CEPRE activas en el período proyectado para realizar el descuento
        $cepreExams = Admission::where('process', 'cepre')
            ->where('is_active', true)
            ->where('period', $projectedPeriod)
            ->with('admissionDetail')
            ->get();

        if ($cepreExams->isEmpty()) {
            // Fallback si aún no hay CEPRE registrado con el período proyectado
            $cepreExams = Admission::where('process', 'cepre')
                ->where('is_active', true)
                ->with('admissionDetail')
                ->get();
        }

        $cepreTotalVacancies = $cepreExams->sum('total_vacancies');
        $cepreVacanciesByProgram = [];
        foreach ($cepreExams as $cepreExam) {
            foreach ($cepreExam->admissionDetail as $detail) {
                $cepreVacanciesByProgram[$detail->program_id] = ($cepreVacanciesByProgram[$detail->program_id] ?? 0) + $detail->vacancies;
            }
        }

        // 2. Consulta de exámenes de admisión para el ciclo proyectado ordenando: Extraordinario primero, luego Ordinario
        $exams = Admission::where('process', 'admisión')
            ->where('is_active', true)
            ->where('period', $projectedPeriod)
            ->with(['admissionDetail.program'])
            ->orderByRaw("FIELD(type, 'extraordinario', 'ordinario')")
            ->orderBy('id', 'asc')
            ->get();

        if ($exams->isEmpty()) {
            // Fallback si no hay exámenes para el ciclo proyectado
            $exams = Admission::where('process', 'admisión')
                ->where('is_active', true)
                ->with(['admissionDetail.program'])
                ->orderByRaw("FIELD(type, 'extraordinario', 'ordinario')")
                ->orderBy('id', 'desc')
                ->get();
        }

        // Cálculo de vacantes totales brutas y disponibles descontando las vacantes de CEPRE
        $totalGrossVacancies = $exams->sum('total_vacancies');
        $totalAvailableVacancies = max(0, $totalGrossVacancies - $cepreTotalVacancies);

        // 3. Último examen de admisión con publicación de resultados (PDF)
        $lastExamResults = Admission::where('process', 'admisión')
            ->whereNotNull('results_url_pdf')
            ->orderBy('exam_date', 'desc')
            ->orderBy('id', 'desc')
            ->first();

        $requirements = AdmissionRequirement::where('is_active', true)->get();
        $enterprise = Enterprise::first();
        $admisionImage = Image::where('imageable_type', 'admision')->where('imageable_id', 1)->first();

        return Inertia::render('Admission/AdmissionExam', compact(
            'exams',
            'projectedPeriod',
            'cepreTotalVacancies',
            'cepreVacanciesByProgram',
            'totalGrossVacancies',
            'totalAvailableVacancies',
            'lastExamResults',
            'requirements',
            'enterprise',
            'admisionImage'
        ));
    }

    // admision-y-matricula/matriculas
    public function enrollments(): Response
    {
        // New dedicated enrollment schedules (ordinaria / extraordinaria)
        $schedules = EnrollmentSchedule::with('details.program')
            ->where('is_active', true)
            ->orderByRaw("FIELD(enrollment_type, 'ordinaria', 'extraordinaria')")
            ->orderBy('start_date', 'asc')
            ->get();

        // Legacy admission records (process = matrícula) — kept for backwards compatibility
        $enrollments = Admission::where('process', 'matrícula')
            ->where('is_active', true)
            ->with(['admissionDetail.program', 'area'])
            ->orderBy('id', 'desc')
            ->get();

        $requirements = AdmissionRequirement::where('is_active', true)->get();
        $enterprise = Enterprise::first();

        return Inertia::render('Admission/Enrollments', compact('enrollments', 'schedules', 'requirements', 'enterprise'));
    }

    // admision-y-matriculas/becas-y-creditos
    public function scholarshipsAndCredits(): Response
    {
        $scholarships = Scholarship::active()->ordered()->get();
        $totalScholarshipVacancies = $scholarships->sum('vacancies');
        $enterprise = Enterprise::first();
        $beneficiaries = ScholarshipBeneficiary::active()
            ->with('scholarship')
            ->ordered()
            ->get();

        $beneficiariesByPeriod = $beneficiaries->groupBy('academic_period');
        $beneficiaryPeriods = $beneficiariesByPeriod->keys();

        return Inertia::render('Admission/ScholarshipsAndCredits', compact(
            'scholarships',
            'totalScholarshipVacancies',
            'enterprise',
            'beneficiaries',
            'beneficiariesByPeriod',
            'beneficiaryPeriods'
        ));
    }

    // programas-de-estudios
    public function studyPrograms(): Response
    {
        $programs = StudyProgram::where('is_active', true)
            ->orderBy('order', 'asc')
            ->orderBy('name', 'asc')
            ->with(['modules', 'images', 'meta', 'competencies', 'jobFields', 'requirements'])
            ->get();

        return Inertia::render('StudyPrograms/Index', compact('programs'));
    }

    // programas-de-estudios/{program:slug}
    public function program(StudyProgram $program): Response
    {
        $program->load([
            'images',
            'modules' => fn ($q) => $q->where('is_active', true),
            'meta',
            'competencies' => fn ($q) => $q->where('is_active', true)->orderBy('order'),
            'jobFields' => fn ($q) => $q->where('is_active', true)->orderBy('order'),
            'requirements' => fn ($q) => $q->where('is_active', true)->orderBy('order'),
        ]);

        return Inertia::render('StudyPrograms/Show', compact('program'));
    }

    // transparencia/documentos-de-gestion
    public function documentsManagement(): Response
    {
        $documents = ManagementDocument::where('is_active', true)->orderBy('id', 'asc')->get();
        $enterprise = Enterprise::first();

        return Inertia::render('Transparency/ManagementDocuments', compact('documents', 'enterprise'));
    }

    // transparencia/estadisticas
    public function statistics(): Response
    {
        $enterprise = Enterprise::first() ?? Enterprise::getDefault();
        // ── 1. Indicadores Generales (KPIs) ──────────────────────────
        $totalMatriculas = StudentRecord::where('record_type', 'MATRICULA')->count();
        $totalAdmisiones = StudentRecord::where('record_type', 'ADMISION')->count();
        $totalTitulos = DegreeRecord::count();
        $totalProgramas = StudyProgram::where('is_active', true)->count();
        if ($totalProgramas === 0) {
            $totalProgramas = StudentRecord::whereNotNull('study_program')->distinct('study_program')->count('study_program');
        }
        $totalPeriodos = StudentRecord::whereNotNull('academic_period')->distinct('academic_period')->count('academic_period');
        $totalAniosTitulacion = DegreeRecord::whereNotNull('diploma_issue_date')
            ->select(DB::raw('COUNT(DISTINCT YEAR(diploma_issue_date)) as c'))
            ->value('c') ?? 0;

        // Distribución por género en matrícula
        $totalMalesMatricula = StudentRecord::where('record_type', 'MATRICULA')->where('gender', 'MASCULINO')->count();
        $totalFemalesMatricula = StudentRecord::where('record_type', 'MATRICULA')->where('gender', 'FEMENINO')->count();

        // Distribución por género en grados y títulos
        $totalMalesTitulos = DegreeRecord::where('gender', 'MASCULINO')->count();
        $totalFemalesTitulos = DegreeRecord::where('gender', 'FEMENINO')->count();

        // ── 2. Estadísticas de Matrícula (StudentRecord) ─────────────
        $enrollmentRaw = StudentRecord::where('record_type', 'MATRICULA')
            ->whereNotNull('academic_period')
            ->select(
                'academic_period',
                'study_program',
                DB::raw('count(*) as total'),
                DB::raw('SUM(CASE WHEN gender = "MASCULINO" THEN 1 ELSE 0 END) as males'),
                DB::raw('SUM(CASE WHEN gender = "FEMENINO" THEN 1 ELSE 0 END) as females'),
                DB::raw('SUM(CASE WHEN cycle = "I" THEN 1 ELSE 0 END) as cycle_i'),
                DB::raw('SUM(CASE WHEN cycle = "II" THEN 1 ELSE 0 END) as cycle_ii'),
                DB::raw('SUM(CASE WHEN cycle = "III" THEN 1 ELSE 0 END) as cycle_iii'),
                DB::raw('SUM(CASE WHEN cycle = "IV" THEN 1 ELSE 0 END) as cycle_iv'),
                DB::raw('SUM(CASE WHEN cycle = "V" THEN 1 ELSE 0 END) as cycle_v'),
                DB::raw('SUM(CASE WHEN cycle = "VI" THEN 1 ELSE 0 END) as cycle_vi')
            )
            ->groupBy('academic_period', 'study_program')
            ->orderBy('academic_period', 'desc')
            ->orderBy('study_program', 'asc')
            ->get();

        $enrollmentByPeriod = $enrollmentRaw->groupBy('academic_period');

        // Resumen Consolidado por Periodo de Matrícula
        $enrollmentPeriodSummary = StudentRecord::where('record_type', 'MATRICULA')
            ->whereNotNull('academic_period')
            ->select(
                'academic_period',
                DB::raw('count(*) as total'),
                DB::raw('SUM(CASE WHEN gender = "MASCULINO" THEN 1 ELSE 0 END) as males'),
                DB::raw('SUM(CASE WHEN gender = "FEMENINO" THEN 1 ELSE 0 END) as females'),
                DB::raw('COUNT(DISTINCT study_program) as programs_count')
            )
            ->groupBy('academic_period')
            ->orderBy('academic_period', 'desc')
            ->get();

        // Resumen Histórico de Matrícula por Programa de Estudios
        $enrollmentProgramSummary = StudentRecord::where('record_type', 'MATRICULA')
            ->whereNotNull('study_program')
            ->select(
                'study_program',
                DB::raw('count(*) as total'),
                DB::raw('SUM(CASE WHEN gender = "MASCULINO" THEN 1 ELSE 0 END) as males'),
                DB::raw('SUM(CASE WHEN gender = "FEMENINO" THEN 1 ELSE 0 END) as females'),
                DB::raw('MAX(academic_period) as last_period'),
                DB::raw('COUNT(DISTINCT academic_period) as periods_count')
            )
            ->groupBy('study_program')
            ->orderBy('total', 'desc')
            ->get();

        // ── 3. Estadísticas de Admisión (StudentRecord) ──────────────
        $admissionRaw = StudentRecord::where('record_type', 'ADMISION')
            ->whereNotNull('academic_period')
            ->select(
                'academic_period',
                'study_program',
                DB::raw('count(*) as total'),
                DB::raw('SUM(CASE WHEN gender = "MASCULINO" THEN 1 ELSE 0 END) as males'),
                DB::raw('SUM(CASE WHEN gender = "FEMENINO" THEN 1 ELSE 0 END) as females')
            )
            ->groupBy('academic_period', 'study_program')
            ->orderBy('academic_period', 'desc')
            ->orderBy('study_program', 'asc')
            ->get();

        $admissionByPeriod = $admissionRaw->groupBy('academic_period');
        $admissionPeriodSummary = StudentRecord::where('record_type', 'ADMISION')
            ->whereNotNull('academic_period')
            ->select(
                'academic_period',
                DB::raw('count(*) as total'),
                DB::raw('SUM(CASE WHEN gender = "MASCULINO" THEN 1 ELSE 0 END) as males'),
                DB::raw('SUM(CASE WHEN gender = "FEMENINO" THEN 1 ELSE 0 END) as females')
            )
            ->groupBy('academic_period')
            ->orderBy('academic_period', 'desc')
            ->get();

        // ── 4. Estadísticas de Grados y Títulos (DegreeRecord) ────────
        $degreesRaw = DegreeRecord::whereNotNull('diploma_issue_date')
            ->select(
                DB::raw('YEAR(diploma_issue_date) as year'),
                'study_program',
                DB::raw('MAX(formative_level) as formative_level'),
                DB::raw('MAX(productive_family) as productive_family'),
                DB::raw('count(*) as total'),
                DB::raw('SUM(CASE WHEN gender = "MASCULINO" THEN 1 ELSE 0 END) as males'),
                DB::raw('SUM(CASE WHEN gender = "FEMENINO" THEN 1 ELSE 0 END) as females')
            )
            ->groupBy(DB::raw('YEAR(diploma_issue_date)'), 'study_program')
            ->orderBy('year', 'desc')
            ->orderBy('study_program', 'asc')
            ->get();

        $degreesByYear = $degreesRaw->groupBy('year');

        // Resumen Consolidado Anual de Grados y Títulos
        $degreesYearSummary = DegreeRecord::whereNotNull('diploma_issue_date')
            ->select(
                DB::raw('YEAR(diploma_issue_date) as year'),
                DB::raw('count(*) as total'),
                DB::raw('SUM(CASE WHEN gender = "MASCULINO" THEN 1 ELSE 0 END) as males'),
                DB::raw('SUM(CASE WHEN gender = "FEMENINO" THEN 1 ELSE 0 END) as females'),
                DB::raw('COUNT(DISTINCT study_program) as programs_count')
            )
            ->groupBy(DB::raw('YEAR(diploma_issue_date)'))
            ->orderBy('year', 'desc')
            ->get();

        // Resumen Histórico de Grados y Títulos por Programa de Estudios
        $degreesProgramSummary = DegreeRecord::whereNotNull('study_program')
            ->select(
                'study_program',
                DB::raw('MAX(formative_level) as formative_level'),
                DB::raw('MAX(productive_family) as productive_family'),
                DB::raw('count(*) as total'),
                DB::raw('SUM(CASE WHEN gender = "MASCULINO" THEN 1 ELSE 0 END) as males'),
                DB::raw('SUM(CASE WHEN gender = "FEMENINO" THEN 1 ELSE 0 END) as females'),
                DB::raw('MIN(YEAR(diploma_issue_date)) as first_year'),
                DB::raw('MAX(YEAR(diploma_issue_date)) as last_year')
            )
            ->groupBy('study_program')
            ->orderBy('total', 'desc')
            ->get();

        // Resumen por Familia Productiva
        $degreesFamilySummary = DegreeRecord::whereNotNull('productive_family')
            ->select(
                'productive_family',
                DB::raw('count(*) as total'),
                DB::raw('SUM(CASE WHEN gender = "MASCULINO" THEN 1 ELSE 0 END) as males'),
                DB::raw('SUM(CASE WHEN gender = "FEMENINO" THEN 1 ELSE 0 END) as females')
            )
            ->groupBy('productive_family')
            ->orderBy('total', 'desc')
            ->get();

        return Inertia::render('Transparency/Statistics', compact(
            'enterprise',
            'totalMatriculas',
            'totalAdmisiones',
            'totalTitulos',
            'totalProgramas',
            'totalPeriodos',
            'totalAniosTitulacion',
            'totalMalesMatricula',
            'totalFemalesMatricula',
            'totalMalesTitulos',
            'totalFemalesTitulos',
            'enrollmentByPeriod',
            'enrollmentPeriodSummary',
            'enrollmentProgramSummary',
            'admissionByPeriod',
            'admissionPeriodSummary',
            'degreesByYear',
            'degreesYearSummary',
            'degreesProgramSummary',
            'degreesFamilySummary'
        ));
    }

    // transparencia/inversion-y-gestion
    public function managementReports(Request $request): Response
    {
        return app(AccountBalanceController::class)->publicIndex($request);
    }

    // transparencia/licenciamiento
    public function licensment(): Response
    {
        $enterprise = Enterprise::first();
        $phases = LicensingPhase::active()->ordered()->get();
        $currentPhase = LicensingPhase::currentStage();
        $cbcPhase = $phases->firstWhere('phase_number', 1) ?? $phases->first();
        $totalPhases = $phases->count();
        $completedPhases = $phases->where('status', 'completed')->count();
        $globalProgress = $totalPhases > 0
            ? round($phases->avg('progress_percentage'))
            : 0;

        return Inertia::render('Transparency/Licensment', compact(
            'enterprise',
            'phases',
            'currentPhase',
            'cbcPhase',
            'totalPhases',
            'completedPhases',
            'globalProgress'
        ));
    }

    // transparencia/libro-de-reclamaciones
    public function complaintsBook(): Response
    {
        $enterprise = Enterprise::first();

        return Inertia::render('Transparency/ComplaintsBook', compact('enterprise'));
    }

    public function storeClaim(ClaimValidate $request): RedirectResponse
    {
        $validated = $request->validated();
        if ($request->hasFile('file_path')) {
            $filePath = $request->file('file_path')->store('claims', 'public');
            $validated['file_path'] = $filePath;
        }

        Claim::create($validated);

        return back()->with('success', 'Su reclamo o queja ha sido registrado con éxito.');
    }

    // tramites/mesa-de-partes
    public function partsTable(): Response
    {
        $enterprise = Enterprise::first() ?? Enterprise::getDefault();

        return Inertia::render('Procedures/PartsTable', compact('enterprise'));
    }

    // tramites/tupa
    public function tupa(): Response
    {
        $enterprise = Enterprise::first() ?? Enterprise::getDefault();
        $currentTupa = Tupa::where('is_active', true)
            ->orderBy('effective_start_date', 'desc')
            ->first();

        $tupaHistory = Tupa::where('is_active', true)
            ->orderBy('effective_start_date', 'desc')
            ->get();

        $categories = TupaCategory::where('is_active', true)
            ->with(['procedures' => function ($query) use ($currentTupa) {
                $query->where('is_active', true);
                if ($currentTupa) {
                    $query->where('tupa_id', $currentTupa->id);
                }
            }])
            ->get();

        $procedures = $categories->map(function ($cat) {
            return [
                'category' => $cat->name,
                'icon' => $cat->icon ?? 'bi-journal-check',
                'items' => $cat->procedures->map(function ($proc) {
                    return [
                        'code' => $proc->code,
                        'name' => $proc->name,
                        'description' => $proc->description,
                        'requirements' => is_array($proc->requirements)
                            ? $proc->requirements
                            : (json_decode($proc->requirements, true) ?? []),
                        'cost' => $proc->cost,
                        'uit_percent' => $proc->uit_percent,
                        'qualification' => $proc->qualification,
                        'duration' => $proc->duration,
                        'office' => $proc->office,
                    ];
                })->toArray(),
            ];
        })->filter(fn ($group) => ! empty($group['items']))->values()->toArray();

        return Inertia::render('Procedures/Tupa', compact('enterprise', 'currentTupa', 'tupaHistory', 'procedures'));
    }

    // nosotros/quienes-somos
    public function whoWeAre(): Response
    {
        $enterprise = Enterprise::first() ?? Enterprise::getDefault();

        return Inertia::render('AboutUs/WhoWeAre', compact('enterprise'));
    }

    // nosotros/historia
    public function history(): Response
    {
        $enterprise = Enterprise::first() ?? Enterprise::getDefault();
        $histories = HistoricalReview::where('is_active', true)
            ->orderBy('start_year', 'asc')
            ->orderBy('order', 'asc')
            ->get();

        return Inertia::render('AboutUs/History', compact('histories', 'enterprise'));
    }

    // nosotros/organigrama-institucional
    public function institutionalOrganizationChart(): Response
    {
        $enterprise = Enterprise::first() ?? Enterprise::getDefault();

        return Inertia::render('AboutUs/OrganizationChart', compact('enterprise'));
    }

    // nosotros/plana-jerarquica
    public function hierarchicalStaff(): Response
    {
        $enterprise = Enterprise::first() ?? Enterprise::getDefault();
        // 1. Alta Dirección (Director General)
        $director = User::where('is_active', true)
            ->where(function ($q) {
                $q->where('job_position', 'LIKE', '%Director General%')
                    ->orWhere('role', 'Admin');
            })
            ->where('email', '!=', 'admin@example.com')
            ->first();

        // 2. Jefaturas y Unidades de Gestión
        $managementStaff = User::where('is_active', true)
            ->where(function ($q) {
                $q->where('job_position', 'LIKE', '%Administrador%')
                    ->orWhere('job_position', 'LIKE', '%Jefe%')
                    ->orWhere('job_position', 'LIKE', '%Jefatura%')
                    ->orWhere('job_position', 'LIKE', '%Área de calidad%')
                    ->orWhere('job_position', 'LIKE', '%Secretaria de Dirección%');
            })
            ->where('id', '!=', $director?->id)
            ->get();

        // 3. Coordinadores Académicos de Carrera
        $coordinators = UserRoleDetail::with(['user', 'program'])
            ->where('is_active', true)
            ->where('is_coordinator', true)
            ->whereHas('user', fn ($q) => $q->where('is_active', true))
            ->get();

        $allHierarchicalIds = collect([$director?->id])
            ->concat($managementStaff->pluck('id'))
            ->concat($coordinators->pluck('user_id'))
            ->filter()
            ->unique();

        $allHierarchical = User::whereIn('id', $allHierarchicalIds)->get();

        return Inertia::render('AboutUs/HierarchicalStaff', compact('director', 'managementStaff', 'coordinators', 'allHierarchical', 'enterprise'));
    }

    // nosotros/plana-de-docentes
    public function teachersStaff(): Response
    {
        $enterprise = Enterprise::first() ?? Enterprise::getDefault();
        $teacherDetails = UserRoleDetail::with(['user', 'program'])
            ->where('is_active', true)
            ->whereHas('user', function ($q) {
                $q->where('is_active', true);
            })
            ->get();

        $programs = StudyProgram::where('is_active', true)
            ->orderBy('name')
            ->get();

        // User IDs that have an assigned study program
        $assignedProgramUserIds = $teacherDetails
            ->whereNotNull('program_id')
            ->pluck('user_id')
            ->unique()
            ->filter()
            ->toArray();

        // Docentes sin programa asignado (Formación General y Transversales)
        $transversalTeachers = User::where(function ($q) {
            $q->where('role', 'Docente')
                ->orWhereHas('roles', fn ($r) => $r->where('name', 'Docente'));
        })
            ->where('is_active', true)
            ->whereNotIn('id', $assignedProgramUserIds)
            ->with('primaryRoleDetail')
            ->orderBy('names')
            ->get();

        $unassignedTeachers = $transversalTeachers;

        return Inertia::render('AboutUs/TeachersStaff', compact('teacherDetails', 'programs', 'transversalTeachers', 'unassignedTeachers', 'enterprise'));
    }

    // nosotros/plana-administrativa
    public function administrativeStaff(): Response
    {
        $enterprise = Enterprise::first() ?? Enterprise::getDefault();
        $staffs = User::where('is_active', true)
            ->where(function ($q) {
                $q->whereIn('role', ['Administrativo', 'Admin'])
                    ->orWhere('job_position', 'LIKE', '%Administrador%')
                    ->orWhere('job_position', 'LIKE', '%Secretaria%')
                    ->orWhere('job_position', 'LIKE', '%Área%')
                    ->orWhere('job_position', 'LIKE', '%Jefatura%')
                    ->orWhere('job_position', 'LIKE', '%Auxiliar%')
                    ->orWhere('job_position', 'LIKE', '%Seguridad%');
            })
            ->where('role', '!=', 'Director')
            ->where('role', '!=', 'estudiante')
            ->where('email', '!=', 'admin@example.com')
            ->orderBy('id', 'asc')
            ->get();

        return Inertia::render('AboutUs/AdministrativeStaff', compact('staffs', 'enterprise'));
    }

    // nosotros/consejo-de-estudiantes
    public function studentCouncil(): Response
    {
        $enterprise = Enterprise::first() ?? Enterprise::getDefault();
        // Obtener períodos académicos disponibles
        $periods = StudentCouncil::where('is_active', true)
            ->select('academic_period')
            ->distinct()
            ->orderBy('academic_period', 'desc')
            ->pluck('academic_period');

        $selectedPeriod = request('period', $periods->first() ?? '2026-2027');

        $members = StudentCouncil::with(['user', 'studyProgram'])
            ->where('is_active', true)
            ->when($selectedPeriod, fn ($q) => $q->where('academic_period', $selectedPeriod))
            ->get();

        // Clasificar directiva principal y secretarías
        $board = $members->filter(function ($m) {
            $pos = mb_strtolower($m->position, 'UTF-8');

            return str_contains($pos, 'presidente') || str_contains($pos, 'vicepresidente') || str_contains($pos, 'vice presidente');
        })->values();

        $secretaries = $members->reject(function ($m) {
            $pos = mb_strtolower($m->position, 'UTF-8');

            return str_contains($pos, 'presidente') || str_contains($pos, 'vicepresidente') || str_contains($pos, 'vice presidente');
        })->values();

        return Inertia::render('AboutUs/StudentCouncil', compact(
            'enterprise',
            'members',
            'board',
            'secretaries',
            'periods',
            'selectedPeriod'
        ));
    }

    // nosotros/locales
    public function locales(): Response
    {
        $enterprise = Enterprise::first() ?? Enterprise::getDefault();
        $programs = StudyProgram::where('is_active', true)->get();

        return Inertia::render('AboutUs/Locals', compact('enterprise', 'programs'));
    }

    // bolsa-de-trabajo
    public function offers(Request $request): Response
    {
        $enterprise = Enterprise::first() ?? Enterprise::getDefault();
        $search = $request->input('search');
        $selectedLocation = $request->input('location');
        $selectedSource = $request->input('source');
        $jobs = JobOffer::where('is_active', true)
            ->when($search, function ($q, $search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('title', 'LIKE', "%{$search}%")
                        ->orWhere('company', 'LIKE', "%{$search}%")
                        ->orWhere('description', 'LIKE', "%{$search}%");
                });
            })
            ->when($selectedLocation, fn ($q, $loc) => $q->where('location', $loc))
            ->when($selectedSource, fn ($q, $src) => $q->where('source', $src))
            ->orderBy('id', 'desc')
            ->paginate(9)
            ->withQueryString();

        $locations = JobOffer::where('is_active', true)
            ->whereNotNull('location')
            ->select('location')
            ->distinct()
            ->pluck('location');

        $sources = JobOffer::where('is_active', true)
            ->whereNotNull('source')
            ->select('source')
            ->distinct()
            ->pluck('source');

        // Graduates / Students directory with CVs for recruiting companies
        $graduates = User::where('is_active', true)
            ->where(function ($q) {
                $q->whereIn('role', ['Estudiante', 'Egresado', 'Titulado'])
                    ->orWhere('email', 'LIKE', 'estudiante_%');
            })
            ->with('primaryRoleDetail.program')
            ->orderBy('id', 'asc')
            ->get()
            ->map(fn (User $user): array => $user->toPublicDirectoryProfile());

        $studyPrograms = StudyProgram::where('is_active', true)
            ->orderBy('order', 'asc')
            ->orderBy('name', 'asc')
            ->get();

        $successStories = SuccessStory::where('is_published', true)
            ->with(['images', 'studyProgram:id,name'])
            ->orderByDesc('is_featured')
            ->latest()
            ->get();

        $requestedTab = (string) $request->query('tab', 'ofertas');
        $initialTab = in_array($requestedTab, ['ofertas', 'estudiantes', 'casos-exito'], true)
            ? $requestedTab
            : 'ofertas';

        return Inertia::render('Services/JobBoard', compact(
            'jobs',
            'enterprise',
            'locations',
            'sources',
            'search',
            'selectedLocation',
            'selectedSource',
            'graduates',
            'studyPrograms',
            'successStories',
            'initialTab'
        ));
    }

    public function successStoryDetail(SuccessStory $successStory): Response
    {
        if (! $successStory->is_published) {
            abort(404);
        }

        $successStory->load(['images', 'studyProgram:id,name']);
        $enterprise = Enterprise::first() ?? Enterprise::getDefault();
        $programs = StudyProgram::where('is_active', true)->get();

        $relatedStories = SuccessStory::where('is_published', true)
            ->where('id', '!=', $successStory->id)
            ->with(['images', 'studyProgram:id,name'])
            ->orderByDesc('is_featured')
            ->latest()
            ->take(3)
            ->get();

        return Inertia::render('SuccessStories/Show', [
            'story' => $successStory,
            'relatedStories' => $relatedStories,
            'enterprise' => $enterprise,
            'programs' => $programs,
        ]);
    }

    public function institutionalLinks(): Response
    {
        $enterprise = Enterprise::first() ?? Enterprise::getDefault();
        $links = ExternalInstitutionalLink::where('is_active', true)->get();

        return Inertia::render('Services/InstitutionalLinks', compact('enterprise', 'links'));
    }

    /**
     * Public Certificate Validation and Statistical Summary Portal.
     * Validates certificates issued by the institution via QR code or certificate_code / DNI.
     * Presents consolidated summary tables grouped by Year, Academic Period, and Study Programs / Courses.
     */
    public function validateCertificate(Request|string|null $certificate_code = null, ?Request $request = null): Response
    {
        if ($certificate_code instanceof Request) {
            $request = $certificate_code;
            $certificate_code = null;
        }

        $enterprise = Enterprise::first() ?? Enterprise::getDefault();
        $request = $request ?? request();
        // 1. Search code resolution (from URL route parameter or query string)
        $searchCode = trim((string) ($certificate_code
            ?: $request->query('code')
            ?: $request->input('code')
            ?: $request->input('search')
            ?: $request->input('dni') ?: ''));
        $certificate = null;
        $certificates = collect();
        $searchedUser = null;
        $searchedByDni = false;
        $searched = false;

        if ($searchCode !== '') {
            $searched = true;
            $withRelations = [
                'user',
                'course.modules.itineraries',
                'course.modules',
                'course.itineraries',
                'studyProgram',
                'course.studyProgram',
                'details.module',
            ];

            // 1.1 Check if searching by user DNI directly
            $matchedUser = User::where('dni', $searchCode)->first();

            if ($matchedUser) {
                $certificates = Certificate::with($withRelations)
                    ->where('user_id', $matchedUser->id)
                    ->where('is_active', true)
                    ->orderByDesc('issue_date')
                    ->orderByDesc('id')
                    ->get();

                if ($certificates->isNotEmpty()) {
                    $searchedByDni = true;
                    $searchedUser = $matchedUser;
                    $selectedCode = $request->input('selected');
                    $certificate = ($selectedCode ? ($certificates->firstWhere('code', $selectedCode) ?: $certificates->firstWhere('certificate_code', $selectedCode)) : null)
                        ?? $certificates->first();
                } else {
                    $certificates = collect();
                    $certificate = null;
                    $searchedUser = null;
                    $searchedByDni = true;
                }
            } else {
                // 1.2 Search by certificate code / code
                $certByCode = Certificate::with($withRelations)
                    ->where('is_active', true)
                    ->where(function ($q) use ($searchCode) {
                        $q->where('code', $searchCode)
                            ->orWhere('certificate_code', $searchCode);
                    })
                    ->first();

                if ($certByCode) {
                    $certificate = $certByCode;
                    $searchedUser = $certByCode->user;
                    $certificates = collect([$certByCode]);
                } else {
                    // 1.3 Fallback partial match
                    $fallbackCerts = Certificate::with($withRelations)
                        ->where('is_active', true)
                        ->where(function ($q) use ($searchCode) {
                            $q->where('code', 'LIKE', "%{$searchCode}%")
                                ->orWhere('certificate_code', 'LIKE', "%{$searchCode}%")
                                ->orWhereHas('user', function ($uq) use ($searchCode) {
                                    $uq->where('dni', 'LIKE', "%{$searchCode}%");
                                });
                        })
                        ->orderByDesc('issue_date')
                        ->orderByDesc('id')
                        ->get();

                    if ($fallbackCerts->isNotEmpty()) {
                        $firstCert = $fallbackCerts->first();
                        if ($firstCert->user && ($firstCert->user->dni === $searchCode || str_contains($firstCert->user->dni, $searchCode))) {
                            $certificates = Certificate::with($withRelations)
                                ->where('user_id', $firstCert->user_id)
                                ->where('is_active', true)
                                ->orderByDesc('issue_date')
                                ->orderByDesc('id')
                                ->get();
                            if ($certificates->isNotEmpty()) {
                                $searchedByDni = true;
                                $searchedUser = $firstCert->user;
                                $certificate = $certificates->first();
                            } else {
                                $certificates = collect();
                                $certificate = null;
                                $searchedUser = null;
                            }
                        } else {
                            $certificates = $fallbackCerts;
                            $certificate = $firstCert;
                            $searchedUser = $firstCert->user;
                        }
                    }
                }
            }

            if ($certificate) {
                // Increment view/download counter silently
                try {
                    $certificate->increment('download_count');
                } catch (\Exception $e) {
                    // Ignore counter increment failure
                }
            }
        }

        // 2. Summary Grouping 1: By Year (Resumen Anual)
        $yearsSummary = DB::table('certificates')
            ->selectRaw('
                YEAR(COALESCE(issue_date, start_date)) as year,
                count(*) as total_certificates,
                SUM(CASE WHEN modality = "Presencial" THEN 1 ELSE 0 END) as presencial_count,
                SUM(CASE WHEN modality = "Virtual" THEN 1 ELSE 0 END) as virtual_count,
                SUM(CASE WHEN modality = "Semipresencial" THEN 1 ELSE 0 END) as semipresencial_count,
                SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) as active_count,
                count(DISTINCT user_id) as total_students,
                count(DISTINCT course_id) as total_courses
            ')
            ->whereNotNull('issue_date')
            ->groupBy(DB::raw('YEAR(COALESCE(issue_date, start_date))'))
            ->orderByDesc('year')
            ->get();

        // 3. Summary Grouping 2: By Academic Period (Resumen por Periodos)
        $periodsSummary = DB::table('certificates')
            ->selectRaw('
                CASE 
                    WHEN MONTH(COALESCE(start_date, issue_date)) <= 6 THEN CONCAT(YEAR(COALESCE(start_date, issue_date)), "-I")
                    ELSE CONCAT(YEAR(COALESCE(start_date, issue_date)), "-II")
                END as period,
                count(*) as total_certificates,
                count(DISTINCT user_id) as total_students,
                count(DISTINCT course_id) as total_courses,
                SUM(CASE WHEN modality = "Presencial" THEN 1 ELSE 0 END) as presencial_count,
                SUM(CASE WHEN modality = "Virtual" THEN 1 ELSE 0 END) as virtual_count,
                SUM(CASE WHEN modality = "Semipresencial" THEN 1 ELSE 0 END) as semipresencial_count,
                SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) as active_count
            ')
            ->whereNotNull('issue_date')
            ->groupBy('period')
            ->orderByDesc('period')
            ->get();

        // 4. Summary Grouping 3: By Study Programs / Courses (Resumen por Cursos y Programas)
        $coursesSummary = DB::table('certificates')
            ->join('courses', 'certificates.course_id', '=', 'courses.id')
            ->leftJoin('certificate_details', 'certificates.id', '=', 'certificate_details.certificate_id')
            ->selectRaw('
                courses.id as course_id,
                courses.name as course_name,
                courses.description as course_description,
                count(DISTINCT certificates.id) as total_certificates,
                count(DISTINCT certificates.user_id) as total_students,
                SUM(CASE WHEN certificates.modality = "Presencial" THEN 1 ELSE 0 END) as presencial_count,
                SUM(CASE WHEN certificates.modality = "Virtual" THEN 1 ELSE 0 END) as virtual_count,
                SUM(CASE WHEN certificates.modality = "Semipresencial" THEN 1 ELSE 0 END) as semipresencial_count,
                SUM(CASE WHEN certificates.is_active = 1 THEN 1 ELSE 0 END) as active_count,
                ROUND(AVG(CASE WHEN certificate_details.score REGEXP "^[0-9]+(\\.[0-9]+)?$" THEN CAST(certificate_details.score AS DECIMAL(4,2)) ELSE NULL END), 2) as avg_score,
                MIN(CASE WHEN certificate_details.score REGEXP "^[0-9]+(\\.[0-9]+)?$" THEN CAST(certificate_details.score AS DECIMAL(4,2)) ELSE NULL END) as min_score,
                MAX(CASE WHEN certificate_details.score REGEXP "^[0-9]+(\\.[0-9]+)?$" THEN CAST(certificate_details.score AS DECIMAL(4,2)) ELSE NULL END) as max_score,
                count(DISTINCT certificate_details.module_id) as modules_count
            ')
            ->groupBy('courses.id', 'courses.name', 'courses.description')
            ->orderByDesc('total_certificates')
            ->get();

        // 5. Active Study Programs reference for institutional context
        $studyPrograms = StudyProgram::where('is_active', true)
            ->orderBy('order', 'asc')
            ->orderBy('name', 'asc')
            ->get();

        // 6. Overall KPI metrics
        $totalCertificates = Certificate::count();
        $validCertificates = Certificate::where('is_active', true)->count();
        $totalStudents = Certificate::distinct('user_id')->count('user_id');
        $totalCourses = Course::where('is_active', true)->count();
        $totalHours = Certificate::whereNotNull('duration')->count();

        return Inertia::render('Services/ValidateCertificate', compact(
            'enterprise',
            'certificate',
            'certificates',
            'searchedUser',
            'searchedByDni',
            'searchCode',
            'searched',
            'yearsSummary',
            'periodsSummary',
            'coursesSummary',
            'studyPrograms',
            'totalCertificates',
            'validCertificates',
            'totalStudents',
            'totalCourses',
            'totalHours'
        ));
    }

    /**
     * Public print/view view for official verifiable certificates.
     */
    public function printCertificate(Request $request, string $certificate_code): Response|View
    {
        $certificate = Certificate::with([
            'user',
            'course.modules.itineraries',
            'course.modules',
            'course.itineraries',
            'studyProgram',
            'course.studyProgram',
            'details.module',
        ])
            ->where('is_active', true)
            ->where(function ($q) use ($certificate_code) {
                $q->where('code', $certificate_code)
                    ->orWhere('certificate_code', $certificate_code);
            })
            ->firstOrFail();

        $enterprise = Enterprise::first() ?? Enterprise::getDefault();
        $includeSignatures = $request->has('include_signatures') ? $request->boolean('include_signatures') : true;
        $signatories = $certificate->getSignatoriesData();

        if ($request->header('X-Inertia') || $request->query('spa') || $request->query('view') === 'inertia') {
            return Inertia::render('Certificates/PrintCertificate', compact('certificate', 'enterprise', 'includeSignatures', 'signatories'));
        }

        return view('admin.certificates.print', compact('certificate', 'enterprise', 'includeSignatures'));
    }
}
