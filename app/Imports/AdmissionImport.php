<?php

namespace App\Imports;

use App\Imports\Concerns\ParsesSpreadsheetValues;
use App\Models\Admission;
use App\Models\Area;
use App\Models\StudyProgram;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithStartRow;

class AdmissionImport implements ToCollection, WithStartRow
{
    use ParsesSpreadsheetValues;

    public int $createdCount = 0;

    public int $updatedCount = 0;

    public int $detailCount = 0;

    public int $skippedCount = 0;

    public int $processedRows = 0;

    /** @var array<int, string> */
    public array $errors = [];

    /** @var array<string, int> */
    private array $programLookup = [];

    /** @var array<int, int> */
    private array $orderedProgramIds = [];

    /** @var array<string, int> */
    private array $areaLookup = [];

    public function __construct(
        private readonly ?string $defaultProcess = null,
    ) {
        $programs = StudyProgram::orderBy('id')->get(['id', 'name', 'slug']);
        foreach ($programs as $program) {
            $this->orderedProgramIds[] = (int) $program->id;
            $this->programLookup[$this->normalizeToken($program->name)] = (int) $program->id;
            if (! empty($program->slug)) {
                $this->programLookup[$this->normalizeToken($program->slug)] = (int) $program->id;
            }
        }

        $areas = Area::all(['id', 'name']);
        foreach ($areas as $area) {
            $this->areaLookup[$this->normalizeToken($area->name)] = (int) $area->id;
        }
    }

    public function startRow(): int
    {
        return 1;
    }

    public function collection(Collection $rows): void
    {
        if ($rows->isEmpty()) {
            $this->errors[] = 'El archivo está vacío o no contiene filas legibles.';

            return;
        }

        $firstRow = $rows->first();
        $hasHeaderRow = $this->looksLikeHeaderRow($firstRow);
        $columnMap = $hasHeaderRow
            ? $this->buildHeaderMap($firstRow)
            : $this->buildDefaultPositionalMap();

        $validatedPayloads = [];
        $seenKeys = [];

        foreach ($rows as $index => $row) {
            $excelRow = $index + 1;

            if ($hasHeaderRow && $index === 0) {
                continue;
            }

            if ($this->isRowCompletelyEmpty($row)) {
                continue;
            }

            $this->processedRows++;
            $result = $this->validateAndPrepareRow($row, $excelRow, $columnMap);

            if (! empty($result['errors'])) {
                $this->skippedCount++;
                foreach ($result['errors'] as $errorMsg) {
                    $this->errors[] = "Fila {$excelRow}: {$errorMsg}";
                }

                continue;
            }

            $payload = $result['payload'];
            $uniqueKey = mb_strtolower("{$payload['attributes']['period']}|{$payload['attributes']['process']}|{$payload['attributes']['type']}|{$payload['attributes']['activity']}", 'UTF-8');

            if (isset($seenKeys[$uniqueKey])) {
                $this->skippedCount++;
                $this->errors[] = "Fila {$excelRow}: Registro duplicado dentro del archivo (ya procesado en la fila {$seenKeys[$uniqueKey]}).";

                continue;
            }

            $seenKeys[$uniqueKey] = $excelRow;
            $validatedPayloads[] = $payload;
        }

        if ($this->processedRows === 0) {
            $this->errors[] = 'No se encontraron filas de datos para importar.';

            return;
        }

        if (empty($validatedPayloads)) {
            return;
        }

        DB::transaction(function () use ($validatedPayloads): void {
            foreach ($validatedPayloads as $item) {
                $existing = Admission::where([
                    'period' => $item['attributes']['period'],
                    'process' => $item['attributes']['process'],
                    'type' => $item['attributes']['type'],
                    'activity' => $item['attributes']['activity'],
                ])->first();

                if ($existing) {
                    $existing->update($item['attributes']);
                    $admission = $existing;
                    $this->updatedCount++;
                } else {
                    $admission = Admission::create($item['attributes']);
                    $this->createdCount++;
                }

                if (! empty($item['programs'])) {
                    $admission->admissionDetail()->delete();
                    foreach ($item['programs'] as $programId => $vacancies) {
                        $admission->admissionDetail()->create([
                            'program_id' => $programId,
                            'vacancies' => $vacancies,
                        ]);
                        $this->detailCount++;
                    }
                }
            }
        });
    }

