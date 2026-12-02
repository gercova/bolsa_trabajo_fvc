<?php

namespace App\Http\Controllers;

use App\Http\Requests\SuccessStoryRequest;
use App\Models\Image;
use App\Models\StudyProgram;
use App\Models\SuccessStory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class SuccessStoryController extends Controller
{
    public function index(): Response
    {
        $stories = SuccessStory::with(['studyProgram:id,name', 'images'])
            ->orderByDesc('is_featured')
            ->latest()
            ->get();

        $studyPrograms = StudyProgram::where('is_active', true)
            ->orderBy('order', 'asc')
            ->orderBy('name', 'asc')
            ->get(['id', 'name']);

        return Inertia::render('Admin/SuccessStories/Index', [
            'stories' => $stories,
            'studyPrograms' => $studyPrograms,
        ]);
    }

    public function create(): Response
    {
        $studyPrograms = StudyProgram::where('is_active', true)
            ->orderBy('order', 'asc')
            ->orderBy('name', 'asc')
            ->get(['id', 'name']);

        return Inertia::render('Admin/SuccessStories/Create', [
            'studyPrograms' => $studyPrograms,
        ]);
    }

    public function store(SuccessStoryRequest $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validated();

        $story = SuccessStory::create([
            'title' => $validated['title'],
            'slug' => $this->generateUniqueSlug($validated['title']),
            'student_name' => $validated['student_name'],
            'study_program_id' => $validated['study_program_id'] ?? null,
            'graduation_year' => $validated['graduation_year'] ?? null,
            'current_position' => $validated['current_position'] ?? null,
            'company' => $validated['company'] ?? null,
            'quote' => $validated['quote'] ?? null,
            'content' => $validated['content'],
            'details' => $validated['details'] ?? null,
            'is_featured' => (bool) ($validated['is_featured'] ?? false),
            'is_published' => (bool) ($validated['is_published'] ?? true),
        ]);

        if ($request->hasFile('images')) {
            $files = $request->file('images');
            $mainIndex = isset($validated['main_image_index']) ? (int) $validated['main_image_index'] : 0;
            if (! array_key_exists($mainIndex, $files)) {
                $mainIndex = 0;
            }

            foreach ($files as $index => $file) {
                $path = $file->store('success-stories', 'public');
                $story->images()->create([
                    'path' => $path,
                    'is_main' => $index === $mainIndex,
                ]);
            }
        }

        if ($this->shouldReturnJson($request)) {
            return response()->json([
                'success' => true,
                'message' => 'Caso de éxito registrado correctamente.',
                'story' => $story->load(['images', 'studyProgram:id,name']),
            ]);
        }

        return redirect()
            ->route('admin.success-stories.index')
            ->with('success', 'Caso de éxito registrado correctamente.');
    }

    public function edit(SuccessStory $successStory): Response
    {
        $successStory->load(['images', 'studyProgram:id,name']);

        $studyPrograms = StudyProgram::where('is_active', true)
            ->orderBy('order', 'asc')
            ->orderBy('name', 'asc')
            ->get(['id', 'name']);

        return Inertia::render('Admin/SuccessStories/Edit', [
            'story' => $successStory,
            'studyPrograms' => $studyPrograms,
        ]);
    }

    public function update(SuccessStoryRequest $request, SuccessStory $successStory): JsonResponse|RedirectResponse
    {
        $validated = $request->validated();

        $slug = $successStory->title !== $validated['title']
            ? $this->generateUniqueSlug($validated['title'], $successStory->id)
            : $successStory->slug;

        $successStory->update([
            'title' => $validated['title'],
            'slug' => $slug,
            'student_name' => $validated['student_name'],
            'study_program_id' => $validated['study_program_id'] ?? null,
            'graduation_year' => $validated['graduation_year'] ?? null,
            'current_position' => $validated['current_position'] ?? null,
            'company' => $validated['company'] ?? null,
            'quote' => $validated['quote'] ?? null,
            'content' => $validated['content'],
            'details' => $validated['details'] ?? null,
            'is_featured' => (bool) ($validated['is_featured'] ?? false),
            'is_published' => (bool) ($validated['is_published'] ?? true),
        ]);

        // Delete removed existing images
        $deleteIds = $validated['delete_images'] ?? [];
        if (! empty($deleteIds)) {
            $imagesToDelete = $successStory->images()->whereIn('id', $deleteIds)->get();
            foreach ($imagesToDelete as $image) {
                $this->deleteStoredImage($image);
            }
        }

        // Upload new images
        $newImages = [];
        if ($request->hasFile('images')) {
            foreach ($request->file('images') as $index => $file) {
                $path = $file->store('success-stories', 'public');
                $newImages[$index] = $successStory->images()->create([
                    'path' => $path,
                    'is_main' => false,
                ]);
            }
        }

        // Resolve main image selection
        $mainImageId = $validated['main_image_id'] ?? null;
        $mainImageIndex = $validated['main_image_index'] ?? null;

        if ($mainImageId !== null && $successStory->images()->where('id', $mainImageId)->exists()) {
            $successStory->images()->update(['is_main' => false]);
            $successStory->images()->where('id', $mainImageId)->update(['is_main' => true]);
        } elseif ($mainImageIndex !== null && isset($newImages[(int) $mainImageIndex])) {
            $successStory->images()->update(['is_main' => false]);
            $newImages[(int) $mainImageIndex]->update(['is_main' => true]);
        } elseif ($successStory->images()->where('is_main', true)->doesntExist()) {
            $firstRemaining = $successStory->images()->first();
            if ($firstRemaining) {
                $firstRemaining->update(['is_main' => true]);
            }
        }

        if ($this->shouldReturnJson($request)) {
            return response()->json([
                'success' => true,
                'message' => 'Caso de éxito actualizado correctamente.',
                'story' => $successStory->fresh(['images', 'studyProgram:id,name']),
            ]);
        }

        return redirect()
            ->route('admin.success-stories.index')
            ->with('success', 'Caso de éxito actualizado correctamente.');
    }

    public function toggleStatus(Request $request, SuccessStory $successStory): JsonResponse|RedirectResponse
    {
        $successStory->update([
            'is_published' => ! $successStory->is_published,
        ]);

        $message = $successStory->is_published
            ? 'Caso de éxito publicado correctamente.'
            : 'Caso de éxito movido a borradores.';

        if ($this->shouldReturnJson($request)) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'is_published' => $successStory->is_published,
            ]);
        }

        return back()->with('success', $message);
    }

    public function destroy(Request $request, SuccessStory $successStory): JsonResponse|RedirectResponse
    {
        foreach ($successStory->images as $image) {
            $this->deleteStoredImage($image);
        }

        $successStory->delete();

        if ($this->shouldReturnJson($request)) {
            return response()->json([
                'success' => true,
                'message' => 'Caso de éxito eliminado correctamente.',
            ]);
        }

        return redirect()
            ->route('admin.success-stories.index')
            ->with('success', 'Caso de éxito eliminado correctamente.');
    }

    private function deleteStoredImage(Image $image): void
    {
        if (! empty($image->path) && Storage::disk('public')->exists($image->path)) {
            Storage::disk('public')->delete($image->path);
        }

        $image->delete();
    }

    private function generateUniqueSlug(string $title, ?int $ignoreId = null): string
    {
        $baseSlug = Str::slug($title);
        if ($baseSlug === '') {
            $baseSlug = 'caso-de-exito';
        }

        $slug = $baseSlug;
        $counter = 2;

        while (
            SuccessStory::where('slug', $slug)
                ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
                ->exists()
        ) {
            $slug = "{$baseSlug}-{$counter}";
            $counter++;
        }

        return $slug;
    }

    private function shouldReturnJson(Request $request): bool
    {
        return ($request->expectsJson() || $request->ajax()) && ! $request->header('X-Inertia');
    }
}
