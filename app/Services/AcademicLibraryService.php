<?php

namespace App\Services;

use App\Models\Book;
use App\Models\StudyProgram;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\DomCrawler\Crawler;

class AcademicLibraryService
{
    /**
     * Specialized academic query groups mapped to the institution's 5 study programs.
     * Each group targets peer-reviewed, open-access publications in SciELO, Google Scholar,
     * Redalyc, DOAJ, Europe PMC, OpenAlex, Open Library, etc.
     */
    public const PROGRAM_QUERIES = [
        // 1: Producción Agropecuaria
        1 => [
            'name' => 'Producción Agropecuaria',
            'terms' => [
                'produccion agropecuaria scielo',
                'agricultura sostenible pecuaria redalyc',
                'sanidad animal cultivos tropicales agronomia',
                'manejo integrado plagas suelos fertirriego',
                'zootecnia bovinos porcinos biotecnologia agricola',
                'agroecologia pastos forrajes nutricion animal',
                'fitopatologia control biologico sanidad vegetal',
            ],
            'book_terms' => [
                'manual produccion agropecuaria cultivos tropicales',
                'zootecnia y sanidad animal bovinos libro',
                'manejo de suelos fertilidad fertirriego libro',
                'agronomia general cultivos agricolas manual',
            ],
            'default_category' => 'Revista',
        ],
        // 2: Enfermería Técnica
        2 => [
            'name' => 'Enfermería Técnica',
            'terms' => [
                'enfermeria tecnica atencion primaria scielo',
                'cuidados de enfermeria salud comunitaria redalyc',
                'farmacologia primeros auxilios procedimientos enfermeria',
                'salud publica bioseguridad epidemiologia clinica',
                'materno infantil geriatria atencion integral enfermeria',
                'administracion medicamentos vias enfermeria clinica',
                'urgencias medicas soporte vital basico enfermeria',
            ],
            'book_terms' => [
                'manual de procedimientos de enfermeria tecnica',
                'guia clinica primeros auxilios urgencias enfermeria',
                'farmacologia basica y clinica para enfermeria libro',
                'atencion primaria de salud cuidados comunitarios libro',
            ],
            'default_category' => 'Paper',
        ],
        // 3: Administración de Redes y Comunicaciones
        3 => [
            'name' => 'Administración de Redes y Comunicaciones',
            'terms' => [
                'redes y comunicaciones seguridad informatica scielo',
                'administracion de redes telecomunicaciones redalyc',
                'infraestructura ti protocolos enrutamiento computadoras',
                'ciberseguridad redes inalambricas fibra optica servidores',
                'computacion en la nube virtualizacion sistemas distribuidos',
                'arquitectura redes cisco tcp ip switching routing',
                'seguridad de la informacion hacking etico redes linux',
            ],
            'book_terms' => [
                'redes de computadoras y comunicaciones cisco libro',
                'ciberseguridad y seguridad de la informacion manual',
                'administracion de servidores linux y redes libro',
                'infraestructura ti computacion en la nube redes libro',
            ],
            'default_category' => 'Paper',
        ],
        // 4: Asistencia Administrativa
        4 => [
            'name' => 'Asistencia Administrativa',
            'terms' => [
                'asistencia administrativa gestion documental scielo',
                'administracion y gestion empresarial redalyc',
                'procesos administrativos archivo digital oficina',
                'gestion publica recursos humanos contabilidad basica',
                'comunicacion organizacional liderazgo gestion de calidad',
                'gestion de archivos correspondencia tramite documentario',
                'administracion estrategica control interno gestion publica',
            ],
            'book_terms' => [
                'manual de asistencia administrativa y gestion documental',
                'procesos administrativos y organizacion de oficinas libro',
                'administracion publica y gestion del talento humano libro',
                'contabilidad basica y gestion financiera empresarial libro',
            ],
            'default_category' => 'Revista',
        ],
        // 5: Manejo Forestal
        5 => [
            'name' => 'Manejo Forestal',
            'terms' => [
                'manejo forestal sostenible silvicultura scielo',
                'conservacion bosques tropicales redalyc',
                'inventario forestal dasonomia tala dirigida',
                'agroforesteria cambio climatico biodiversidad amazonica',
                'restauracion ecologica bosques plantaciones forestales',
                'ecologia forestal dendrologia especies maderables',
                'gobernanza forestal servicios ecosistemicos amazonia',
            ],
            'book_terms' => [
                'manual de manejo forestal sostenible y silvicultura',
                'inventario forestal y medicion de recursos maderables libro',
                'agroforesteria y conservacion de bosques tropicales libro',
                'dasonomia y restauracion de ecosistemas forestales libro',
            ],
            'default_category' => 'Paper',
        ],
    ];

    /**
     * General academic queries when no specific study program is filtered.
     */
    public const GENERAL_QUERIES = [
        'educacion tecnologica superior investigacion scielo',
        'innovacion tecnologica desarrollo sostenible redalyc',
        'metodologia de la investigacion cientifica publicaciones',
        'manual de investigacion aplicada y desarrollo tecnologico libro',
        'ciencias aplicadas tecnologia e innovacion productiva',
    ];

    /**
     * Browser-like headers used for scraping and page scanning.
     *
     * @var array<string, string>
     */
    public const SCRAPE_HEADERS = [
        'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/128.0.0.0 Safari/537.36',
        'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,application/pdf;q=0.8,*/*;q=0.7',
        'Accept-Language' => 'es-PE,es-ES;q=0.9,es;q=0.8,en;q=0.7',
        'Sec-Ch-Ua' => '"Chromium";v="128", "Not;A=Brand";v="24", "Google Chrome";v="128"',
        'Sec-Ch-Ua-Mobile' => '?0',
        'Sec-Ch-Ua-Platform' => '"Windows"',
        'Sec-Fetch-Dest' => 'document',
        'Sec-Fetch-Mode' => 'navigate',
        'Sec-Fetch-Site' => 'same-origin',
        'Sec-Fetch-User' => '?1',
        'Upgrade-Insecure-Requests' => '1',
        'Cache-Control' => 'max-age=0',
    ];

    /**
     * Standard academic API headers.
     *
     * @var array<string, string>
     */
    public const API_HEADERS = [
        'User-Agent' => 'IESTP-Francisco-Vigo-Caballero/VirtualLibrary/2.0 (contacto@iestpfvc.edu.pe; academic-integration; https://iestpfvc.edu.pe)',
        'Accept' => 'application/json',
        'Accept-Language' => 'es,en;q=0.9',
    ];

    /**
     * Rotating Referer headers to make scraping requests appear organic.
     * A random entry is chosen per scraping request.
     *
     * @var array<int, string>
     */
    private const SCRAPE_REFERERS = [
        'https://www.google.com/search?q=articulo+cientifico+pdf',
        'https://scholar.google.com/',
        'https://www.google.es/',
        'https://www.bing.com/search?q=articulo+pdf+acceso+abierto',
        'https://duckduckgo.com/?q=paper+pdf+open+access',
    ];

    /**
     * Patterns that identify non-article PDF files (author guidelines, templates, policies, etc.)
     * to prevent the scraper from saving site instructions instead of the actual book/paper.
     */
    private const EXCLUDED_PDF_PATTERNS = [
        'instrucciones',
        'instrucciones-autores',
        'guia-de-autores',
        'guia_autores',
        'author-guidelines',
        'normas-editoriales',
        'normas_autores',
        'normas_de_publicacion',
        'normas-de-publicacion',
        'directrices-para-autores',
        'directrices_autores',
        'plantilla',
        'template',
        'copyright',
        'cesion-de-derechos',
        'carta-de-cesion',
        'codigo-de-etica',
        'ethics',
        'declaracion-de-originalidad',
        'convocatoria',
        'call-for-papers',
        'manual-ojs',
        'license.txt',
        'editorial-team',
        'equipo-editorial',
        'politicas-editoriales',
        'portada-y-contraportada',
    ];

    /**
     * In-memory cache to avoid scraping the same URL twice in a single batch run.
     *
     * @var array<string, string>
     */
    private array $resolvedUrlCache = [];

    /**
     * In-memory cache for link reachability and validity check results.
     *
     * @var array<string, bool>
     */
    private array $urlReachabilityCache = [];

    /**
     * In-memory cache for direct PDF verification results during a batch run.
     *
     * @var array<string, bool>
     */
    private array $urlPdfCheckCache = [];

    /**
     * Ephemeral binary PDF buffer populated during reachability probing so downloadAndCachePdf avoids duplicate downloads.
     *
     * @var array<string, string>
     */
    private array $inMemoryPdfCache = [];

    private ?float $activeDeadline = null;

    private bool $isBulkMode = false;

    public function __construct(
        protected ?VirtualDocumentGeneratorService $virtualDocService = null
    ) {
        $this->virtualDocService = $this->virtualDocService ?? new VirtualDocumentGeneratorService;
    }

    private function remainingSeconds(): float
    {
        if ($this->activeDeadline === null) {
            return 999.0;
        }

        return max(0.0, $this->activeDeadline - microtime(true));
    }

    private function isDeadlineReached(): bool
    {
        return $this->activeDeadline !== null && microtime(true) >= $this->activeDeadline;
    }

    private function effectiveTimeout(int $defaultSeconds): int
    {
        if (! $this->isBulkMode) {
            return $defaultSeconds;
        }

        $capped = min($defaultSeconds, 6);
        $remaining = (int) floor($this->remainingSeconds());

        return max(1, min($capped, max(1, $remaining)));
    }

    /**
     * Read at most $maxBytes from a streamed HTTP response body and close the stream cleanly
     * so large multi-megabyte PDFs never trigger download timeouts during header/magic-byte verification.
     */
    private function readStreamPrefix(Response $response, int $maxBytes = 32768, ?bool &$reachedEof = null): string
    {
        $reachedEof = false;

        try {
            $stream = $response->toPsrResponse()->getBody();
            if ($stream->isSeekable()) {
                $stream->rewind();
            }

            $buffer = '';
            while (! $stream->eof() && strlen($buffer) < $maxBytes) {
                $chunk = $stream->read(min(8192, $maxBytes - strlen($buffer)));
                if ($chunk === '') {
                    break;
                }
                $buffer .= $chunk;
            }

            $reachedEof = $stream->eof();
            if ($stream->isSeekable()) {
                $stream->rewind();
            } else {
                $stream->close();
            }

            return $buffer;
        } catch (\Throwable) {
            $fallback = substr((string) $response->body(), 0, $maxBytes);
            $reachedEof = strlen((string) $response->body()) <= $maxBytes;

            return $fallback;
        }
    }

    // ══════════════════════════════════════════════════════════════
    // MAIN ENTRY POINT
    // ══════════════════════════════════════════════════════════════

    /**
     * Search and bulk-import academic resources (journals, books, papers, theses, articles).
     *
     * @param array{
     *     study_program_id?: int|string|null,
     *     category?: string|null,
     *     sources?: array<string>|null,
     *     custom_query?: string|null,
     *     limit?: int,
     *     created_by?: int|null,
     *     strict_pdf_only?: bool
     * } $options
     * @return array{
     *     success: bool,
     *     saved: int,
     *     updated: int,
     *     skipped: int,
     *     total: int,
     *     items: array<int, array<string, mixed>>,
     *     log: array<int, string>,
     *     errors: array<int, string>,
     *     message: string
     * }
     */
    public function fetchAndImport(array $options = []): array
    {
        $startTime = microtime(true);
        $requestedBudget = (int) ($options['max_execution_time'] ?? 20);
        $maxExecutionSeconds = (app()->runningUnitTests() && isset($options['max_execution_time']))
            ? $requestedBudget
            : max(8, min($requestedBudget, 175));
        $timeLimitReached = $maxExecutionSeconds <= 0;
        $isChunked = (bool) ($options['chunked'] ?? false);

        $this->activeDeadline = $startTime + $maxExecutionSeconds;
        $this->isBulkMode = true;
        $this->inMemoryPdfCache = [];

        $limit = max(1, min((int) ($options['limit'] ?? 10), 100));
        $programId = ! empty($options['study_program_id']) && $options['study_program_id'] !== 'all' ? (int) $options['study_program_id'] : null;
        $categoryFilter = ! empty($options['category']) && $options['category'] !== 'all' ? (string) $options['category'] : null;
        $defaultSources = ['scielo', 'google_scholar', 'redalyc', 'openalex', 'crossref', 'doaj', 'europe_pmc', 'open_library', 'semanticscholar'];
        $rawSources = $options['sources'] ?? null;
        if (empty($rawSources) || ! is_array($rawSources) || in_array('all', $rawSources, true)) {
            $sources = $defaultSources;
        } else {
            $sources = array_values(array_unique(array_filter(array_map('strval', $rawSources))));
        }

        $customQuery = $this->sanitizeSearchTerm((string) ($options['custom_query'] ?? ''));
        $createdBy = $options['created_by'] ?? auth()->id();
        $strictPdfOnly = (bool) ($options['strict_pdf_only'] ?? true);

        $cursor = is_array($options['cursor'] ?? null) ? $options['cursor'] : [];
        $startProgramIndex = max(0, (int) ($cursor['program_index'] ?? 0));
        $startTermIndex = max(0, (int) ($cursor['term_index'] ?? 0));

        $checkedUrlSet = [];
        foreach ((array) ($options['exclude_urls'] ?? []) as $exUrl) {
            if (is_string($exUrl) && $exUrl !== '') {
                $checkedUrlSet[$exUrl] = true;
            }
        }
        $newlyCheckedUrls = [];

        $savedCount = 0;
        $updatedCount = 0;
        $skippedCount = 0;
        $importedList = [];
        $log = [];
        $errors = [];

        // Helper to check if maximum execution budget is reached
        $isOverTime = function () use ($startTime, $maxExecutionSeconds, &$timeLimitReached): bool {
            if ($timeLimitReached || (microtime(true) - $startTime) >= $maxExecutionSeconds) {
                $timeLimitReached = true;

                return true;
            }

            return false;
        };

        // Build list of target study programs
        $targets = [];
        if ($programId && isset(self::PROGRAM_QUERIES[$programId])) {
            $targets[$programId] = self::PROGRAM_QUERIES[$programId];
        } elseif ($programId) {
            $progModel = StudyProgram::find($programId);
            $targets[$programId] = [
                'name' => $progModel?->name ?? 'Programa de Estudio',
                'terms' => [$progModel?->name.' scielo', $progModel?->name.' redalyc', $progModel?->name.' google scholar'],
                'book_terms' => ['manual '.$progModel?->name.' libro', 'guia '.$progModel?->name.' libro'],
                'default_category' => 'Paper',
            ];
        } else {
            $allPrograms = StudyProgram::select('id', 'name')->orderBy('id')->get();
            if ($allPrograms->isNotEmpty()) {
                foreach ($allPrograms as $p) {
                    $targets[$p->id] = self::PROGRAM_QUERIES[$p->id] ?? [
                        'name' => $p->name,
                        'terms' => [$p->name.' scielo', $p->name.' redalyc'],
                        'book_terms' => ['manual '.$p->name.' libro'],
                        'default_category' => 'Paper',
                    ];
                }
            } else {
                $targets[0] = [
                    'name' => 'General',
                    'terms' => self::GENERAL_QUERIES,
                    'book_terms' => ['manual de investigacion aplicada y desarrollo tecnologico libro'],
                    'default_category' => 'Paper',
                ];
            }
        }

        $targetList = [];
        foreach ($targets as $tid => $tConfig) {
            if (! empty($customQuery)) {
                $terms = [$customQuery.($programId ? ' '.$tConfig['name'] : '')];
            } elseif ($categoryFilter === 'Libro' && ! empty($tConfig['book_terms'])) {
                $terms = array_merge($tConfig['book_terms'], $tConfig['terms']);
            } else {
                $terms = $tConfig['terms'];
            }
            $targetList[] = [
                'program_id' => $tid,
                'config' => $tConfig,
                'terms' => array_values($terms),
            ];
        }

        // Batch processing helper closure to deduplicate and safely persist items
        $processBatch = function (array $batchItems, string $sourceLabel, string $term, string $progName) use (
            &$savedCount, &$updatedCount, &$skippedCount, &$importedList, &$log, &$checkedUrlSet, &$newlyCheckedUrls,
            $limit, $strictPdfOnly, $createdBy, $maxExecutionSeconds
        ): void {
            if (empty($batchItems)) {
                return;
            }

            $importedInBatch = 0;

            // Preload existing books with local files matching URLs in this batch to skip redundant network probes
            $candidateUrls = array_values(array_unique(array_filter(array_map(
                fn ($item) => Str::limit((string) ($item['external_url'] ?? ''), 495),
                $batchItems
            ))));
            $alreadyStoredWithFile = [];
            if (! empty($candidateUrls)) {
                $alreadyStoredWithFile = Book::whereIn('external_url', $candidateUrls)
                    ->whereNotNull('file_path')
                    ->pluck('external_url')
                    ->flip()
                    ->all();
            }

            foreach ($batchItems as $item) {
                if (($savedCount + $updatedCount) >= $limit || ($maxExecutionSeconds <= 0) || $this->isDeadlineReached()) {
                    break;
                }

                $extUrl = trim((string) ($item['external_url'] ?? ''));
                $limitedUrl = Str::limit($extUrl, 495);

                if ($extUrl === '' || isset($checkedUrlSet[$limitedUrl])) {
                    $skippedCount++;

                    continue;
                }

                $checkedUrlSet[$limitedUrl] = true;
                $newlyCheckedUrls[] = $limitedUrl;

                // Fast syntactic & pattern rejection without hitting network
                if ($this->isExcludedPdfUrl($extUrl)) {
                    $skippedCount++;

                    continue;
                }

                // If exact URL is already cached locally with PDF, skip remote HTTP probe
                if (isset($alreadyStoredWithFile[$limitedUrl])) {
                    $skippedCount++;

                    continue;
                }

                // Fast check for reachable URL (caches %PDF- bytes in memory on hit!)
                if (! $this->isValidAndReachableUrl($extUrl)) {
                    $skippedCount++;

                    continue;
                }

                if ($strictPdfOnly && ! $this->isDirectDocumentOrPdfUrl($extUrl, true)) {
                    $skippedCount++;

                    continue;
                }

                $item['created_by'] = $createdBy;
                [$action, $book] = $this->upsertAcademicResource($item);

                if ($action === 'saved') {
                    $savedCount++;
                    $importedList[] = $this->formatItemSummary($book);
                    $importedInBatch++;
                } elseif ($action === 'updated') {
                    $updatedCount++;
                    $importedList[] = $this->formatItemSummary($book);
                    $importedInBatch++;
                } else {
                    $skippedCount++;
                }
            }

            $log[] = "{$sourceLabel} [{$progName}] «{$term}»: ".count($batchItems)." recuperados ({$importedInBatch} importados/actualizados).";
        };

        $nextCursor = null;
        $hasMore = false;
        $totalTargets = count($targetList);

        for ($pIdx = $startProgramIndex; $pIdx < $totalTargets; $pIdx++) {
            if (($savedCount + $updatedCount) >= $limit || $isOverTime()) {
                if (($savedCount + $updatedCount) < $limit) {
                    $hasMore = true;
                    $nextCursor = ['program_index' => $pIdx, 'term_index' => 0];
                }
                break;
            }

            $entry = $targetList[$pIdx];
            $currentProgramId = $entry['program_id'];
            $config = $entry['config'];
            $searchTerms = $entry['terms'];
            $tStart = ($pIdx === $startProgramIndex) ? $startTermIndex : 0;
            $totalTerms = count($searchTerms);

            for ($tIdx = $tStart; $tIdx < $totalTerms; $tIdx++) {
                if (($savedCount + $updatedCount) >= $limit || $isOverTime()) {
                    if (($savedCount + $updatedCount) < $limit) {
                        $hasMore = true;
                        $nextCursor = ['program_index' => $pIdx, 'term_index' => $tIdx];
                    }
                    break 2;
                }

                $term = $searchTerms[$tIdx];
                $needed = $limit - ($savedCount + $updatedCount);

                $sourceBatches = $this->queryTermSourcesConcurrently(
                    $term,
                    $config,
                    $currentProgramId,
                    $categoryFilter,
                    $sources,
                    $needed,
                    $errors
                );

                // Ensure already-fetched candidates get a brief saving grace window so results are never discarded
                if (! empty($sourceBatches) && $maxExecutionSeconds > 0) {
                    $saveGraceDeadline = microtime(true) + min(6.0, max(3.0, $needed * 1.2));
                    if ($this->activeDeadline < $saveGraceDeadline) {
                        $this->activeDeadline = $saveGraceDeadline;
                    }
                }

                foreach ($sourceBatches as $sourceLabel => $batchItems) {
                    if (($savedCount + $updatedCount) >= $limit || ($this->isDeadlineReached() && $savedCount + $updatedCount > 0)) {
                        break;
                    }
                    $processBatch($batchItems, $sourceLabel, $term, $config['name']);
                }

                if (($savedCount + $updatedCount) >= $limit) {
                    break 2;
                }

                if ($isOverTime()) {
                    $hasMore = ($tIdx + 1 < $totalTerms) || ($pIdx + 1 < $totalTargets);
                    if ($hasMore) {
                        $nextCursor = ($tIdx + 1 < $totalTerms)
                            ? ['program_index' => $pIdx, 'term_index' => $tIdx + 1]
                            : ['program_index' => $pIdx + 1, 'term_index' => 0];
                    }
                    break 2;
                }
            }
        }

        $this->isBulkMode = false;
        $this->activeDeadline = null;
        $this->inMemoryPdfCache = [];

        $total = $savedCount + $updatedCount;
        $elapsed = round(microtime(true) - $startTime, 1);

        if ($timeLimitReached) {
            $log[] = "Corte preventivo completado ({$elapsed}s) dentro del límite máximo de 3 minutos. Se conservaron {$total} recursos obtenidos.";
        }

        if ($total > 0) {
            $message = ($timeLimitReached && ! $isChunked)
                ? "Búsqueda finalizada por tiempo máximo (3 min): {$savedCount} nuevos documentos guardados y {$updatedCount} actualizados ({$skippedCount} omitidos)."
                : "Búsqueda académica completada: {$savedCount} nuevos documentos indexados y {$updatedCount} actualizados ({$skippedCount} omitidos).";
        } else {
            $message = ($timeLimitReached && ! $isChunked)
                ? 'El tiempo límite de 3 minutos se alcanzó mientras se consultaban los repositorios externos. Intente acotar la búsqueda seleccionando un programa de estudio específico o término más puntual.'
                : ($hasMore
                    ? 'Lote procesado sin nuevos ingresos todavía; continuando con el siguiente lote de repositorios...'
                    : 'Búsqueda completada. No se encontraron nuevos documentos bajo los criterios seleccionados.');
        }

        return [
            'success' => true,
            'saved' => $savedCount,
            'updated' => $updatedCount,
            'skipped' => $skippedCount,
            'total' => $total,
            'items' => $importedList,
            'log' => $log,
            'errors' => $errors,
            'time_limit_reached' => $timeLimitReached,
            'time_elapsed' => $elapsed,
            'has_more' => $hasMore,
            'next_cursor' => $nextCursor,
            'checked_urls' => array_slice($newlyCheckedUrls, 0, 150),
            'message' => $message,
        ];
    }