    private function looksLikeHeaderRow(Collection $row): bool
    {
        $headerTokens = [];
        foreach ($row as $cell) {
            $token = $this->normalizeToken($this->cleanString($cell));
            if ($token !== '') {
                $headerTokens[] = $token;
            }
        }

        $knownHeaders = [
            'periodo', 'period', 'periodo_academico', 'proceso', 'process',
            'tipo', 'type', 'actividad', 'activity', 'fecha_examen', 'exam_date',
        ];

        return count(array_intersect($headerTokens, $knownHeaders)) >= 2;
    }

    /**
     * @return array{fields: array<string, int>, programs: array<int, int>}
     */
    private function buildDefaultPositionalMap(): array
    {
        $map = [
            'fields' => [
                'period' => 0,
                'process' => 1,
                'type' => 2,
                'activity' => 3,
                'exam_date' => 4,
                'inscription_start_date' => 5,
                'inscription_end_date' => 6,
                'price' => 7,
                'tuition_fee' => 8,
                'monthly_fee' => 9,
                'duration' => 10,
                'area' => 11,
                'total_vacancies' => 12,
                'indications' => 13,
                'is_active' => 14,
            ],
            'programs' => [],
        ];

        $colOffset = 15;
        foreach ($this->orderedProgramIds as $programId) {
            $map['programs'][$colOffset] = $programId;
            $colOffset++;
        }

        return $map;
    }

    /**
     * @return array{fields: array<string, int>, programs: array<int, int>}
     */
    private function buildHeaderMap(Collection $headerRow): array
    {
        $aliases = [
            'periodo' => 'period',
            'period' => 'period',
            'periodo_academico' => 'period',
            'proceso' => 'process',
            'process' => 'process',
            'tipo' => 'type',
            'type' => 'type',
            'tipo_de_convocatoria' => 'type',
            'tipo_convocatoria' => 'type',
            'actividad' => 'activity',
            'activity' => 'activity',
            'nombre_actividad' => 'activity',
            'nombre_de_la_actividad' => 'activity',
            'descripcion' => 'activity',
            'fecha_examen' => 'exam_date',
            'fecha_de_examen' => 'exam_date',
            'exam_date' => 'exam_date',
            'simulacros' => 'mock_exam_dates',
            'fechas_simulacros' => 'mock_exam_dates',
            'fechas_de_simulacros' => 'mock_exam_dates',
            'fechas_simulacros_cepre' => 'mock_exam_dates',
            'mock_exam_dates' => 'mock_exam_dates',
            'fecha_inicio_inscripcion' => 'inscription_start_date',
            'inicio_inscripcion' => 'inscription_start_date',
            'inscription_start_date' => 'inscription_start_date',
            'fecha_fin_inscripcion' => 'inscription_end_date',
            'fin_inscripcion' => 'inscription_end_date',
            'cierre_inscripcion' => 'inscription_end_date',
            'inscription_end_date' => 'inscription_end_date',
            'precio' => 'price',
            'price' => 'price',
            'costo_inscripcion' => 'price',
            'costo_inscripcion_s' => 'price',
            'derecho_inscripcion' => 'price',
            'derecho_inscripcion_s' => 'price',
            'costo_matricula' => 'tuition_fee',
            'costo_matricula_s' => 'tuition_fee',
            'matricula' => 'tuition_fee',
            'tuition_fee' => 'tuition_fee',
            'cuota_mensual' => 'monthly_fee',
            'cuota_mensual_s' => 'monthly_fee',
            'mensualidad' => 'monthly_fee',
            'monthly_fee' => 'monthly_fee',
            'duracion' => 'duration',
            'duration' => 'duration',
            'duracion_del_ciclo' => 'duration',
            'area' => 'area',
            'area_id' => 'area',
            'area_responsable' => 'area',
            'vacantes_totales' => 'total_vacancies',
            'total_vacantes' => 'total_vacancies',
            'total_vacancies' => 'total_vacancies',
            'vacantes' => 'total_vacancies',
            'indicaciones' => 'indications',
            'indications' => 'indications',
            'estado' => 'is_active',
            'activo' => 'is_active',
            'is_active' => 'is_active',
            'vacantes_programas' => 'programs_text',
            'programas_vacantes' => 'programs_text',
        ];

        $fields = [];
        $programs = [];

        foreach ($headerRow as $colIdx => $cell) {
            $token = $this->normalizeToken($this->cleanString($cell));
            if ($token === '') {
                continue;
            }

            if (isset($aliases[$token])) {
                $fields[$aliases[$token]] = (int) $colIdx;

                continue;
            }

            $stripped = preg_replace('/^(vacantes_|programa_)/', '', $token) ?? $token;
            if (isset($this->programLookup[$token])) {
                $programs[(int) $colIdx] = $this->programLookup[$token];
            } elseif (isset($this->programLookup[$stripped])) {
                $programs[(int) $colIdx] = $this->programLookup[$stripped];
            }
        }

        return [
            'fields' => $fields,
            'programs' => $programs,
        ];
    }

