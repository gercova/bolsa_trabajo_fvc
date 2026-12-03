<?php

namespace App\Http\Controllers;

use App\Exports\EnrollmentScheduleTemplateExport;
use App\Http\Requests\EnrollmentScheduleImportRequest;
use App\Http\Requests\EnrollmentScheduleRequest;
use App\Imports\EnrollmentScheduleImport;
use App\Models\EnrollmentSchedule;
use App\Models\StudyProgram;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class EnrollmentScheduleController extends Controller
{
    public function index(Request $request): Response
    {
        $validated = $request->validate([
            'search' => 'nullable|string|max:255',
            'type' => 'nullable|string|in:ordinaria,extraordinaria',
            'status' => 'nullable|string|in:active,inactive',
            'sort_by' => 'nullable|string|in:id,academic_period,enrollment_type,start_date,end_date,enrollment_fee,is_active,created_at',
            'sort_order' => 'nullable|string|in:asc,desc',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);

        $perPage = $validated['per_page'] ?? 15;
        $sortBy = $validated['sort_by'] ?? 'created_at';
        $sortOrder = $validated['sort_order'] ?? 'desc';
        $query = EnrollmentSchedule::with('details.program');

        if (! empty($validated['search'])) {
            $search = $validated['search'];
            $query->where(function ($q) use ($search) {
                $q->where('academic_period', 'LIKE', "%{$search}%")
                    ->orWhere('observations', 'LIKE', "%{$search}%");
            });
        }
        if (! empty($validated['type'])) {
            $query->where('enrollment_type', $validated['type']);
        }
        if (! empty($validated['status'])) {
            $query->where('is_active', $validated['status'] === 'active');
        }

        $schedules = $query->orderBy($sortBy, $sortOrder)->paginate($perPage)->withQueryString();

        return Inertia::render('Admin/EnrollmentSchedules/Index', [
            'schedules' => $schedules,
            'filters' => $validated,
        ]);
    }

    public function create(): Response
    {
        $programs = StudyProgram::where('is_active', true)->get();

        return Inertia::render('Admin/EnrollmentSchedules/Create', compact('programs'));
    }

    public function store(EnrollmentScheduleRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $validated['is_active'] = $request->has('is_active');
        $details = $validated['details'] ?? [];
        unset($validated['details']);
        $schedule = EnrollmentSchedule::create($validated);

        foreach ($details as $detail) {
            if (! empty($detail['program_id'])) {
                $schedule->details()->create([
                    'program_id' => $detail['program_id'],
                    'available_slots' => $detail['available_slots'] ?? 0,
                    'observations' => $detail['observations'] ?? null,
                ]);
            }
        }

        return redirect()->route('admin.enrollments.index')
            ->with('success', 'Cronograma de matrícula creado correctamente.');
    }

    public function edit(EnrollmentSchedule $schedule): Response
    {
        $schedule->load('details.program');
        $programs = StudyProgram::where('is_active', true)->get();
        $existingDetails = $schedule->details->keyBy('program_id');

        return Inertia::render('Admin/EnrollmentSchedules/Edit', compact('schedule', 'programs', 'existingDetails'));
    }

    public function update(EnrollmentScheduleRequest $request, EnrollmentSchedule $schedule): RedirectResponse
    {
        $validated = $request->validated();
        $validated['is_active'] = $request->has('is_active');
        $details = $validated['details'] ?? [];
        unset($validated['details']);

        $schedule->update($validated);

        // Sync details
        $schedule->details()->delete();
        foreach ($details as $detail) {
            if (! empty($detail['program_id'])) {
                $schedule->details()->create([
                    'program_id' => $detail['program_id'],
                    'available_slots' => $detail['available_slots'] ?? 0,
                    'observations' => $detail['observations'] ?? null,
                ]);
            }
        }

        return redirect()->route('admin.enrollments.index')
            ->with('success', 'Cronograma de matrícula actualizado correctamente.');
    }

    public function destroy(EnrollmentSchedule $schedule): RedirectResponse
    {
        $schedule->details()->delete();
        $schedule->delete();

        return redirect()->route('admin.enrollments.index')
            ->with('success', 'Cronograma de matrícula eliminado correctamente.');
    }

    public function toggleStatus(EnrollmentSchedule $schedule): RedirectResponse
    {
        $schedule->update(['is_active' => ! $schedule->is_active]);

        return redirect()->back()->with('success', 'Estado del cronograma actualizado correctamente.');
    }

    /**
     * Download an Excel template (.xlsx) for enrollment schedules import.
     */
    public function downloadTemplate(): BinaryFileResponse
    {
        return Excel::download(
            new EnrollmentScheduleTemplateExport,
            'plantilla-matriculas.xlsx',
            \Maatwebsite\Excel\Excel::XLSX
        );
    }

    /**
     * Import enrollment schedules and per-program slots from an Excel (.xlsx/.xls) or CSV file.
     */
    public function import(EnrollmentScheduleImportRequest $request): RedirectResponse
    {
        $prevErrorHandler = set_error_handler(
            function (int $errno, string $errstr) use (&$prevErrorHandler): bool {
                if (str_contains($errstr, 'iconv') && str_contains($errstr, 'multibyte')) {
                    return true;
                }

                if ($prevErrorHandler !== null) {
                    return (bool) call_user_func($prevErrorHandler, $errno, $errstr);
                }

                return false;
            }
        );

        try {
            $importer = new EnrollmentScheduleImport;
            Excel::import($importer, $request->file('file'));

            $totalSaved = $importer->createdCount + $importer->updatedCount;

            if ($totalSaved === 0) {
                $firstError = $importer->errors[0] ?? 'No se encontraron cronogramas válidos para importar en el archivo.';

                return redirect()
                    ->route('admin.enrollments.index')
                    ->withErrors(['file' => $firstError])
                    ->with('error', $firstError)
                    ->with('import_errors', array_slice($importer->errors, 0, 25));
            }

            $parts = [];
            if ($importer->createdCount > 0) {
                $parts[] = "{$importer->createdCount} cronograma(s) creado(s)";
            }
            if ($importer->updatedCount > 0) {
                $parts[] = "{$importer->updatedCount} cronograma(s) actualizado(s)";
            }
            if ($importer->detailCount > 0) {
                $parts[] = "{$importer->detailCount} detalle(s) de cupos por carrera";
            }
            if ($importer->skippedCount > 0) {
                $parts[] = "{$importer->skippedCount} fila(s) omitida(s) por validación";
            }

            $message = 'Importación completada: '.implode(', ', $parts).'.';
            $redirect = redirect()->route('admin.enrollments.index')->with('success', $message);

            if (! empty($importer->errors)) {
                $redirect = $redirect->with('import_errors', array_slice($importer->errors, 0, 25));
            }

            return $redirect;
        } catch (\Throwable $e) {
            return redirect()
                ->route('admin.enrollments.index')
                ->withErrors(['file' => 'Error al procesar el archivo: '.$e->getMessage()])
                ->with('error', 'Error al procesar el archivo: '.$e->getMessage());
        } finally {
            restore_error_handler();
        }
    }
}