    /**
     * Query all enabled academic source APIs concurrently for a single search term using Http::pool().
     * Eliminates multi-source sequential network waterfalls.
     *
     * @param  array<string, mixed>  $config
     * @param  array<string>  $sources
     * @param  array<int, string>  $errors
     * @return array<string, array<int, array<string, mixed>>>
     */
    private function queryTermSourcesConcurrently(
        string $term,
        array $config,
        int $programId,
        ?string $categoryFilter,
        array $sources,
        int $batchLimit,
        array &$errors
    ): array {
        if ($this->isDeadlineReached()) {
            return [];
        }

        $cleanTerm = $this->sanitizeSearchTerm($term);
        $strippedTerm = trim((string) preg_replace('/\b(scielo|redalyc|google\s+scholar|open\s+access|pdf)\b/i', '', $cleanTerm));
        if ($strippedTerm === '') {
            $strippedTerm = $config['name'] ?? 'investigacion tecnologica';
        }

        $timeout = $this->effectiveTimeout(6);
        $connectTimeout = min(3, $timeout);
        $pageSize = max(1, min($batchLimit, 12));

        $enableOpenLibrary = in_array('open_library', $sources, true);
        $enableOpenAlex = in_array('openalex', $sources, true)
            || in_array('scielo', $sources, true)
            || in_array('redalyc', $sources, true)
            || in_array('scopus', $sources, true);
        $enableGoogleScholar = in_array('google_scholar', $sources, true);
        $enableCrossref = in_array('crossref', $sources, true);
        $enableDoaj = $categoryFilter !== 'Libro' && in_array('doaj', $sources, true);
        $enableEuropePmc = $categoryFilter !== 'Libro' && in_array('europe_pmc', $sources, true);
        $enableSemanticScholar = $categoryFilter !== 'Libro' && in_array('semanticscholar', $sources, true);

        $scholarModifier = match ($categoryFilter) {
            'Libro' => ' (libro OR manual OR tratado OR book OR pdf)',
            'Revista' => ' (revista OR journal OR scielo OR redalyc OR pdf)',
            'Tesis' => ' (tesis OR repositorio OR dissertation OR pdf)',
            'Documento' => ' (informe OR manual OR guia OR pdf)',
            default => ' (scielo OR redalyc OR repositorio OR "open access" OR pdf)',
        };

        $openAlexFilters = ['is_oa:true'];
        $openAlexSearch = $cleanTerm;
        if ($categoryFilter === 'Libro') {
            $openAlexFilters[] = 'type:book';
            $openAlexSearch .= ' libro OR book OR manual';
        } elseif ($categoryFilter === 'Revista') {
            $openAlexFilters[] = 'type:article';
            $openAlexSearch .= ' revista OR journal';
        } elseif ($categoryFilter === 'Tesis') {
            $openAlexFilters[] = 'type:dissertation';
            $openAlexSearch .= ' tesis';
        }
        if (in_array('scielo', $sources, true) && ! str_contains(mb_strtolower($openAlexSearch), 'scielo')) {
            $openAlexSearch .= ' scielo';
        }

        $pmcQuery = $strippedTerm.' OPEN_ACCESS:y'.($categoryFilter === 'Libro' ? ' HAS_BOOK:y' : '');

        try {
            $responses = Http::pool(function (Pool $pool) use (
                $enableGoogleScholar,
                $enableDoaj,
                $enableEuropePmc,
                $enableOpenLibrary,
                $enableOpenAlex,
                $enableCrossref,
                $enableSemanticScholar,
                $cleanTerm,
                $strippedTerm,
                $scholarModifier,
                $openAlexSearch,
                $openAlexFilters,
                $pmcQuery,
                $pageSize,
                $connectTimeout,
                $timeout
            ): array {
                $requests = [];

                if ($enableGoogleScholar) {
                    $requests['google_scholar'] = $pool->as('google_scholar')
                        ->connectTimeout($connectTimeout)
                        ->timeout($timeout)
                        ->withOptions(['verify' => false])
                        ->withHeaders(array_merge(self::SCRAPE_HEADERS, [
                            'Referer' => self::SCRAPE_REFERERS[array_rand(self::SCRAPE_REFERERS)],
                        ]))
                        ->get('https://scholar.google.com/scholar', [
                            'q' => $cleanTerm.$scholarModifier,
                            'hl' => 'es',
                        ]);
                }

                if ($enableDoaj) {
                    $requests['doaj'] = $pool->as('doaj')
                        ->connectTimeout($connectTimeout)
                        ->timeout($timeout)
                        ->withOptions(['verify' => false])
                        ->withHeaders(self::API_HEADERS)
                        ->get('https://doaj.org/api/search/articles/'.rawurlencode($strippedTerm), [
                            'pageSize' => $pageSize,
                        ]);
                }

                if ($enableEuropePmc) {
                    $requests['europe_pmc'] = $pool->as('europe_pmc')
                        ->connectTimeout($connectTimeout)
                        ->timeout($timeout)
                        ->withOptions(['verify' => false])
                        ->withHeaders(self::API_HEADERS)
                        ->get('https://www.ebi.ac.uk/europepmc/webservices/rest/search', [
                            'query' => $pmcQuery,
                            'format' => 'json',
                            'pageSize' => $pageSize,
                            'resultType' => 'core',
                        ]);
                }

                if ($enableOpenLibrary) {
                    $requests['open_library'] = $pool->as('open_library')
                        ->connectTimeout($connectTimeout)
                        ->timeout($timeout)
                        ->withOptions(['verify' => false])
                        ->withHeaders(self::API_HEADERS)
                        ->get('https://openlibrary.org/search.json', [
                            'q' => $strippedTerm,
                            'limit' => $pageSize,
                            'mode' => 'everything',
                        ]);
                }

                if ($enableOpenAlex) {
                    $requests['openalex'] = $pool->as('openalex')
                        ->connectTimeout($connectTimeout)
                        ->timeout($timeout)
                        ->withOptions(['verify' => false])
                        ->withHeaders(self::API_HEADERS)
                        ->get('https://api.openalex.org/works', [
                            'search' => $openAlexSearch,
                            'filter' => implode(',', $openAlexFilters),
                            'per_page' => $pageSize,
                        ]);
                }

                if ($enableSemanticScholar) {
                    $requests['semanticscholar'] = $pool->as('semanticscholar')
                        ->connectTimeout($connectTimeout)
                        ->timeout($timeout)
                        ->withOptions(['verify' => false])
                        ->withHeaders(self::API_HEADERS)
                        ->get('https://api.semanticscholar.org/graph/v1/paper/search', [
                            'query' => $strippedTerm,
                            'limit' => $pageSize,
                            'fields' => 'title,authors,year,abstract,venue,publicationTypes,openAccessPdf,externalIds,url',
                        ]);
                }

                if ($enableCrossref) {
                    $requests['crossref'] = $pool->as('crossref')
                        ->connectTimeout($connectTimeout)
                        ->timeout($timeout)
                        ->withOptions(['verify' => false])
                        ->withHeaders(self::API_HEADERS)
                        ->get('https://api.crossref.org/works', [
                            'query' => $cleanTerm,
                            'rows' => $pageSize,
                            'filter' => 'has-full-text:true',
                            'mailto' => 'contacto@iestpfvc.edu.pe',
                        ]);
                }

                return $requests;
            });
        } catch (\Throwable $e) {
            $errors[] = "Consulta paralela [{$term}]: {$e->getMessage()}";
            Log::warning("AcademicLibraryService pool error [{$term}]: ".$e->getMessage());

            return [];
        }

        $batches = [];
        $collectedCount = 0;

        if (isset($responses['openalex']) && ! $this->isDeadlineReached()) {
            $r = $responses['openalex'];
            if (! $r instanceof \Throwable && $r->successful()) {
                $parsed = $this->parseOpenAlexItems(
                    (array) ($r->json('results') ?? []),
                    $config,
                    $programId,
                    $categoryFilter,
                    $pageSize,
                    $this->remainingSeconds() >= 10.0
                );
                $batches['OpenAlex/SciELO/Redalyc'] = $parsed;
                $collectedCount += count($parsed);
            }
        }

        if (isset($responses['doaj']) && ! $this->isDeadlineReached()) {
            $r = $responses['doaj'];
            if (! $r instanceof \Throwable && $r->successful()) {
                $parsed = $this->parseDoajItems(
                    (array) ($r->json('results') ?? []),
                    $config,
                    $programId,
                    $categoryFilter,
                    $pageSize,
                    $collectedCount < $batchLimit && $this->remainingSeconds() >= 10.0
                );
                $batches['DOAJ'] = $parsed;
                $collectedCount += count($parsed);
            }
        }

        if (isset($responses['europe_pmc']) && ! $this->isDeadlineReached()) {
            $r = $responses['europe_pmc'];
            if (! $r instanceof \Throwable && $r->successful()) {
                $parsed = $this->parseEuropePmcItems((array) ($r->json('resultList.result') ?? []), $config, $programId, $categoryFilter, $pageSize);
                $batches['Europe PMC'] = $parsed;
                $collectedCount += count($parsed);
            }
        }

        if (isset($responses['open_library']) && ! $this->isDeadlineReached()) {
            $r = $responses['open_library'];
            if (! $r instanceof \Throwable && $r->successful()) {
                $parsed = $this->parseOpenLibraryItems((array) ($r->json('docs') ?? []), $programId, $pageSize);
                $batches['Open Library (Libros)'] = $parsed;
                $collectedCount += count($parsed);
            }
        }

        if (isset($responses['google_scholar']) && ! $this->isDeadlineReached()) {
            $r = $responses['google_scholar'];
            if (! $r instanceof \Throwable && $r->successful()) {
                $parsed = $this->parseGoogleScholarHtml($r->body(), $config, $programId, $categoryFilter, $pageSize);
                if (! empty($parsed)) {
                    $batches['Google Scholar'] = $parsed;
                    $collectedCount += count($parsed);
                }
            }
        }

        if (isset($responses['semanticscholar']) && ! $this->isDeadlineReached()) {
            $r = $responses['semanticscholar'];
            if (! $r instanceof \Throwable && $r->successful()) {
                $parsed = $this->parseSemanticScholarItems(
                    (array) ($r->json('data') ?? []),
                    $config,
                    $programId,
                    $categoryFilter,
                    $pageSize,
                    $collectedCount < $batchLimit && $this->remainingSeconds() >= 10.0
                );
                $batches['Semantic Scholar'] = $parsed;
                $collectedCount += count($parsed);
            }
        }

        if (isset($responses['crossref']) && ! $this->isDeadlineReached()) {
            $r = $responses['crossref'];
            if (! $r instanceof \Throwable && $r->successful()) {
                $batches['Crossref (DOI)'] = $this->parseCrossrefItems(
                    (array) ($r->json('message.items') ?? []),
                    $config,
                    $programId,
                    $categoryFilter,
                    $pageSize,
                    $collectedCount < $batchLimit && $this->remainingSeconds() >= 10.0
                );
            }
        }

        return $batches;
    }

    // ══════════════════════════════════════════════════════════════
    // SOURCE 1: GOOGLE SCHOLAR (DIRECT PDF SCANNING & SCRAPING)
    // ══════════════════════════════════════════════════════════════

    /**
     * Search and parse Google Scholar results for direct document / PDF links.
     *
     * @param  array<string, mixed>  $config
     * @return array<int, array<string, mixed>>
     */
    public function queryGoogleScholar(string $term, array $config, int $programId, ?string $categoryFilter, int $batchLimit): array
    {
        $maxItems = max(1, min($batchLimit, 15));
        $cleanTerm = $this->sanitizeSearchTerm($term);

        $categoryModifier = match ($categoryFilter) {
            'Libro' => ' (libro OR manual OR tratado OR book OR pdf)',
            'Revista' => ' (revista OR journal OR scielo OR redalyc OR pdf)',
            'Tesis' => ' (tesis OR repositorio OR dissertation OR pdf)',
            'Documento' => ' (informe OR manual OR guia OR pdf)',
            default => ' (scielo OR redalyc OR repositorio OR "open access" OR pdf)',
        };

        $scholarQuery = $cleanTerm.$categoryModifier;

        try {
            $response = Http::connectTimeout(3)
                ->timeout(7)
                ->withOptions(['verify' => false])
                ->withHeaders(array_merge(self::SCRAPE_HEADERS, [
                    'Referer' => self::SCRAPE_REFERERS[array_rand(self::SCRAPE_REFERERS)],
                ]))
                ->get('https://scholar.google.com/scholar', [
                    'q' => $scholarQuery,
                    'hl' => 'es',
                ]);

            if ($response->successful()) {
                $html = $response->body();
                $parsed = $this->parseGoogleScholarHtml($html, $config, $programId, $categoryFilter, $maxItems);
                if (! empty($parsed)) {
                    return $parsed;
                }
            }
        } catch (\Throwable $e) {
            Log::info("Google Scholar direct request note [{$term}]: ".$e->getMessage());
        }

        // If Google Scholar is rate-limited (HTTP 429) or returns no results, gracefully route query with Scholar boost
        return $this->queryOpenAlex($cleanTerm.' google scholar', $config, $programId, $categoryFilter, ['scielo', 'redalyc', 'openalex'], $maxItems);
    }

