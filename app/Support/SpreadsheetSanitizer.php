<?php

namespace App\Support;

class SpreadsheetSanitizer
{
    /**
     * Netralisir payload formula Excel/CSV (=, +, -, @, TAB, CR) dengan awalan kutip tunggal.
     */
    public static function neutralizeFormula(mixed $value): string
    {
        $str = (string) ($value ?? '');
        $trimmedLeft = ltrim($str, " \t\r\n");

        if ($trimmedLeft !== '' && in_array($trimmedLeft[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $str;
        }

        return $str;
    }

    /**
     * Validasi alamat email untuk ekspor CSV dan pastikan aman dari formula injection.
     */
    public static function sanitizeCsvEmail(?string $email): string
    {
        $clean = str_replace(["\r", "\n", ',', '"'], '', trim((string) $email));
        if ($clean === '' || !filter_var($clean, FILTER_VALIDATE_EMAIL)) {
            return '';
        }

        if (in_array($clean[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return '';
        }

        return $clean;
    }
}
