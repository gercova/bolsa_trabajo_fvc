<?php

namespace App\Exports;

use App\Models\Area;
use App\Models\StudyProgram;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class AdmissionDataSheetExport implements FromArray, ShouldAutoSize, WithHeadings, WithStyles, WithTitle
{
    /** @var Collection<int, StudyProgram> */
    private Collection $programs;

    public function __construct()
    {
        $this->programs = StudyProgram::where('is_active', true)->orderBy('id')->get(['id', 'name']);
    }

    public function title(): string
    {
        return 'Plantilla de Importación';
    }

    /**
     * @return array<int, string>
     */
    public function headings(): array
    {
        $headers = [
            'Periodo',
            'Proceso',
            'Tipo',
            'Actividad',
            'Fecha Examen',
            'Inicio Inscripción',
            'Fin Inscripción',
            'Costo Inscripción (S/)',
            'Costo Matrícula (S/)',
            'Cuota Mensual (S/)',
            'Duración',
            'Área Responsable',
            'Total Vacantes',
            'Indicaciones',
            'Estado',
        ];

        foreach ($this->programs as $program) {
            $headers[] = "Vacantes: {$program->name}";
        }

        $headers[] = 'Fechas Simulacros (CEPRE)';

        return $headers;
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    public function array(): array
    {
        $sampleArea = Area::value('name') ?? '';
        $slotCount = $this->programs->count();

        $examSlots = $slotCount > 0 ? array_fill(0, $slotCount, 25) : [];
        $cepreSlots = $slotCount > 0 ? array_fill(0, $slotCount, 20) : [];

        return [
            array_merge([
                '2026-I',
                'admisión',
                'ordinario',
                'Examen General de Admisión Ordinario 2026-I',
                '2026-03-28',
                '2026-02-01',
                '2026-03-25',
                150.00,
                0.00,
                0.00,
                'Día único',
                $sampleArea,
                $slotCount > 0 ? $slotCount * 25 : 125,
                'Presentarse con DNI original y carné de postulante 30 minutos antes.',
                'SI',
            ], $examSlots, ['']),
            array_merge([
                '2026-I',
                'cepre',
                'ordinario',
                'Ciclo Regular CEPRE-FVC 2026-I (Preparatorio)',
                '2026-03-20',
                '2026-01-05',
                '2026-01-31',
                50.00,
                100.00,
                120.00,
                '12 semanas',
                $sampleArea,
                $slotCount > 0 ? $slotCount * 20 : 100,
                'Incluye material de estudio y evaluaciones semanales de ingreso directo.',
                'SI',
            ], $cepreSlots, ['2026-02-07; 2026-03-07']),
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        $lastCol = Coordinate::stringFromColumnIndex(16 + $this->programs->count());

        $sheet->getStyle("A1:{$lastCol}1")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '4F46E5']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);

        $sheet->getStyle("A2:{$lastCol}3")->applyFromArray([
            'borders' => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']],
            ],
        ]);

        $sheet->getRowDimension(1)->setRowHeight(26);

        return [];
    }
}