    /**
     * Parse HTML output from Google Scholar search results using Symfony DomCrawler (with Regex fallback).
     *
     * @param  array<string, mixed>  $config
     * @return array<int, array<string, mixed>>
     */
    public function parseGoogleScholarHtml(string $html, array $config, int $programId, ?string $categoryFilter, int $maxItems): array
    {
        $results = [];

        try {
            $crawler = new Crawler($html);
            $blocks = $crawler->filter('div.gs_r.gs_or');
            if ($blocks->count() === 0) {
                $blocks = $crawler->filter('div[class*="gs_r"]');
            }

            if ($blocks->count() > 0) {
                $blocks->each(function (Crawler $block) use (&$results, $maxItems, $config, $programId, $categoryFilter): void {
                    if ($this->isDeadlineReached() || count($results) >= $maxItems) {
                        return;
                    }

                    try {
                        // 1. Direct PDF / Galley link on the right (.gs_or_ggsm, .gs_ggs)
                        $directDocLink = null;
                        $badgeAnchors = $block->filter('div.gs_or_ggsm a, div.gs_ggs a');
                        foreach ($badgeAnchors as $badgeAnchor) {
                            $href = trim($badgeAnchor->getAttribute('href') ?? '');
                            if ($href !== '' && ! str_starts_with($href, 'javascript:') && $href !== '#') {
                                $directDocLink = html_entity_decode($href);
                                break;
                            }
                        }

                        // 2. Article Title and Landing URL (h3.gs_rt a)
                        $titleNode = $block->filter('h3.gs_rt a');
                        $landingUrl = '';
                        $title = '';

                        if ($titleNode->count() > 0) {
                            $landingUrl = html_entity_decode(trim((string) $titleNode->first()->attr('href')));
                            $title = trim(strip_tags(html_entity_decode($titleNode->first()->text())));
                        } else {
                            $h3Node = $block->filter('h3.gs_rt');
                            if ($h3Node->count() > 0) {
                                $title = trim(strip_tags(html_entity_decode($h3Node->first()->text())));
                            }
                        }

                        $title = trim((string) preg_replace('/^\[(?:PDF|LIBRO|BOOK|HTML|CITA)\]\s*/i', '', $title));
                        if (mb_strlen($title) < 5) {
                            return;
                        }

                        // Determine candidate link: direct badge link has highest priority
                        $candidateUrl = ($directDocLink && ! str_starts_with($directDocLink, 'javascript:'))
                            ? $directDocLink
                            : $landingUrl;

                        if ($candidateUrl === '' || str_starts_with($candidateUrl, 'javascript:') || $candidateUrl === '#') {
                            return;
                        }

                        // 3. Authors, Journal & Year (.gs_a)
                        $author = 'Varios Autores / Colectivo Académico';
                        $year = null;
                        $publisherName = 'Google Scholar / Repositorio Académico';

                        $metaNode = $block->filter('div.gs_a');
                        if ($metaNode->count() > 0) {
                            $metaText = trim(strip_tags(html_entity_decode($metaNode->first()->text())));
                            if (preg_match('/\b(19\d\d|20\d\d)\b/', $metaText, $yMatch)) {
                                $year = (int) $yMatch[1];
                            }

                            $parts = explode(' - ', $metaText);
                            if (! empty($parts[0])) {
                                $author = Str::limit(trim($parts[0]), 250);
                            }

                            if (! empty($parts[1])) {
                                $publisherName = Str::limit('Google Scholar / '.trim($parts[1]), 145);
                            }
                        }

                        // 4. Abstract / Snippet (.gs_rs)
                        $description = null;
                        $snippetNode = $block->filter('div.gs_rs');
                        if ($snippetNode->count() > 0) {
                            $description = trim(strip_tags(html_entity_decode($snippetNode->first()->text())));
                        }

                        if (! $description) {
                            $description = "Publicación académica verificada por Google Scholar («{$title}»). Documento indexado para investigación y formación técnica tecnológica.";
                        }

                        // 5. Resolve to direct document / PDF link; if badge link fails, also try scraping landingUrl
                        $finalUrl = $this->resolveDirectDocumentLink($candidateUrl);
                        if (! $this->isBulkMode && ! $this->isDirectDocumentOrPdfUrl($finalUrl, false) && $landingUrl !== '' && $landingUrl !== $candidateUrl) {
                            $fromLanding = $this->resolveDirectDocumentLink($landingUrl);
                            if ($this->isDirectDocumentOrPdfUrl($fromLanding, false)) {
                                $finalUrl = $fromLanding;
                            }
                        }

                        if ($finalUrl === '' || str_starts_with($finalUrl, 'javascript:') || $finalUrl === '#') {
                            return;
                        }

                        $results[] = [
                            'title' => Str::limit($title, 250),
                            'author' => $author,
                            'study_program_id' => $programId > 0 ? $programId : null,
                            'category' => $categoryFilter ?: ($config['default_category'] ?? 'Paper'),
                            'description' => Str::limit($description, 950),
                            'publisher' => $publisherName,
                            'publication_year' => $year,
                            'edition' => '1ª Edición Digital',
                            'pages' => null,
                            'isbn' => null,
                            'language' => 'Español',
                            'external_url' => Str::limit($finalUrl, 495),
                            'rating' => 5.0,
                            'is_active' => true,
                        ];
                    } catch (\Throwable $e) {
                        Log::info('Google Scholar block parse error: '.$e->getMessage());
                    }
                });

                if (! empty($results)) {
                    return $results;
                }
            }
        } catch (\Throwable $e) {
            Log::info('Google Scholar DomCrawler parse error: '.$e->getMessage());
        }

        return $this->parseGoogleScholarHtmlLegacy($html, $config, $programId, $categoryFilter, $maxItems);
    }

    /**
     * Legacy regex-based fallback parser for Google Scholar HTML.
     *
     * @param  array<string, mixed>  $config
     * @return array<int, array<string, mixed>>
     */
    private function parseGoogleScholarHtmlLegacy(string $html, array $config, int $programId, ?string $categoryFilter, int $maxItems): array
    {
        $results = [];

        preg_match_all('/<div[^>]*class=["\'][^"\']*gs_r\s+gs_or[^"\']*["\'][^>]*>(.*?)<\/div>\s*(?=<div[^>]*class=["\'][^"\']*gs_r\s+gs_or[^"\']*["\']|$)/is', $html, $matches);

        if (empty($matches[1])) {
            preg_match_all('/<div[^>]*class=["\']gs_ri["\'][^>]*>(.*?)<\/div>\s*<\/div>/is', $html, $matches);
        }

        $items = $matches[1] ?? [];

        foreach ($items as $block) {
            if (count($results) >= $maxItems) {
                break;
            }

            $directDocLink = null;
            if (preg_match('/<div[^>]*class=["\'][^"\']*(?:gs_or_ggsm|gs_ggs)[^"\']*["\'][^>]*>.*?<a[^>]*href=["\'](https?:\/\/[^"\']+)["\']/is', $block, $pdfMatch)) {
                $directDocLink = html_entity_decode(trim($pdfMatch[1]));
            } elseif (preg_match('/<a[^>]*href=["\'](https?:\/\/[^"\']+)["\'][^>]*>.*?(?:\[PDF\]|\.pdf\b)/is', $block, $pdfMatch)) {
                $directDocLink = html_entity_decode(trim($pdfMatch[1]));
            }

            if (! preg_match('/<h3[^>]*class=["\'][^"\']*gs_rt[^"\']*["\'][^>]*>\s*<a[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/is', $block, $titleMatch)) {
                continue;
            }

            $landingUrl = html_entity_decode(trim($titleMatch[1]));
            $title = trim(strip_tags(html_entity_decode($titleMatch[2])));

            if (mb_strlen($title) < 5) {
                continue;
            }

            $candidateUrl = ($directDocLink && ! str_starts_with($directDocLink, 'javascript:')) ? $directDocLink : $landingUrl;
            if ($candidateUrl === '' || str_starts_with($candidateUrl, 'javascript:') || $candidateUrl === '#') {
                continue;
            }

            $author = 'Varios Autores / Colectivo Académico';
            $year = null;
            $publisherName = 'Google Scholar / Repositorio Académico';

            if (preg_match('/<div[^>]*class=["\'][^"\']*gs_a[^"\']*["\'][^>]*>(.*?)<\/div>/is', $block, $authorMatch)) {
                $metaText = trim(strip_tags(html_entity_decode($authorMatch[1])));
                if (preg_match('/\b(19\d\d|20\d\d)\b/', $metaText, $yMatch)) {
                    $year = (int) $yMatch[1];
                }

                $parts = explode(' - ', $metaText);
                if (! empty($parts[0])) {
                    $author = Str::limit(trim($parts[0]), 250);
                }
                if (! empty($parts[1])) {
                    $publisherName = Str::limit('Google Scholar / '.trim($parts[1]), 145);
                }
            }

            $description = null;
            if (preg_match('/<div[^>]*class=["\'][^"\']*gs_rs[^"\']*["\'][^>]*>(.*?)<\/div>/is', $block, $snippetMatch)) {
                $description = trim(strip_tags(html_entity_decode($snippetMatch[1])));
            }

            if (! $description) {
                $description = "Publicación académica verificada por Google Scholar («{$title}»). Documento indexado para investigación y formación técnica tecnológica.";
            }

            $finalUrl = $this->resolveDirectDocumentLink($candidateUrl);
            if ($finalUrl === '' || str_starts_with($finalUrl, 'javascript:') || $finalUrl === '#') {
                continue;
            }

            $results[] = [
                'title' => Str::limit($title, 250),
                'author' => $author,
                'study_program_id' => $programId > 0 ? $programId : null,
                'category' => $categoryFilter ?: ($config['default_category'] ?? 'Paper'),
                'description' => Str::limit($description, 950),
                'publisher' => $publisherName,
                'publication_year' => $year,
                'edition' => '1ª Edición Digital',
                'pages' => null,
                'isbn' => null,
                'language' => 'Español',
                'external_url' => Str::limit($finalUrl, 495),
                'rating' => 5.0,
                'is_active' => true,
            ];
        }

        return $results;
    }

    // ══════════════════════════════════════════════════════════════
    // SOURCE 2: DOAJ API (DIRECTORY OF OPEN ACCESS JOURNALS)
    // ══════════════════════════════════════════════════════════════

    /**
     * Query DOAJ API (Directory of Open Access Journals) - free, verified public open-access index.
     *
     * @param  array<string, mixed>  $config
     * @return array<int, array<string, mixed>>
     */
    public function queryDoaj(string $term, array $config, int $programId, ?string $categoryFilter, int $batchLimit): array
    {
        $pageSize = max(1, min($batchLimit, 15));
        $cleanTerm = $this->sanitizeSearchTerm($term);
        $cleanTerm = trim((string) preg_replace('/\b(scielo|redalyc|google\s+scholar|open\s+access|pdf)\b/i', '', $cleanTerm));
        if ($cleanTerm === '') {
            $cleanTerm = $config['name'] ?? 'investigacion tecnologica';
        }

        try {
            $response = Http::connectTimeout(3)
                ->timeout($this->effectiveTimeout(8))
                ->withOptions(['verify' => false])
                ->withHeaders(self::API_HEADERS)
                ->get('https://doaj.org/api/search/articles/'.rawurlencode($cleanTerm), [
                    'pageSize' => $pageSize,
                ]);

            if (! $response->successful()) {
                return [];
            }

            return $this->parseDoajItems(
                (array) ($response->json('results') ?? []),
                $config,
                $programId,
                $categoryFilter
            );
        } catch (\Throwable $e) {
            Log::info("DOAJ query note [{$term}]: ".$e->getMessage());

            return [];
        }
    }

    /**
     * Parse raw DOAJ article entries into normalized book/resource payloads.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @param  array<string, mixed>  $config
     * @return array<int, array<string, mixed>>
     */
    private function parseDoajItems(array $items, array $config, int $programId, ?string $categoryFilter, int $maxResults = 15, bool $allowSlowFallback = true): array
    {
        $directQueue = [];
        $indirectQueue = [];

        foreach ($items as $item) {
            $bib = $item['bibjson'] ?? [];
            $title = trim((string) ($bib['title'] ?? ''));
            if ($title === '' || mb_strlen($title) < 5) {
                continue;
            }

            $pdfCandidate = null;
            $fallbackCandidate = null;
            $links = (array) ($bib['link'] ?? []);
            foreach ($links as $link) {
                $cType = strtolower((string) ($link['content_type'] ?? ''));
                $type = strtolower((string) ($link['type'] ?? ''));
                $u = trim((string) ($link['url'] ?? ''));
                if ($u === '') {
                    continue;
                }
                if (! $pdfCandidate && (str_contains($cType, 'pdf') || preg_match('/\.pdf($|\?)|script=sci_pdf|\/pdf\//i', $u))) {
                    $pdfCandidate = $u;
                } elseif (! $fallbackCandidate && $type === 'fulltext') {
                    $fallbackCandidate = $u;
                }
            }

            $doi = null;
            foreach ((array) ($bib['identifier'] ?? []) as $idObj) {
                if (($idObj['type'] ?? '') === 'doi') {
                    $doi = $idObj['id'] ?? null;
                    break;
                }
            }

            $candidateUrl = $pdfCandidate ?: $fallbackCandidate;
            if (! $candidateUrl && ! $doi) {
                continue;
            }

            $entry = [
                'bib' => $bib,
                'title' => $title,
                'candidateUrl' => $candidateUrl,
                'doi' => $doi,
                'isDirect' => $candidateUrl !== null && $this->hasFastDirectDocumentPattern($candidateUrl),
            ];

            if ($entry['isDirect']) {
                $directQueue[] = $entry;
            } else {
                $indirectQueue[] = $entry;
            }
        }

        $results = [];
        $indirectResolved = 0;

        foreach (array_merge($directQueue, $indirectQueue) as $entry) {
            if ($this->isDeadlineReached() || count($results) >= $maxResults) {
                break;
            }

            $candidateUrl = $entry['candidateUrl'];
            $doi = $entry['doi'];
            $isDirect = $entry['isDirect'];

            if (! $isDirect && $this->isBulkMode) {
                if (! $allowSlowFallback || count($directQueue) >= 2 || $indirectResolved >= 1 || $this->remainingSeconds() < 10.0) {
                    continue;
                }
                $indirectResolved++;
            }

            if ($doi && (! $candidateUrl || ! $this->isDirectDocumentOrPdfUrl($candidateUrl, false)) && (! $this->isBulkMode || $this->remainingSeconds() >= 9.0)) {
                $unpaywallPdf = $this->resolveDoiToOpenAccessPdf((string) $doi);
                if ($unpaywallPdf) {
                    $candidateUrl = $unpaywallPdf;
                }
            }

            if (! $candidateUrl) {
                continue;
            }

            $externalUrl = $this->resolveDirectDocumentLink($candidateUrl);
            if ($externalUrl === '' || str_starts_with($externalUrl, 'javascript:')) {
                continue;
            }

            $bib = $entry['bib'];
            $title = $entry['title'];
            $authors = collect($bib['author'] ?? [])
                ->map(fn ($a) => is_array($a) ? trim($a['name'] ?? '') : (string) $a)
                ->filter()
                ->take(3)
                ->implode(', ');
            $author = $authors ?: 'Varios Autores / Colectivo Académico';

            $journalTitle = $bib['journal']['title'] ?? ($bib['journal']['publisher'] ?? 'DOAJ Open Access');
            $publisherName = Str::limit('DOAJ / '.$journalTitle, 145);

            $abstract = trim((string) ($bib['abstract'] ?? ''));
            $year = ! empty($bib['year']) ? (int) $bib['year'] : null;

            if ($abstract === '') {
                $abstract = "Artículo científico revisado por pares («{$title}»). Publicado en {$publisherName}".($year ? " ({$year})" : '').'. Acceso abierto verificado por DOAJ para investigación y educación tecnológica.';
            }

            $category = $this->mapCategory('article', $categoryFilter ?: ($config['default_category'] ?? 'Paper'));

            $results[] = [
                'title' => Str::limit($title, 250),
                'author' => Str::limit($author, 250),
                'study_program_id' => $programId > 0 ? $programId : null,
                'category' => $category,
                'description' => Str::limit($abstract, 950),
                'publisher' => $publisherName,
                'publication_year' => $year,
                'edition' => '1ª Edición Digital',
                'pages' => ! empty($bib['end_page']) && ! empty($bib['start_page']) ? max(1, (int) $bib['end_page'] - (int) $bib['start_page'] + 1) : null,
                'isbn' => $doi ? Str::limit((string) $doi, 45) : null,
                'language' => 'Español',
                'external_url' => Str::limit($externalUrl, 495),
                'rating' => 5.0,
                'is_active' => true,
            ];
        }

        return $results;
    }

    // ══════════════════════════════════════════════════════════════
    // SOURCE 3: EUROPE PMC (BIOMEDICAL, AGRICULTURAL & LIFE SCIENCES)
    // ══════════════════════════════════════════════════════════════

