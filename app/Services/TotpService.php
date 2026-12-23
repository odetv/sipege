<?php

namespace App\Services;

use Illuminate\Support\Str;

/**
 * Layanan RFC 6238 TOTP (HMAC-SHA1, 6 digit, interval 30 detik) & recovery codes.
 */
class TotpService
{
    private const BASE32_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function generateSecret(int $byteLength = 20): string
    {
        return self::base32Encode(random_bytes($byteLength));
    }

    public static function getProvisioningUri(string $accountName, string $secret, ?string $issuer = null): string
    {
        $issuerName = trim((string) ($issuer ?: config('app.name', 'SIPEGE')));
        $label = rawurlencode($issuerName . ':' . $accountName);

        return sprintf(
            'otpauth://totp/%s?secret=%s&issuer=%s&algorithm=SHA1&digits=6&period=30',
            $label,
            rawurlencode($secret),
            rawurlencode($issuerName)
        );
    }

    public static function verifyCode(string $secret, string $code, int $window = 1, ?int $timestamp = null): bool
    {
        $cleanCode = preg_replace('/\s+/', '', trim($code));
        if (!preg_match('/^\d{6}$/', $cleanCode)) {
            return false;
        }

        $binaryKey = self::base32Decode($secret);
        if ($binaryKey === '') {
            return false;
        }

        $timeSlice = (int) floor(($timestamp ?? time()) / 30);

        for ($offset = -$window; $offset <= $window; $offset++) {
            $expected = self::generateTotpForCounter($binaryKey, $timeSlice + $offset);
            if (hash_equals($expected, $cleanCode)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{plain: list<string>, hashed: list<string>}
     */
    public static function generateRecoveryCodes(int $count = 8): array
    {
        $plain = [];
        $hashed = [];

        for ($i = 0; $i < $count; $i++) {
            $code = strtoupper(Str::random(5) . '-' . Str::random(5));
            $plain[] = $code;
            $hashed[] = hash('sha256', $code);
        }

        return [
            'plain' => $plain,
            'hashed' => $hashed,
        ];
    }

    public static function consumeRecoveryCode(array $hashedCodes, string $inputCode): ?array
    {
        $normalized = strtoupper(trim($inputCode));
        if ($normalized === '') {
            return null;
        }

        $inputHash = hash('sha256', $normalized);
        foreach ($hashedCodes as $idx => $storedHash) {
            if (is_string($storedHash) && hash_equals($storedHash, $inputHash)) {
                unset($hashedCodes[$idx]);
                return array_values($hashedCodes);
            }
        }

        return null;
    }

    private static function generateTotpForCounter(string $binaryKey, int $counter): string
    {
        $high = ($counter & 0xffffffff00000000) >> 32;
        $low = $counter & 0x00000000ffffffff;
        $timeBytes = pack('N2', $high, $low);

        $hash = hash_hmac('sha1', $timeBytes, $binaryKey, true);
        $offset = ord($hash[19]) & 0x0f;

        $value = ((ord($hash[$offset]) & 0x7f) << 24)
            | ((ord($hash[$offset + 1]) & 0xff) << 16)
            | ((ord($hash[$offset + 2]) & 0xff) << 8)
            | (ord($hash[$offset + 3]) & 0xff);

        return str_pad((string) ($value % 1000000), 6, '0', STR_PAD_LEFT);
    }

    private static function base32Encode(string $data): string
    {
        if ($data === '') {
            return '';
        }

        $binary = '';
        $len = strlen($data);
        for ($i = 0; $i < $len; $i++) {
            $binary .= str_pad(decbin(ord($data[$i])), 8, '0', STR_PAD_LEFT);
        }

        $encoded = '';
        foreach (str_split($binary, 5) as $chunk) {
            $chunk = str_pad($chunk, 5, '0', STR_PAD_RIGHT);
            $encoded .= self::BASE32_ALPHABET[bindec($chunk)];
        }

        return $encoded;
    }

    private static function base32Decode(string $secret): string
    {
        $clean = strtoupper(preg_replace('/[^A-Z2-7]/', '', $secret));
        if ($clean === '') {
            return '';
        }

        $binary = '';
        $len = strlen($clean);
        for ($i = 0; $i < $len; $i++) {
            $pos = strpos(self::BASE32_ALPHABET, $clean[$i]);
            if ($pos === false) {
                return '';
            }
            $binary .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
        }

        $decoded = '';
        foreach (str_split($binary, 8) as $byte) {
            if (strlen($byte) === 8) {
                $decoded .= chr(bindec($byte));
            }
        }

        return $decoded;
    }
}