    /**
     * @param  array{fields: array<string, int>, programs: array<int, int>}  $columnMap
     * @return array{errors: array<int, string>, payload?: array{attributes: array<string, mixed>, programs: array<int, int>}}
     */
    private function validateAndPrepareRow(Collection $row, int $excelRow, array $columnMap): array
    {
        $errors = [];
        $get = fn (string $field): mixed => isset($columnMap['fields'][$field])
            ? ($row[$columnMap['fields'][$field]] ?? null)
            : null;

        // 1. Period
        $period = $this->cleanString($get('period'));
        if ($period === null) {
            $errors[] = 'El campo Período es obligatorio.';
        } elseif (mb_strlen($period, 'UTF-8') > 20) {
            $errors[] = 'El Período no debe exceder los 20 caracteres.';
        }

        // 2. Process (admisión | cepre | matrícula)
        $rawProcess = $this->cleanString($get('process'));
        $process = $this->normalizeProcess($rawProcess ?? $this->defaultProcess);
        if ($process === null) {
            $errors[] = $rawProcess !== null
                ? "Proceso inválido '{$rawProcess}'. Valores permitidos: admisión o cepre."
                : 'El campo Proceso es obligatorio (admisión o cepre).';
        }

        // 3. Type (ordinario | extraordinario)
        $rawType = $this->cleanString($get('type'));
        $type = $this->normalizeType($rawType);
        if ($type === null) {
            $errors[] = $rawType !== null
                ? "Tipo de convocatoria inválido '{$rawType}'. Valores permitidos: ordinario o extraordinario."
                : 'El campo Tipo es obligatorio (ordinario o extraordinario).';
        }

        // 4. Activity
        $activity = $this->cleanString($get('activity'));
        if ($activity === null) {
            $errors[] = 'El nombre de la Actividad es obligatorio.';
        } elseif (mb_strlen($activity, 'UTF-8') > 255) {
            $errors[] = 'La Actividad no debe exceder los 255 caracteres.';
        }

        // 5. Dates
        $examDate = $this->parseStrictDate($get('exam_date'));
        if ($examDate === null) {
            $errors[] = 'La Fecha de Examen es obligatoria y debe tener un formato válido (YYYY-MM-DD o DD/MM/YYYY).';
        }

        $rawStartDate = $get('inscription_start_date');
        $startDate = $this->parseStrictDate($rawStartDate);
        if ($startDate === null && $this->cleanString($rawStartDate) !== null) {
            $errors[] = 'La Fecha de Inicio de Inscripción debe tener un formato válido (YYYY-MM-DD o DD/MM/YYYY).';
        }

        $rawEndDate = $get('inscription_end_date');
        $endDate = $this->parseStrictDate($rawEndDate);
        if ($endDate === null && $this->cleanString($rawEndDate) !== null) {
            $errors[] = 'La Fecha de Fin de Inscripción debe tener un formato válido (YYYY-MM-DD o DD/MM/YYYY).';
        } elseif ($endDate !== null && $startDate !== null && $endDate < $startDate) {
            $errors[] = "La Fecha de Fin de Inscripción ({$endDate}) debe ser igual o posterior al inicio ({$startDate}).";
        }

        $mockExamDates = [];
        $rawMockDates = $get('mock_exam_dates');
        foreach (preg_split('/[;,|\n]+/', (string) $rawMockDates) ?: [] as $rawMockDate) {
            if (trim($rawMockDate) === '') {
                continue;
            }
            $mockDate = $this->parseStrictDate($rawMockDate);
            if ($mockDate === null) {
                $errors[] = "Fecha de simulacro inválida '".trim($rawMockDate)."'. Use YYYY-MM-DD o DD/MM/YYYY, separando varias con punto y coma (;).";

                continue;
            }
            $mockExamDates[] = $mockDate;
        }
        $mockExamDates = array_values(array_unique($mockExamDates));
        sort($mockExamDates);
        if (! empty($mockExamDates) && $process !== null && $process !== 'cepre') {
            $errors[] = 'Las Fechas de Simulacros solo aplican a cursos preparatorios (CEPRE).';
        }

        // 6. Fees
        $rawPrice = $get('price');
        $priceResult = $this->parseNonNegativeDecimal($rawPrice);
        if (! $priceResult['valid']) {
            $errors[] = 'El Costo de Inscripción debe ser un valor numérico mayor o igual a 0.';
        }

        $rawTuition = $get('tuition_fee');
        $tuitionResult = $this->parseNonNegativeDecimal($rawTuition);
        if (! $tuitionResult['valid']) {
            $errors[] = 'El Costo de Matrícula debe ser un valor numérico mayor o igual a 0.';
        }

        $rawMonthly = $get('monthly_fee');
        $monthlyResult = $this->parseNonNegativeDecimal($rawMonthly);
        if (! $monthlyResult['valid']) {
            $errors[] = 'La Cuota Mensual debe ser un valor numérico mayor o igual a 0.';
        }

        $duration = $this->cleanString($get('duration'));
        if ($duration !== null && mb_strlen($duration, 'UTF-8') > 100) {
            $errors[] = 'La Duración no debe exceder los 100 caracteres.';
        }

        // Preparatory courses (CEPRE) specific requirements
        if ($process === 'cepre') {
            if ($duration === null) {
                $errors[] = 'Para cursos preparatorios (CEPRE), la Duración del ciclo es obligatoria.';
            }
            if ($tuitionResult['valid'] && $tuitionResult['value'] === null) {
                $errors[] = 'Para cursos preparatorios (CEPRE), el Costo de Matrícula es obligatorio.';
            }
            if ($monthlyResult['valid'] && $monthlyResult['value'] === null) {
                $errors[] = 'Para cursos preparatorios (CEPRE), la Cuota Mensual es obligatoria.';
            }
        }

        // 7. Area lookup
        $areaId = null;
        $rawArea = $this->cleanString($get('area'));
        if ($rawArea !== null) {
            if (ctype_digit($rawArea) && Area::where('id', (int) $rawArea)->exists()) {
                $areaId = (int) $rawArea;
            } else {
                $areaToken = $this->normalizeToken($rawArea);
                if (isset($this->areaLookup[$areaToken])) {
                    $areaId = $this->areaLookup[$areaToken];
                } else {
                    $errors[] = "El Área '{$rawArea}' no existe en el sistema.";
                }
            }
        }

        // 8. Total vacancies & per-program vacancies
        $totalVacanciesResult = $this->parseNonNegativeInt($get('total_vacancies'));
        if (! $totalVacanciesResult['valid']) {
            $errors[] = 'El Total de Vacantes debe ser un número entero mayor o igual a 0.';
        }

        $programVacancies = [];
        foreach ($columnMap['programs'] as $colIdx => $programId) {
            $rawCell = $row[$colIdx] ?? null;
            if ($rawCell === null || trim((string) $rawCell) === '') {
                continue;
            }
            $slotResult = $this->parseNonNegativeInt($rawCell);
            if (! $slotResult['valid'] || $slotResult['value'] === null) {
                $errors[] = "La columna de vacantes del programa #{$programId} debe contener un entero mayor o igual a 0.";

                continue;
            }
            $programVacancies[$programId] = $slotResult['value'];
        }

        $programsText = $this->cleanString($get('programs_text'));
        if ($programsText !== null) {
            foreach (preg_split('/[|;\n]+/', $programsText) ?: [] as $pair) {
                $pair = trim($pair);
                if ($pair === '') {
                    continue;
                }
                if (! str_contains($pair, ':')) {
                    $errors[] = "Formato inválido en vacantes por programa ('{$pair}'). Use 'Programa: Cantidad'.";

                    continue;
                }
                [$progName, $progCount] = array_map('trim', explode(':', $pair, 2));
                $progToken = $this->normalizeToken($progName);
                if (! isset($this->programLookup[$progToken])) {
                    $errors[] = "El programa de estudios '{$progName}' no existe en el sistema.";

                    continue;
                }
                $countResult = $this->parseNonNegativeInt($progCount);
                if (! $countResult['valid'] || $countResult['value'] === null) {
                    $errors[] = "La cantidad de vacantes para '{$progName}' debe ser un entero mayor o igual a 0.";

                    continue;
                }
                $programVacancies[$this->programLookup[$progToken]] = $countResult['value'];
            }
        }

        $programSum = array_sum($programVacancies);
        $totalVacancies = $totalVacanciesResult['value'] ?? 0;
        if ($totalVacancies === 0 && $programSum > 0) {
            $totalVacancies = $programSum;
        } elseif ($totalVacancies > 0 && $programSum > $totalVacancies) {
            $errors[] = "La suma de vacantes por programa ({$programSum}) excede el Total de Vacantes ({$totalVacancies}).";
        }

        // 9. Active flag
        $activeResult = $this->parseBooleanFlag($get('is_active'), true);
        if (! $activeResult['valid']) {
            $errors[] = 'El Estado debe ser SI/NO o Activo/Inactivo.';
        }

        if (! empty($errors)) {
            return ['errors' => $errors];
        }

        // Files without the column must not erase mock exam dates already saved.
        $mockExamAttributes = isset($columnMap['fields']['mock_exam_dates'])
            ? ['mock_exam_dates' => $mockExamDates ?: null]
            : [];

        return [
            'errors' => [],
            'payload' => [
                'attributes' => [
                    ...$mockExamAttributes,
                    'period' => $period,
                    'process' => $process,
                    'type' => $type,
                    'activity' => $activity,
                    'exam_date' => $examDate,
                    'inscription_start_date' => $startDate,
                    'inscription_end_date' => $endDate,
                    'price' => $priceResult['value'] ?? 0.0,
                    'tuition_fee' => $tuitionResult['value'] ?? 0.0,
                    'monthly_fee' => $monthlyResult['value'] ?? 0.0,
                    'duration' => $duration,
                    'area_id' => $areaId,
                    'total_vacancies' => $totalVacancies,
                    'indications' => $this->cleanString($get('indications')),
                    'is_active' => $activeResult['value'],
                ],
                'programs' => $programVacancies,
            ],
        ];
    }

    private function normalizeProcess(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $token = $this->normalizeToken($value);

        return match ($token) {
            'admision', 'examen', 'examen_de_admision', 'admision_general' => 'admisión',
            'cepre', 'ciclo_cepre', 'curso_preparatorio', 'preparatorio', 'pre' => 'cepre',
            'matricula', 'matriculas' => 'matrícula',
            default => null,
        };
    }

    private function normalizeType(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $token = $this->normalizeToken($value);

        return match ($token) {
            'ordinario', 'ordinaria', 'regular' => 'ordinario',
            'extraordinario', 'extraordinaria', 'especial' => 'extraordinario',
            default => null,
        };
    }
}
