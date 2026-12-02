<?php

namespace Tests\Feature;

use App\Models\Blog;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BlogManagementTest extends TestCase
{
    use DatabaseTransactions;

    public function test_guest_cannot_access_admin_blog_routes(): void
    {
        $this->get('/admin-blogs')->assertRedirect('/login');
        $this->get('/admin-blogs/crear-blog')->assertRedirect('/login');
    }

    public function test_admin_can_access_create_and_edit_blog_pages(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/admin-blogs/crear-blog')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Blogs/Create'));

        $blog = Blog::create([
            'title' => 'Convocatoria Institucional 2026',
            'slug' => 'convocatoria-institucional-2026',
            'content' => '<h2>Detalles</h2><p>Texto inicial de prueba.</p>',
            'details' => '<p>Nota adicional</p>',
            'is_published' => true,
        ]);

        $this->actingAs($user)
            ->get("/admin-blogs/editar-blog/{$blog->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Blogs/Edit')
                ->where('blog.id', $blog->id)
                ->where('blog.content', '<h2>Detalles</h2><p>Texto inicial de prueba.</p>')
            );
    }

    public function test_admin_can_create_blog_with_ckeditor_rich_text_and_image(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        $cover = UploadedFile::fake()->image('portada.jpg');

        $richHtml = '<h2>Ceremonia de Apertura</h2><p>Bienvenidos al <strong>IESTP</strong> con <em>excelencia académica</em>.</p><ul><li>Punto 1</li><li>Punto 2</li></ul><blockquote>Compromiso con la educación tecnológica.</blockquote>';
        $richDetails = '<p>Contacto: <a href="https://iestpfranciscovigocaballero.edu.pe" target="_blank">Portal Oficial</a></p>';

        $response = $this->actingAs($user)->post('/admin-blogs/guardar', [
            'title' => 'Inauguración del Año Académico',
            'content' => $richHtml,
            'details' => $richDetails,
            'is_published' => true,
            'image' => $cover,
        ]);

        $response->assertRedirect('/admin-blogs');
        $response->assertSessionHas('success');

        $blog = Blog::where('slug', 'inauguracion-del-ano-academico')->firstOrFail();
        $this->assertStringContainsString('<h2>Ceremonia de Apertura</h2>', $blog->content);
        $this->assertStringContainsString('<strong>IESTP</strong>', $blog->content);
        $this->assertStringContainsString('rel="noopener noreferrer"', $blog->details);
        $this->assertTrue($blog->is_published);
        $this->assertCount(1, $blog->images);
        Storage::disk('public')->assertExists($blog->images->first()->path);
    }

    public function test_server_sanitizes_xss_and_unsafe_styles_from_rich_html(): void
    {
        $user = User::factory()->create();

        $maliciousHtml = '<h2>Título Seguro</h2><p style="color: #1d4ed8; text-align: center; background-image: url(javascript:alert(1));" onclick="alert(1)">Párrafo válido</p><script>alert("xss")</script><iframe src="https://evil.test"></iframe><a href="javascript:alert(1)">Mal link</a> <a href="https://iestp.edu.pe" target="_blank">Link válido</a>';

        $this->actingAs($user)->post('/admin-blogs/guardar', [
            'title' => 'Prueba de Seguridad XSS',
            'content' => $maliciousHtml,
            'details' => '<p>&nbsp;</p>',
            'is_published' => true,
        ])->assertRedirect('/admin-blogs');

        $blog = Blog::where('slug', 'prueba-de-seguridad-xss')->firstOrFail();

        $this->assertStringNotContainsString('<script', $blog->content);
        $this->assertStringNotContainsString('<iframe', $blog->content);
        $this->assertStringNotContainsString('onclick', $blog->content);
        $this->assertStringNotContainsString('javascript:', $blog->content);
        $this->assertStringNotContainsString('background-image', $blog->content);
        $this->assertStringContainsString('color: #1d4ed8', $blog->content);
        $this->assertStringContainsString('text-align: center', $blog->content);
        $this->assertStringContainsString('href="https://iestp.edu.pe"', $blog->content);
        $this->assertStringContainsString('rel="noopener noreferrer"', $blog->content);
        $this->assertNull($blog->details);
    }

    public function test_validation_rejects_empty_ckeditor_html_markup(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/admin-blogs/guardar', [
            'title' => 'Publicación sin contenido real',
            'content' => '<p>&nbsp;</p><p><br></p>',
            'is_published' => true,
        ]);

        $response->assertSessionHasErrors(['content']);
        $this->assertDatabaseMissing('blogs', ['title' => 'Publicación sin contenido real']);
    }

    public function test_admin_can_update_blog_preserve_or_remove_image_and_save_large_content(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        $initialImage = UploadedFile::fake()->image('initial.png')->store('blogs', 'public');

        $blog = Blog::create([
            'title' => 'Artículo Original',
            'slug' => 'articulo-original',
            'content' => '<p>Contenido original</p>',
            'is_published' => true,
        ]);
        $blog->images()->create(['path' => $initialImage, 'is_main' => true]);

        // 1. Update with > 70,000 chars (would overflow MySQL TEXT column without longText migration)
        $longParagraph = '<p>'.str_repeat('Contenido institucional enriquecido con formato válido. ', 1400).'</p>';
        $this->assertGreaterThan(65535, strlen($longParagraph));

        $this->actingAs($user)->put("/admin-blogs/editar-blog/{$blog->id}", [
            'title' => 'Artículo Actualizado',
            'content' => $longParagraph,
            'is_published' => true,
            'remove_image' => false,
        ])->assertRedirect('/admin-blogs');

        $blog->refresh();
        $this->assertEquals('Artículo Actualizado', $blog->title);
        $this->assertEquals('articulo-actualizado', $blog->slug);
        $this->assertCount(1, $blog->images);
        Storage::disk('public')->assertExists($initialImage);

        // 2. Remove existing image explicitly
        $this->actingAs($user)->put("/admin-blogs/editar-blog/{$blog->id}", [
            'title' => 'Artículo Actualizado',
            'content' => '<p>Contenido actualizado sin portada</p>',
            'is_published' => true,
            'remove_image' => true,
        ])->assertRedirect('/admin-blogs');

        $blog->refresh();
        $this->assertCount(0, $blog->images);
        Storage::disk('public')->assertMissing($initialImage);
    }

    public function test_published_blogs_render_cleanly_on_public_pages_and_drafts_return_404(): void
    {
        $published = Blog::create([
            'title' => 'Feria Tecnológica 2026',
            'slug' => 'feria-tecnologica-2026',
            'content' => '<h2>Innovación Estudiantil</h2><p>Participaron&nbsp;todos los <strong>programas</strong>.</p>',
            'details' => '<p>Lugar: Auditorio Principal</p>',
            'is_published' => true,
        ]);

        $draft = Blog::create([
            'title' => 'Borrador Interno',
            'slug' => 'borrador-interno',
            'content' => '<p>Solo borrador</p>',
            'is_published' => false,
        ]);

        // Excerpt strips tags & decodes HTML entities cleanly
        $this->assertSame('Innovación Estudiantil Participaron todos los programas.', $published->excerpt_text);

        // Home lists published blog cleanly
        $this->get('/')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Home')
                ->has('blogs', 1)
                ->where('blogs.0.slug', 'feria-tecnologica-2026')
            );

        // Public index shows only published posts
        $this->get('/blog')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Blog/Index')
                ->has('blogs.data', 1)
                ->where('blogs.data.0.slug', 'feria-tecnologica-2026')
            );

        // Public detail renders rich content
        $this->get('/blog/feria-tecnologica-2026')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Blog/Show')
                ->where('blog.id', $published->id)
                ->where('blog.content', $published->content)
            );

        // Legacy /noticias/{slug} redirects cleanly to /blog/{slug}
        $this->get('/noticias/feria-tecnologica-2026')
            ->assertRedirect('/blog/feria-tecnologica-2026');

        // Draft returns 404
        $this->get('/blog/borrador-interno')->assertNotFound();
    }

    public function test_inertia_requests_receive_redirect_responses_instead_of_plain_json(): void
    {
        $user = User::factory()->create();

        $storeResponse = $this->actingAs($user)
            ->withHeaders([
                'X-Inertia' => 'true',
                'X-Requested-With' => 'XMLHttpRequest',
            ])
            ->post('/admin-blogs/guardar', [
                'title' => 'Prueba Inertia Redirect',
                'content' => '<p>Contenido válido para Inertia.</p>',
                'is_published' => true,
            ]);

        $storeResponse->assertRedirect('/admin-blogs');

        $blog = Blog::where('slug', 'prueba-inertia-redirect')->firstOrFail();

        $updateResponse = $this->actingAs($user)
            ->withHeaders([
                'X-Inertia' => 'true',
                'X-Requested-With' => 'XMLHttpRequest',
            ])
            ->put("/admin-blogs/editar-blog/{$blog->id}", [
                'title' => 'Prueba Inertia Redirect',
                'content' => '<p>Contenido actualizado para Inertia.</p>',
                'is_published' => true,
            ]);

        $updateResponse->assertRedirect('/admin-blogs');
    }
}
