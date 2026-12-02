<?php

namespace Tests\Feature;

use App\Models\Image;
use App\Models\StudyProgram;
use App\Models\SuccessStory;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SuccessStoryManagementTest extends TestCase
{
    use DatabaseTransactions;

    public function test_guest_cannot_access_admin_success_story_routes(): void
    {
        $this->get('/admin-casos-exito')->assertRedirect('/login');
        $this->get('/admin-casos-exito/crear')->assertRedirect('/login');
        $this->post('/admin-casos-exito/guardar', [])->assertRedirect('/login');
    }

    public function test_admin_can_access_index_create_and_edit_pages(): void
    {
        $user = User::factory()->create();
        $program = StudyProgram::query()->first() ?? StudyProgram::create([
            'name' => 'Contabilidad',
            'slug' => 'contabilidad-test-'.uniqid(),
            'is_active' => true,
        ]);

        $story = SuccessStory::create([
            'title' => 'Trayectoria destacada en auditoría',
            'slug' => 'trayectoria-destacada-auditoria-'.uniqid(),
            'student_name' => 'Carla Mendoza Ruiz',
            'study_program_id' => $program->id,
            'graduation_year' => '2023',
            'current_position' => 'Auditora Junior',
            'company' => 'Estudio Contable Pacífico',
            'quote' => 'La formación práctica me abrió puertas desde el primer ciclo.',
            'content' => '<p>Historia completa de superación profesional.</p>',
            'details' => '<p>Certificación en NIIF.</p>',
            'is_featured' => true,
            'is_published' => true,
        ]);

        $this->actingAs($user)
            ->get('/admin-casos-exito')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/SuccessStories/Index')
                ->has('stories')
                ->has('studyPrograms')
            );

        $this->actingAs($user)
            ->get('/admin-casos-exito/crear')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/SuccessStories/Create')
                ->has('studyPrograms')
            );

        $this->actingAs($user)
            ->get("/admin-casos-exito/{$story->id}/editar")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/SuccessStories/Edit')
                ->where('story.id', $story->id)
                ->where('story.student_name', 'Carla Mendoza Ruiz')
            );
    }

    public function test_admin_can_create_success_story_with_rich_text_sanitization_and_multiple_images(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        $program = StudyProgram::query()->first() ?? StudyProgram::create([
            'name' => 'Enfermería Técnica',
            'slug' => 'enfermeria-test-'.uniqid(),
            'is_active' => true,
        ]);

        $photoOne = UploadedFile::fake()->image('graduado-1.jpg', 1200, 800);
        $photoTwo = UploadedFile::fake()->image('graduado-2.png', 1200, 800);

        $dirtyContent = '<h2>Mi experiencia</h2><p>Gracias al <strong>IESTP FVC</strong> logré crecer.</p><script>alert("xss")</script><img src="x" onerror="alert(1)">';
        $dirtyDetails = '<ul><li>Reconocimiento académico</li></ul><a href="javascript:alert(1)">Click</a>';

        $response = $this->actingAs($user)
            ->withHeaders([
                'X-Inertia' => 'true',
                'X-Requested-With' => 'XMLHttpRequest',
            ])
            ->post('/admin-casos-exito/guardar', [
                'title' => 'De practicante a coordinador clínico',
                'student_name' => 'Luis Alberto Paredes',
                'study_program_id' => $program->id,
                'graduation_year' => '2022',
                'current_position' => 'Coordinador Técnico',
                'company' => 'Clínica Regional Norte',
                'quote' => 'El aprendizaje en laboratorio fue decisivo.',
                'content' => $dirtyContent,
                'details' => $dirtyDetails,
                'is_featured' => true,
                'is_published' => true,
                'images' => [$photoOne, $photoTwo],
                'main_image_index' => 1,
            ]);

        $response->assertRedirect(route('admin.success-stories.index'));

        $story = SuccessStory::where('student_name', 'Luis Alberto Paredes')->first();
        $this->assertNotNull($story);
        $this->assertTrue($story->is_featured);
        $this->assertTrue($story->is_published);
        $this->assertStringNotContainsString('<script', $story->content);
        $this->assertStringNotContainsString('onerror', $story->content);
        $this->assertStringNotContainsString('javascript:', (string) $story->details);

        $images = Image::where('imageable_type', SuccessStory::class)
            ->where('imageable_id', $story->id)
            ->orderBy('id')
            ->get();
        $this->assertCount(2, $images);
        $this->assertFalse((bool) $images[0]->is_main);
        $this->assertTrue((bool) $images[1]->is_main);
        $this->assertSame($images[1]->id, $story->coverImage()?->id);

        foreach ($images as $img) {
            Storage::disk('public')->assertExists($img->path);
        }
    }

    public function test_empty_html_content_and_missing_student_name_fail_validation(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->from('/admin-casos-exito/crear')
            ->post('/admin-casos-exito/guardar', [
                'title' => 'Historia incompleta',
                'student_name' => '',
                'content' => '<p>&nbsp;</p>',
            ]);

        $response->assertRedirect('/admin-casos-exito/crear');
        $response->assertSessionHasErrors(['student_name', 'content']);
    }

    public function test_admin_can_update_gallery_toggle_status_and_delete_success_story(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();

        $story = SuccessStory::create([
            'title' => 'Emprendimiento agropecuario',
            'slug' => 'emprendimiento-agropecuario-'.uniqid(),
            'student_name' => 'Rosa Huamán Díaz',
            'content' => '<p>Inicio del proyecto productivo.</p>',
            'is_published' => true,
        ]);

        $oldPath1 = UploadedFile::fake()->image('foto1.jpg')->store('success-stories', 'public');
        $oldPath2 = UploadedFile::fake()->image('foto2.jpg')->store('success-stories', 'public');

        $img1 = $story->images()->create(['path' => $oldPath1, 'is_main' => true]);
        $img2 = $story->images()->create(['path' => $oldPath2, 'is_main' => false]);

        $newPhoto = UploadedFile::fake()->image('foto3.webp');

        $updateResponse = $this->actingAs($user)->post("/admin-casos-exito/{$story->id}", [
            '_method' => 'PUT',
            'title' => 'Emprendimiento agroindustrial sostenible',
            'student_name' => 'Rosa Huamán Díaz',
            'graduation_year' => '2024',
            'content' => '<p>Expansión a mercados regionales.</p>',
            'details' => '<p>&nbsp;</p>',
            'is_featured' => false,
            'is_published' => true,
            'delete_images' => [$img1->id],
            'images' => [$newPhoto],
            'main_image_id' => $img2->id,
        ]);

        $updateResponse->assertRedirect(route('admin.success-stories.index'));

        $story->refresh();
        $this->assertSame('Emprendimiento agroindustrial sostenible', $story->title);
        $this->assertNull($story->details);
        Storage::disk('public')->assertMissing($oldPath1);
        $this->assertDatabaseMissing('images', ['id' => $img1->id]);

        $remaining = $story->images()->get();
        $this->assertCount(2, $remaining);
        $this->assertTrue((bool) $img2->fresh()->is_main);

        // Toggle publication status
        $this->actingAs($user)
            ->patch("/admin-casos-exito/estado/{$story->id}")
            ->assertRedirect();
        $this->assertFalse($story->fresh()->is_published);

        // Destroy story and cascade remove stored photos
        $remainingPaths = $remaining->pluck('path')->all();
        $this->actingAs($user)
            ->delete("/admin-casos-exito/{$story->id}")
            ->assertRedirect(route('admin.success-stories.index'));

        $this->assertDatabaseMissing('success_stories', ['id' => $story->id]);
        foreach ($remainingPaths as $path) {
            Storage::disk('public')->assertMissing($path);
            $this->assertSame(0, Image::where('path', $path)->count());
        }
    }

    public function test_public_job_board_shows_published_stories_and_detail_route_enforces_visibility(): void
    {
        $publishedStory = SuccessStory::create([
            'title' => 'Caso Publicado Visible',
            'slug' => 'caso-publicado-visible-'.uniqid(),
            'student_name' => 'José Antonio Quispe',
            'content' => '<p>Relato público del egresado.</p>',
            'is_published' => true,
            'is_featured' => true,
        ]);

        $draftStory = SuccessStory::create([
            'title' => 'Caso Borrador Privado',
            'slug' => 'caso-borrador-privado-'.uniqid(),
            'student_name' => 'Ana Lucía Torres',
            'content' => '<p>Borrador interno.</p>',
            'is_published' => false,
        ]);

        $this->get('/servicios/bolsa-de-trabajo?tab=casos-exito')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Services/JobBoard')
                ->where('initialTab', 'casos-exito')
                ->where('successStories', fn ($stories) => collect($stories)->contains('id', $publishedStory->id)
                    && ! collect($stories)->contains('id', $draftStory->id)
                )
            );

        $this->get("/casos-de-exito/{$publishedStory->slug}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('SuccessStories/Show')
                ->where('story.id', $publishedStory->id)
            );

        $this->get("/casos-de-exito/{$draftStory->slug}")
            ->assertNotFound();
    }
}
