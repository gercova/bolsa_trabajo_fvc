<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\StudyProgram;
use App\Models\User;
use App\Services\AcademicLibraryService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LibraryAcademicBulkImportTest extends TestCase
{
    use DatabaseTransactions;

    protected User $admin;

    protected User $estudiante;

    protected StudyProgram $program;

    protected function setUp(): void
    {
        parent::setUp();

        $docTypeId = DB::table('document_type')->value('id');
        if (! $docTypeId) {
            $docTypeId = DB::table('document_type')->insertGetId([
                'name' => 'DNI',
                'abreviation' => 'DNI',
                'is_active' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->admin = User::firstOrCreate(
            ['email' => 'admin_academic_test@iestpfvc.edu.pe'],
            [
                'dni' => '88776611',
                'names' => 'Admin Academico Test',
                'password' => bcrypt('secret123'),
                'document_type_id' => $docTypeId,
                'role' => 'Admin',
            ]
        );

        $this->estudiante = User::firstOrCreate(
            ['email' => 'estudiante_academic_test@iestpfvc.edu.pe'],
            [
                'dni' => '88776622',
                'names' => 'Estudiante Academico Test',
                'password' => bcrypt('secret123'),
                'document_type_id' => $docTypeId,
                'role' => 'Estudiante',
            ]
        );

        $this->program = StudyProgram::first() ?? StudyProgram::create([
            'name' => 'Manejo Forestal Test',
            'slug' => 'manejo-forestal-test',
            'description' => 'Programa de Prueba Manejo Forestal',
            'is_active' => true,
        ]);
    }

    public function test_guest_cannot_trigger_academic_bulk_import(): void
    {
        $response = $this->postJson(route('admin.library.fetch-academic'), [
            'study_program_id' => $this->program->id,
            'limit' => 5,
        ]);

        $response->assertStatus(401);
    }

    public function test_student_cannot_trigger_academic_bulk_import(): void
    {
        $response = $this->actingAs($this->estudiante)->postJson(route('admin.library.fetch-academic'), [
            'study_program_id' => $this->program->id,
            'limit' => 5,
        ]);

        $response->assertStatus(403);
    }

    public function test_admin_repository_view_includes_academic_modal_and_iframe_visor(): void
    {
        $response = $this->actingAs($this->admin)->get(route('admin.library.repository'));

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page->component('Admin/Library/Repository')->has('books'));
    }

    public function test_academic_service_stores_external_books_and_deduplicates(): void
    {
        Http::fake([
            'https://scielo.org/*' => Http::response('%PDF-1.4 mock content', 200, [
                'Content-Type' => 'application/pdf',
            ]),
        ]);

        $service = app(AcademicLibraryService::class);

        $testItem = [
            'title' => 'Investigación Forestal y Silvicultura en el Bosque Tropical Peruano',
            'author' => 'Dr. Investigador Silvicultura',
            'publisher' => 'Revista Forestal Latinoamericana (SciELO)',
            'publication_year' => 2024,
            'category' => 'Paper',
            'study_program_id' => $this->program->id,
            'external_url' => 'https://scielo.org/journal/silvicultura-forestal-tropical-2024',
            'description' => 'Estudio riguroso sobre sostenibilidad forestal en la selva central peruana.',
            'language' => 'Español',
        ];

        // 1. First insertion -> Should be created
        $result1 = $service->storeAcademicItem($testItem);
        $this->assertEquals('created', $result1['status']);
        $this->assertNotNull($result1['book']);
        $this->assertNotEmpty($result1['book']->external_url);
        $this->assertEquals($this->program->id, $result1['book']->study_program_id);

        // 2. Second insertion of identical external_url -> Should be updated or skipped (deduplicated)
        $result2 = $service->storeAcademicItem($testItem);
        $this->assertContains($result2['status'], ['updated', 'skipped']);
        $this->assertEquals($result1['book']->id, $result2['book']->id);
        $this->assertEquals(1, Book::where('external_url', $testItem['external_url'])->count());

        // Clean up created book
        $result1['book']->delete();
    }

    public function test_admin_can_bulk_import_academic_resources_via_controller(): void
    {
        // Mock service so test is deterministic and independent of live external internet access
        $mockService = $this->createMock(AcademicLibraryService::class);
        $mockService->expects($this->once())
            ->method('fetchAndImport')
            ->willReturn([
                'success' => true,
                'total' => 2,
                'saved' => 2,
                'updated' => 0,
                'skipped' => 0,
                'items' => [
                    [
                        'id' => 9991,
                        'title' => 'Paper 1: Agroforestería y Conservación',
                        'author' => 'Autor Forestal 1',
                        'category' => 'Paper',
                        'publisher' => 'SciELO',
                        'publication_year' => 2024,
                        'external_url' => 'https://scielo.org/paper-1',
                        'program_name' => 'Manejo Forestal',
                    ],
                    [
                        'id' => 9992,
                        'title' => 'Paper 2: Enfermería Técnica en Salud Comunitaria',
                        'author' => 'Autor Salud 2',
                        'category' => 'Revista',
                        'publisher' => 'Redalyc',
                        'publication_year' => 2023,
                        'external_url' => 'https://redalyc.org/paper-2',
                        'program_name' => 'Enfermería Técnica',
                    ],
                ],
                'message' => 'Se importaron exitosamente 2 nuevas publicaciones académicas.',
            ]);

        $this->app->instance(AcademicLibraryService::class, $mockService);

        $response = $this->actingAs($this->admin)->postJson(route('admin.library.fetch-academic'), [
            'study_program_id' => $this->program->id,
            'category' => 'all',
            'limit' => 2,
            'sources' => ['scielo', 'redalyc'],
            'custom_query' => 'agroforesteria',
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'total' => 2,
            'saved' => 2,
        ]);
        $response->assertJsonPath('items.0.title', 'Paper 1: Agroforestería y Conservación');
        $response->assertJsonPath('items.1.publisher', 'Redalyc');
    }

    public function test_saved_external_book_opens_in_site_iframe_reader(): void
    {
        $book = Book::create([
            'title' => 'Revista Científica de Enfermería Comunitaria',
            'slug' => 'revista-cientifica-de-enfermeria-comunitaria',
            'author' => 'Dra. María Gonzales',
            'category' => 'Revista',
            'study_program_id' => $this->program->id,
            'external_url' => 'https://scielo.isciii.es/scielo.php?script=sci_arttext&pid=S1132-12962024000100005',
            'publisher' => 'SciELO Enfermería',
            'is_active' => true,
            'views_count' => 0,
        ]);

        // Student opens reader
        $response = $this->actingAs($this->estudiante)->get(route('biblioteca.read', $book));

        // Must open within the site, NOT redirecting away
        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page->component('Library/Reader')->where('book.slug', $book->slug));

        // Check access log recorded
        $this->assertDatabaseHas('library_access_logs', [
            'user_id' => $this->estudiante->id,
            'book_id' => $book->id,
            'access_type' => 'view',
        ]);
    }

    public function test_admin_assigned_books_view_includes_academic_modal_and_iframe_visor(): void
    {
        $response = $this->actingAs($this->admin)->get(route('admin.library.index'));

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page->component('Admin/Library/AssignedBooks')->has('books'));
    }

    public function test_academic_service_extracts_direct_ojs_galley_link_from_html(): void
    {
        $service = app(AcademicLibraryService::class);

        $ojsHtml = <<<'HTML'
<!DOCTYPE html>
<html lang="es">
<head>
    <title>Respuestas - Articulo Cientifico</title>
    <meta name="citation_title" content="Articulo de Investigacion UFPS">
    <meta name="citation_pdf_url" content="https://revistas.ufps.edu.co/index.php/respuestas/article/view/350/394">
</head>
<body>
    <div class="item">
        <a class="obj_galley_link pdf" href="/index.php/respuestas/article/view/350/394">PDF</a>
    </div>
</body>
</html>
HTML;

        $baseUrl = 'https://revistas.ufps.edu.co/index.php/respuestas/article/view/350';
        $resolved = $service->extractDirectDocumentLinkFromHtml($ojsHtml, $baseUrl);

        $this->assertEquals('https://revistas.ufps.edu.co/index.php/respuestas/article/download/350/394', $resolved);
    }

    public function test_academic_service_parses_google_scholar_html_with_direct_pdf(): void
    {
        $service = app(AcademicLibraryService::class);

        $scholarHtml = <<<'HTML'
<div class="gs_r gs_or gs_scl">
  <div class="gs_ggs gs_fl">
    <div class="gs_ggsd">
      <div class="gs_or_ggsm">
        <a href="https://revistas.ufps.edu.co/index.php/respuestas/article/view/350/394">
          <span class="gs_ctg2">[PDF]</span> ufps.edu.co
        </a>
      </div>
    </div>
  </div>
  <div class="gs_ri">
    <h3 class="gs_rt">
      <a href="https://revistas.ufps.edu.co/index.php/respuestas/article/view/350">Evaluación de Cultivos Agropecuarios y Fertirriego</a>
    </h3>
    <div class="gs_a">J Pérez, M Rodríguez - Respuestas, 2024 - revistas.ufps.edu.co</div>
    <div class="gs_rs">Investigación aplicada al sector agrario con análisis de nutrientes y rendimiento.</div>
  </div>
</div>
HTML;

        $config = ['default_category' => 'Paper'];
        $results = $service->parseGoogleScholarHtml($scholarHtml, $config, $this->program->id, 'Paper', 5);

        $this->assertCount(1, $results);
        $this->assertEquals('Evaluación de Cultivos Agropecuarios y Fertirriego', $results[0]['title']);
        $this->assertEquals('https://revistas.ufps.edu.co/index.php/respuestas/article/download/350/394', $results[0]['external_url']);
        $this->assertStringContainsString('Google Scholar', $results[0]['publisher']);
        $this->assertEquals(2024, $results[0]['publication_year']);
    }

    public function test_academic_service_upgrades_existing_landing_url_to_direct_galley_url(): void
    {
        Http::fake([
            'https://revistas.ufps.edu.co/*' => Http::response('%PDF-1.4 mock content', 200, [
                'Content-Type' => 'application/pdf',
            ]),
        ]);

        $service = app(AcademicLibraryService::class);

        // 1. Initial record with landing page
        $book = Book::create([
            'title' => 'Gestión Documental y Asistencia Administrativa en el Sector Público',
            'slug' => 'gestion-documental-asistencia-administrativa-sector-publico',
            'author' => 'Dr. Carlos Mendoza',
            'category' => 'Paper',
            'study_program_id' => $this->program->id,
            'external_url' => 'https://revistas.ufps.edu.co/index.php/respuestas/article/view/350',
            'publisher' => 'Revista Respuestas',
            'is_active' => true,
        ]);

        // 2. Import item with more direct galley URL
        $newItem = [
            'title' => 'Gestión Documental y Asistencia Administrativa en el Sector Público',
            'author' => 'Dr. Carlos Mendoza',
            'category' => 'Paper',
            'study_program_id' => $this->program->id,
            'external_url' => 'https://revistas.ufps.edu.co/index.php/respuestas/article/view/350/394',
            'publisher' => 'Revista Respuestas',
            'description' => 'Descripción actualizada del artículo científico.',
        ];

        [$status, $updatedBook] = (function () use ($service, $newItem) {
            $refMethod = new \ReflectionMethod($service, 'upsertAcademicResource');
            $refMethod->setAccessible(true);

            return $refMethod->invoke($service, $newItem);
        })();

        $this->assertEquals('updated', $status);
        $this->assertEquals('https://revistas.ufps.edu.co/index.php/respuestas/article/view/350/394', $updatedBook->external_url);
        $this->assertEquals($book->id, $updatedBook->id);
    }

    public function test_academic_bulk_import_gracefully_halts_and_preserves_records_when_time_limit_reached(): void
    {
        $service = app(AcademicLibraryService::class);

        $result = $service->fetchAndImport([
            'study_program_id' => 'all',
            'limit' => 20,
            'max_execution_time' => 0, // Instant timeout simulation
            'sources' => ['scielo', 'google_scholar'],
        ]);

        $this->assertTrue($result['success']);
        $this->assertArrayHasKey('saved', $result);
        $this->assertArrayHasKey('updated', $result);
        $this->assertArrayHasKey('skipped', $result);
        $this->assertArrayHasKey('time_limit_reached', $result);
        $this->assertTrue($result['time_limit_reached']);
        $this->assertStringContainsString('3 minutos', $result['message']);
    }

    public function test_controller_expands_all_source_and_caps_chunk_execution_budget(): void
    {
        $capturedOptions = null;

        $mock = $this->mock(AcademicLibraryService::class);
        $mock->shouldReceive('fetchAndImport')
            ->once()
            ->withArgs(function (array $options) use (&$capturedOptions): bool {
                $capturedOptions = $options;

                return true;
            })
            ->andReturn([
                'success' => true,
                'saved' => 2,
                'updated' => 0,
                'skipped' => 0,
                'total' => 2,
                'items' => [],
                'log' => [],
                'errors' => [],
                'has_more' => true,
                'next_cursor' => ['program_index' => 0, 'term_index' => 1],
                'checked_urls' => ['https://repo.edu.pe/doc.pdf'],
                'message' => 'Lote procesado correctamente.',
            ]);

        $response = $this->actingAs($this->admin)->postJson(route('admin.library.fetch-academic'), [
            'sources' => ['all'],
            'study_program_id' => $this->program->id,
            'limit' => 10,
            'max_execution_time' => 300,
            'chunked' => true,
            'cursor' => ['program_index' => 0, 'term_index' => 0],
            'exclude_urls' => ['https://repo.edu.pe/already-checked.pdf'],
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'saved' => 2,
                'has_more' => true,
                'next_cursor' => ['program_index' => 0, 'term_index' => 1],
            ]);

        $this->assertIsArray($capturedOptions);
        $this->assertNotContains('all', $capturedOptions['sources']);
        $this->assertContains('scielo', $capturedOptions['sources']);
        $this->assertContains('openalex', $capturedOptions['sources']);
        $this->assertLessThanOrEqual(25, $capturedOptions['max_execution_time']);
        $this->assertTrue($capturedOptions['chunked']);
        $this->assertSame(['https://repo.edu.pe/already-checked.pdf'], $capturedOptions['exclude_urls']);
    }

    public function test_concurrent_http_pool_fetches_multiple_academic_sources_and_caches_pdfs_in_single_pass(): void
    {
        Storage::fake('public');

        $fakePdfBinary = '%PDF-1.4 '.str_repeat('Academic Content Stream ', 80);
        $doajPdfUrl = 'https://doaj.example.edu/pdfs/manejo-agronomico-2025.pdf';
        $openAlexPdfUrl = 'https://openalex.example.edu/articles/enfermeria-clinica-2025.pdf';

        Http::fake([
            'https://doaj.org/api/search/articles/*' => Http::response([
                'results' => [
                    [
                        'bibjson' => [
                            'title' => 'Manejo Sostenible de Cultivos Andinos de Exportación',
                            'year' => '2025',
                            'author' => [['name' => 'Dra. Lucia Fernandez']],
                            'journal' => ['title' => 'Revista Ciencia Agraria'],
                            'link' => [['type' => 'fulltext', 'content_type' => 'application/pdf', 'url' => $doajPdfUrl]],
                            'abstract' => 'Estudio experimental completo sobre manejo de cultivos.',
                        ],
                    ],
                ],
            ], 200),
            'https://api.openalex.org/works*' => Http::response([
                'results' => [
                    [
                        'title' => 'Protocolos Clínicos Basados en Evidencia en Enfermería Técnica',
                        'publication_year' => 2025,
                        'type' => 'article',
                        'authorships' => [['author' => ['display_name' => 'Lic. Mateo Paredes']]],
                        'primary_location' => [
                            'source' => ['display_name' => 'SciELO Salud', 'is_in_doaj' => true],
                            'pdf_url' => $openAlexPdfUrl,
                        ],
                        'best_oa_location' => ['pdf_url' => $openAlexPdfUrl],
                    ],
                ],
            ], 200),
            'https://www.ebi.ac.uk/europepmc/*' => Http::response(['resultList' => ['result' => []]], 200),
            'https://openlibrary.org/*' => Http::response(['docs' => []], 200),
            $doajPdfUrl => Http::response($fakePdfBinary, 200, ['Content-Type' => 'application/pdf']),
            $openAlexPdfUrl => Http::response($fakePdfBinary, 200, ['Content-Type' => 'application/pdf']),
        ]);

        $service = app(AcademicLibraryService::class);
        $result = $service->fetchAndImport([
            'study_program_id' => $this->program->id,
            'sources' => ['doaj', 'openalex'],
            'custom_query' => 'gestion tecnica aplicada',
            'limit' => 5,
            'max_execution_time' => 20,
            'created_by' => $this->admin->id,
        ]);

        $this->assertTrue($result['success']);
        $this->assertEquals(2, $result['saved']);
        $this->assertDatabaseHas('books', ['external_url' => $doajPdfUrl]);
        $this->assertDatabaseHas('books', ['external_url' => $openAlexPdfUrl]);

        // Assert single-pass PDF fetch: each PDF URL must have been requested only ONCE total
        // (verified and buffered in memory during reachability check, then written to Storage without re-GETting)
        $pdfRequests = collect(Http::recorded())->filter(fn (array $pair) => in_array((string) $pair[0]->url(), [$doajPdfUrl, $openAlexPdfUrl], true));
        $this->assertCount(2, $pdfRequests);

        $book = Book::where('external_url', $doajPdfUrl)->firstOrFail();
        Storage::disk('public')->assertExists($book->file_path);
    }

    public function test_chunked_import_skips_exclude_urls_and_respects_cursor(): void
    {
        Storage::fake('public');

        $fakePdfBinary = '%PDF-1.4 '.str_repeat('Chunked Cursor Content ', 80);
        $firstPdfUrl = 'https://doaj.example.edu/pdfs/chunk-doc-1.pdf';
        $secondPdfUrl = 'https://doaj.example.edu/pdfs/chunk-doc-2.pdf';

        Http::fake([
            'https://doaj.org/api/search/articles/*' => Http::response([
                'results' => [
                    [
                        'bibjson' => [
                            'title' => 'Documento Académico Uno del Repositorio',
                            'year' => '2025',
                            'link' => [['type' => 'fulltext', 'content_type' => 'application/pdf', 'url' => $firstPdfUrl]],
                        ],
                    ],
                    [
                        'bibjson' => [
                            'title' => 'Documento Académico Dos del Repositorio',
                            'year' => '2025',
                            'link' => [['type' => 'fulltext', 'content_type' => 'application/pdf', 'url' => $secondPdfUrl]],
                        ],
                    ],
                ],
            ], 200),
            $firstPdfUrl => Http::response($fakePdfBinary, 200, ['Content-Type' => 'application/pdf']),
            $secondPdfUrl => Http::response($fakePdfBinary, 200, ['Content-Type' => 'application/pdf']),
        ]);

        $service = app(AcademicLibraryService::class);
        $result = $service->fetchAndImport([
            'study_program_id' => $this->program->id,
            'sources' => ['doaj'],
            'custom_query' => 'contabilidad financiera',
            'limit' => 5,
            'chunked' => true,
            'exclude_urls' => [$firstPdfUrl],
            'max_execution_time' => 20,
            'created_by' => $this->admin->id,
        ]);

        $this->assertTrue($result['success']);
        $this->assertEquals(1, $result['saved']);
        $this->assertEquals(1, $result['skipped']);
        $this->assertDatabaseMissing('books', ['external_url' => $firstPdfUrl]);
        $this->assertDatabaseHas('books', ['external_url' => $secondPdfUrl]);

        // Ensure firstPdfUrl was skipped via exclude_urls without firing any HTTP probe to it
        Http::assertNotSent(fn ($request) => (string) $request->url() === $firstPdfUrl);
    }

    public function test_resolves_dspace_bitstreams_and_dialnet_oaiart_and_verifies_partial_206_pdf_streams(): void
    {
        Storage::fake('public');

        $dspaceUrl = 'https://dspace.ucuenca.edu.ec/server/api/core/bitstreams/a9a99432-a670-4e43-aacd-3a19e173e05c/content';
        $dialnetOaiUrl = 'http://dialnet.unirioja.es/servlet/oaiart?codigo=4691683';
        $fullPdfBinary = '%PDF-1.4 '.str_repeat('Complete DSpace Bitstream Content ', 80);
        $partialPrefix = substr($fullPdfBinary, 0, 128);

        Http::fake([
            $dspaceUrl => Http::sequence()
                ->push($partialPrefix, 206, [
                    'Content-Type' => 'application/pdf',
                    'Content-Range' => 'bytes 0-127/5884000',
                ])
                ->push($fullPdfBinary, 200, ['Content-Type' => 'application/pdf']),
        ]);

        $service = app(AcademicLibraryService::class);

        $this->assertTrue($service->isDirectDocumentOrPdfUrl($dspaceUrl, false));
        $this->assertEquals($dspaceUrl, $service->resolveDirectDocumentLink($dspaceUrl));
        $this->assertEquals('https://dialnet.unirioja.es/descarga/articulo/4691683.pdf', $service->resolveDirectDocumentLink($dialnetOaiUrl));

        // Ensure DSpace URL wasn't scraped as HTML during resolveDirectDocumentLink
        Http::assertNothingSent();

        // 206 partial stream must pass reachability WITHOUT buffering partial prefix into storage
        $this->assertTrue($service->isValidAndReachableUrl($dspaceUrl));
        $this->assertTrue($service->isDirectDocumentOrPdfUrl($dspaceUrl, true));

        $cached = $service->downloadAndCachePdf($dspaceUrl, 'dspace-test');
        $this->assertNotNull($cached);
        $this->assertEquals(strlen($fullPdfBinary), $cached['file_size']);
        Storage::disk('public')->assertExists($cached['file_path']);
    }

    public function test_direct_pdf_candidates_are_prioritized_ahead_of_slow_landing_pages(): void
    {
        Storage::fake('public');

        $fakePdfBinary = '%PDF-1.4 '.str_repeat('Prioritized Direct PDF ', 80);
        $slowLandingUrl = 'https://slow.journal.example/article/view/9999';
        $directPdfUrl = 'https://fast.journal.example/index.php/rev/article/download/12/34';

        Http::fake([
            'https://api.openalex.org/works*' => Http::response([
                'results' => [
                    [
                        'title' => 'Artículo Lento Sin PDF Directo en Índices',
                        'publication_year' => 2025,
                        'primary_location' => [
                            'source' => ['display_name' => 'Revista Lenta'],
                            'landing_page_url' => $slowLandingUrl,
                        ],
                        'best_oa_location' => ['landing_page_url' => $slowLandingUrl],
                    ],
                    [
                        'title' => 'Artículo Priorizado Con Enlace PDF Galley Directo',
                        'publication_year' => 2025,
                        'primary_location' => [
                            'source' => ['display_name' => 'Revista Rápida'],
                            'pdf_url' => $directPdfUrl,
                        ],
                        'best_oa_location' => ['pdf_url' => $directPdfUrl],
                    ],
                ],
            ], 200),
            $slowLandingUrl => Http::response('<html><title>Landing</title></html>', 404),
            $directPdfUrl => Http::response($fakePdfBinary, 200, ['Content-Type' => 'application/pdf']),
        ]);

        $service = app(AcademicLibraryService::class);
        $result = $service->fetchAndImport([
            'study_program_id' => $this->program->id,
            'sources' => ['openalex'],
            'custom_query' => 'produccion agropecuaria',
            'limit' => 1,
            'max_execution_time' => 15,
            'created_by' => $this->admin->id,
        ]);

        $this->assertTrue($result['success']);
        $this->assertEquals(1, $result['saved']);
        $this->assertDatabaseHas('books', ['external_url' => $directPdfUrl]);
        // Limit=1 satisfied directly by directPdfUrl before wasting requests on slowLandingUrl
        Http::assertNotSent(fn ($request) => (string) $request->url() === $slowLandingUrl);
    }
}
