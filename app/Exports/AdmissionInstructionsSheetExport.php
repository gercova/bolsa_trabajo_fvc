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

class AdmissionInstructionsSheetExport implements FromArray, ShouldAutoSize, WithStyles, WithTitle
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
            ['GUÍA DE IMPORTACIÓN — EXÁMENES DE ADMISIÓN Y CURSOS PREPARATORIOS (CEPRE)', '', '', '', ''],
            ['Formatos compatibles: Microsoft Excel (.xlsx, .xls) y CSV (.csv)', '', '', '', ''],
            ['', '', '', '', ''],
            ['Columna', 'Encabezado', 'Requerido', 'Reglas de Validación', 'Ejemplo'],
            ['A', 'Periodo', 'SÍ', 'Texto de hasta 20 caracteres.', '2026-I'],
            ['B', 'Proceso', 'SÍ', 'Debe ser admisión o cepre (curso preparatorio).', 'admisión / cepre'],
            ['C', 'Tipo', 'SÍ', 'Debe ser ordinario o extraordinario.', 'ordinario / extraordinario'],
            ['D', 'Actividad', 'SÍ', 'Nombre descriptivo del examen o ciclo CEPRE (máx. 255 caracteres).', 'Examen Ordinario 2026-I'],
            ['E', 'Fecha Examen', 'SÍ', 'Fecha válida YYYY-MM-DD, DD/MM/YYYY o fecha Excel.', '2026-03-28'],
            ['F', 'Inicio Inscripción', 'No', 'Opcional. Fecha válida YYYY-MM-DD, DD/MM/YYYY o fecha Excel.', '2026-02-01'],
            ['G', 'Fin Inscripción', 'No', 'Opcional. Si se indica, fecha válida igual o posterior al Inicio de Inscripción.', '2026-03-25'],
            ['H', 'Costo Inscripción (S/)', 'No', 'Opcional. Número mayor o igual a 0 (por defecto 0).', '150.00'],
            ['I', 'Costo Matrícula (S/)', 'SÍ en CEPRE', 'Obligatorio y >= 0 para cursos preparatorios (CEPRE). Opcional en admisión.', '100.00'],
            ['J', 'Cuota Mensual (S/)', 'SÍ en CEPRE', 'Obligatorio y >= 0 para cursos preparatorios (CEPRE). Opcional en admisión.', '120.00'],
            ['K', 'Duración', 'SÍ en CEPRE', 'Obligatorio (máx. 100 caracteres) para CEPRE. Opcional en admisión.', '12 semanas'],
            ['L', 'Área Responsable', 'No', 'Nombre o ID de un Área registrada en el sistema.', 'Jefatura de Unidad Académica'],
            ['M', 'Total Vacantes', 'No', 'Entero >= 0. Si se deja en 0, se calcula sumando las vacantes por carrera.', '125'],
            ['N', 'Indicaciones', 'No', 'Notas para el postulante.', 'Portar DNI original.'],
            ['O', 'Estado', 'No', 'SI/NO o Activo/Inactivo (por defecto SI).', 'SI'],
            ['P+', 'Vacantes: <Programa>', 'No', 'Entero >= 0 por carrera. La suma no debe superar Total Vacantes si > 0.', '25'],
            ['Última', 'Fechas Simulacros (CEPRE)', 'No', 'Solo CEPRE. Una o varias fechas separadas por punto y coma (;).', '2026-02-07; 2026-03-07'],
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
        $sheet->getStyle('A4:E21')->applyFromArray([
            'borders' => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']],
            ],
        ]);

        return [];
    }
}
