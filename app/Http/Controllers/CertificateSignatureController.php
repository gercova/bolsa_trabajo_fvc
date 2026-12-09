<?php

namespace App\Http\Controllers;

use App\Http\Requests\CertificateSignatureRequest;
use App\Models\CertificateSignature;
use App\Models\Course;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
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
            ->orderedForCertificate();

        $signatures = $query->get();

        $courses = Course::query()
            ->orderBy('is_active', 'desc')
            ->orderBy('name', 'asc')
            ->get(['id', 'name', 'certificate_type', 'is_active']);

        $totalSignatures = CertificateSignature::count();
        $activeSignatures = CertificateSignature::where('is_active', true)->count();
        $globalSignatures = CertificateSignature::where('applies_to_all_courses', true)->count();
        $coursesCoveredCount = (int) DB::table('certificate_signature_course')->distinct('course_id')->count('course_id');

        $hasActiveDirector = CertificateSignature::query()
            ->where('role_key', CertificateSignature::DIRECTOR_ROLE_KEY)
            ->where('is_active', true)
            ->exists();

        return Inertia::render('Admin/CertificateSignatures/Index', [
            'signatures' => $signatures,
            'courseCoverage' => $this->buildCourseCoverage($courses),
            'hasActiveDirector' => $hasActiveDirector,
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

            $sealPath = $request->hasFile('seal_image')
                ? $this->storeProcessedImageAsset($request->file('seal_image'), 'certificate-signatures/seals')
                : null;
            $signaturePath = $request->hasFile('signature_image')
                ? $this->storeProcessedImageAsset($request->file('signature_image'), 'certificate-signatures/signatures')
                : null;

            $roleKey = $this->resolveRoleKey($validated);

            $signature = DB::transaction(function () use ($validated, $sealPath, $signaturePath, $roleKey) {
                $record = CertificateSignature::create([
                    'role_key' => $roleKey,
                    'signer_name' => $validated['signer_name'],
                    'position_title' => $validated['position_title'],
                    'institution_label' => ($validated['institution_label'] ?? null) ?: 'I.E.S.T.P. “F.V.C”',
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
                ? $this->storeProcessedImageAsset($request->file('seal_image'), 'certificate-signatures/seals')
                : $oldSealPath;

            $newSignaturePath = $request->hasFile('signature_image')
                ? $this->storeProcessedImageAsset($request->file('signature_image'), 'certificate-signatures/signatures')
                : $oldSignaturePath;

            $roleKey = $this->resolveRoleKey($validated, $certificateSignature);

            DB::transaction(function () use ($certificateSignature, $validated, $newSealPath, $newSignaturePath, $roleKey) {
                $certificateSignature->update([
                    'role_key' => $roleKey,
                    'signer_name' => $validated['signer_name'],
                    'position_title' => $validated['position_title'],
                    'institution_label' => ($validated['institution_label'] ?? null) ?: 'I.E.S.T.P. “F.V.C”',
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
     * Determine the role key: the Director General flag wins, otherwise keep the existing key
     * (unless it was the director's) or derive one from the position title.
     *
     * @param  array<string, mixed>  $validated
     */
    private function resolveRoleKey(array $validated, ?CertificateSignature $existing = null): string
    {
        if (! empty($validated['is_director'])) {
            return CertificateSignature::DIRECTOR_ROLE_KEY;
        }

        $roleKey = trim((string) ($validated['role_key'] ?? $existing?->role_key ?? ''));
        if ($roleKey === CertificateSignature::DIRECTOR_ROLE_KEY) {
            $roleKey = '';
        }

        if ($roleKey === '') {
            $roleKey = Str::limit(Str::slug($validated['position_title'], '_'), 60, '') ?: 'signatory';
        }

        return $roleKey;
    }

    /**
     * Signatories that will be printed on each active course's certificates, in print order.
     *
     * @param  Collection<int, Course>  $courses
     * @return array<int, array{course_id: int, course_name: string, has_director: bool, signatories: array<int, array{id: int, name: string, title: string, is_director: bool}>}>
     */
    private function buildCourseCoverage(Collection $courses): array
    {
        $enabledSignatures = CertificateSignature::query()
            ->with('courses:id')
            ->enabled()
            ->orderedForCertificate()
            ->get();

        return $courses
            ->where('is_active', true)
            ->map(function (Course $course) use ($enabledSignatures) {
                $signatories = $enabledSignatures
                    ->filter(fn (CertificateSignature $signature) => $signature->applies_to_all_courses
                        || $signature->courses->contains('id', $course->id))
                    ->map(fn (CertificateSignature $signature) => [
                        'id' => $signature->id,
                        'name' => $signature->signer_name,
                        'title' => $signature->position_title,
                        'is_director' => $signature->is_director,
                    ])
                    ->values()
                    ->all();

                return [
                    'course_id' => $course->id,
                    'course_name' => $course->name,
                    'has_director' => collect($signatories)->contains('is_director', true),
                    'signatories' => $signatories,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Trim empty transparent or near-white outer padding from uploaded raster seals/signatures
     * so every signature and seal renders at consistent visual dimensions on certificates.
     */
    private function storeProcessedImageAsset(UploadedFile $file, string $directory): string
    {
        $ext = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: '');
        if ($ext === 'svg' || ! function_exists('imagecreatefromstring')) {
            return $file->store($directory, 'public');
        }

        $raw = @file_get_contents($file->getRealPath());
        if ($raw === false) {
            return $file->store($directory, 'public');
        }

        $src = @imagecreatefromstring($raw);
        if (! $src) {
            return $file->store($directory, 'public');
        }

        try {
            $w = imagesx($src);
            $h = imagesy($src);

            $minX = $w;
            $minY = $h;
            $maxX = -1;
            $maxY = -1;

            for ($y = 0; $y < $h; $y++) {
                for ($x = 0; $x < $w; $x++) {
                    $rgba = imagecolorat($src, $x, $y);
                    // GD alpha: 0 = opaque, 127 = fully transparent
                    $alpha = ($rgba >> 24) & 0x7F;
                    if ($alpha >= 115) {
                        continue;
                    }
                    $r = ($rgba >> 16) & 0xFF;
                    $g = ($rgba >> 8) & 0xFF;
                    $b = $rgba & 0xFF;
                    if ($r >= 245 && $g >= 245 && $b >= 245) {
                        continue;
                    }

                    if ($x < $minX) {
                        $minX = $x;
                    }
                    if ($x > $maxX) {
                        $maxX = $x;
                    }
                    if ($y < $minY) {
                        $minY = $y;
                    }
                    if ($y > $maxY) {
                        $maxY = $y;
                    }
                }
            }

            if ($maxX < $minX || $maxY < $minY) {
                return $file->store($directory, 'public');
            }

            $pad = 2;
            $cropX = max(0, $minX - $pad);
            $cropY = max(0, $minY - $pad);
            $cropW = min($w - $cropX, ($maxX - $minX + 1) + ($pad * 2));
            $cropH = min($h - $cropY, ($maxY - $minY + 1) + ($pad * 2));

            if ($cropW < 10 || $cropH < 10) {
                return $file->store($directory, 'public');
            }

            $dst = imagecreatetruecolor($cropW, $cropH);
            if (! $dst) {
                return $file->store($directory, 'public');
            }

            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
            imagefilledrectangle($dst, 0, 0, $cropW, $cropH, $transparent);

            imagecopy($dst, $src, 0, 0, $cropX, $cropY, $cropW, $cropH);

            ob_start();
            imagepng($dst);
            $pngBinary = ob_get_clean();
            imagedestroy($dst);

            if ($pngBinary === false || $pngBinary === '') {
                return $file->store($directory, 'public');
            }

            $relativePath = trim($directory, '/').'/'.Str::random(40).'.png';
            Storage::disk('public')->put($relativePath, $pngBinary);

            return $relativePath;
        } finally {
            imagedestroy($src);
        }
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
