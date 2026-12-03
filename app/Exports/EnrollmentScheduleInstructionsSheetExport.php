<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class EnrollmentScheduleInstructionsSheetExport implements FromArray, ShouldAutoSize, WithStyles, WithTitle
{
    public function title(): string
    {
        return 'Guía e Instrucciones';
    }

    /**
     * @return array<int, array<int, string>>
     */
    public function array(): array
    {
        return [
            ['GUÍA DE IMPORTACIÓN — CRONOGRAMAS DE MATRÍCULA', '', '', '', ''],
            ['Formatos compatibles: Microsoft Excel (.xlsx, .xls) y CSV (.csv)', '', '', '', ''],
            ['', '', '', '', ''],
            ['Columna', 'Encabezado', 'Requerido', 'Reglas de Validación', 'Ejemplo'],
            ['A', 'Período Académico', 'SÍ', 'Texto de hasta 30 caracteres.', '2026-I'],
            ['B', 'Tipo Matrícula', 'SÍ', 'Debe ser ordinaria o extraordinaria.', 'ordinaria / extraordinaria'],
            ['C', 'Costo Matrícula (S/)', 'SÍ', 'Valor numérico mayor o igual a 0.', '120.00'],
            ['D', 'Fecha Inicio', 'SÍ', 'Fecha válida YYYY-MM-DD, DD/MM/YYYY o fecha Excel.', '2026-03-02'],
            ['E', 'Fecha Cierre', 'SÍ', 'Fecha válida igual o posterior a la Fecha Inicio.', '2026-03-20'],
            ['F', 'Observaciones', 'No', 'Texto opcional de hasta 1000 caracteres.', 'Presentar recibo de pago.'],
            ['G', 'Estado', 'No', 'SI/NO o Activo/Inactivo (por defecto SI).', 'SI'],
            ['H+', 'Cupos: <Programa>', 'No', 'Entero >= 0 por programa de estudio.', '40'],
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->mergeCells('A1:E1');
        $sheet->mergeCells('A2:E2');
        $sheet->getStyle('A1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 12],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1E1B4B']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getStyle('A4:E4')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '4F46E5']],
        ]);
        $sheet->getStyle('A4:E12')->applyFromArray([
            'borders' => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']],
            ],
        ]);

        return [];
    }
}
