<?php

namespace App\Http\Controllers;

use App\Http\Requests\BlogValidate;
use App\Models\Blog;
use App\Models\Image;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class BlogController extends Controller
{
    /**
     * Display a listing of blogs with search, filter, stats, and pagination.
     */
    public function index(Request $request): Response
    {
        $search = $request->input('search');
        $status = $request->input('status');

        $query = Blog::with('images');

        if (! empty($search)) {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('content', 'like', "%{$search}%")
                    ->orWhere('details', 'like', "%{$search}%");
            });
        }

        if ($status !== null && $status !== '') {
            if ($status === 'published' || $status === '1') {
                $query->where('is_published', true);
            } elseif ($status === 'draft' || $status === '0') {
                $query->where('is_published', false);
            }
        }

        // Summary Statistics
        $totalBlogs = Blog::count();
        $publishedBlogs = Blog::where('is_published', true)->count();
        $draftBlogs = Blog::where('is_published', false)->count();

        // Paginated results sorted by newest first
        $blogs = $query->orderBy('id', 'desc')
            ->paginate(10)
            ->withQueryString();

        return Inertia::render('Admin/Blogs/Index', [
            'blogs' => $blogs,
            'search' => $search ?? '',
            'status' => $status ?? '',
            'totalBlogs' => $totalBlogs,
            'publishedBlogs' => $publishedBlogs,
            'draftBlogs' => $draftBlogs,
        ]);
    }

    /**
     * Show the form for creating a new blog post.
     */
    public function create(): Response
    {
        return Inertia::render('Admin/Blogs/Create');
    }

    /**
     * Store a newly created blog post in storage.
     */
    public function store(BlogValidate $request): JsonResponse|RedirectResponse
    {
        try {
            $validated = $request->validated();

            // Generate unique slug
            $baseSlug = Str::slug($validated['title']) ?: 'noticia-'.time();
            $slug = $baseSlug;
            $count = 1;
            while (Blog::where('slug', $slug)->exists()) {
                $slug = $baseSlug.'-'.$count;
                $count++;
            }

            $blog = Blog::create([
                'title' => $validated['title'],
                'slug' => $slug,
                'content' => $validated['content'],
                'details' => $validated['details'] ?? null,
                'is_published' => $request->has('is_published') ? (bool) $request->input('is_published') : false,
            ]);

            // Handle gallery upload (multi-image) or fallback single image upload via Image model
            if ($request->hasFile('images')) {
                $mainIndex = $request->input('main_image_index');
                $files = $request->file('images');
                $createdImages = [];

                foreach ($files as $index => $imageFile) {
                    if ($imageFile->isValid()) {
                        $path = $imageFile->store('blogs', 'public');
                        $isMain = ($mainIndex !== null && $mainIndex !== '') ? ((int) $mainIndex === (int) $index) : ($index === 0);

                        $createdImages[] = $blog->images()->create([
                            'path' => $path,
                            'is_main' => $isMain,
                            'imageable_type' => Blog::class,
                            'imageable_id' => $blog->id,
                        ]);
                    }
                }

                if ($createdImages !== [] && ! $blog->images()->where('is_main', true)->exists()) {
                    $createdImages[0]->update(['is_main' => true]);
                }
            } elseif ($request->hasFile('image') && $request->file('image')->isValid()) {
                $path = $request->file('image')->store('blogs', 'public');

                $blog->images()->create([
                    'path' => $path,
                    'is_main' => true,
                    'imageable_type' => Blog::class,
                    'imageable_id' => $blog->id,
                ]);
            }

            if ($this->shouldReturnJson($request)) {
                return response()->json([
                    'success' => true,
                    'message' => 'Publicación creada con éxito.',
                    'redirect' => route('admin.blogs.index'),
                    'data' => $blog->load('images'),
                ], 201);
            }

            return redirect()->route('admin.blogs.index')
                ->with('success', 'Publicación creada con éxito.');
        } catch (\Exception $e) {
            Log::error('Error creando blog: '.$e->getMessage());

            if ($this->shouldReturnJson($request)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Error al guardar la publicación: '.$e->getMessage(),
                ], 500);
            }

            return back()->withInput()->with('error', 'Error al guardar la publicación de blog.');
        }
    }

    /**
     * Show the form for editing the specified blog post.
     */
    public function edit(Blog $blog): Response
    {
        $blog->load('images');

        return Inertia::render('Admin/Blogs/Edit', [
            'blog' => $blog,
        ]);
    }

    /**
     * Update the specified blog post in storage.
     */
    public function update(BlogValidate $request, Blog $blog): JsonResponse|RedirectResponse
    {
        try {
            $validated = $request->validated();

            // Update slug if title changed
            if ($validated['title'] !== $blog->title) {
                $baseSlug = Str::slug($validated['title']) ?: 'noticia-'.$blog->id;
                $slug = $baseSlug;
                $count = 1;
                while (Blog::where('slug', $slug)->where('id', '!=', $blog->id)->exists()) {
                    $slug = $baseSlug.'-'.$count;
                    $count++;
                }
                $blog->slug = $slug;
            }

            $blog->title = $validated['title'];
            $blog->content = $validated['content'];
            $blog->details = $validated['details'] ?? null;
            $blog->is_published = $request->has('is_published') ? (bool) $request->input('is_published') : false;
            $blog->save();

            // 1. Delete gallery images marked for removal
            if ($request->filled('delete_images')) {
                $deleteIds = (array) $request->input('delete_images');
                $imagesToDelete = $blog->images()->whereIn('id', $deleteIds)->get();
                foreach ($imagesToDelete as $existingImage) {
                    if ($existingImage->path && Storage::disk('public')->exists($existingImage->path)) {
                        Storage::disk('public')->delete($existingImage->path);
                    }
                    $existingImage->delete();
                }
            }

            // Backwards compatibility: remove all images when remove_image is set without replacement
            if ($request->boolean('remove_image') && ! $request->hasFile('images') && ! ($request->hasFile('image') && $request->file('image')->isValid())) {
                foreach ($blog->images()->get() as $existingImage) {
                    if ($existingImage->path && Storage::disk('public')->exists($existingImage->path)) {
                        Storage::disk('public')->delete($existingImage->path);
                    }
                    $existingImage->delete();
                }
            }

            // 2. Upload new gallery images via Image model
            $newImages = [];
            if ($request->hasFile('images')) {
                foreach ($request->file('images') as $imageFile) {
                    if ($imageFile->isValid()) {
                        $path = $imageFile->store('blogs', 'public');
                        $newImages[] = $blog->images()->create([
                            'path' => $path,
                            'is_main' => false,
                            'imageable_type' => Blog::class,
                            'imageable_id' => $blog->id,
                        ]);
                    }
                }
            } elseif ($request->hasFile('image') && $request->file('image')->isValid()) {
                // Legacy single-image replacement support
                foreach ($blog->images()->get() as $existingImage) {
                    if ($existingImage->path && Storage::disk('public')->exists($existingImage->path)) {
                        Storage::disk('public')->delete($existingImage->path);
                    }
                    $existingImage->delete();
                }

                $path = $request->file('image')->store('blogs', 'public');
                $newImages[] = $blog->images()->create([
                    'path' => $path,
                    'is_main' => true,
                    'imageable_type' => Blog::class,
                    'imageable_id' => $blog->id,
                ]);
            }

            // 3. Manage principal (main) image selection
            if ($request->filled('main_image_id')) {
                $mainId = (int) $request->input('main_image_id');
                if ($blog->images()->where('id', $mainId)->exists()) {
                    $blog->images()->update(['is_main' => false]);
                    $blog->images()->where('id', $mainId)->update(['is_main' => true]);
                }
            } elseif ($request->filled('main_image_index') && $newImages !== []) {
                $mainIdx = (int) $request->input('main_image_index');
                if (isset($newImages[$mainIdx])) {
                    $blog->images()->update(['is_main' => false]);
                    $newImages[$mainIdx]->update(['is_main' => true]);
                }
            }

            // Ensure at least one remaining image is marked as main if any exist
            if ($blog->images()->exists() && ! $blog->images()->where('is_main', true)->exists()) {
                $blog->images()->first()->update(['is_main' => true]);
            }

            if ($this->shouldReturnJson($request)) {
                return response()->json([
                    'success' => true,
                    'message' => 'Publicación actualizada correctamente.',
                    'redirect' => route('admin.blogs.index'),
                    'data' => $blog->load('images'),
                ], 200);
            }

            return redirect()->route('admin.blogs.index')
                ->with('success', 'Publicación actualizada correctamente.');
        } catch (\Exception $e) {
            Log::error('Error actualizando blog: '.$e->getMessage());

            if ($this->shouldReturnJson($request)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Error al actualizar la publicación: '.$e->getMessage(),
                ], 500);
            }

            return back()->withInput()->with('error', 'Error al actualizar la publicación.');
        }
    }

    /**
     * Toggle the published status of the blog.
     */
    public function toggleStatus(Blog $blog): JsonResponse|RedirectResponse
    {
        try {
            $blog->update(['is_published' => ! $blog->is_published]);

            if ($this->shouldReturnJson(request())) {
                return response()->json([
                    'success' => true,
                    'is_published' => $blog->is_published,
                    'message' => 'Estado de publicación actualizado correctamente.',
                ]);
            }

            return back()->with('success', 'Estado de publicación actualizado correctamente.');
        } catch (\Exception $e) {
            Log::error('Error alternando estado del blog: '.$e->getMessage());

            if ($this->shouldReturnJson(request())) {
                return response()->json([
                    'success' => false,
                    'message' => 'Error al cambiar el estado.',
                ], 500);
            }

            return back()->with('error', 'No se pudo cambiar el estado de publicación.');
        }
    }

    /**
     * Remove the specified blog post from storage.
     */
    public function destroy(Blog $blog): JsonResponse|RedirectResponse
    {
        try {
            // Delete associated image files
            foreach ($blog->images as $img) {
                if ($img->path && Storage::disk('public')->exists($img->path)) {
                    Storage::disk('public')->delete($img->path);
                }
                $img->delete();
            }

            $blog->delete();

            if ($this->shouldReturnJson(request())) {
                return response()->json([
                    'success' => true,
                    'message' => 'La publicación de blog ha sido eliminada correctamente.',
                ], 200);
            }

            return redirect()->route('admin.blogs.index')
                ->with('success', 'La publicación de blog ha sido eliminada correctamente.');
        } catch (\Exception $e) {
            Log::error('Error eliminando blog: '.$e->getMessage());

            if ($this->shouldReturnJson(request())) {
                return response()->json([
                    'success' => false,
                    'message' => 'No se pudo eliminar el registro.',
                ], 500);
            }

            return back()->with('error', 'No se pudo eliminar la publicación.');
        }
    }

    /**
     * Determine whether the caller expects raw JSON instead of an Inertia redirect.
     */
    private function shouldReturnJson(Request $request): bool
    {
        if ($request->header('X-Inertia')) {
            return false;
        }

        return $request->expectsJson() || $request->ajax() || $request->wantsJson();
    }
}
