<?php

namespace App\Imports\Concerns;

use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

trait ParsesSpreadsheetValues
{
    private function cleanString(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $str = trim((string) $value);
        $str = preg_replace('/\s+/u', ' ', $str) ?? $str;

        return $str !== '' ? $str : null;
    }

    private function normalizeToken(?string $value): string
    {
        if ($value === null) {
            return '';
        }

        $lower = mb_strtolower(trim($value), 'UTF-8');
        $replacements = [
            'á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a',
            'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e',
            'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'î' => 'i',
            'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o',
            'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u',
            'ñ' => 'n',
        ];
        $ascii = strtr($lower, $replacements);
        $normalized = preg_replace('/[^a-z0-9]+/', '_', $ascii) ?? $ascii;

        return trim($normalized, '_');
    }

    private function parseStrictDate(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_numeric($value)) {
            $num = (float) $value;
            if ($num > 1000 && $num < 100000) {
                try {
                    return ExcelDate::excelToDateTimeObject($num)->format('Y-m-d');
                } catch (\Throwable) {
                    return null;
                }
            }

            return null;
        }

        $str = trim((string) $value);
        if ($str === '') {
            return null;
        }

        $formats = ['Y-m-d', 'd/m/Y', 'd-m-Y', 'Y/m/d'];
        foreach ($formats as $format) {
            try {
                $dt = Carbon::createFromFormat($format, $str);
                if ($dt !== false && $dt->format($format) === $str) {
                    return $dt->format('Y-m-d');
                }
            } catch (\Throwable) {
                continue;
            }
        }

        return null;
    }

    /**
     * @return array{valid: bool, value: float|null}
     */
    private function parseNonNegativeDecimal(mixed $value): array
    {
        if ($value === null || $value === '') {
            return ['valid' => true, 'value' => null];
        }

        $clean = trim(str_replace(['S/', 's/', '$', ' '], '', (string) $value));
        if ($clean === '') {
            return ['valid' => true, 'value' => null];
        }

        // Convert comma decimal separator only when there is a single comma and no dot
        if (str_contains($clean, ',') && ! str_contains($clean, '.')) {
            $clean = str_replace(',', '.', $clean);
        } else {
            $clean = str_replace(',', '', $clean);
        }

        if (! is_numeric($clean)) {
            return ['valid' => false, 'value' => null];
        }

        $num = round((float) $clean, 2);
        if ($num < 0) {
            return ['valid' => false, 'value' => null];
        }

        return ['valid' => true, 'value' => $num];
    }

    /**
     * @return array{valid: bool, value: int|null}
     */
    private function parseNonNegativeInt(mixed $value): array
    {
        if ($value === null || $value === '') {
            return ['valid' => true, 'value' => null];
        }

        if (is_int($value)) {
            return $value >= 0
                ? ['valid' => true, 'value' => $value]
                : ['valid' => false, 'value' => null];
        }

        if (is_float($value)) {
            if ($value >= 0 && floor($value) === $value) {
                return ['valid' => true, 'value' => (int) $value];
            }

            return ['valid' => false, 'value' => null];
        }

        $clean = trim((string) $value);
        if ($clean === '') {
            return ['valid' => true, 'value' => null];
        }

        if (! preg_match('/^\d+(\.0+)?$/', $clean)) {
            return ['valid' => false, 'value' => null];
        }

        return ['valid' => true, 'value' => (int) $clean];
    }

    /**
     * @return array{valid: bool, value: bool}
     */
    private function parseBooleanFlag(mixed $value, bool $default = true): array
    {
        if ($value === null || $value === '') {
            return ['valid' => true, 'value' => $default];
        }

        if (is_bool($value)) {
            return ['valid' => true, 'value' => $value];
        }

        $token = $this->normalizeToken((string) $value);
        if ($token === '') {
            return ['valid' => true, 'value' => $default];
        }

        if (in_array($token, ['1', 'si', 's', 'true', 'activo', 'activa', 'yes', 'habilitado'], true)) {
            return ['valid' => true, 'value' => true];
        }

        if (in_array($token, ['0', 'no', 'n', 'false', 'inactivo', 'inactiva', 'deshabilitado'], true)) {
            return ['valid' => true, 'value' => false];
        }

        return ['valid' => false, 'value' => $default];
    }

    private function isRowCompletelyEmpty(mixed $row): bool
    {
        foreach ($row as $cell) {
            if ($cell !== null && trim((string) $cell) !== '') {
                return false;
            }
        }

        return true;
    }
}
