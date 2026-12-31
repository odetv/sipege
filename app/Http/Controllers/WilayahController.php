<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class WilayahController extends Controller
{
    private const BASE_URL = 'https://wilayah.id/api';

    public function provinces(): JsonResponse
    {
        $cached = Cache::get('wilayah_provinces');
        if (is_array($cached) && !empty($cached['data'])) {
            return response()->json($cached);
        }

        $data = $this->fetchLive(
            self::BASE_URL . '/provinces.json',
            'https://emsifa.github.io/api-wilayah-indonesia/api/provinces.json'
        );

        if ($data !== null) {
            Cache::put('wilayah_provinces', $data, 86400);
            return response()->json($data);
        }

        return response()->json(['data' => $this->loadLocalProvinces()]);
    }

    private static function isValidRegionCode(string $code): bool
    {
        return (bool) preg_match('/^[0-9\.]{1,20}$/', $code);
    }

    public function regencies(string $provinceCode): JsonResponse
    {
        if (!self::isValidRegionCode($provinceCode)) {
            return response()->json(['data' => []], 422);
        }

        $cacheKey = "wilayah_regencies_{$provinceCode}";
        $cached = Cache::get($cacheKey);
        if (is_array($cached) && !empty($cached['data'])) {
            return response()->json($cached);
        }

        $clean = str_replace('.', '', $provinceCode);
        $data = $this->fetchLive(
            self::BASE_URL . "/regencies/{$provinceCode}.json",
            "https://emsifa.github.io/api-wilayah-indonesia/api/regencies/{$clean}.json"
        );

        if ($data !== null) {
            Cache::put($cacheKey, $data, 86400);
            return response()->json($data);
        }

        return response()->json(['data' => $this->loadLocalRegencies($provinceCode)]);
    }

    public function districts(string $regencyCode): JsonResponse
    {
        if (!self::isValidRegionCode($regencyCode)) {
            return response()->json(['data' => []], 422);
        }

        $cacheKey = "wilayah_districts_{$regencyCode}";
        $cached = Cache::get($cacheKey);
        if (is_array($cached) && !empty($cached['data'])) {
            return response()->json($cached);
        }

        $clean = str_replace('.', '', $regencyCode);
        $data = $this->fetchLive(
            self::BASE_URL . "/districts/{$regencyCode}.json",
            "https://emsifa.github.io/api-wilayah-indonesia/api/districts/{$clean}.json"
        );

        if ($data !== null) {
            Cache::put($cacheKey, $data, 86400);
            return response()->json($data);
        }

        return response()->json(['data' => $this->loadLocalDistricts($regencyCode)]);
    }

    public function villages(string $districtCode): JsonResponse
    {
        if (!self::isValidRegionCode($districtCode)) {
            return response()->json(['data' => []], 422);
        }

        $cacheKey = "wilayah_villages_{$districtCode}";
        $cached = Cache::get($cacheKey);
        if (is_array($cached) && !empty($cached['data'])) {
            return response()->json($cached);
        }

        $clean = str_replace('.', '', $districtCode);
        $data = $this->fetchLive(
            self::BASE_URL . "/villages/{$districtCode}.json",
            "https://emsifa.github.io/api-wilayah-indonesia/api/villages/{$clean}.json"
        );

        if ($data !== null) {
            Cache::put($cacheKey, $data, 86400);
            return response()->json($data);
        }

        return response()->json(['data' => $this->loadLocalVillages($districtCode)]);
    }

    private function fetchLive(string $primaryUrl, string $fallbackUrl): ?array
    {
        try {
            $response = Http::timeout(5)->get($primaryUrl);
            if ($response->successful()) {
                $json = $response->json();
                if (is_array($json) && !empty($json['data'])) {
                    return $json;
                }
            }
        } catch (\Throwable) {
            // Lanjut ke fallback API
        }

        try {
            $fallback = Http::timeout(5)->get($fallbackUrl);
            if ($fallback->successful()) {
                $items = $fallback->json();
                if (is_array($items) && !empty($items)) {
                    $normalized = array_map(static function ($item) {
                        $rawCode = (string) ($item['code'] ?? $item['id'] ?? '');
                        $digits = preg_replace('/\D/', '', $rawCode);
                        $code = match (strlen($digits)) {
                            4 => substr($digits, 0, 2) . '.' . substr($digits, 2, 2),
                            6 => substr($digits, 0, 2) . '.' . substr($digits, 2, 2) . '.' . substr($digits, 4, 2),
                            10 => substr($digits, 0, 2) . '.' . substr($digits, 2, 2) . '.' . substr($digits, 4, 2) . '.' . substr($digits, 6, 4),
                            default => $rawCode,
                        };
                        return [
                            'code' => $code,
                            'name' => (string) ($item['name'] ?? ''),
                        ];
                    }, $items);
                    return ['data' => $normalized];
                }
            }
        } catch (\Throwable) {
            // Lanjut ke dataset lokal
        }

        return null;
    }

    private function loadLocalProvinces(): array
    {
        $path = database_path('data/wilayah/provinces.json');
        if (!is_file($path)) {
            return [];
        }
        $decoded = json_decode((string) file_get_contents($path), true);
        return is_array($decoded) ? $decoded : [];
    }

    private function loadLocalRegencies(string $provinceCode): array
    {
        $path = database_path('data/wilayah/regencies.json');
        if (!is_file($path)) {
            return [];
        }
        $decoded = json_decode((string) file_get_contents($path), true);
        $digits = preg_replace('/\D/', '', $provinceCode);
        return is_array($decoded[$provinceCode] ?? null)
            ? $decoded[$provinceCode]
            : (is_array($decoded[$digits] ?? null) ? $decoded[$digits] : []);
    }

    private function loadLocalDistricts(string $regencyCode): array
    {
        $path = database_path('data/wilayah/districts.json');
        if (!is_file($path)) {
            return [];
        }
        $decoded = json_decode((string) file_get_contents($path), true);
        $digits = preg_replace('/\D/', '', $regencyCode);
        $dotted = strlen($digits) === 4 ? substr($digits, 0, 2) . '.' . substr($digits, 2, 2) : $regencyCode;
        return is_array($decoded[$regencyCode] ?? null)
            ? $decoded[$regencyCode]
            : (is_array($decoded[$dotted] ?? null) ? $decoded[$dotted] : []);
    }

    private function loadLocalVillages(string $districtCode): array
    {
        $digits = preg_replace('/\D/', '', $districtCode);
        if (strlen($digits) < 6) {
            return [];
        }
        $provCode = substr($digits, 0, 2);
        $dotted = substr($digits, 0, 2) . '.' . substr($digits, 2, 2) . '.' . substr($digits, 4, 2);
        $path = database_path("data/wilayah/villages/{$provCode}.json");
        if (!is_file($path)) {
            return [];
        }
        $decoded = json_decode((string) file_get_contents($path), true);
        return is_array($decoded[$districtCode] ?? null)
            ? $decoded[$districtCode]
            : (is_array($decoded[$dotted] ?? null) ? $decoded[$dotted] : []);
    }
}
