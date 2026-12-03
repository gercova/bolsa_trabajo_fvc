<?php

namespace App\Imports;

use App\Imports\Concerns\ParsesSpreadsheetValues;
use App\Models\EnrollmentSchedule;
use App\Models\StudyProgram;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithStartRow;

class EnrollmentScheduleImport implements ToCollection, WithStartRow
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

    public function __construct()
    {
        $programs = StudyProgram::orderBy('id')->get(['id', 'name', 'slug']);
        foreach ($programs as $program) {
            $this->orderedProgramIds[] = (int) $program->id;
            $this->programLookup[$this->normalizeToken($program->name)] = (int) $program->id;
            if (! empty($program->slug)) {
                $this->programLookup[$this->normalizeToken($program->slug)] = (int) $program->id;
            }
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
            $result = $this->validateAndPrepareRow($row, $columnMap);

            if (! empty($result['errors'])) {
                $this->skippedCount++;
                foreach ($result['errors'] as $errorMsg) {
                    $this->errors[] = "Fila {$excelRow}: {$errorMsg}";
                }

                continue;
            }

            $payload = $result['payload'];
            $uniqueKey = mb_strtolower("{$payload['attributes']['academic_period']}|{$payload['attributes']['enrollment_type']}", 'UTF-8');

            if (isset($seenKeys[$uniqueKey])) {
                $this->skippedCount++;
                $this->errors[] = "Fila {$excelRow}: Cronograma duplicado dentro del archivo (ya procesado en la fila {$seenKeys[$uniqueKey]}).";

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
                $existing = EnrollmentSchedule::where([
                    'academic_period' => $item['attributes']['academic_period'],
                    'enrollment_type' => $item['attributes']['enrollment_type'],
                ])->first();

                if ($existing) {
                    $existing->update($item['attributes']);
                    $schedule = $existing;
                    $this->updatedCount++;
                } else {
                    $schedule = EnrollmentSchedule::create($item['attributes']);
                    $this->createdCount++;
                }

                if (! empty($item['details'])) {
                    $schedule->details()->delete();
                    foreach ($item['details'] as $detail) {
                        $schedule->details()->create($detail);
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
            'periodo_academico', 'academic_period', 'periodo',
            'tipo_matricula', 'tipo_de_matricula', 'enrollment_type', 'tipo',
            'fecha_inicio', 'start_date', 'fecha_cierre', 'end_date',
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
                'academic_period' => 0,
                'enrollment_type' => 1,
                'enrollment_fee' => 2,
                'start_date' => 3,
                'end_date' => 4,
                'observations' => 5,
                'is_active' => 6,
            ],
            'programs' => [],
        ];

        $colOffset = 7;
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
            'periodo_academico' => 'academic_period',
            'academic_period' => 'academic_period',
            'periodo' => 'academic_period',
            'tipo_matricula' => 'enrollment_type',
            'tipo_de_matricula' => 'enrollment_type',
            'enrollment_type' => 'enrollment_type',
            'tipo' => 'enrollment_type',
            'costo_matricula' => 'enrollment_fee',
            'costo_matricula_s' => 'enrollment_fee',
            'derecho_matricula' => 'enrollment_fee',
            'derecho_de_matricula' => 'enrollment_fee',
            'enrollment_fee' => 'enrollment_fee',
            'monto' => 'enrollment_fee',
            'fecha_inicio' => 'start_date',
            'fecha_de_inicio' => 'start_date',
            'inicio' => 'start_date',
            'start_date' => 'start_date',
            'fecha_cierre' => 'end_date',
            'fecha_fin' => 'end_date',
            'fecha_de_cierre' => 'end_date',
            'cierre' => 'end_date',
            'end_date' => 'end_date',
            'observaciones' => 'observations',
            'observations' => 'observations',
            'indicaciones' => 'observations',
            'estado' => 'is_active',
            'activo' => 'is_active',
            'is_active' => 'is_active',
            'cupos_programas' => 'programs_text',
            'cupos_por_programa' => 'programs_text',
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

            $stripped = preg_replace('/^(cupos_|vacantes_|programa_)/', '', $token) ?? $token;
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
     * @return array{errors: array<int, string>, payload?: array{attributes: array<string, mixed>, details: array<int, array<string, mixed>>}}
     */
    private function validateAndPrepareRow(Collection $row, array $columnMap): array
    {
        $errors = [];
        $get = fn (string $field): mixed => isset($columnMap['fields'][$field])
            ? ($row[$columnMap['fields'][$field]] ?? null)
            : null;

        // 1. Academic Period
        $period = $this->cleanString($get('academic_period'));
        if ($period === null) {
            $errors[] = 'El Período Académico es obligatorio.';
        } elseif (mb_strlen($period, 'UTF-8') > 30) {
            $errors[] = 'El Período Académico no puede exceder los 30 caracteres.';
        }

        // 2. Enrollment Type
        $rawType = $this->cleanString($get('enrollment_type'));
        $enrollmentType = $this->normalizeEnrollmentType($rawType);
        if ($enrollmentType === null) {
            $errors[] = $rawType !== null
                ? "Tipo de matrícula inválido '{$rawType}'. Valores permitidos: ordinaria o extraordinaria."
                : 'El Tipo de Matrícula es obligatorio (ordinaria o extraordinaria).';
        }

        // 3. Fee
        $feeResult = $this->parseNonNegativeDecimal($get('enrollment_fee'));
        if (! $feeResult['valid'] || $feeResult['value'] === null) {
            $errors[] = 'El Costo de Matrícula es obligatorio y debe ser un número mayor o igual a 0.';
        }

        // 4. Dates
        $startDate = $this->parseStrictDate($get('start_date'));
        if ($startDate === null) {
            $errors[] = 'La Fecha de Inicio es obligatoria y debe tener un formato válido (YYYY-MM-DD o DD/MM/YYYY).';
        }

        $endDate = $this->parseStrictDate($get('end_date'));
        if ($endDate === null) {
            $errors[] = 'La Fecha de Cierre es obligatoria y debe tener un formato válido (YYYY-MM-DD o DD/MM/YYYY).';
        } elseif ($startDate !== null && $endDate < $startDate) {
            $errors[] = "La Fecha de Cierre ({$endDate}) debe ser igual o posterior a la Fecha de Inicio ({$startDate}).";
        }

        // 5. Observations
        $observations = $this->cleanString($get('observations'));
        if ($observations !== null && mb_strlen($observations, 'UTF-8') > 1000) {
            $errors[] = 'Las Observaciones no pueden exceder los 1000 caracteres.';
        }

        // 6. Active flag
        $activeResult = $this->parseBooleanFlag($get('is_active'), true);
        if (! $activeResult['valid']) {
            $errors[] = 'El Estado debe ser SI/NO o Activo/Inactivo.';
        }

        // 7. Program slots
        $details = [];
        foreach ($columnMap['programs'] as $colIdx => $programId) {
            $rawCell = $row[$colIdx] ?? null;
            if ($rawCell === null || trim((string) $rawCell) === '') {
                continue;
            }
            $slotResult = $this->parseNonNegativeInt($rawCell);
            if (! $slotResult['valid'] || $slotResult['value'] === null) {
                $errors[] = "La columna de cupos del programa #{$programId} debe contener un entero mayor o igual a 0.";

                continue;
            }
            $details[$programId] = [
                'program_id' => $programId,
                'available_slots' => $slotResult['value'],
                'observations' => null,
            ];
        }

        $programsText = $this->cleanString($get('programs_text'));
        if ($programsText !== null) {
            foreach (preg_split('/[|;\n]+/', $programsText) ?: [] as $pair) {
                $pair = trim($pair);
                if ($pair === '') {
                    continue;
                }
                if (! str_contains($pair, ':')) {
                    $errors[] = "Formato inválido en cupos por programa ('{$pair}'). Use 'Programa: Cupos'.";

                    continue;
                }
                [$progName, $progSlots] = array_map('trim', explode(':', $pair, 2));
                $progToken = $this->normalizeToken($progName);
                if (! isset($this->programLookup[$progToken])) {
                    $errors[] = "El programa de estudios '{$progName}' no existe en el sistema.";

                    continue;
                }
                $slotsResult = $this->parseNonNegativeInt($progSlots);
                if (! $slotsResult['valid'] || $slotsResult['value'] === null) {
                    $errors[] = "La cantidad de cupos para '{$progName}' debe ser un entero mayor o igual a 0.";

                    continue;
                }
                $pid = $this->programLookup[$progToken];
                $details[$pid] = [
                    'program_id' => $pid,
                    'available_slots' => $slotsResult['value'],
                    'observations' => null,
                ];
            }
        }

        if (! empty($errors)) {
            return ['errors' => $errors];
        }

        return [
            'errors' => [],
            'payload' => [
                'attributes' => [
                    'academic_period' => $period,
                    'enrollment_type' => $enrollmentType,
                    'enrollment_fee' => $feeResult['value'],
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                    'observations' => $observations,
                    'is_active' => $activeResult['value'],
                ],
                'details' => array_values($details),
            ],
        ];
    }

    private function normalizeEnrollmentType(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $token = $this->normalizeToken($value);

        return match ($token) {
            'ordinaria', 'ordinario', 'regular' => 'ordinaria',
            'extraordinaria', 'extraordinario', 'extemporanea', 'fut' => 'extraordinaria',
            default => null,
        };
    }
}
