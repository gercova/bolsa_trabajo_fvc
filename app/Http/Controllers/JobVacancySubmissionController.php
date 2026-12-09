<?php

namespace App\Http\Controllers;

use App\Http\Requests\JobVacancySubmissionRequest;
use App\Http\Requests\JobVacancySubmissionReviewRequest;
use App\Models\JobOffer;
use App\Models\JobVacancySubmission;
use App\Models\StudyProgram;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

class JobVacancySubmissionController extends Controller
{
    /**
     * Abort with 403 unless the authenticated user can manage job vacancy submissions.
     */
    private function authorizeManager(Request $request): void
    {
        if (! JobVacancySubmission::userCanManage($request->user())) {
            abort(403, 'No tienes autorización para gestionar solicitudes de vacantes laborales.');
        }
    }

    /**
     * Store a public job vacancy submission sent from /servicios/bolsa-de-trabajo.
     */
    public function publicStore(JobVacancySubmissionRequest $request): RedirectResponse
    {
        try {
            $validated = $request->validated();
            $validated['status'] = JobVacancySubmission::STATUS_PENDING;

            JobVacancySubmission::create($validated);

            return back()->with('success', '¡Tu solicitud de oferta laboral fue enviada! Será revisada por nuestro equipo antes de su publicación en la Bolsa de Trabajo.');
        } catch (\Throwable $e) {
            Log::error('Error registrando solicitud pública de vacante: '.$e->getMessage());

            return back()->withInput()->with('error', 'Ocurrió un error al registrar tu oferta laboral. Inténtalo nuevamente.');
        }
    }