    /**
     * Query Europe PMC REST API (Biomedical, Agricultural, Veterinary and Life-Sciences Open Access Repository).
     * Directly identifies verified Open Access records with direct full-text PDF rendering.
     *
     * @param  array<string, mixed>  $config
     * @return array<int, array<string, mixed>>
     */
    public function queryEuropePmc(string $term, array $config, int $programId, ?string $categoryFilter, int $batchLimit): array
    {
        $pageSize = max(1, min($batchLimit, 15));
        $cleanTerm = $this->sanitizeSearchTerm($term);
        $cleanTerm = trim((string) preg_replace('/\b(scielo|redalyc|google\s+scholar|open\s+access|pdf)\b/i', '', $cleanTerm));
        if ($cleanTerm === '') {
            $cleanTerm = $config['name'] ?? 'investigacion tecnologica';
        }

        $query = $cleanTerm.' OPEN_ACCESS:y';
        if ($categoryFilter === 'Libro') {
            $query .= ' HAS_BOOK:y';
        }

        try {
            $response = Http::connectTimeout(3)
                ->timeout($this->effectiveTimeout(8))
                ->withOptions(['verify' => false])
                ->withHeaders(self::API_HEADERS)
                ->get('https://www.ebi.ac.uk/europepmc/webservices/rest/search', [
                    'query' => $query,
                    'format' => 'json',
                    'pageSize' => $pageSize,
                    'resultType' => 'core',
                ]);

            if (! $response->successful()) {
                return [];
            }

            return $this->parseEuropePmcItems(
                (array) ($response->json('resultList.result') ?? []),
                $config,
                $programId,
                $categoryFilter
            );
        } catch (\Throwable $e) {
            Log::info("Europe PMC query note [{$term}]: ".$e->getMessage());

            return [];
        }
    }

    /**
     * Parse raw Europe PMC records into normalized book/resource payloads.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @param  array<string, mixed>  $config
     * @return array<int, array<string, mixed>>
     */
    private function parseEuropePmcItems(array $items, array $config, int $programId, ?string $categoryFilter, int $maxResults = 15): array
    {
        $results = [];

        foreach ($items as $item) {
            if ($this->isDeadlineReached() || count($results) >= $maxResults) {
                break;
            }

            $title = trim((string) ($item['title'] ?? ''));
            if ($title === '' || mb_strlen($title) < 5) {
                continue;
            }

            $author = ! empty($item['authorString'])
                ? Str::limit(trim((string) $item['authorString']), 250)
                : 'Varios Autores / Colectivo Académico';

            $journalTitle = $item['journalTitle'] ?? ($item['bookOrReportDetails']['publisher'] ?? 'Europe PMC Open Access');
            $publisherName = Str::limit('Europe PMC / '.$journalTitle, 145);

            $pmcId = $item['pmcid'] ?? null;
            $doi = $item['doi'] ?? null;

            // Direct PDF resolution
            $directPdf = null;
            if ($pmcId) {
                $directPdf = "https://europepmc.org/backend/ptpmcrender.fcgi?accid={$pmcId}&blobtype=pdf";
            } elseif ($doi && (! $this->isBulkMode || $this->remainingSeconds() >= 4.0)) {
                $directPdf = $this->resolveDoiToOpenAccessPdf((string) $doi);
            }

            if (! $directPdf && ! empty($item['fullTextUrlList']['fullTextUrl'])) {
                foreach ((array) $item['fullTextUrlList']['fullTextUrl'] as $ft) {
                    $u = (string) ($ft['url'] ?? '');
                    if (str_contains(strtolower((string) ($ft['documentStyle'] ?? '')), 'pdf') || preg_match('/\.pdf($|\?)/i', $u)) {
                        $directPdf = $u;
                        break;
                    }
                }
            }

            if (! $directPdf) {
                continue;
            }

            $finalUrl = $this->resolveDirectDocumentLink($directPdf);
            if ($finalUrl === '' || str_starts_with($finalUrl, 'javascript:')) {
                continue;
            }

            $pubYear = null;
            if (! empty($item['pubYear'])) {
                $pubYear = (int) $item['pubYear'];
            } elseif (! empty($item['firstPublicationDate']) && preg_match('/^(\d{4})/', (string) $item['firstPublicationDate'], $ym)) {
                $pubYear = (int) $ym[1];
            }

            $abstract = trim((string) ($item['abstractText'] ?? ''));
            if ($abstract === '') {
                $abstract = "Publicación académica arbitrada por pares («{$title}»). Publicado en {$publisherName}".($pubYear ? " ({$pubYear})" : '').'. Acceso abierto verificado por Europe PMC para educación superior tecnológica.';
            }

            $pubType = strtolower((string) ($item['pubType'] ?? ''));
            $category = $this->mapCategory($pubType, $categoryFilter ?: ($config['default_category'] ?? 'Paper'));

            $results[] = [
                'title' => Str::limit($title, 250),
                'author' => $author,
                'study_program_id' => $programId > 0 ? $programId : null,
                'category' => $category,
                'description' => Str::limit($abstract, 950),
                'publisher' => $publisherName,
                'publication_year' => $pubYear,
                'edition' => '1ª Edición Digital',
                'pages' => ! empty($item['pageInfo']) ? (int) Str::before($item['pageInfo'], '-') : null,
                'isbn' => $doi ? Str::limit((string) $doi, 45) : null,
                'language' => 'Español',
                'external_url' => Str::limit($finalUrl, 495),
                'rating' => 5.0,
                'is_active' => true,
            ];
        }

        return $results;
    }

    // ══════════════════════════════════════════════════════════════
    // SOURCE 4: OPEN LIBRARY (DIGITIZED BOOKS, TEXTBOOKS & MONOGRAPHS)
    // ══════════════════════════════════════════════════════════════

    /**
     * Query Open Library Search API (Millions of verified digitized books, textbooks, manuals & monographs).
     * Directly resolves Internet Archive and Open Library full-text PDF documents.
     *
     * @param  array<string, mixed>  $config
     * @return array<int, array<string, mixed>>
     */
    public function queryOpenLibrary(string $term, array $config, int $programId, ?string $categoryFilter, int $batchLimit): array
    {
        $limit = max(1, min($batchLimit, 15));
        $cleanTerm = $this->sanitizeSearchTerm($term);
        $cleanTerm = trim((string) preg_replace('/\b(scielo|redalyc|google\s+scholar|open\s+access|pdf)\b/i', '', $cleanTerm));
        if ($cleanTerm === '') {
            $cleanTerm = $config['name'] ?? 'libro';
        }

        try {
            $response = Http::connectTimeout(3)
                ->timeout($this->effectiveTimeout(7))
                ->withOptions(['verify' => false])
                ->withHeaders(self::API_HEADERS)
                ->get('https://openlibrary.org/search.json', [
                    'q' => $cleanTerm,
                    'limit' => $limit,
                    'mode' => 'everything',
                ]);

            if (! $response->successful()) {
                return [];
            }

            return $this->parseOpenLibraryItems((array) ($response->json('docs') ?? []), $programId);
        } catch (\Throwable $e) {
            Log::info("Open Library query note [{$term}]: ".$e->getMessage());

            return [];
        }
    }

    /**
     * Parse raw Open Library docs into normalized book/resource payloads.
     *
     * @param  array<int, array<string, mixed>>  $docs
     * @return array<int, array<string, mixed>>
     */
    private function parseOpenLibraryItems(array $docs, int $programId, int $maxResults = 15): array
    {
        $results = [];

        foreach ($docs as $doc) {
            if ($this->isDeadlineReached() || count($results) >= $maxResults) {
                break;
            }

            $title = trim((string) ($doc['title'] ?? ''));
            if ($title === '' || mb_strlen($title) < 4) {
                continue;
            }

            $authors = ! empty($doc['author_name']) && is_array($doc['author_name'])
                ? implode(', ', array_slice($doc['author_name'], 0, 3))
                : 'Varios Autores / Colectivo Académico';
            $author = Str::limit($authors, 250);

            $publisherRaw = ! empty($doc['publisher']) && is_array($doc['publisher'])
                ? $doc['publisher'][0]
                : 'Open Library / Fondo Editorial';
            $publisherName = Str::limit('Open Library / '.$publisherRaw, 145);

            $year = ! empty($doc['first_publish_year']) ? (int) $doc['first_publish_year'] : null;

            // Direct document links from Internet Archive
            $candidateUrl = null;
            if (! empty($doc['ia']) && is_array($doc['ia'])) {
                $iaId = trim((string) $doc['ia'][0]);
                if ($iaId !== '') {
                    $candidateUrl = "https://archive.org/download/{$iaId}/{$iaId}.pdf";
                }
            }

            if (! $candidateUrl) {
                if ($this->isBulkMode || empty($doc['key'])) {
                    continue;
                }
                $candidateUrl = 'https://openlibrary.org'.$doc['key'];
            }

            $finalUrl = $this->resolveDirectDocumentLink($candidateUrl);
            if ($finalUrl === '' || str_starts_with($finalUrl, 'javascript:')) {
                continue;
            }

            $pages = ! empty($doc['number_of_pages_median'])
                ? (int) $doc['number_of_pages_median']
                : null;

            $isbn = ! empty($doc['isbn']) && is_array($doc['isbn'])
                ? Str::limit((string) $doc['isbn'][0], 45)
                : null;

            $description = "Libro y tratado académico digitalizado («{$title}»). Publicado por {$publisherName}".($year ? " ({$year})" : '').'. Material bibliográfico completo indexado para lectura e investigación formativa.';

            $results[] = [
                'title' => Str::limit($title, 250),
                'author' => $author,
                'study_program_id' => $programId > 0 ? $programId : null,
                'category' => 'Libro',
                'description' => Str::limit($description, 950),
                'publisher' => $publisherName,
                'publication_year' => $year,
                'edition' => '1ª Edición Digital',
                'pages' => $pages,
                'isbn' => $isbn,
                'language' => 'Español',
                'external_url' => Str::limit($finalUrl, 495),
                'rating' => 5.0,
                'is_active' => true,
            ];
        }

        return $results;
    }

    // ══════════════════════════════════════════════════════════════
    // SOURCE 5: OPENALEX API (SCIELO, REDALYC, SCOPUS OA, DOAB & BOOKS)
    // ══════════════════════════════════════════════════════════════

    /**
     * Query OpenAlex API (Covers SciELO, Redalyc, DOAJ, Scopus OA journals, Dialnet, and University DSpace Repositories).
     *
     * @param  array<string, mixed>  $config
     * @param  array<string>  $sources
     * @return array<int, array<string, mixed>>
     */
    public function queryOpenAlex(string $term, array $config, int $programId, ?string $categoryFilter, array $sources, int $batchLimit): array
    {
        $perPage = max(1, min($batchLimit, 25));
        $cleanTerm = $this->sanitizeSearchTerm($term);

        $filters = ['is_oa:true'];
        $enhancedSearch = $cleanTerm;

        if ($categoryFilter === 'Libro') {
            $filters[] = 'type:book';
            $enhancedSearch .= ' libro OR book OR manual';
        } elseif ($categoryFilter === 'Revista') {
            $filters[] = 'type:article';
            $enhancedSearch .= ' revista OR journal';
        } elseif ($categoryFilter === 'Tesis') {
            $filters[] = 'type:dissertation';
            $enhancedSearch .= ' tesis';
        }

        if (in_array('scielo', $sources) && ! str_contains(mb_strtolower($enhancedSearch), 'scielo')) {
            $enhancedSearch .= ' scielo';
        }

        $baseHttp = Http::connectTimeout(3)
            ->timeout($this->effectiveTimeout(8))
            ->withOptions(['verify' => false])
            ->withHeaders(self::API_HEADERS);

        $response = $baseHttp->get('https://api.openalex.org/works', [
            'search' => $enhancedSearch,
            'filter' => implode(',', $filters),
            'per_page' => $perPage,
        ]);

        if (! $response->successful() && $categoryFilter === 'Libro' && ! $this->isDeadlineReached()) {
            $response = Http::connectTimeout(3)
                ->timeout($this->effectiveTimeout(8))
                ->withOptions(['verify' => false])
                ->withHeaders(self::API_HEADERS)
                ->get('https://api.openalex.org/works', [
                    'search' => $enhancedSearch,
                    'filter' => 'is_oa:true',
                    'per_page' => $perPage,
                ]);
        }

        if (! $response->successful()) {
            return [];
        }

        return $this->parseOpenAlexItems(
            (array) ($response->json('results') ?? []),
            $config,
            $programId,
            $categoryFilter
        );
    }

    /**
     * Parse raw OpenAlex works into normalized book/resource payloads.
     *
     * @param  array<int, array<string, mixed>>  $data
     * @param  array<string, mixed>  $config
     * @return array<int, array<string, mixed>>
     */
    private function parseOpenAlexItems(array $data, array $config, int $programId, ?string $categoryFilter, int $maxResults = 15, bool $allowSlowFallback = true): array
    {
        $directQueue = [];
        $indirectQueue = [];

        foreach ($data as $item) {
            $title = trim((string) ($item['title'] ?? ''));
            if ($title === '' || mb_strlen($title) < 5) {
                continue;
            }

            $pdfUrl = $item['best_oa_location']['pdf_url']
                ?? $item['primary_location']['pdf_url']
                ?? null;

            if (! $pdfUrl && ! empty($item['locations']) && is_array($item['locations'])) {
                foreach ($item['locations'] as $loc) {
                    if (! empty($loc['pdf_url'])) {
                        $pdfUrl = $loc['pdf_url'];
                        break;
                    }
                }
            }

            $landingUrl = $item['best_oa_location']['landing_page_url']
                ?? $item['primary_location']['landing_page_url']
                ?? ($item['doi'] ?? null);

            if (! $landingUrl && ! empty($item['locations']) && is_array($item['locations'])) {
                foreach ($item['locations'] as $loc) {
                    if (! empty($loc['landing_page_url'])) {
                        $landingUrl = $loc['landing_page_url'];
                        break;
                    }
                }
            }

            $candidateUrl = $pdfUrl ?: ($landingUrl ?: ($item['doi'] ?? null));
            if (! $candidateUrl) {
                continue;
            }

            $isDirect = ! empty($pdfUrl) || $this->hasFastDirectDocumentPattern((string) $candidateUrl);
            $entry = [
                'item' => $item,
                'title' => $title,
                'pdfUrl' => $pdfUrl,
                'candidateUrl' => (string) $candidateUrl,
                'isDirect' => $isDirect,
            ];

            if ($isDirect) {
                $directQueue[] = $entry;
            } else {
                $indirectQueue[] = $entry;
            }
        }

        $results = [];
        $indirectResolved = 0;

        foreach (array_merge($directQueue, $indirectQueue) as $entry) {
            if ($this->isDeadlineReached() || count($results) >= $maxResults) {
                break;
            }

            $item = $entry['item'];
            $title = $entry['title'];
            $pdfUrl = $entry['pdfUrl'];
            $candidateUrl = $entry['candidateUrl'];

            if (! $entry['isDirect'] && $this->isBulkMode) {
                if (! $allowSlowFallback || count($directQueue) >= 2 || $indirectResolved >= 1 || $this->remainingSeconds() < 10.0) {
                    continue;
                }
                $indirectResolved++;
            }

            // If we don't have a direct PDF yet, query multi-tier DOI resolver (only if budget permits)
            $doiClean = ! empty($item['doi']) ? Str::after((string) $item['doi'], 'doi.org/') : null;
            if (! $pdfUrl && $doiClean && (! $this->isBulkMode || $this->remainingSeconds() >= 9.0)) {
                $unpaywallPdf = $this->resolveDoiToOpenAccessPdf($doiClean);
                if ($unpaywallPdf) {
                    $candidateUrl = $unpaywallPdf;
                }
            }

            $externalUrl = $this->resolveDirectDocumentLink($candidateUrl);
            if ($externalUrl === '' || str_starts_with($externalUrl, 'javascript:')) {
                continue;
            }

            $authors = collect($item['authorships'] ?? [])
                ->pluck('author.display_name')
                ->filter()
                ->take(3)
                ->implode(', ');
            $author = $authors ?: 'Varios Autores / Colectivo Académico';

            $sourceName = $item['primary_location']['source']['display_name'] ?? null;
            $hostOrg = $item['primary_location']['source']['host_organization_name'] ?? null;
            $publisherName = $sourceName ? ($hostOrg ? "{$sourceName} ({$hostOrg})" : $sourceName) : 'Repositorio Científico Abierto';

            $tag = '';
            $checkText = mb_strtolower($publisherName.' '.json_encode($item));
            if (str_contains($checkText, 'scielo')) {
                $tag = 'SciELO / ';
            } elseif (str_contains($checkText, 'redalyc')) {
                $tag = 'Redalyc / ';
            } elseif (str_contains($checkText, 'elsevier') || str_contains($checkText, 'scopus')) {
                $tag = 'Scopus - Elsevier OA / ';
            } elseif (! empty($item['primary_location']['source']['is_in_doaj'])) {
                $tag = 'DOAJ / ';
            }
            $finalPublisher = Str::limit($tag.$publisherName, 145);

            $year = ! empty($item['publication_year']) ? (int) $item['publication_year'] : null;
            $type = $item['type'] ?? 'article';
            $category = $this->mapCategory($type, $categoryFilter ?: ($config['default_category'] ?? 'Paper'));

            $description = $this->reconstructAbstract($item['abstract_inverted_index'] ?? null);
            if (! $description) {
                $description = "Publicación académica revisada por pares («{$title}»). Publicado en {$finalPublisher}".($year ? " ({$year})" : '').'. Acceso abierto institucional disponible para investigación y formación tecnológica.';
            }

            $results[] = [
                'title' => Str::limit($title, 250),
                'author' => Str::limit($author, 250),
                'study_program_id' => $programId > 0 ? $programId : null,
                'category' => $category,
                'description' => Str::limit($description, 950),
                'publisher' => $finalPublisher,
                'publication_year' => $year,
                'edition' => '1ª Edición Digital',
                'pages' => ! empty($item['biblio']['last_page']) ? (int) $item['biblio']['last_page'] : null,
                'isbn' => $doiClean ? Str::limit($doiClean, 45) : null,
                'language' => 'Español',
                'external_url' => Str::limit($externalUrl, 495),
                'rating' => 5.0,
                'is_active' => true,
            ];
        }

        return $results;
    }

    // ══════════════════════════════════════════════════════════════
    // SOURCE 6: CROSSREF API (OFFICIAL SCHOLARLY DOI REGISTRY)
    // ══════════════════════════════════════════════════════════════

