<?php

namespace App\Imports\Concerns;

use DateTime;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/** Date cell parsing shared by the predictive imports. */
trait ParsesImportDates
{
    /**
     * Accepts a real Excel date cell, or text as DD-MM-YY, DD-MM-YYYY or
     * YYYY-MM-DD ("-" or "/"). A two-digit year means 20YY. The shape is matched
     * by hand because DateTime's "Y" also accepts two digits, which read
     * "24-02-26" as 26 February of year 24.
     */
    private function parseDate(mixed $value): ?string
    {
        if ($value instanceof DateTime) {
            return $value->format('Y-m-d');
        }

        if (is_int($value) || is_float($value) || (is_string($value) && is_numeric(trim($value)) && (float) $value > 20000 && (float) $value < 80000)) {
            try {
                return ExcelDate::excelToDateTimeObject((float) $value)->format('Y-m-d');
            } catch (\Throwable) {
                return null;
            }
        }

        $text = trim((string) $value);

        if (preg_match('#^(\d{4})([-/])(\d{1,2})\2(\d{1,2})$#', $text, $m)) {
            [$year, $month, $day] = [(int) $m[1], (int) $m[3], (int) $m[4]];
        } elseif (preg_match('#^(\d{1,2})([-/])(\d{1,2})\2(\d{4}|\d{2})$#', $text, $m)) {
            [$day, $month, $year] = [(int) $m[1], (int) $m[3], (int) $m[4]];
            if (strlen($m[4]) === 2) {
                $year += 2000;
            }
        } else {
            return null;
        }

        // Anything before 1900 is a typo, not a measurement date.
        return $year >= 1900 && checkdate($month, $day, $year)
            ? sprintf('%04d-%02d-%02d', $year, $month, $day)
            : null;
    }
}
