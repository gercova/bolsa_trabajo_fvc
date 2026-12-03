<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class EnrollmentScheduleTemplateExport implements WithMultipleSheets
{
    /**
     * @return array<int, object>
     */
    public function sheets(): array
    {
        return [
            new EnrollmentScheduleDataSheetExport,
            new EnrollmentScheduleInstructionsSheetExport,
        ];
    }
}
