<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class HrisGeoService
{
    /**
     * Ekstrak latitude & longitude dari link Google Maps / share.google / maps.app.goo.gl / koordinat langsung.
     *
     * @return array{lat: float, lng: float, resolved_url: string}|null
     */
    public static function parseGoogleMapsUrl(string $input): ?array
    {
        $input = trim($input);
        if ($input === '') {
            return null;
        }

        // 1. Cek apakah langsung berupa pasangan koordinat "-6.2835, 107.0431"
        if (preg_match('/^\s*(-?\d{1,2}\.\d+)\s*,\s*(-?\d{1,3}\.\d+)\s*$/', $input, $m)) {
            return self::validateCoords((float) $m[1], (float) $m[2], $input);
        }

        // 2. Cek apakah URL input sendiri sudah mengandung koordinat eksplisit
        $direct = self::extractCoordsFromUrl($input);
        if ($direct) {
            return self::validateCoords($direct[0], $direct[1], $input);
        }

        // 3. Jika berupa URL http(s) (termasuk share.google, maps.app.goo.gl, goo.gl, g.co, google.com/search), ikuti redirect
        if (preg_match('#^https?://#i', $input)) {
            $resolved = self::resolveUrlToCoords($input);
            if ($resolved) {
                return $resolved;
            }
        }

        return null;
    }

    /**
     * Ikuti redirect link pendek (share.google, maps.app.goo.gl, dll) dan ekstrak koordinat presisi.
     */
    private static function resolveUrlToCoords(string $url): ?array
    {
        try {
            $response = Http::withHeaders([
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/125.0.0.0 Safari/537.36',
                'Accept-Language' => 'id-ID,id;q=0.9,en;q=0.8',
            ])->timeout(12)->withOptions([
                'allow_redirects' => [
                    'max' => 10,
                    'track_redirects' => true,
                ],
                'verify' => false,
            ])->get($url);

            $effectiveUri = (string) $response->effectiveUri();

            // 1. Cek URL tujuan akhir
            if ($effectiveUri) {
                $coords = self::extractCoordsFromUrl($effectiveUri);
                if ($coords) {
                    return self::validateCoords($coords[0], $coords[1], $effectiveUri);
                }
            }

            // 2. Cek seluruh riwayat redirect
            $history = $response->header('X-Guzzle-Redirect-History');
            if ($history) {
                foreach (array_reverse(explode(', ', $history)) as $histUrl) {
                    $coords = self::extractCoordsFromUrl($histUrl);
                    if ($coords) {
                        return self::validateCoords($coords[0], $coords[1], $histUrl);
                    }
                }
            }

            // 3. Cek pola koordinat langsung di HTML body
            $body = $response->body();
            if ($body) {
                if (preg_match('/!3d(-?\d{1,2}\.\d+)!4d(-?\d{1,3}\.\d+)/', $body, $bm)) {
                    return self::validateCoords((float) $bm[1], (float) $bm[2], $effectiveUri ?: $url);
                }
                if (preg_match('/@(-?\d{1,2}\.\d+),(-?\d{1,3}\.\d+)/', $body, $bm)) {
                    return self::validateCoords((float) $bm[1], (float) $bm[2], $effectiveUri ?: $url);
                }
            }

            // 4. Khusus link share.google / Google Search yang mengarah ke ?kgmid=/g/...&q=Nama+Tempat
            if ($effectiveUri) {
                $parsedParts = parse_url($effectiveUri);
                $queryParams = [];
                if (!empty($parsedParts['query'])) {
                    parse_str($parsedParts['query'], $queryParams);
                }

                $kgmid = trim((string) ($queryParams['kgmid'] ?? ''));
                $placeQuery = trim((string) ($queryParams['q'] ?? ($queryParams['query'] ?? '')));

                if ($placeQuery !== '') {
                    $embedCoords = self::resolvePlaceViaMapsEmbed($placeQuery, $kgmid);
                    if ($embedCoords) {
                        return self::validateCoords($embedCoords[0], $embedCoords[1], $effectiveUri);
                    }
                }
            }

            return null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Ambil koordinat presisi dari endpoint Google Maps Embed menggunakan nama tempat + kgmid (jika ada).
     */
    private static function resolvePlaceViaMapsEmbed(string $placeQuery, string $kgmid = ''): ?array
    {
        try {
            $embedUrl = 'https://maps.google.com/maps?q=' . urlencode($placeQuery) . '&output=embed';
            $resp = Http::withHeaders([
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/125.0.0.0 Safari/537.36',
            ])->timeout(10)->withOptions(['verify' => false])->get($embedUrl);

            $body = $resp->body();
            if (!$body) {
                return null;
            }

            // Prioritas 1: Cocokkan persis berdasarkan kgmid (format Google E7 32-bit int: "kgmid",null,[latE7,lngE7])
            if ($kgmid !== '') {
                $pattern = '/' . preg_quote($kgmid, '/') . '"\s*,\s*null\s*,\s*\[\s*(\d+)\s*,\s*(\d+)\s*\]/';
                if (preg_match($pattern, $body, $m)) {
                    $lat = self::decodeGoogleE7((int) $m[1]);
                    $lng = self::decodeGoogleE7((int) $m[2]);
                    if ($lat >= -90 && $lat <= 90 && $lng >= -180 && $lng <= 180) {
                        return [$lat, $lng];
                    }
                }
            }

            // Prioritas 2: Ambil entitas pertama berformat "/g/...",null,[latE7,lngE7]
            if (preg_match('#"/g/[a-zA-Z0-9_]+"\\s*,\\s*null\\s*,\\s*\\[\\s*(\\d+)\\s*,\\s*(\\d+)\\s*\\]#', $body, $m)) {
                $lat = self::decodeGoogleE7((int) $m[1]);
                $lng = self::decodeGoogleE7((int) $m[2]);
                if ($lat >= -90 && $lat <= 90 && $lng >= -180 && $lng <= 180) {
                    return [$lat, $lng];
                }
            }

            // Prioritas 3: Format kamera pusat peta embed [[[distance, lng, lat],[0,0,0]
            if (preg_match('/\[\[\[\s*\d+(?:\.\d+)?\s*,\s*(-?\d{1,3}\.\d+)\s*,\s*(-?\d{1,2}\.\d+)\s*\]\s*,\s*\[\s*0\s*,\s*0\s*,\s*0\s*\]/', $body, $m)) {
                return [(float) $m[2], (float) $m[1]];
            }

            return null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Konversi bilangan bulat unsigned 32-bit E7 Google Maps menjadi derajat desimal signed.
     */
    private static function decodeGoogleE7(int $val): float
    {
        if ($val > 2147483647) {
            $val -= 4294967296;
        }
        return round($val / 10000000.0, 7);
    }

    /**
     * Ekstrak pasangan [lat, lng] dari URL Google Maps berbagai format.
     */
    private static function extractCoordsFromUrl(string $url): ?array
    {
        $decoded = urldecode($url);

        // Prioritas 1: Pin koordinat presisi !3dLAT!4dLNG
        if (preg_match('/!3d(-?\d{1,2}\.\d+)!4d(-?\d{1,3}\.\d+)/', $decoded, $m)) {
            return [(float) $m[1], (float) $m[2]];
        }

        // Prioritas 2: Parameter query q=lat,lng / ll=lat,lng / query=lat,lng / center=lat,lng / destination=lat,lng
        if (preg_match('/[?&](?:q|ll|query|center|destination)=(-?\d{1,2}\.\d+)\s*,\s*(-?\d{1,3}\.\d+)/i', $decoded, $m)) {
            return [(float) $m[1], (float) $m[2]];
        }

        // Prioritas 3: Format @lat,lng,zoom
        if (preg_match('/@(-?\d{1,2}\.\d+)\s*,\s*(-?\d{1,3}\.\d+)/', $decoded, $m)) {
            return [(float) $m[1], (float) $m[2]];
        }

        // Prioritas 4: Format /search/lat,lng atau /place/lat,lng
        if (preg_match('#/(?:search|place)/(-?\d{1,2}\.\d+)\s*,\s*\+?(-?\d{1,3}\.\d+)#i', $decoded, $m)) {
            return [(float) $m[1], (float) $m[2]];
        }

        return null;
    }

    private static function validateCoords(float $lat, float $lng, string $resolvedUrl): ?array
    {
        if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
            return null;
        }

        return [
            'lat' => round($lat, 7),
            'lng' => round($lng, 7),
            'resolved_url' => $resolvedUrl,
        ];
    }

    /**
     * Hitung jarak antar 2 titik koordinat dalam satuan meter (rumus Haversine).
     */
    public static function distanceMeters(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthRadius = 6371000.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) * sin($dLat / 2)
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2))
            * sin($dLng / 2) * sin($dLng / 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return $earthRadius * $c;
    }
}
