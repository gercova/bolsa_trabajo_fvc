<?php

namespace App\Exports;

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

class EnrollmentScheduleDataSheetExport implements FromArray, ShouldAutoSize, WithHeadings, WithStyles, WithTitle
{
    /** @var Collection<int, StudyProgram> */
    private Collection $programs;

    public function __construct()
    {
        $this->programs = StudyProgram::where('is_active', true)->orderBy('id')->get(['id', 'name']);
    }

    public function title(): string
    {
        return 'Plantilla de Matrículas';
    }

    /**
     * @return array<int, string>
     */
    public function headings(): array
    {
        $headers = [
            'Período Académico',
            'Tipo Matrícula',
            'Costo Matrícula (S/)',
            'Fecha Inicio',
            'Fecha Cierre',
            'Observaciones',
            'Estado',
        ];

        foreach ($this->programs as $program) {
            $headers[] = "Cupos: {$program->name}";
        }

        return $headers;
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    public function array(): array
    {
        $slotCount = $this->programs->count();
        $ordinarySlots = $slotCount > 0 ? array_fill(0, $slotCount, 40) : [];
        $extraordinarySlots = $slotCount > 0 ? array_fill(0, $slotCount, 10) : [];

        return [
            array_merge([
                '2026-I',
                'ordinaria',
                120.00,
                '2026-03-02',
                '2026-03-20',
                'Matrícula regular para estudiantes promovidos e ingresantes.',
                'SI',
            ], $ordinarySlots),
            array_merge([
                '2026-I',
                'extraordinaria',
                150.00,
                '2026-03-23',
                '2026-03-31',
                'Matrícula extemporánea previa presentación de FUT en Mesa de Partes.',
                'SI',
            ], $extraordinarySlots),
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        $lastCol = Coordinate::stringFromColumnIndex(7 + $this->programs->count());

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
