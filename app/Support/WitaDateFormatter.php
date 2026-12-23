<?php

namespace App\Support;

use Carbon\Carbon;
use DateTimeInterface;

class WitaDateFormatter
{
    public const TIMEZONE = 'Asia/Makassar';

    public const LOCALE = 'id';

    /**
     * Parse nilai tanggal/waktu dan konversi ke zona waktu WITA dengan locale Indonesia.
     */
    public static function parse(mixed $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof DateTimeInterface) {
            return Carbon::instance($value)->copy()->timezone(self::TIMEZONE)->locale(self::LOCALE);
        }

        return Carbon::parse((string) $value, self::TIMEZONE)->timezone(self::TIMEZONE)->locale(self::LOCALE);
    }

    /**
     * Waktu saat ini dalam zona waktu WITA dan locale Indonesia.
     */
    public static function now(): Carbon
    {
        return Carbon::now(self::TIMEZONE)->locale(self::LOCALE);
    }

    /**
     * Format tanggal singkat Indonesia (contoh: "23 Des 2026").
     */
    public static function date(mixed $value, string $pattern = 'd M Y', ?string $fallback = null): ?string
    {
        $carbon = self::parse($value);

        return $carbon ? $carbon->translatedFormat($pattern) : $fallback;
    }

    /**
     * Format tanggal lengkap Indonesia (contoh: "23 Desember 2026").
     */
    public static function fullDate(mixed $value, ?string $fallback = null): ?string
    {
        return self::date($value, 'd F Y', $fallback);
    }

    /**
     * Format hari dan tanggal Indonesia (contoh: "Rabu, 23 Desember 2026").
     */
    public static function dayDate(mixed $value, ?string $fallback = null): ?string
    {
        return self::date($value, 'l, d F Y', $fallback);
    }

    /**
     * Format tanggal & waktu WITA (contoh: "23 Des 2026, 10:19 WITA").
     */
    public static function dateTime(
        mixed $value,
        string $pattern = 'd M Y, H:i',
        bool $withZone = true,
        ?string $fallback = null
    ): ?string {
        $carbon = self::parse($value);
        if (! $carbon) {
            return $fallback;
        }

        $formatted = $carbon->translatedFormat($pattern);

        return $withZone ? $formatted . ' WITA' : $formatted;
    }

    /**
     * Format rentang tanggal Indonesia (contoh: "23 Des 2026 - 29 Des 2026").
     */
    public static function dateRange(mixed $start, mixed $end, string $separator = ' - ', string $pattern = 'd M Y'): string
    {
        $mulai = self::date($start, $pattern, '-');
        $selesai = self::date($end, $pattern, '-');

        return $mulai . $separator . $selesai;
    }

    /**
     * Format jam WITA (contoh: "10:19 WITA").
     */
    public static function time(mixed $value, string $pattern = 'H:i', bool $withZone = true, ?string $fallback = null): ?string
    {
        $carbon = self::parse($value);
        if (! $carbon) {
            return $fallback;
        }

        $formatted = $carbon->translatedFormat($pattern);

        return $withZone ? $formatted . ' WITA' : $formatted;
    }
}