    /**
     * Display job vacancy submissions in the administrative panel.
     */
    public function index(Request $request): Response
    {
        $this->authorizeManager($request);

        $search = trim((string) $request->input('search', ''));
        $status = trim((string) $request->input('status', ''));
        $programId = $request->input('study_program_id');

        $query = JobVacancySubmission::query()
            ->with(['studyProgram:id,name', 'reviewer:id,names', 'jobOffer:id,is_active'])
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sq) use ($search) {
                    $sq->where('title', 'LIKE', "%{$search}%")
                        ->orWhere('company', 'LIKE', "%{$search}%")
                        ->orWhere('company_ruc', 'LIKE', "%{$search}%")
                        ->orWhere('contact_name', 'LIKE', "%{$search}%")
                        ->orWhere('contact_email', 'LIKE', "%{$search}%")
                        ->orWhere('location', 'LIKE', "%{$search}%");
                });
            })
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($programId, fn ($q) => $q->where('study_program_id', (int) $programId))
            ->orderByRaw("CASE WHEN status = 'pendiente' THEN 0 WHEN status = 'aprobado' THEN 1 ELSE 2 END")
            ->orderByDesc('created_at');

        $submissions = $query->paginate(10)->withQueryString();

        $studyPrograms = StudyProgram::where('is_active', true)
            ->orderBy('order', 'asc')
            ->orderBy('name', 'asc')
            ->get(['id', 'name']);

        return Inertia::render('Admin/JobSubmissions/Index', [
            'submissions' => $submissions,
            'studyPrograms' => $studyPrograms,
            'search' => $search,
            'status' => $status,
            'studyProgramId' => $programId ? (string) $programId : '',
            'totalSubmissions' => JobVacancySubmission::count(),
            'pendingSubmissions' => JobVacancySubmission::where('status', JobVacancySubmission::STATUS_PENDING)->count(),
            'approvedSubmissions' => JobVacancySubmission::where('status', JobVacancySubmission::STATUS_APPROVED)->count(),
            'rejectedSubmissions' => JobVacancySubmission::where('status', JobVacancySubmission::STATUS_REJECTED)->count(),
        ]);
    }

    /**
     * Store a new vacancy submission created directly by an administrator or designated user.
     */
    public function store(JobVacancySubmissionRequest $request): RedirectResponse
    {
        $this->authorizeManager($request);

        try {
            $validated = $request->validated();
            $validated['status'] = JobVacancySubmission::STATUS_PENDING;

            $submission = JobVacancySubmission::create($validated);

            return redirect()->route('admin.job-submissions.index')
                ->with('success', "La solicitud '{$submission->title}' ha sido registrada correctamente.");
        } catch (\Throwable $e) {
            Log::error('Error creando solicitud de vacante en admin: '.$e->getMessage());

            return back()->withInput()->with('error', 'No se pudo registrar la solicitud de vacante.');
        }
    }

    /**
     * Update an existing vacancy submission (and sync linked JobOffer if already approved).
     */
    public function update(JobVacancySubmissionRequest $request, JobVacancySubmission $submission): RedirectResponse
    {
        $this->authorizeManager($request);

        try {
            $validated = $request->validated();

            DB::transaction(function () use ($submission, $validated) {
                $submission->update($validated);
                $submission->load(['studyProgram', 'jobOffer']);

                if ($submission->status === JobVacancySubmission::STATUS_APPROVED && $submission->jobOffer) {
                    $submission->jobOffer->update([
                        'title' => $submission->title,
                        'company' => $submission->company,
                        'location' => $submission->location,
                        'description' => $submission->buildPublishedDescription(),
                        'url' => $submission->buildPublishedUrl(),
                    ]);
                }
            });

            return redirect()->route('admin.job-submissions.index')
                ->with('success', "La solicitud '{$submission->title}' ha sido actualizada correctamente.");
        } catch (\Throwable $e) {
            Log::error('Error actualizando solicitud de vacante: '.$e->getMessage());

            return back()->withInput()->with('error', 'No se pudo actualizar la solicitud de vacante.');
        }
    }

    /**
     * Approve a job vacancy submission and publish (or reactivate) its corresponding JobOffer.
     */
    public function approve(JobVacancySubmissionReviewRequest $request, JobVacancySubmission $submission): RedirectResponse
    {
        $this->authorizeManager($request);

        try {
            $validated = $request->validated();

            DB::transaction(function () use ($request, $submission, $validated) {
                $submission->load('studyProgram');

                $offerPayload = [
                    'title' => $submission->title,
                    'company' => $submission->company,
                    'location' => $submission->location,
                    'description' => $submission->buildPublishedDescription(),
                    'url' => $submission->buildPublishedUrl(),
                    'source' => 'Empresa Aliada FVC',
                    'is_active' => true,
                ];

                if ($submission->job_offer_id && $submission->jobOffer) {
                    $submission->jobOffer->update($offerPayload);
                    $offerId = $submission->jobOffer->id;
                } else {
                    $jobOffer = JobOffer::create($offerPayload);
                    $offerId = $jobOffer->id;
                }

                $submission->update([
                    'status' => JobVacancySubmission::STATUS_APPROVED,
                    'review_notes' => $validated['review_notes'] ?? null,
                    'reviewed_by' => $request->user()?->id,
                    'reviewed_at' => now(),
                    'job_offer_id' => $offerId,
                ]);
            });

            return redirect()->route('admin.job-submissions.index')
                ->with('success', "La vacante '{$submission->title}' fue aprobada y publicada en la Bolsa de Trabajo.");
        } catch (\Throwable $e) {
            Log::error('Error aprobando solicitud de vacante: '.$e->getMessage());

            return back()->with('error', 'No se pudo aprobar la solicitud seleccionada.');
        }
    }

    /**
     * Reject a job vacancy submission (and deactivate its linked JobOffer if previously approved).
     */
    public function reject(JobVacancySubmissionReviewRequest $request, JobVacancySubmission $submission): RedirectResponse
    {
        $this->authorizeManager($request);

        try {
            $validated = $request->validated();

            DB::transaction(function () use ($request, $submission, $validated) {
                if ($submission->job_offer_id && $submission->jobOffer) {
                    $submission->jobOffer->update(['is_active' => false]);
                }

                $submission->update([
                    'status' => JobVacancySubmission::STATUS_REJECTED,
                    'review_notes' => $validated['review_notes'] ?? null,
                    'reviewed_by' => $request->user()?->id,
                    'reviewed_at' => now(),
                ]);
            });

            return redirect()->route('admin.job-submissions.index')
                ->with('success', "La vacante '{$submission->title}' fue rechazada.");
        } catch (\Throwable $e) {
            Log::error('Error rechazando solicitud de vacante: '.$e->getMessage());

            return back()->with('error', 'No se pudo rechazar la solicitud seleccionada.');
        }
    }

    /**
     * Delete a job vacancy submission.
     */
    public function destroy(Request $request, JobVacancySubmission $submission): RedirectResponse
    {
        $this->authorizeManager($request);

        try {
            $title = $submission->title;
            $submission->delete();

            return redirect()->route('admin.job-submissions.index')
                ->with('success', "La solicitud '{$title}' ha sido eliminada correctamente.");
        } catch (\Throwable $e) {
            Log::error('Error eliminando solicitud de vacante: '.$e->getMessage());

            return back()->with('error', 'No se pudo eliminar la solicitud de vacante.');
        }
    }
}
