<?php

namespace App\Support;

class SqlHelper
{
    /**
     * Escape karakter wildcard LIKE/ILIKE (%, _, \) agar input pengguna diperlakukan literal.
     */
    public static function escapeLike(string $value): string
    {
        return addcslashes($value, '%_\\');
    }
}
