<?php

namespace App\Http\Controllers;

use App\Exports\AdmissionTemplateExport;
use App\Http\Requests\AdmissionImportRequest;
use App\Http\Requests\AdmissionRequest;
use App\Imports\AdmissionImport;
use App\Models\Admission;
use App\Models\Area;
use App\Models\Image;
use App\Models\StudyProgram;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AdmissionsController extends Controller
{
    public function index(Request $request): Response
    {
        $validated = $request->validate([
            'search' => 'nullable|string|max:255',
            'process' => 'nullable|string|in:admisión,cepre,matrícula',
            'type' => 'nullable|string|in:ordinario,extraordinario',
            'status' => 'nullable|string|in:active,inactive',
            'date' => 'nullable|string',
            'sort_by' => 'nullable|string|in:id,period,total_vacancies,exam_date,price,type,process,is_active,created_at',
            'sort_order' => 'nullable|string|in:asc,desc',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);

        $perPage = $validated['per_page'] ?? 10;
        $sortBy = $validated['sort_by'] ?? 'created_at';
        $sortOrder = $validated['sort_order'] ?? 'desc';

        // Base query builder closure
        $buildQuery = function (string $process) use ($validated, $sortBy, $sortOrder) {
            $q = Admission::where('process', $process);

            if (! empty($validated['search'])) {
                $search = $validated['search'];
                $q->where(function ($sub) use ($search) {
                    $sub->where('period', 'LIKE', "%{$search}%")
                        ->orWhere('activity', 'LIKE', "%{$search}%");
                });
            }
            if (! empty($validated['type'])) {
                $q->where('type', $validated['type']);
            }
            if (! empty($validated['status'])) {
                $q->where('is_active', $validated['status'] === 'active');
            }
            if (! empty($validated['date'])) {
                $dates = explode(' - ', $validated['date']);
                if (count($dates) === 2) {
                    $q->whereBetween('exam_date', [$dates[0], $dates[1]]);
                }
            }

            return $q->orderBy($sortBy, $sortOrder);
        };

        $cepreAdmissions = $buildQuery('cepre')->paginate($perPage, ['*'], 'cepre_page');
        $admisionAdmissions = $buildQuery('admisión')->paginate($perPage, ['*'], 'admision_page');

        // Banner images for the public pages
        $cepreImage = Image::where('imageable_type', 'cepre')->where('imageable_id', 1)->first();
        $admisionImage = Image::where('imageable_type', 'admision')->where('imageable_id', 1)->first();

        return Inertia::render('Admin/Admission/Index', [
            'cepreAdmissions' => $cepreAdmissions,
            'admisionAdmissions' => $admisionAdmissions,
            'admission' => (! empty($validated['process']) && $validated['process'] === 'cepre') ? $cepreAdmissions : $admisionAdmissions,
            'cepreImage' => $cepreImage,
            'admisionImage' => $admisionImage,
            'filters' => $validated,
        ]);
    }

    /**
     * Update the hero banner image for the CEPRE public page.
     */
    public function updateCepreImage(Request $request): RedirectResponse
    {
        $request->validate(['image' => 'required|image|mimes:jpg,jpeg,png,webp|max:4096']);

        $record = Image::firstOrNew(
            ['imageable_type' => 'cepre', 'imageable_id' => 1]
        );

        // Delete old file if it exists and is not the default static asset
        if ($record->exists && $record->path && ! str_starts_with($record->path, 'images/')) {
            Storage::disk('public')->delete($record->path);
        }

        $path = $request->file('image')->store('admission-banners', 'public');

        $record->fill(['path' => $path, 'is_main' => true])->save();

        return back()->with('success', 'Imagen del banner CEPRE actualizada correctamente.');
    }

    /**
     * Update the hero banner image for the Examen de Admisión public page.
     */
    public function updateAdmissionImage(Request $request): RedirectResponse
    {
        $request->validate(['image' => 'required|image|mimes:jpg,jpeg,png,webp|max:4096']);

        $record = Image::firstOrNew(
            ['imageable_type' => 'admision', 'imageable_id' => 1]
        );

        if ($record->exists && $record->path && ! str_starts_with($record->path, 'images/')) {
            Storage::disk('public')->delete($record->path);
        }

        $path = $request->file('image')->store('admission-banners', 'public');

        $record->fill(['path' => $path, 'is_main' => true])->save();

        return back()->with('success', 'Imagen del banner Examen de Admisión actualizada correctamente.');
    }

    public function create(): Response
    {
        $programs = StudyProgram::where('is_active', true)->get();
        $areas = Area::all();

        return Inertia::render('Admin/Admission/Create', compact('programs', 'areas'));
    }

    public function edit(Admission $admission): Response
    {
        $allPrograms = StudyProgram::where('is_active', true)->get();
        $existingDetails = $admission->admissionDetail->keyBy('program_id');

        $programs = $allPrograms->map(function ($program) use ($existingDetails) {
            $detail = $existingDetails->get($program->id);

            return [
                'id' => $program->id,
                'name' => $program->name,
                'vacancies' => $detail ? $detail->vacancies : 0,
            ];
        });

        $areas = Area::all();

        return Inertia::render('Admin/Admission/Edit', compact('admission', 'programs', 'areas'));
    }

    public function store(AdmissionRequest $request): RedirectResponse
    {
        $validated = $this->normalizeByProcess($request->validated());

        if ($request->hasFile('url_pdf')) {
            $path = $request->file('url_pdf')->store('admissions', 'public');
            $validated['url_pdf'] = $path;
        }

        if ($request->hasFile('results_url_pdf')) {
            $path = $request->file('results_url_pdf')->store('admissions/results', 'public');
            $validated['results_url_pdf'] = $path;
        }

        $validated['is_active'] = $request->has('is_active');

        $admission = Admission::create($validated);

        if ($request->has('programs')) {
            foreach ($request->input('programs') as $programData) {
                if (! empty($programData['program_id'])) {
                    $admission->admissionDetail()->create([
                        'program_id' => $programData['program_id'],
                        'vacancies' => $programData['vacancies'] ?? 0,
                    ]);
                }
            }
        }

        return redirect()->route('admin.exams.index')->with('success', 'Examen de admisión / CEPRE creado correctamente');
    }

    public function update(AdmissionRequest $request, Admission $admission): RedirectResponse
    {
        $validated = $this->normalizeByProcess($request->validated());

        if ($request->hasFile('url_pdf')) {
            if ($admission->url_pdf && Storage::disk('public')->exists($admission->url_pdf)) {
                Storage::disk('public')->delete($admission->url_pdf);
            }
            $path = $request->file('url_pdf')->store('admissions', 'public');
            $validated['url_pdf'] = $path;
        } else {
            unset($validated['url_pdf']);
        }

        if ($request->hasFile('results_url_pdf')) {
            if ($admission->results_url_pdf && Storage::disk('public')->exists($admission->results_url_pdf)) {
                Storage::disk('public')->delete($admission->results_url_pdf);
            }
            $path = $request->file('results_url_pdf')->store('admissions/results', 'public');
            $validated['results_url_pdf'] = $path;
        } else {
            unset($validated['results_url_pdf']);
        }

        $validated['is_active'] = $request->has('is_active');

        $admission->update($validated);

        if ($request->has('programs')) {
            $admission->admissionDetail()->delete();
            foreach ($request->input('programs') as $programData) {
                if (! empty($programData['program_id'])) {
                    $admission->admissionDetail()->create([
                        'program_id' => $programData['program_id'],
                        'vacancies' => $programData['vacancies'] ?? 0,
                    ]);
                }
            }
        }

        return redirect()->route('admin.exams.index')->with('success', 'Examen de admisión / CEPRE actualizado correctamente');
    }

    /**
     * Apply the CEPRE-specific defaults: optional registration cost and mock exam dates.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function normalizeByProcess(array $validated): array
    {
        $validated['price'] ??= 0;

        $mockExamDates = $validated['process'] === 'cepre' ? ($validated['mock_exam_dates'] ?? []) : [];
        sort($mockExamDates);
        $validated['mock_exam_dates'] = $mockExamDates ?: null;

        return $validated;
    }

    public function show(Admission $admission): JsonResponse
    {
        return response()->json($admission);
    }

    public function destroy(Admission $admission): RedirectResponse
    {
        if ($admission->url_pdf && Storage::disk('public')->exists($admission->url_pdf)) {
            Storage::disk('public')->delete($admission->url_pdf);
        }
        if ($admission->results_url_pdf && Storage::disk('public')->exists($admission->results_url_pdf)) {
            Storage::disk('public')->delete($admission->results_url_pdf);
        }

        $admission->delete();

        return redirect()->route('admin.exams.index')->with('success', 'Examen de admisión eliminado correctamente');
    }

    public function toggleStatus(Admission $admission): RedirectResponse
    {
        $admission->update([
            'is_active' => ! $admission->is_active,
        ]);

        return redirect()->back()->with('success', 'Estado del examen de admisión actualizado correctamente');
    }

    /**
     * Download an Excel template (.xlsx) for Admission Exams and CEPRE preparatory cycles.
     */
    public function downloadTemplate(): BinaryFileResponse
    {
        return Excel::download(
            new AdmissionTemplateExport,
            'plantilla-admision-cepre.xlsx',
            \Maatwebsite\Excel\Excel::XLSX
        );
    }

    /**
     * Import Admission Exams and CEPRE cycles in bulk from an Excel (.xlsx/.xls) or CSV file.
     */
    public function import(AdmissionImportRequest $request): RedirectResponse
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
            $importer = new AdmissionImport($request->input('default_process'));
            Excel::import($importer, $request->file('file'));

            $totalSaved = $importer->createdCount + $importer->updatedCount;

            if ($totalSaved === 0) {
                $firstError = $importer->errors[0] ?? 'No se encontraron registros válidos para importar en el archivo.';

                return redirect()
                    ->route('admin.exams.index')
                    ->withErrors(['file' => $firstError])
                    ->with('error', $firstError)
                    ->with('import_errors', array_slice($importer->errors, 0, 25));
            }

            $parts = [];
            if ($importer->createdCount > 0) {
                $parts[] = "{$importer->createdCount} convocatoria(s) creada(s)";
            }
            if ($importer->updatedCount > 0) {
                $parts[] = "{$importer->updatedCount} convocatoria(s) actualizada(s)";
            }
            if ($importer->detailCount > 0) {
                $parts[] = "{$importer->detailCount} detalle(s) de vacantes";
            }
            if ($importer->skippedCount > 0) {
                $parts[] = "{$importer->skippedCount} fila(s) omitida(s) por validación";
            }

            $message = 'Importación completada: '.implode(', ', $parts).'.';
            $redirect = redirect()->route('admin.exams.index')->with('success', $message);

            if (! empty($importer->errors)) {
                $redirect = $redirect->with('import_errors', array_slice($importer->errors, 0, 25));
            }

            return $redirect;
        } catch (\Throwable $e) {
            return redirect()
                ->route('admin.exams.index')
                ->withErrors(['file' => 'Error al procesar el archivo: '.$e->getMessage()])
                ->with('error', 'Error al procesar el archivo: '.$e->getMessage());
        } finally {
            restore_error_handler();
        }
    }
}