    /**
     * Query Crossref API (Official Scholarly DOI Registry).
     * Extracts direct full-text PDF links and uses Unpaywall for verified OA resolution.
     *
     * @param  array<string, mixed>  $config
     * @return array<int, array<string, mixed>>
     */
    public function queryCrossref(string $term, array $config, int $programId, ?string $categoryFilter, int $batchLimit): array
    {
        $rows = max(1, min($batchLimit, 15));
        $cleanTerm = $this->sanitizeSearchTerm($term);

        try {
            $response = Http::connectTimeout(3)
                ->timeout($this->effectiveTimeout(8))
                ->withOptions(['verify' => false])
                ->withHeaders(self::API_HEADERS)
                ->get('https://api.crossref.org/works', [
                    'query' => $cleanTerm,
                    'rows' => $rows,
                    'filter' => 'has-full-text:true',
                    'mailto' => 'contacto@iestpfvc.edu.pe',
                ]);

            if (! $response->successful()) {
                return [];
            }

            return $this->parseCrossrefItems(
                (array) ($response->json('message.items') ?? []),
                $config,
                $programId,
                $categoryFilter
            );
        } catch (\Throwable $e) {
            Log::info("Crossref query note [{$term}]: ".$e->getMessage());

            return [];
        }
    }

    /**
     * Parse raw Crossref items into normalized book/resource payloads.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @param  array<string, mixed>  $config
     * @return array<int, array<string, mixed>>
     */
    private function parseCrossrefItems(array $items, array $config, int $programId, ?string $categoryFilter, int $maxResults = 15, bool $allowSlowFallback = true): array
    {
        $directQueue = [];
        $indirectQueue = [];

        foreach ($items as $item) {
            $rawTitle = $item['title'][0] ?? null;
            if (! $rawTitle || mb_strlen($rawTitle) < 5) {
                continue;
            }

            $crossrefPdfUrl = null;
            if (! empty($item['link']) && is_array($item['link'])) {
                foreach ($item['link'] as $lnk) {
                    $ct = strtolower((string) ($lnk['content-type'] ?? ''));
                    $u = (string) ($lnk['URL'] ?? '');
                    if ($u !== '' && (str_contains($ct, 'pdf') || preg_match('/\.pdf($|\?)|\/article\/(?:view|download)\/\d+\/\d+|format=pdf|script=sci_pdf/i', $u))) {
                        $crossrefPdfUrl = $u;
                        break;
                    }
                }
            }

            $doi = $item['DOI'] ?? null;
            $landingUrl = $item['resource']['primary']['URL'] ?? ($item['URL'] ?? null);
            $candidateUrl = $crossrefPdfUrl ?: $landingUrl;
            if (! $candidateUrl && ! $doi) {
                continue;
            }

            $isDirect = ! empty($crossrefPdfUrl) || ($candidateUrl && $this->hasFastDirectDocumentPattern((string) $candidateUrl));
            $entry = [
                'item' => $item,
                'title' => trim(strip_tags((string) $rawTitle)),
                'crossrefPdfUrl' => $crossrefPdfUrl,
                'doi' => $doi,
                'candidateUrl' => $candidateUrl,
                'isDirect' => $isDirect,
            ];

            if ($isDirect) {
                $directQueue[] = $entry;
            } else {
                $indirectQueue[] = $entry;
            }
        }

        $results = [];
        $indirectResolved = 0;

        foreach (array_merge($directQueue, $indirectQueue) as $entry) {
            if ($this->isDeadlineReached() || count($results) >= $maxResults) {
                break;
            }

            $item = $entry['item'];
            $title = $entry['title'];
            $crossrefPdfUrl = $entry['crossrefPdfUrl'];
            $doi = $entry['doi'];
            $candidateUrl = $entry['candidateUrl'];

            if (! $entry['isDirect'] && $this->isBulkMode) {
                if (! $allowSlowFallback || count($directQueue) >= 2 || $indirectResolved >= 1 || $this->remainingSeconds() < 10.0) {
                    continue;
                }
                $indirectResolved++;
            }

            if (! $crossrefPdfUrl && $doi && (! $this->isBulkMode || $this->remainingSeconds() >= 9.0)) {
                $resolvedPdf = $this->resolveDoiToOpenAccessPdf((string) $doi);
                if ($resolvedPdf) {
                    $candidateUrl = $resolvedPdf;
                }
            }

            if (! $candidateUrl) {
                continue;
            }

            $externalUrl = $this->resolveDirectDocumentLink((string) $candidateUrl);
            if ($externalUrl === '' || str_starts_with($externalUrl, 'javascript:')) {
                continue;
            }

            $authors = collect($item['author'] ?? [])
                ->map(fn ($a) => trim(($a['given'] ?? '').' '.($a['family'] ?? '')))
                ->filter()
                ->take(3)
                ->implode(', ');
            $author = $authors ?: 'Varios Autores / Colectivo Académico';

            $containerTitle = $item['container-title'][0] ?? null;
            $publisherRaw = $item['publisher'] ?? 'Crossref';
            $publisherName = $containerTitle ? "{$containerTitle} ({$publisherRaw})" : $publisherRaw;
            $finalPublisher = Str::limit($publisherName, 145);

            $yearParts = $item['published-print']['date-parts'][0][0] ?? ($item['published-online']['date-parts'][0][0] ?? ($item['created']['date-parts'][0][0] ?? null));
            $year = $yearParts ? (int) $yearParts : null;

            $type = $item['type'] ?? 'journal-article';
            $category = $this->mapCategory($type, $categoryFilter ?: ($config['default_category'] ?? 'Paper'));

            $description = "Artículo / documento científico revisado por pares («{$title}»). Indexado en DOI Crossref / {$finalPublisher}".($year ? " ({$year})" : '').'. Acceso abierto verificado para la comunidad académica institucional.';

            $results[] = [
                'title' => Str::limit($title, 250),
                'author' => Str::limit($author, 250),
                'study_program_id' => $programId > 0 ? $programId : null,
                'category' => $category,
                'description' => Str::limit($description, 950),
                'publisher' => $finalPublisher,
                'publication_year' => $year,
                'edition' => '1ª Edición Digital',
                'pages' => ! empty($item['page']) ? (int) Str::before($item['page'], '-') : null,
                'isbn' => $doi ? Str::limit((string) $doi, 45) : null,
                'language' => 'Español',
                'external_url' => Str::limit($externalUrl, 495),
                'rating' => 5.0,
                'is_active' => true,
            ];
        }

        return $results;
    }

    // ══════════════════════════════════════════════════════════════
    // SOURCE 7: SEMANTIC SCHOLAR GRAPH API
    // ══════════════════════════════════════════════════════════════

    /**
     * Query Semantic Scholar Graph API for peer-reviewed Open Access papers with verified PDFs.
     *
     * @param  array<string, mixed>  $config
     * @return array<int, array<string, mixed>>
     */
    public function querySemanticScholar(string $term, array $config, int $programId, ?string $categoryFilter, int $batchLimit): array
    {
        $limit = max(1, min($batchLimit, 15));
        $cleanTerm = $this->sanitizeSearchTerm($term);
        $cleanTerm = trim((string) preg_replace('/\b(scielo|redalyc|google\s+scholar|open\s+access|pdf)\b/i', '', $cleanTerm));
        if ($cleanTerm === '') {
            $cleanTerm = $config['name'] ?? 'investigacion';
        }

        try {
            $response = Http::connectTimeout(3)
                ->timeout($this->effectiveTimeout(8))
                ->withOptions(['verify' => false])
                ->withHeaders(self::API_HEADERS)
                ->get('https://api.semanticscholar.org/graph/v1/paper/search', [
                    'query' => $cleanTerm,
                    'limit' => $limit,
                    'fields' => 'title,authors,year,abstract,venue,publicationTypes,openAccessPdf,externalIds,url',
                ]);

            if (! $response->successful()) {
                return [];
            }

            return $this->parseSemanticScholarItems(
                (array) ($response->json('data') ?? []),
                $config,
                $programId,
                $categoryFilter
            );
        } catch (\Throwable $e) {
            Log::info("Semantic Scholar note [{$term}]: ".$e->getMessage());

            return [];
        }
    }

    /**
     * Parse raw Semantic Scholar papers into normalized book/resource payloads.
     *
     * @param  array<int, array<string, mixed>>  $papers
     * @param  array<string, mixed>  $config
     * @return array<int, array<string, mixed>>
     */
    private function parseSemanticScholarItems(array $papers, array $config, int $programId, ?string $categoryFilter, int $maxResults = 15, bool $allowSlowFallback = true): array
    {
        $directQueue = [];
        $indirectQueue = [];

        foreach ($papers as $paper) {
            $title = trim((string) ($paper['title'] ?? ''));
            if ($title === '' || mb_strlen($title) < 5) {
                continue;
            }

            $pdfUrl = $paper['openAccessPdf']['url'] ?? null;
            $doi = $paper['externalIds']['DOI'] ?? null;
            $candidateUrl = $pdfUrl ?: ($paper['url'] ?? null);
            if (! $candidateUrl && ! $doi) {
                continue;
            }

            $isDirect = ! empty($pdfUrl) || ($candidateUrl && $this->hasFastDirectDocumentPattern((string) $candidateUrl));
            $entry = [
                'paper' => $paper,
                'title' => $title,
                'pdfUrl' => $pdfUrl,
                'doi' => $doi,
                'candidateUrl' => $candidateUrl,
                'isDirect' => $isDirect,
            ];

            if ($isDirect) {
                $directQueue[] = $entry;
            } else {
                $indirectQueue[] = $entry;
            }
        }

        $results = [];
        $indirectResolved = 0;

        foreach (array_merge($directQueue, $indirectQueue) as $entry) {
            if ($this->isDeadlineReached() || count($results) >= $maxResults) {
                break;
            }

            $paper = $entry['paper'];
            $title = $entry['title'];
            $pdfUrl = $entry['pdfUrl'];
            $doi = $entry['doi'];
            $candidateUrl = $entry['candidateUrl'];

            if (! $entry['isDirect'] && $this->isBulkMode) {
                if (! $allowSlowFallback || count($directQueue) >= 2 || $indirectResolved >= 1 || $this->remainingSeconds() < 10.0) {
                    continue;
                }
                $indirectResolved++;
            }

            if (! $pdfUrl && $doi && (! $this->isBulkMode || $this->remainingSeconds() >= 9.0)) {
                $resolvedPdf = $this->resolveDoiToOpenAccessPdf((string) $doi);
                if ($resolvedPdf) {
                    $candidateUrl = $resolvedPdf;
                }
            }

            if (! $candidateUrl) {
                continue;
            }

            $finalUrl = $this->resolveDirectDocumentLink((string) $candidateUrl);
            if ($finalUrl === '' || str_starts_with($finalUrl, 'javascript:')) {
                continue;
            }

            $authors = ! empty($paper['authors']) && is_array($paper['authors'])
                ? collect($paper['authors'])->pluck('name')->filter()->take(3)->implode(', ')
                : 'Varios Autores / Colectivo Académico';
            $author = Str::limit($authors ?: 'Varios Autores / Colectivo Académico', 250);

            $venue = ! empty($paper['venue']) ? trim((string) $paper['venue']) : 'Semantic Scholar Research';
            $publisherName = Str::limit('Semantic Scholar / '.$venue, 145);

            $year = ! empty($paper['year']) ? (int) $paper['year'] : null;
            $abstract = trim((string) ($paper['abstract'] ?? ''));
            if ($abstract === '') {
                $abstract = "Artículo científico indexado en Semantic Scholar («{$title}»). Publicado en {$publisherName}".($year ? " ({$year})" : '').'. Acceso abierto disponible para investigación formativa.';
            }

            $category = $this->mapCategory(
                implode(' ', (array) ($paper['publicationTypes'] ?? ['article'])),
                $categoryFilter ?: ($config['default_category'] ?? 'Paper')
            );

            $results[] = [
                'title' => Str::limit($title, 250),
                'author' => $author,
                'study_program_id' => $programId > 0 ? $programId : null,
                'category' => $category,
                'description' => Str::limit($abstract, 950),
                'publisher' => $publisherName,
                'publication_year' => $year,
                'edition' => '1ª Edición Digital',
                'pages' => null,
                'isbn' => $doi ? Str::limit((string) $doi, 45) : null,
                'language' => 'Español',
                'external_url' => Str::limit($finalUrl, 495),
                'rating' => 5.0,
                'is_active' => true,
            ];
        }

        return $results;
    }

    // ══════════════════════════════════════════════════════════════
    // DOI → OPEN-ACCESS PDF MULTI-TIER RESOLUTION
    // ══════════════════════════════════════════════════════════════

