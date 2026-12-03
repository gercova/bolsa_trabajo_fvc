<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class AdmissionTemplateExport implements WithMultipleSheets
{
    /**
     * @return array<int, object>
     */
    public function sheets(): array
    {
        return [
            new AdmissionDataSheetExport,
            new AdmissionInstructionsSheetExport,
        ];
    }
}
