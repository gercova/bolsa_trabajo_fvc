<?php

namespace App\Http\Controllers;

use App\Http\Requests\CertificateSignatureRequest;
use App\Models\CertificateSignature;
use App\Models\Course;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class CertificateSignatureController extends Controller
{
    /**
     * Display the certificate signatures & official seals configuration module.
     */
    public function index(Request $request): Response
    {
        $search = trim((string) $request->input('search', ''));
        $courseId = $request->input('course_id');
        $status = $request->input('status');

        $query = CertificateSignature::query()
            ->with(['courses:id,name,certificate_type'])
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sq) use ($search) {
                    $sq->where('signer_name', 'LIKE', "%{$search}%")
                        ->orWhere('position_title', 'LIKE', "%{$search}%")
                        ->orWhere('institution_label', 'LIKE', "%{$search}%")
                        ->orWhereHas('courses', fn ($cq) => $cq->where('name', 'LIKE', "%{$search}%"));
                });
            })
            ->when($courseId, function ($q) use ($courseId) {
                $q->where(function ($sq) use ($courseId) {
                    $sq->where('applies_to_all_courses', true)
                        ->orWhereHas('courses', fn ($cq) => $cq->where('courses.id', (int) $courseId));
                });
            })
            ->when($status !== null && $status !== '', function ($q) use ($status) {
                $q->where('is_active', (bool) $status);
            })
            ->orderBy('display_order', 'asc')
            ->orderBy('id', 'asc');

        $signatures = $query->get();

        $courses = Course::query()
            ->orderBy('is_active', 'desc')
            ->orderBy('name', 'asc')
            ->get(['id', 'name', 'certificate_type', 'is_active']);

        $totalSignatures = CertificateSignature::count();
        $activeSignatures = CertificateSignature::where('is_active', true)->count();
        $globalSignatures = CertificateSignature::where('applies_to_all_courses', true)->count();
        $coursesCoveredCount = (int) DB::table('certificate_signature_course')->distinct('course_id')->count('course_id');

        return Inertia::render('Admin/CertificateSignatures/Index', [
            'signatures' => $signatures,
            'courses' => $courses,
            'totalSignatures' => $totalSignatures,
            'activeSignatures' => $activeSignatures,
            'globalSignatures' => $globalSignatures,
            'coursesCoveredCount' => $coursesCoveredCount,
            'search' => $search,
            'courseId' => $courseId ? (string) $courseId : '',
            'status' => $status !== null ? (string) $status : '',
        ]);
    }

    /**
     * Store a newly configured certificate signature paired with its official seal.
     */
    public function store(CertificateSignatureRequest $request): RedirectResponse
    {
        try {
            $validated = $request->validated();

            $sealPath = $request->file('seal_image')?->store('certificate-signatures/seals', 'public');
            $signaturePath = $request->file('signature_image')?->store('certificate-signatures/signatures', 'public');

            $roleKey = trim((string) ($validated['role_key'] ?? ''));
            if ($roleKey === '') {
                $roleKey = Str::limit(Str::slug($validated['position_title'], '_'), 60, '') ?: 'signatory';
            }

            $signature = DB::transaction(function () use ($validated, $sealPath, $signaturePath, $roleKey) {
                $record = CertificateSignature::create([
                    'role_key' => $roleKey,
                    'signer_name' => $validated['signer_name'],
                    'position_title' => $validated['position_title'],
                    'institution_label' => $validated['institution_label'] ?: 'I.E.S.T.P. “F.V.C”',
                    'seal_path' => $sealPath,
                    'signature_path' => $signaturePath,
                    'seal_position' => $validated['seal_position'] ?? 'left',
                    'applies_to_all_courses' => (bool) ($validated['applies_to_all_courses'] ?? false),
                    'display_order' => (int) ($validated['display_order'] ?? 1),
                    'is_active' => (bool) ($validated['is_active'] ?? true),
                ]);

                $courseIds = $record->applies_to_all_courses ? [] : ($validated['course_ids'] ?? []);
                $record->courses()->sync($courseIds);

                return $record;
            });

            return redirect()->route('admin.certificate-signatures.index')
                ->with('success', "La firma y sello de '{$signature->signer_name}' se registró correctamente.");
        } catch (\Throwable $e) {
            Log::error('Error registrando firma de certificado: '.$e->getMessage());

            return back()->withInput()->with('error', 'No se pudo registrar la configuración de firma y sello.');
        }
    }

    /**
     * Update an existing signature and official seal configuration.
     */
    public function update(CertificateSignatureRequest $request, CertificateSignature $certificateSignature): RedirectResponse
    {
        try {
            $validated = $request->validated();

            $oldSealPath = $certificateSignature->seal_path;
            $oldSignaturePath = $certificateSignature->signature_path;

            $newSealPath = $request->hasFile('seal_image')
                ? $request->file('seal_image')->store('certificate-signatures/seals', 'public')
                : $oldSealPath;

            $newSignaturePath = $request->hasFile('signature_image')
                ? $request->file('signature_image')->store('certificate-signatures/signatures', 'public')
                : $oldSignaturePath;

            $roleKey = trim((string) ($validated['role_key'] ?? $certificateSignature->role_key ?? ''));
            if ($roleKey === '') {
                $roleKey = Str::limit(Str::slug($validated['position_title'], '_'), 60, '') ?: 'signatory';
            }

            DB::transaction(function () use ($certificateSignature, $validated, $newSealPath, $newSignaturePath, $roleKey) {
                $certificateSignature->update([
                    'role_key' => $roleKey,
                    'signer_name' => $validated['signer_name'],
                    'position_title' => $validated['position_title'],
                    'institution_label' => $validated['institution_label'] ?: 'I.E.S.T.P. “F.V.C”',
                    'seal_path' => $newSealPath,
                    'signature_path' => $newSignaturePath,
                    'seal_position' => $validated['seal_position'] ?? 'left',
                    'applies_to_all_courses' => (bool) ($validated['applies_to_all_courses'] ?? false),
                    'display_order' => (int) ($validated['display_order'] ?? 1),
                    'is_active' => (bool) ($validated['is_active'] ?? false),
                ]);

                $courseIds = $certificateSignature->applies_to_all_courses ? [] : ($validated['course_ids'] ?? []);
                $certificateSignature->courses()->sync($courseIds);
            });

            if ($newSealPath !== $oldSealPath) {
                $this->deleteUploadedAsset($oldSealPath);
            }
            if ($newSignaturePath !== $oldSignaturePath) {
                $this->deleteUploadedAsset($oldSignaturePath);
            }

            return redirect()->route('admin.certificate-signatures.index')
                ->with('success', "La firma y sello de '{$certificateSignature->signer_name}' se actualizó correctamente.");
        } catch (\Throwable $e) {
            Log::error('Error actualizando firma de certificado: '.$e->getMessage());

            return back()->withInput()->with('error', 'No se pudo actualizar la configuración de firma y sello.');
        }
    }

    /**
     * Delete a certificate signature configuration and its uploaded assets.
     */
    public function destroy(CertificateSignature $certificateSignature): RedirectResponse
    {
        try {
            $name = $certificateSignature->signer_name;
            $sealPath = $certificateSignature->seal_path;
            $signaturePath = $certificateSignature->signature_path;

            $certificateSignature->delete();

            $this->deleteUploadedAsset($sealPath);
            $this->deleteUploadedAsset($signaturePath);

            return redirect()->route('admin.certificate-signatures.index')
                ->with('success', "La firma y sello de '{$name}' ha sido eliminada correctamente.");
        } catch (\Throwable $e) {
            Log::error('Error eliminando firma de certificado: '.$e->getMessage());

            return back()->with('error', 'No se pudo eliminar la firma seleccionada.');
        }
    }

    /**
     * Toggle active status for a signature configuration.
     */
    public function toggleStatus(CertificateSignature $certificateSignature): RedirectResponse
    {
        $certificateSignature->is_active = ! $certificateSignature->is_active;
        $certificateSignature->save();

        return back()->with('success', 'Estado de la firma actualizado.');
    }

    /**
     * Delete an uploaded storage file while preserving built-in public/images assets.
     */
    private function deleteUploadedAsset(?string $path): void
    {
        if (empty($path) || ! Str::startsWith($path, 'certificate-signatures/')) {
            return;
        }

        if (Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }
    }
}