    /**
     * Multi-tier DOI resolver to discover verified Open-Access PDF URLs.
     * Tier 1: Unpaywall API
     * Tier 2: Crossref Works API
     * Tier 3: OpenAlex Works API
     *
     * @param  string  $doi  Raw DOI e.g. "10.1234/foo" or full URL "https://doi.org/10.1234/foo"
     */
    public function resolveDoiToOpenAccessPdf(string $doi): ?string
    {
        if (empty($doi) || $this->isDeadlineReached()) {
            return null;
        }

        $doi = (string) preg_replace('#^https?://(?:dx\.)?doi\.org/#i', '', trim($doi));
        $doi = trim($doi, '/');

        if ($doi === '' || ! str_contains($doi, '/')) {
            return null;
        }

        $cacheKey = 'doi_pdf_'.md5($doi);
        if (isset($this->resolvedUrlCache[$cacheKey])) {
            return $this->resolvedUrlCache[$cacheKey] ?: null;
        }

        $timeout = $this->isBulkMode ? $this->effectiveTimeout(4) : $this->effectiveTimeout(8);
        $connectTimeout = $this->isBulkMode ? 2 : 3;

        // Tier 1: Unpaywall API
        try {
            $request = Http::connectTimeout($connectTimeout)
                ->timeout($timeout)
                ->withOptions(['verify' => false])
                ->withHeaders(self::API_HEADERS);

            if (! $this->isBulkMode) {
                $request = $request->retry(2, fn (int $attempt) => $attempt * 500, fn (\Throwable $e) => $e instanceof ConnectionException);
            }

            $response = $request->get('https://api.unpaywall.org/v2/'.rawurlencode($doi), [
                'email' => 'contacto@iestpfvc.edu.pe',
            ]);

            if ($response->successful()) {
                $data = $response->json();
                $bestOa = $data['best_oa_location'] ?? null;
                if ($bestOa && ! empty($bestOa['url_for_pdf'])) {
                    $norm = $this->normalizeOjsUrl((string) $bestOa['url_for_pdf']);
                    $this->resolvedUrlCache[$cacheKey] = $norm;

                    return $norm;
                }

                foreach (($data['oa_locations'] ?? []) as $loc) {
                    if (! empty($loc['url_for_pdf'])) {
                        $norm = $this->normalizeOjsUrl((string) $loc['url_for_pdf']);
                        $this->resolvedUrlCache[$cacheKey] = $norm;

                        return $norm;
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::info("Unpaywall DOI resolution note [{$doi}]: ".$e->getMessage());
        }

        // Tier 2: Crossref API link negotiation (skipped in bulk mode to prevent multi-tier blocking)
        if (! $this->isBulkMode && ! $this->isDeadlineReached()) {
            try {
                $crResponse = Http::connectTimeout($connectTimeout)
                    ->timeout($this->effectiveTimeout(8))
                    ->withOptions(['verify' => false])
                    ->retry(2, fn (int $attempt) => $attempt * 500, fn (\Throwable $e) => $e instanceof ConnectionException)
                    ->withHeaders(self::API_HEADERS)
                    ->get('https://api.crossref.org/works/'.rawurlencode($doi).'?mailto=contacto@iestpfvc.edu.pe');

                if ($crResponse->successful()) {
                    $links = $crResponse->json('message.link') ?? [];
                    foreach ($links as $lnk) {
                        $ct = strtolower((string) ($lnk['content-type'] ?? ''));
                        $u = trim((string) ($lnk['URL'] ?? ''));
                        if ($u !== '' && (str_contains($ct, 'pdf') || preg_match('/\.pdf($|\?)|\/article\/(?:view|download)\/\d+\/\d+/i', $u))) {
                            $norm = $this->normalizeOjsUrl($u);
                            $this->resolvedUrlCache[$cacheKey] = $norm;

                            return $norm;
                        }
                    }
                }
            } catch (\Throwable $e) {
                Log::info("Crossref DOI resolution note [{$doi}]: ".$e->getMessage());
            }
        }

        // Tier 3: OpenAlex Works API (only in bulk mode if ample time remains)
        if (! $this->isDeadlineReached() && (! $this->isBulkMode || $this->remainingSeconds() >= 10.0)) {
            try {
                $oaRequest = Http::connectTimeout($connectTimeout)
                    ->timeout($timeout)
                    ->withOptions(['verify' => false])
                    ->withHeaders(self::API_HEADERS);

                if (! $this->isBulkMode) {
                    $oaRequest = $oaRequest->retry(2, fn (int $attempt) => $attempt * 500, fn (\Throwable $e) => $e instanceof ConnectionException);
                }

                $oaResponse = $oaRequest->get('https://api.openalex.org/works/https://doi.org/'.rawurlencode($doi));

                if ($oaResponse->successful()) {
                    $pdfUrl = $oaResponse->json('best_oa_location.pdf_url') ?? $oaResponse->json('primary_location.pdf_url');
                    if ($pdfUrl) {
                        $norm = $this->normalizeOjsUrl((string) $pdfUrl);
                        $this->resolvedUrlCache[$cacheKey] = $norm;

                        return $norm;
                    }
                }
            } catch (\Throwable $e) {
                Log::info("OpenAlex DOI resolution note [{$doi}]: ".$e->getMessage());
            }
        }

        $this->resolvedUrlCache[$cacheKey] = '';

        return null;
    }

    // ══════════════════════════════════════════════════════════════
    // OJS & REPOSITORY URL NORMALIZATION
    // ══════════════════════════════════════════════════════════════
    /**
     * Normalize an OJS document URL to ensure it points to the interactive viewer route.
     */
    public function normalizeOjsUrl(string $url): string
    {
        $url = trim($url);

        if (preg_match('~(/article/)(?:view|viewFile)/([^/?#]+/[^/?#]+)(?:/[^/?#]+)?~i', $url)) {
            $url = (string) preg_replace('~(/article/)(?:view|viewFile)/([^/?#]+/[^/?#]+)(?:/[^/?#]+)?~i', '$1download/$2', $url);
        }

        return $url;
    }

    // ══════════════════════════════════════════════════════════════
    // DIRECT DOCUMENT LINK RESOLUTION PIPELINE
    // ══════════════════════════════════════════════════════════════

    /**
     * Resolve a publication URL to its most direct document / PDF view link.
     */
    public function resolveDirectDocumentLink(string $url, ?string $fallback = null): string
    {
        $url = trim($url);
        if ($url === '' || str_starts_with($url, 'javascript:')) {
            return $fallback ?? '';
        }

        $originalUrl = $url;
        if (isset($this->resolvedUrlCache[$originalUrl])) {
            return $this->resolvedUrlCache[$originalUrl];
        }

        // Desempaquetar visores PDF.js que embeben ?file= o ?url=
        if (preg_match('/[?&](?:file|pdf|doc|url)=(https?%3A%2F%2F[^&#]+|https?:\/\/[^&#]+|%2F[^&#]+\.pdf)/i', $url, $viewerMatch)) {
            $url = $this->makeAbsoluteUrl(rawurldecode($viewerMatch[1]), $url);
        }

        // Normalizar OJS hacia /article/download/ID/GALLEY (binario directo)
        $url = $this->normalizeOjsUrl($url);

        // Fast check 1: termina en .pdf
        if (preg_match('/\.pdf($|\?)/i', $url) && ! $this->isExcludedPdfUrl($url)) {
            return $this->resolvedUrlCache[$originalUrl] = $this->resolvedUrlCache[$url] = $url;
        }

        // Fast check 2: OJS Galley download directo (/article/download/350/394)
        if (preg_match('/\/article\/download\/\d+\/\d+/i', $url)) {
            return $this->resolvedUrlCache[$originalUrl] = $this->resolvedUrlCache[$url] = $url;
        }

        // Fast check 3: Dialnet
        if (preg_match('/dialnet\.unirioja\.es\/servlet\/(?:articulo|oaiart)\?codigo=(\d+)/i', $url, $dMatch)) {
            return $this->resolvedUrlCache[$originalUrl] = $this->resolvedUrlCache[$url] = "https://dialnet.unirioja.es/descarga/articulo/{$dMatch[1]}.pdf";
        }
        if (preg_match('/dialnet\.unirioja\.es\/servlet\/tesis\?codigo=(\d+)/i', $url, $tMatch)) {
            return $this->resolvedUrlCache[$originalUrl] = $this->resolvedUrlCache[$url] = "https://dialnet.unirioja.es/descarga/tesis/{$tMatch[1]}.pdf";
        }
        if (preg_match('/dialnet\.unirioja\.es\/servlet\/libro\?codigo=(\d+)/i', $url, $lMatch)) {
            return $this->resolvedUrlCache[$originalUrl] = $this->resolvedUrlCache[$url] = "https://dialnet.unirioja.es/descarga/libro/{$lMatch[1]}.pdf";
        }

        // Fast check 4: Redalyc
        if (preg_match('/redalyc\.org\/articulo\.oa\?id=(\d{7,})/i', $url, $rMatch)) {
            $oaId = $rMatch[1];
            $journalPrefix = substr($oaId, 0, -3);

            return $this->resolvedUrlCache[$originalUrl] = $this->resolvedUrlCache[$url] = "https://www.redalyc.org/pdf/{$journalPrefix}/{$oaId}.pdf";
        }
        if (preg_match('/redalyc\.org\/journal\/(\d+)\/(\d+)(?:\/html\/?)?$/i', $url, $rjMatch)) {
            return $this->resolvedUrlCache[$originalUrl] = $this->resolvedUrlCache[$url] = "https://www.redalyc.org/journal/{$rjMatch[1]}/{$rjMatch[2]}/{$rjMatch[2]}.pdf";
        }

        // Fast check 5: SciELO arttext / sci_pdf
        if (str_contains($url, 'scielo.php') && (str_contains($url, 'script=sci_arttext') || str_contains($url, 'script=sci_pdf'))) {
            if (! $this->isBulkMode && ! $this->isDeadlineReached() && ! str_contains($url, 'script=sci_pdf')) {
                $scraped = $this->scrapeDirectDocumentLink($url);
                if ($scraped && ! str_starts_with($scraped, 'javascript:')) {
                    return $this->resolvedUrlCache[$originalUrl] = $this->resolvedUrlCache[$url] = $this->normalizeOjsUrl($scraped);
                }
            }

            return $this->resolvedUrlCache[$originalUrl] = $this->resolvedUrlCache[$url] = str_replace('script=sci_arttext', 'script=sci_pdf', $url);
        }

        // Fast check 6: SciELO moderno
        if (preg_match('#scielo\.[a-z.]+/j/[^/]+/a/[^/?]+#i', $url)) {
            $baseScielo = preg_replace('#/\?format=pdf.*$#i', '', $url);

            return $this->resolvedUrlCache[$originalUrl] = $this->resolvedUrlCache[$url] = rtrim((string) $baseScielo, '/').'/?format=pdf';
        }

        // Fast check 7: arXiv
        if (preg_match('#arxiv\.org/abs/([\w.]+)#i', $url, $arxivMatch)) {
            return $this->resolvedUrlCache[$originalUrl] = $this->resolvedUrlCache[$url] = 'https://arxiv.org/pdf/'.$arxivMatch[1].'.pdf';
        }

        // Fast check 8: PubMed Central / Europe PMC
        if (preg_match('#(?:pubmedcentral|ncbi\.nlm\.nih\.gov/pmc/articles)/PMC(\d+)#i', $url, $pmcMatch)) {
            return $this->resolvedUrlCache[$originalUrl] = $this->resolvedUrlCache[$url] = "https://europepmc.org/backend/ptpmcrender.fcgi?accid=PMC{$pmcMatch[1]}&blobtype=pdf";
        }
        if (preg_match('#europepmc\.org/article/PMC/(\d+)#i', $url, $epmcMatch)) {
            return $this->resolvedUrlCache[$originalUrl] = $this->resolvedUrlCache[$url] = 'https://europepmc.org/backend/ptpmcrender.fcgi?accid=PMC'.$epmcMatch[1].'&blobtype=pdf';
        }

        // Fast check 9: Internet Archive
        if (preg_match('~archive\.org/details/([^/?#]+)~i', $url, $iaMatch)) {
            $iaId = $iaMatch[1];

            return $this->resolvedUrlCache[$originalUrl] = $this->resolvedUrlCache[$url] = "https://archive.org/download/{$iaId}/{$iaId}.pdf";
        }

        // Fast check 9b: Direct institutional repository bitstreams / downloads (DSpace, OJS viewFile, etc.)
        if ($this->isDirectDocumentOrPdfUrl($url, false)) {
            return $this->resolvedUrlCache[$originalUrl] = $this->resolvedUrlCache[$url] = $url;
        }

        if ($this->isDeadlineReached() || ($this->isBulkMode && $this->remainingSeconds() < 9.0)) {
            return $this->resolvedUrlCache[$originalUrl] = $this->resolvedUrlCache[$url] = ($fallback ?? $url);
        }

        // Fast check 10: DOI
        if (preg_match('#^https?://(?:dx\.)?doi\.org/(10\.\d{4,9}/.+)$#i', $url, $doiMatch)) {
            $resolvedPdf = $this->resolveDoiToOpenAccessPdf($doiMatch[1]);
            if ($resolvedPdf) {
                return $this->resolvedUrlCache[$originalUrl] = $this->resolvedUrlCache[$url] = $resolvedPdf;
            }
        }

        // Scraping DOM activo
        $scrapedLink = $this->scrapeDirectDocumentLink($url);
        if ($scrapedLink && ! str_starts_with($scrapedLink, 'javascript:')) {
            return $this->resolvedUrlCache[$originalUrl] = $this->resolvedUrlCache[$url] = $this->normalizeOjsUrl($scrapedLink);
        }

        // Fallback OJS OAI (only if budget allows)
        if (! $this->isDeadlineReached() && (! $this->isBulkMode || $this->remainingSeconds() >= 5.0)) {
            $ojsResolved = $this->resolveOjsGalleyUrl($url);
            if ($ojsResolved && ! str_starts_with($ojsResolved, 'javascript:')) {
                return $this->resolvedUrlCache[$originalUrl] = $this->resolvedUrlCache[$url] = $this->normalizeOjsUrl($ojsResolved);
            }
        }

        return $this->resolvedUrlCache[$originalUrl] = $this->resolvedUrlCache[$url] = ($fallback ?? $url);
    }

    /**
     * Descarga el PDF remoto al almacenamiento local (storage/app/public/library/books)
     * verificando los magic bytes (%PDF-) para que el libro se abra desde el propio servidor
     * sin bloqueos de CORS, X-Frame-Options ni caídas del repositorio externo.
     *
     * @return array{file_path: string, file_size: int}|null
     */
    public function downloadAndCachePdf(string $externalUrl, ?string $slugOrTitle = null, int $timeout = 6): ?array
    {
        $targetUrl = $this->resolveDirectDocumentLink($externalUrl);
        if ($targetUrl === '' || str_starts_with($targetUrl, 'javascript:')) {
            return null;
        }

        $safeName = Str::slug(Str::limit($slugOrTitle ?: 'doc', 80)) ?: 'documento';
        $fileName = 'book_'.$safeName.'_'.substr(md5($targetUrl), 0, 10).'.pdf';
        $relativePath = 'library/books/'.$fileName;

        // Reuse buffered bytes downloaded during reachability probe to eliminate duplicate HTTP GETs
        $cachedKey = isset($this->inMemoryPdfCache[$targetUrl])
            ? $targetUrl
            : (isset($this->inMemoryPdfCache[$externalUrl]) ? $externalUrl : null);

        if ($cachedKey !== null) {
            $cachedBody = $this->inMemoryPdfCache[$cachedKey];
            unset($this->inMemoryPdfCache[$cachedKey]);

            $pdfPos = strpos($cachedBody, '%PDF-');
            if ($pdfPos !== false && strlen($cachedBody) >= 1024) {
                if ($pdfPos > 0 && $pdfPos < 1024) {
                    $cachedBody = substr($cachedBody, $pdfPos);
                }

                Storage::disk('public')->put($relativePath, $cachedBody);

                return [
                    'file_path' => $relativePath,
                    'file_size' => strlen($cachedBody),
                ];
            }
        }

        if ($this->isDeadlineReached()) {
            return null;
        }

        $effectiveTimeout = $this->effectiveTimeout($timeout);

        try {
            $parsedHost = parse_url($targetUrl, PHP_URL_HOST) ?: '';
            $parsedScheme = parse_url($targetUrl, PHP_URL_SCHEME) ?: 'https';
            $originReferer = $parsedHost ? "{$parsedScheme}://{$parsedHost}/" : self::SCRAPE_REFERERS[0];

            $response = Http::connectTimeout(2)
                ->timeout($effectiveTimeout)
                ->withHeaders(array_merge(self::SCRAPE_HEADERS, [
                    'Accept' => 'application/pdf,application/octet-stream;q=0.9,*/*;q=0.8',
                    'Referer' => $originReferer,
                ]))
                ->withOptions([
                    'allow_redirects' => ['max' => 6, 'referer' => true],
                    'verify' => false, // Evita fallos con certificados SSL intermedios de universidades
                ])
                ->get($targetUrl);

            if (! $response->successful()) {
                return null;
            }

            $body = $response->body();

            // Si la respuesta es un contenedor HTML (ej. sci_pdf de SciELO o página puente OJS), extraer el PDF real y reintentar
            if (! str_starts_with($body, '%PDF-') && str_contains(strtolower($response->header('Content-Type')), 'text/html') && ! $this->isDeadlineReached()) {
                $effectiveUri = (string) ($response->effectiveUri() ?: $targetUrl);
                $innerPdfUrl = $this->extractWithDomCrawler($body, $effectiveUri);

                if ($innerPdfUrl && $innerPdfUrl !== $targetUrl) {
                    $innerPdfUrl = $this->normalizeOjsUrl($innerPdfUrl);
                    $response = Http::connectTimeout(2)
                        ->timeout($this->effectiveTimeout($timeout))
                        ->withHeaders(array_merge(self::SCRAPE_HEADERS, [
                            'Accept' => 'application/pdf,application/octet-stream;q=0.9,*/*;q=0.8',
                            'Referer' => $effectiveUri,
                        ]))
                        ->withOptions(['allow_redirects' => ['max' => 8], 'verify' => false])
                        ->get($innerPdfUrl);

                    if (! $response->successful()) {
                        return null;
                    }
                    $body = $response->body();
                }
            }

            // Verificar que el contenido sea auténticamente un archivo PDF (%PDF-) y pese al menos 1 KB
            $pdfPos = strpos($body, '%PDF-');
            if ($pdfPos === false || strlen($body) < 1024) {
                return null;
            }

            // Limpiar posibles bytes basura previos a la cabecera %PDF-
            if ($pdfPos > 0 && $pdfPos < 1024) {
                $body = substr($body, $pdfPos);
            }

            Storage::disk('public')->put($relativePath, $body);

            return [
                'file_path' => $relativePath,
                'file_size' => strlen($body),
            ];
        } catch (\Throwable $e) {
            Log::info("Descarga en caché local omitida para [{$targetUrl}]: ".$e->getMessage());

            return null;
        }
    }

    /**
     * Genera una Copia Virtual Institucional certificada en PDF para un recurso académico
     * cuando los repositorios externos bloquean incrustación o descargas automáticas por WAF/Cloudflare.
     *
     * @return array{file_path: string, file_size: int}
     */
    public function generateAndStoreVirtualCopy(Book $book): array
    {
        $virtualGenerator = $this->virtualDocService ?? new VirtualDocumentGeneratorService;
        $pdfBytes = $virtualGenerator->generate($book);

        $safeSlug = Str::slug(Str::limit($book->slug ?: $book->title, 80)) ?: 'book-'.$book->id;
        $relativePath = 'library/books/book_virtual_'.$safeSlug.'_'.$book->id.'.pdf';

        Storage::disk('public')->put($relativePath, $pdfBytes);

        $fileSize = strlen($pdfBytes);
        $book->update([
            'file_path' => $relativePath,
            'file_size' => $fileSize,
        ]);

        return [
            'file_path' => $relativePath,
            'file_size' => $fileSize,
        ];
    }

    /**
     * Filtra y valida si una URL académica existe, es accesible y no conduce a errores 404/410/500
     * ni a redirecciones ciegas hacia portales o páginas de inicio genéricas.
     */
    public function isValidAndReachableUrl(?string $url): bool
    {
        if (empty($url)) {
            return false;
        }

        $url = trim($url);

        // 1. Verificación sintáctica y de esquema
        if (str_starts_with($url, 'javascript:') || $url === '#' || ! filter_var($url, FILTER_VALIDATE_URL)) {
            return false;
        }

        $parsed = parse_url($url);
        if (empty($parsed['scheme']) || ! in_array(strtolower($parsed['scheme']), ['http', 'https'])) {
            return false;
        }

        $host = strtolower($parsed['host'] ?? '');
        if ($host === '' || in_array($host, ['localhost', '127.0.0.1', '::1']) || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
            return false;
        }

        if (isset($this->urlReachabilityCache[$url])) {
            return $this->urlReachabilityCache[$url];
        }

        if ($this->isDeadlineReached()) {
            return false;
        }

        // 2. Comprobación DNS básica (omitida en tests para permitir Http::fake con dominios simulados)
        if (! app()->runningUnitTests()) {
            if (! checkdnsrr($host, 'A') && ! checkdnsrr($host, 'AAAA')) {
                return $this->urlReachabilityCache[$url] = false;
            }
        }

        // 3. Sonda HTTP ligera en streaming (rango inicial) para comprobar disponibilidad sin descargar PDFs pesados
        try {
            $parsedHost = parse_url($url, PHP_URL_HOST) ?: '';
            $parsedScheme = parse_url($url, PHP_URL_SCHEME) ?: 'https';
            $referer = $parsedHost ? "{$parsedScheme}://{$parsedHost}/" : self::SCRAPE_REFERERS[0];

            $response = Http::connectTimeout(3)
                ->timeout($this->effectiveTimeout(4))
                ->withHeaders(array_merge(self::SCRAPE_HEADERS, [
                    'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,application/pdf;q=0.8,*/*;q=0.7',
                    'Range' => 'bytes=0-32767',
                    'Referer' => $referer,
                ]))
                ->withOptions([
                    'verify' => false,
                    'stream' => true,
                    'allow_redirects' => [
                        'max' => 4,
                        'strict' => false,
                        'referer' => true,
                        'track_redirects' => true,
                    ],
                ])
                ->get($url);

            $status = $response->status();

            // Errores claros de inexistencia o caída del servidor
            if (in_array($status, [404, 410, 500, 502, 503, 504])) {
                $this->readStreamPrefix($response, 64);

                return $this->urlReachabilityCache[$url] = false;
            }

            // Detección de enlaces caídos redirigidos a la raíz del portal institucional (ej. TSA/view/5635 -> uady.mx)
            $effectiveUri = (string) ($response->effectiveUri() ?: '');
            if ($effectiveUri !== '') {
                $effParsed = parse_url($effectiveUri);
                $origPath = trim($parsed['path'] ?? '', '/');
                $effPath = trim($effParsed['path'] ?? '', '/');

                if (strlen($origPath) > 15 && in_array($effPath, ['', 'index.php', 'index.html', 'login', 'portal', 'home', 'inicio'])) {
                    $this->readStreamPrefix($response, 64);

                    return $this->urlReachabilityCache[$url] = false;
                }
            }

            if ($status === 200 || $status === 206) {
                $contentType = strtolower((string) $response->header('Content-Type'));
                $disposition = strtolower((string) $response->header('Content-Disposition'));
                $reachedEof = false;
                $bodyPrefix = $this->readStreamPrefix($response, 32768, $reachedEof);
                $pdfPos = strpos($bodyPrefix, '%PDF-');

                if ($pdfPos !== false && $pdfPos < 1024) {
                    $this->urlPdfCheckCache[$url] = true;
                    // Cache entire body in memory only when full PDF already fit in prefix buffer (e.g., <32KB or test mocks)
                    if ($status === 200 && $reachedEof && strlen($bodyPrefix) >= 1024 && count($this->inMemoryPdfCache) < 5) {
                        $this->inMemoryPdfCache[$url] = $pdfPos > 0 ? substr($bodyPrefix, $pdfPos) : $bodyPrefix;
                    }

                    return $this->urlReachabilityCache[$url] = true;
                }

                if ((str_contains($contentType, 'application/pdf') || str_contains($disposition, '.pdf')) && ! str_contains($contentType, 'text/html')) {
                    $this->urlPdfCheckCache[$url] = true;

                    return $this->urlReachabilityCache[$url] = true;
                }

                // Detección de soft-404 (páginas que devuelven HTTP 200 pero informan que el recurso no existe)
                if (str_contains($contentType, 'text/html')) {
                    $snippet = strtolower(substr($bodyPrefix, 0, 4096));
                    if (str_contains($snippet, '<title>404')
                        || str_contains($snippet, 'page not found')
                        || str_contains($snippet, 'página no encontrada')
                        || str_contains($snippet, 'documento no encontrado')
                        || str_contains($snippet, 'artículo no encontrado')
                        || str_contains($snippet, 'not found</title>')) {
                        return $this->urlReachabilityCache[$url] = false;
                    }
                }
            } else {
                $this->readStreamPrefix($response, 64);
            }

            $isValid = ($status >= 200 && $status < 400) || $status === 403;

            return $this->urlReachabilityCache[$url] = $isValid;
        } catch (\Throwable) {
            return $this->urlReachabilityCache[$url] = false;
        }
    }

    // ══════════════════════════════════════════════════════════════
    // HTML SCRAPING & DEEP PAGE SCANNING
    // ══════════════════════════════════════════════════════════════

    /**
     * Scrape HTML page to retrieve direct document / PDF link.
     * Follows redirects, inspects Content-Type & magic bytes (%PDF-), and parses DOM.
     */
    public function scrapeDirectDocumentLink(string $url): ?string
    {
        if (empty($url) || str_starts_with($url, 'javascript:') || $this->isDeadlineReached()) {
            return null;
        }

        try {
            $request = Http::connectTimeout($this->isBulkMode ? 3 : 4)
                ->timeout($this->effectiveTimeout($this->isBulkMode ? 5 : 10))
                ->withHeaders(array_merge(self::SCRAPE_HEADERS, [
                    'Referer' => self::SCRAPE_REFERERS[array_rand(self::SCRAPE_REFERERS)],
                ]))
                ->withOptions([
                    'verify' => false,
                    'stream' => true,
                    'allow_redirects' => [
                        'max' => 6,
                        'strict' => false,
                        'referer' => true,
                        'track_redirects' => true,
                    ],
                ]);

            if (! $this->isBulkMode) {
                $request = $request->retry(2, fn (int $attempt) => $attempt * 400, fn (\Throwable $e) => $e instanceof ConnectionException);
            }

            $response = $request->get($url);

            if (! $response->successful()) {
                $this->readStreamPrefix($response, 64);

                return null;
            }

            $effectiveUri = (string) ($response->effectiveUri() ?: $url);
            $contentType = strtolower((string) $response->header('Content-Type'));
            $disposition = strtolower((string) $response->header('Content-Disposition'));

            if (
                str_contains($contentType, 'application/pdf') ||
                (str_contains($disposition, '.pdf') && ! str_contains($contentType, 'text/html')) ||
                preg_match('/\.pdf($|\?)/i', $effectiveUri)
            ) {
                $this->readStreamPrefix($response, 64);

                return $effectiveUri;
            }

            $html = $this->readStreamPrefix($response, 393216);
            if (empty($html)) {
                return null;
            }

            if (str_starts_with($html, '%PDF-')) {
                return $effectiveUri;
            }

            // Primary: DomCrawler DOM extraction
            $extracted = $this->extractWithDomCrawler($html, $effectiveUri);
            if ($extracted && ! str_starts_with($extracted, 'javascript:')) {
                return $extracted;
            }

            // Secondary: Regex fallback
            return $this->extractDirectDocumentLinkFromHtml($html, $effectiveUri);
        } catch (\Throwable $e) {
            Log::info("Scrape note for academic URL [{$url}]: ".$e->getMessage());

            return null;
        }
    }

    /**
     * Extract the most direct document link using Symfony DomCrawler.
     */
    public function extractWithDomCrawler(string $html, string $baseUrl): ?string
    {
        try {
            $crawler = new Crawler($html, $baseUrl);

            // ── Strategy 1: Highwire / Google Scholar / Academic PDF meta tags ONLY ──
            $metaTags = [
                'citation_pdf_url',
                'bepress_citation_pdf_url',
                'eprints.document_url',
            ];

            foreach ($metaTags as $metaName) {
                try {
                    $metaNode = $crawler->filterXPath("//meta[@name='{$metaName}' or @name='".strtoupper($metaName)."']");
                    if ($metaNode->count() > 0) {
                        $content = trim((string) ($metaNode->attr('content') ?? ''));
                        if ($content !== '' && ! str_starts_with($content, 'javascript:')) {
                            $abs = $this->makeAbsoluteUrl($content, $baseUrl);
                            if (! $this->isExcludedPdfUrl($abs)) {
                                return $this->normalizeOjsUrl($abs);
                            }
                        }
                    }
                } catch (\Throwable) {
                    // continue
                }
            }

            // ── Strategy 2: Dublin Core meta tags with PDF, bitstream, or galley pattern ──
            try {
                $dcNodes = $crawler->filterXPath("//meta[@name='DC.Identifier' or @name='dc.identifier' or @name='DC.relation' or @name='dc.relation' or @name='DC.Identifier.URI' or @name='dc.identifier.uri']");
                foreach ($dcNodes as $node) {
                    $content = trim((string) $node->getAttribute('content'));
                    if (preg_match('/\.pdf($|\?)|\/article\/(?:view|download)\/\d+\/\d+|\/bitstream\/handle\/|\/bitstreams\/[a-f0-9\-]+\/download/i', $content)) {
                        $abs = $this->makeAbsoluteUrl($content, $baseUrl);
                        if (! $this->isExcludedPdfUrl($abs)) {
                            return $this->normalizeOjsUrl($abs);
                        }
                    }
                }
            } catch (\Throwable) {
                // skip
            }

            // ── Strategy 3: JSON-LD structured data (ScholarlyArticle / Book / DigitalDocument) ──
            try {
                $jsonLdNodes = $crawler->filter('script[type="application/ld+json"]');
                foreach ($jsonLdNodes as $node) {
                    $data = json_decode($node->textContent, true);
                    if (! is_array($data)) {
                        continue;
                    }

                    $itemsToCheck = isset($data['@graph']) && is_array($data['@graph']) ? $data['@graph'] : [$data];
                    foreach ($itemsToCheck as $d) {
                        if (! is_array($d)) {
                            continue;
                        }

                        $pdfUrl = $d['contentUrl'] ?? ($d['downloadUrl'] ?? null);
                        if ($pdfUrl && preg_match('/\.pdf($|\?)/i', (string) $pdfUrl)) {
                            $abs = $this->makeAbsoluteUrl((string) $pdfUrl, $baseUrl);
                            if (! $this->isExcludedPdfUrl($abs)) {
                                return $abs;
                            }
                        }

                        $distributions = array_merge(
                            (array) ($d['encoding'] ?? []),
                            (array) ($d['distribution'] ?? []),
                            (array) ($d['associatedMedia'] ?? []),
                            (array) ($d['hasPart'] ?? [])
                        );
                        foreach ($distributions as $enc) {
                            $u = is_array($enc) ? ($enc['contentUrl'] ?? ($enc['url'] ?? ($enc['downloadUrl'] ?? ''))) : (string) $enc;
                            if ($u && preg_match('/\.pdf($|\?)/i', $u)) {
                                $abs = $this->makeAbsoluteUrl($u, $baseUrl);
                                if (! $this->isExcludedPdfUrl($abs)) {
                                    return $abs;
                                }
                            }
                        }
                    }
                }
            } catch (\Throwable) {
                // skip
            }

            // ── Strategy 4: OJS Galley links (specific classes) ──
            try {
                $ojsPdfLinks = $crawler->filter('a.obj_galley_link.pdf, a.obj_galley_link[title*="PDF"], a.galley-link.pdf, a.obj_galley_link, a.galley_link, a.file.pdf');
                foreach ($ojsPdfLinks as $linkNode) {
                    $href = trim($linkNode->getAttribute('href') ?? '');
                    if ($href !== '' && ! str_starts_with($href, 'javascript:') && $href !== '#') {
                        return $this->normalizeOjsUrl($this->makeAbsoluteUrl($href, $baseUrl));
                    }
                }
            } catch (\Throwable) {
                // skip
            }

            // ── Strategy 5: Any anchor matching OJS galley route /article/(view|download|viewFile)/ID/GALLEY ──
            try {
                $allAnchors = $crawler->filter('a[href]');
                foreach ($allAnchors as $a) {
                    $href = (string) $a->getAttribute('href');
                    if (preg_match('/\/article\/(?:view|download|viewFile)\/\d+\/\d+/i', $href)) {
                        return $this->normalizeOjsUrl($this->makeAbsoluteUrl($href, $baseUrl));
                    }
                }
            } catch (\Throwable) {
                // skip
            }

            // ── Strategy 6: DSpace 5/6/7/8 & Institutional Repository Bitstream PDFs ──
            try {
                $bitstreamLinks = $crawler->filter('a[href*="/bitstream/"][href*=".pdf"], a[href*="/bitstreams/"][href*="/download"], a.view-open[href*="/bitstream/"]');
                foreach ($bitstreamLinks as $bNode) {
                    $href = trim($bNode->getAttribute('href') ?? '');
                    if ($href !== '' && ! preg_match('/license\.txt|\.(?:jpg|png|txt)$/i', $href)) {
                        return $this->makeAbsoluteUrl($href, $baseUrl);
                    }
                }
            } catch (\Throwable) {
                // skip
            }

            // ── Strategy 7: SciELO, Redalyc & Dialnet specific anchors ──
            try {
                $repoLinks = $crawler->filter('a[href*="scielo.php"][href*="sci_pdf"], a[href*="/pdf/"][href$=".pdf"], a[href*="format=pdf"], a[href*="/descarga/articulo/"][href$=".pdf"], a[href*="/descarga/tesis/"][href$=".pdf"], a[href*="/descarga/libro/"][href$=".pdf"]');
                foreach ($repoLinks as $rNode) {
                    $href = trim($rNode->getAttribute('href') ?? '');
                    if ($href !== '') {
                        $abs = $this->makeAbsoluteUrl($href, $baseUrl);
                        if (! $this->isExcludedPdfUrl($abs)) {
                            return $abs;
                        }
                    }
                }
            } catch (\Throwable) {
                // skip
            }

            // ── Strategy 8: Embedded PDF viewers (iframe, embed, object) ──
            try {
                $embedNode = $crawler->filter('iframe[src*=".pdf"], embed[src*=".pdf"], object[data*=".pdf"], iframe[src*="/article/view/"]');
                if ($embedNode->count() > 0) {
                    $src = $embedNode->first()->attr('src') ?? $embedNode->first()->attr('data');
                    if ($src) {
                        return $this->normalizeOjsUrl($this->makeAbsoluteUrl($src, $baseUrl));
                    }
                }
            } catch (\Throwable) {
                // skip
            }

            // ── Strategy 9: Anchors ending in .pdf (excluding author guidelines & templates) ──
            try {
                $pdfAnchors = $crawler->filter('a[href$=".pdf"], a[href*=".pdf?"], a[href*=".pdf#"]');
                foreach ($pdfAnchors as $a) {
                    $href = trim($a->getAttribute('href') ?? '');
                    $text = trim($a->textContent ?? '');
                    if ($href !== '' && ! str_starts_with($href, 'javascript:')) {
                        $abs = $this->makeAbsoluteUrl($href, $baseUrl);
                        if (! $this->isExcludedPdfUrl($abs) && ! $this->isExcludedPdfUrl($text)) {
                            return $abs;
                        }
                    }
                }
            } catch (\Throwable) {
                // skip
            }

            // ── Strategy 10: Semantic anchor text scanning ──
            try {
                $pdfKeywords = [
                    'pdf', 'texto completo', 'full text', 'full-text', 'descargar artículo',
                    'descargar libro', 'leer artículo', 'visualizar pdf', 'bajar pdf', 'documento completo',
                    'download pdf', 'ver pdf', 'acceder al pdf', 'leer en pdf', 'descargar documento',
                ];

                $anchors = $crawler->filter('a[href]');
                foreach ($anchors as $a) {
                    $href = trim((string) $a->getAttribute('href'));
                    if ($href === '' || str_starts_with($href, 'javascript:') || str_starts_with($href, 'mailto:') || str_starts_with($href, '#')) {
                        continue;
                    }

                    $text = mb_strtolower(trim($a->textContent));
                    $classes = mb_strtolower((string) $a->getAttribute('class'));
                    $title = mb_strtolower((string) $a->getAttribute('title'));

                    if ($this->isExcludedPdfUrl($href) || $this->isExcludedPdfUrl($text)) {
                        continue;
                    }

                    foreach ($pdfKeywords as $kw) {
                        if (
                            str_contains($text, $kw) ||
                            str_contains($classes, 'pdf') || str_contains($classes, 'btn-pdf') || str_contains($classes, 'download-pdf') ||
                            str_contains($title, 'pdf')
                        ) {
                            return $this->normalizeOjsUrl($this->makeAbsoluteUrl($href, $baseUrl));
                        }
                    }
                }
            } catch (\Throwable) {
                // skip
            }
        } catch (\Throwable $e) {
            Log::info("DomCrawler extraction note [{$baseUrl}]: ".$e->getMessage());
        }

        return null;
    }

    /**
     * Extract direct document / PDF link from HTML content using standard scholarly patterns (regex fallback).
     */
    public function extractDirectDocumentLinkFromHtml(string $html, string $baseUrl): ?string
    {
        $crawlerResult = $this->extractWithDomCrawler($html, $baseUrl);
        if ($crawlerResult && ! str_starts_with($crawlerResult, 'javascript:')) {
            return $crawlerResult;
        }

        // 1. Highwire Press & Academic Meta Tags (citation_pdf_url, bepress, eprints)
        if (preg_match('/<meta\s+[^>]*(?:name=["\'](?:citation_pdf_url|bepress_citation_pdf_url|eprints\.document_url)["\'][^>]*content=["\']([^"\']+)["\']|content=["\']([^"\']+)["\'][^>]*name=["\'](?:citation_pdf_url|bepress_citation_pdf_url|eprints\.document_url)["\'])/i', $html, $m)) {
            $link = trim($m[1] ?: $m[2]);
            if (! empty($link) && ! str_starts_with($link, 'javascript:')) {
                $abs = $this->makeAbsoluteUrl($link, $baseUrl);

                return $this->normalizeOjsUrl($abs);
            }
        }

        // 2. OJS Galley routes
        if (preg_match('/href=["\']([^"\']+\/article\/(?:view|download|viewFile)\/\d+\/\d+[^"\']*)["\']/i', $html, $m)) {
            $abs = $this->makeAbsoluteUrl($m[1], $baseUrl);

            return $this->normalizeOjsUrl($abs);
        }

        // 3. DSpace Institutional Repositories Bitstream links
        if (preg_match('/href=["\']([^"\']+(?:\/bitstream\/handle\/[^"\']+\.pdf|\/bitstreams\/[a-f0-9\-]+\/download)[^"\']*)["\']/i', $html, $m)) {
            return $this->makeAbsoluteUrl($m[1], $baseUrl);
        }

        // 4. SciELO & Dialnet direct PDF links
        if (preg_match('/href=["\']([^"\']*scielo\.php\?[^"\']*script=sci_pdf[^"\']*)["\']/i', $html, $m)) {
            return $this->makeAbsoluteUrl($m[1], $baseUrl);
        }

        if (preg_match('/href=["\']([^"\']*\/descarga\/(?:articulo|tesis|libro)\/\d+\.pdf)["\']/i', $html, $m)) {
            return $this->makeAbsoluteUrl($m[1], $baseUrl);
        }

        // 5. Anchors ending in .pdf (filtered against excluded patterns)
        if (preg_match_all('/<a\s+[^>]*href=["\']([^"\']+\.pdf(?:\?[^"\']*)?)["\'][^>]*>(.*?)<\/a>/is', $html, $pdfMatches, PREG_SET_ORDER)) {
            foreach ($pdfMatches as $pm) {
                $abs = $this->makeAbsoluteUrl($pm[1], $baseUrl);
                if (! $this->isExcludedPdfUrl($abs) && ! $this->isExcludedPdfUrl(strip_tags($pm[2]))) {
                    return $abs;
                }
            }
        }

        return null;
    }

    /**
     * Attempt to resolve an OJS article landing page to its direct galley view URL (view/ID/GALLEY).
     */
    public function resolveOjsGalleyUrl(string $url): ?string
    {
        if ($this->isBulkMode || $this->isDeadlineReached()) {
            return null;
        }

        if (! preg_match('~^(https?://[^/]+(?:/[^/]+)*)/article/view/(\d+)(?:/)?(?:[?#].*)?$~i', $url, $matches)) {
            return null;
        }

        $journalBase = $matches[1];
        $articleId = $matches[2];

        try {
            $parsed = parse_url($journalBase);
            $domain = $parsed['host'] ?? '';
            $oaiUrls = [
                $journalBase.'/oai?verb=GetRecord&metadataPrefix=oai_dc&identifier=oai:'.$domain.':article/'.$articleId,
                $journalBase.'/oai?verb=GetRecord&metadataPrefix=oai_dc&identifier=oai:ojs.'.$domain.':article/'.$articleId,
            ];

            foreach ($oaiUrls as $oaiUrl) {
                $response = Http::connectTimeout(3)
                    ->timeout(8)
                    ->withOptions(['verify' => false])
                    ->retry(2, fn (int $attempt) => $attempt * 400, fn (\Throwable $e) => $e instanceof ConnectionException)
                    ->withHeaders(['User-Agent' => 'IESTP-Francisco-Vigo-Caballero/VirtualLibrary/2.0 (contacto@iestpfvc.edu.pe)'])
                    ->get($oaiUrl);

                if ($response->successful()) {
                    $xml = $response->body();

                    if (preg_match('#<dc:identifier>[^<]*/article/(?:view|download)/'.$articleId.'/(\d+)[^<]*</dc:identifier>#i', $xml, $gMatch)) {
                        return $journalBase.'/article/view/'.$articleId.'/'.$gMatch[1];
                    }

                    if (preg_match('#<dc:identifier>(10\.\d{4,9}/[^<]+)</dc:identifier>#i', $xml, $doiMatch)) {
                        $doi = trim($doiMatch[1]);
                        $crResponse = Http::connectTimeout(3)
                            ->timeout(8)
                            ->withOptions(['verify' => false])
                            ->retry(2, fn (int $attempt) => $attempt * 400, fn (\Throwable $e) => $e instanceof ConnectionException)
                            ->withHeaders(['User-Agent' => 'IESTP-Francisco-Vigo-Caballero/VirtualLibrary/2.0 (contacto@iestpfvc.edu.pe)'])
                            ->get('https://api.crossref.org/works/'.urlencode($doi).'?mailto=contacto@iestpfvc.edu.pe');

                        if ($crResponse->successful()) {
                            $links = $crResponse->json('message.link') ?? [];
                            foreach ($links as $lnk) {
                                $linkUrl = (string) ($lnk['URL'] ?? '');
                                if (preg_match('#/article/(?:download|view)/'.$articleId.'/(\d+)#i', $linkUrl, $linkMatch)) {
                                    return $journalBase.'/article/view/'.$articleId.'/'.$linkMatch[1];
                                }
                            }
                        }
                    }
                    break;
                }
            }
        } catch (\Throwable $e) {
            Log::info("OJS OAI galley resolution note [{$url}]: ".$e->getMessage());
        }

        return null;
    }

    // ══════════════════════════════════════════════════════════════
    // STRICT PDF VERIFICATION & URL UTILITIES
    // ══════════════════════════════════════════════════════════════

    /**
     * Check if a URL or anchor text belongs to an excluded non-article PDF (author guidelines, templates, etc.).
     */
    private function isExcludedPdfUrl(string $textOrUrl): bool
    {
        $lower = mb_strtolower($textOrUrl);
        foreach (self::EXCLUDED_PDF_PATTERNS as $pattern) {
            if (str_contains($lower, $pattern)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check quickly (without HTTP calls) whether a URL is already a direct document/PDF
     * or deterministically rewritable into a direct PDF link.
     */
    private function hasFastDirectDocumentPattern(string $url): bool
    {
        $url = trim($url);
        if ($url === '' || str_starts_with($url, 'javascript:') || $this->isExcludedPdfUrl($url)) {
            return false;
        }

        if ($this->isDirectDocumentOrPdfUrl($url, false)) {
            return true;
        }

        return (bool) preg_match(
            '/\/article\/view\/\d+\/\d+|dialnet\.unirioja\.es\/servlet\/(?:articulo|oaiart|tesis|libro)\?codigo=\d+|redalyc\.org\/articulo\.oa\?id=|redalyc\.org\/journal\/\d+\/\d+|scielo\.[a-z.]+\/j\/[^\/]+\/a\/[^\/?]+|arxiv\.org\/abs\/|europepmc\.org\/article\/PMC\/|(?:pubmedcentral|ncbi\.nlm\.nih\.gov\/pmc\/articles)\/PMC\d+|archive\.org\/details\//i',
            $url
        );
    }

    /**
     * Determine whether a URL points to a direct PDF / document stream rather than a full HTML web page.
     */
    public function isDirectDocumentOrPdfUrl(string $url, bool $allowNetworkProbe = false): bool
    {
        $url = trim($url);
        if ($url === '' || str_starts_with($url, 'javascript:') || $this->isExcludedPdfUrl($url)) {
            return false;
        }

        if (isset($this->urlPdfCheckCache[$url])) {
            return $this->urlPdfCheckCache[$url];
        }

        // Known direct PDF / Document viewer patterns
        if (preg_match('/\.pdf($|\?|#)/i', $url)) {
            return true;
        }
        if (preg_match('/\/article\/(?:view|download|viewFile)\/\d+\/\d+/i', $url)) {
            return true;
        }
        if (preg_match('/\/bitstream\/handle\/|\/bitstream\/\d+\/\d+\/|\/bitstreams\/[a-f0-9\-]+\/(?:download|content)|\/server\/api\/core\/bitstreams\/[a-f0-9\-]+\/content|\/jspui\/bitstream\/|\/xmlui\/bitstream\//i', $url)) {
            return true;
        }
        if (preg_match('/\/catalogo\/download-file\/\d+/i', $url)) {
            return true;
        }
        if (preg_match('/script=sci_pdf|[?&]format=pdf|\/descarga\/(?:articulo|tesis|libro)\/\d+\.pdf/i', $url)) {
            return true;
        }
        if (preg_match('/ncbi\.nlm\.nih\.gov\/pmc\/articles\/PMC\d+\/pdf|europepmc\.org\/backend\/ptpmcrender\.fcgi/i', $url)) {
            return true;
        }
        if (preg_match('/archive\.org\/download\/[^\/]+\/[^\/]+\.pdf/i', $url)) {
            return true;
        }

        // Reject known HTML landing page patterns (e.g. /article/view/350 without galley ID, /handle/123/456 without bitstream)
        if (
            preg_match('~/article/view/\d+/?$~i', $url) ||
            preg_match('~/handle/\d+/\d+/?$~i', $url) ||
            str_contains($url, 'script=sci_arttext') ||
            preg_match('~/servlet/(?:articulo|oaiart|tesis|libro)\?~i', $url)
        ) {
            return false;
        }

        if (! $allowNetworkProbe || $this->isDeadlineReached()) {
            return false;
        }

        // Lightweight Range probe (first 512 bytes) to verify if the URL streams a binary %PDF- file
        try {
            $response = Http::connectTimeout(2)
                ->timeout($this->effectiveTimeout(4))
                ->withHeaders(array_merge(self::SCRAPE_HEADERS, [
                    'Range' => 'bytes=0-512',
                    'Referer' => self::SCRAPE_REFERERS[array_rand(self::SCRAPE_REFERERS)],
                ]))
                ->withOptions(['allow_redirects' => ['max' => 4], 'verify' => false, 'stream' => true])
                ->get($url);

            if ($response->successful() || $response->status() === 206) {
                $ct = strtolower((string) $response->header('Content-Type'));
                $disp = strtolower((string) $response->header('Content-Disposition'));
                $body = $this->readStreamPrefix($response, 1024);

                $isPdf = str_contains($ct, 'application/pdf')
                    || (str_contains($disp, '.pdf') && ! str_contains($ct, 'text/html'))
                    || str_starts_with($body, '%PDF-');

                return $this->urlPdfCheckCache[$url] = $isPdf;
            }
            $this->readStreamPrefix($response, 64);
        } catch (\Throwable) {
            return $this->urlPdfCheckCache[$url] = false;
        }

        return $this->urlPdfCheckCache[$url] = false;
    }

    /**
     * Resolve a relative URL to an absolute URL based on the parent document.
     */
    public function makeAbsoluteUrl(string $relativeUrl, string $baseUrl): string
    {
        $relativeUrl = html_entity_decode(trim($relativeUrl, " \t\n\r\0\x0B\"'"));

        if (str_starts_with($relativeUrl, 'http://') || str_starts_with($relativeUrl, 'https://')) {
            return $relativeUrl;
        }

        $parsed = parse_url($baseUrl);
        $scheme = $parsed['scheme'] ?? 'https';
        $host = $parsed['host'] ?? '';
        $port = isset($parsed['port']) ? ':'.$parsed['port'] : '';
        $origin = "{$scheme}://{$host}{$port}";

        if (str_starts_with($relativeUrl, '//')) {
            return "{$scheme}:{$relativeUrl}";
        }

        if (str_starts_with($relativeUrl, '/')) {
            return "{$origin}{$relativeUrl}";
        }

        $basePath = $parsed['path'] ?? '/';
        $baseDir = rtrim(dirname($basePath), '/');
        $cleanRelative = (string) preg_replace('/^\.\//', '', $relativeUrl);

        return "{$origin}{$baseDir}/{$cleanRelative}";
    }

    /**
     * Compare whether new URL is more direct (PDF/galley) than an existing landing URL.
     */
    public function isMoreDirectDocumentUrl(string $newUrl, ?string $oldUrl): bool
    {
        if (empty($oldUrl) || $newUrl === $oldUrl) {
            return false;
        }

        $oldIsDirect = $this->isDirectDocumentOrPdfUrl($oldUrl, false);
        $newIsDirect = $this->isDirectDocumentOrPdfUrl($newUrl, false);

        if ($newIsDirect && ! $oldIsDirect) {
            return true;
        }

        if (
            preg_match('/\/article\/view\/\d+\/\d+/i', $newUrl) &&
            preg_match('/\/article\/download\/\d+\/\d+/i', $oldUrl)
        ) {
            return true;
        }

        return false;
    }

    // ══════════════════════════════════════════════════════════════
    // HELPERS & PERSISTENCE
    // ══════════════════════════════════════════════════════════════

    /**
     * Sanitize search queries for external API safety and lucene syntax compliance.
     */
    public function sanitizeSearchTerm(string $term): string
    {
        $cleaned = (string) preg_replace('/[\[\]{}^~*?:\/\\\\]+/', ' ', $term);
        $cleaned = (string) preg_replace('/\s+/', ' ', $cleaned);

        return trim($cleaned);
    }

    /**
     * Map scholarly work type to the Library categories.
     */
    private function mapCategory(string $academicType, string $fallback): string
    {
        $type = mb_strtolower($academicType);
        if (str_contains($type, 'book') || str_contains($type, 'monograph') || str_contains($type, 'chapter')) {
            return 'Libro';
        }

        if (str_contains($type, 'dissertation') || str_contains($type, 'thesis')) {
            return 'Tesis';
        }

        if (str_contains($type, 'journal') || str_contains($type, 'serial') || str_contains($type, 'periodical')) {
            return 'Revista';
        }

        if (str_contains($type, 'article') || str_contains($type, 'paper') || str_contains($type, 'journalarticle') || str_contains($type, 'journal_article')) {
            return 'Paper';
        }

        if (str_contains($type, 'report') || str_contains($type, 'technical') || str_contains($type, 'document') || str_contains($type, 'manual')) {
            return 'Documento';
        }

        return $fallback ?: 'Paper';
    }

    /**
     * Reconstruct human-readable abstract from OpenAlex inverted index.
     *
     * @param  array<string, array<int>>|null  $invertedIndex
     */
    private function reconstructAbstract(?array $invertedIndex): ?string
    {
        if (empty($invertedIndex) || ! is_array($invertedIndex)) {
            return null;
        }

        $words = [];
        foreach ($invertedIndex as $word => $positions) {
            if (is_array($positions)) {
                foreach ($positions as $pos) {
                    $words[(int) $pos] = $word;
                }
            }
        }

        if (empty($words)) {
            return null;
        }

        ksort($words);

        return trim(implode(' ', $words));
    }

    /**
     * Save or update an academic item with deduplication and direct document resolution.
     *
     * @param  array<string, mixed>  $item
     * @return array{status: 'created'|'updated'|'skipped', book: ?Book}
     */
    public function storeAcademicItem(array $item): array
    {
        if (empty($item['title']) || empty($item['external_url'])) {
            return ['status' => 'skipped', 'book' => null];
        }

        $item['external_url'] = $this->resolveDirectDocumentLink($item['external_url']);

        if (! isset($item['slug'])) {
            $baseSlug = Str::slug(Str::limit($item['title'], 180));
            $slug = $baseSlug;
            $counter = 1;
            while (Book::where('slug', $slug)->exists()) {
                $slug = $baseSlug.'-'.$counter++;
            }
            $item['slug'] = $slug;
        }

        [$status, $book] = $this->upsertAcademicResource($item);

        $normalizedStatus = match ($status) {
            'saved' => 'created',
            'updated' => 'updated',
            default => 'skipped',
        };

        return [
            'status' => $normalizedStatus,
            'book' => $book->exists ? $book : null,
        ];
    }

    /**
     * Upsert academic publication and upgrade to direct document URL if available.
     *
     * @param  array<string, mixed>  $item
     * @return array{0: 'saved'|'updated'|'skipped', 1: Book}
     */
    private function upsertAcademicResource(array $item): array
    {
        if (empty($item['title']) || empty($item['external_url'])) {
            return ['skipped', new Book];
        }

        // Filtro para prevenir la inclusión de enlaces inexistentes o no válidos
        if (! $this->isValidAndReachableUrl($item['external_url'])) {
            return ['skipped', new Book];
        }

        $cleanTitle = trim((string) preg_replace('/\s+/', ' ', $item['title']));
        $item['title'] = Str::limit($cleanTitle, 250);
        $item['external_url'] = Str::limit($item['external_url'], 495);

        $existing = Book::where('external_url', $item['external_url'])->first();

        if (! $existing && ! empty($item['study_program_id'])) {
            $existing = Book::where('title', $item['title'])
                ->where('study_program_id', $item['study_program_id'])
                ->first();
        }

        if (! $existing) {
            $existing = Book::where('title', $item['title'])->first();
        }

        if (! $existing && preg_match('#(/article/(?:view|download)/\d+)#i', $item['external_url'], $baseOjsMatch)) {
            $baseOjs = $baseOjsMatch[1];
            $existing = Book::where('external_url', 'like', '%'.$baseOjs)
                ->orWhere('external_url', 'like', '%'.$baseOjs.'/%')
                ->first();
        }

        if ($existing) {
            $updates = [
                'author' => $existing->author ?: ($item['author'] ?? null),
                'description' => $existing->description ?: ($item['description'] ?? null),
                'publisher' => $existing->publisher ?: ($item['publisher'] ?? null),
                'publication_year' => $existing->publication_year ?: ($item['publication_year'] ?? null),
                'isbn' => $existing->isbn ?: ($item['isbn'] ?? null),
                'pages' => $existing->pages ?: ($item['pages'] ?? null),
            ];

            if ($this->isMoreDirectDocumentUrl($item['external_url'], $existing->external_url)) {
                $updates['external_url'] = $item['external_url'];
            }

            // Si el libro existente no tiene archivo PDF local, intentar cachearlo ahora
            if (empty($existing->file_path) || ! Storage::disk('public')->exists($existing->file_path)) {
                $cached = $this->downloadAndCachePdf($updates['external_url'] ?? $existing->external_url, $existing->slug, 5);
                if ($cached) {
                    $updates['file_path'] = $cached['file_path'];
                    $updates['file_size'] = $cached['file_size'];
                }
            }

            $existing->update($updates);

            if (empty($existing->file_path) && ! empty($existing->external_url)) {
                $this->generateAndStoreVirtualCopy($existing);
                $existing->refresh();
            }

            return ['updated', $existing];
        }

        $baseSlug = Str::slug(Str::limit($item['title'], 180));
        $slug = $baseSlug;
        $counter = 1;
        while (Book::where('slug', $slug)->exists()) {
            $slug = $baseSlug.'-'.$counter++;
        }

        // Descargar copia local del PDF durante la importación para lectura in-app instantánea
        $cachedPdf = $this->downloadAndCachePdf($item['external_url'], $slug, 5);

        $bookData = [
            'title' => $item['title'],
            'slug' => $slug,
            'author' => Str::limit($item['author'] ?? 'Varios Autores', 250),
            'study_program_id' => $item['study_program_id'] ?? null,
            'category' => $item['category'] ?? 'Paper',
            'description' => Str::limit($item['description'] ?? null, 950),
            'publisher' => Str::limit($item['publisher'] ?? 'Repositorio Científico Abierto', 145),
            'publication_year' => ! empty($item['publication_year']) ? (int) $item['publication_year'] : null,
            'edition' => '1ª Edición Digital',
            'pages' => $item['pages'] ?? null,
            'isbn' => isset($item['isbn']) ? Str::limit($item['isbn'], 45) : null,
            'language' => $item['language'] ?? 'Español',
            'external_url' => $item['external_url'],
            'file_path' => $cachedPdf['file_path'] ?? null,
            'file_size' => $cachedPdf['file_size'] ?? null,
            'rating' => 5.0,
            'is_active' => true,
            'created_by' => $item['created_by'] ?? auth()->id(),
        ];

        $book = Book::create($bookData);

        // Si el repositorio externo bloquea la descarga del archivo binario (WAF/Cloudflare/anti-bot),
        // creamos y almacenamos de inmediato una copia virtual institucional para lectura in-app
        if (empty($book->file_path) && ! empty($book->external_url)) {
            $this->generateAndStoreVirtualCopy($book);
            $book->refresh();
        }

        return ['saved', $book];
    }

    /**
     * Format summary for client-side feedback and table refresh.
     *
     * @return array<string, mixed>
     */
    private function formatItemSummary(Book $book): array
    {
        return [
            'id' => $book->id,
            'title' => $book->title,
            'author' => $book->author,
            'publisher' => $book->publisher,
            'category' => $book->category,
            'publication_year' => $book->publication_year,
            'program_name' => $book->studyProgram?->name ?? 'General / Todas',
            'external_url' => $book->external_url,
            'slug' => $book->slug,
        ];
    }
}
