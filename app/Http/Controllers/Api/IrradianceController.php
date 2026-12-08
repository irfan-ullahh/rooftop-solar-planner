<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

class IrradianceController extends Controller
{
    private const MONTHS = [
        ['key' => 'JAN', 'label' => 'J', 'full' => 'January'],
        ['key' => 'FEB', 'label' => 'F', 'full' => 'February'],
        ['key' => 'MAR', 'label' => 'M', 'full' => 'March'],
        ['key' => 'APR', 'label' => 'A', 'full' => 'April'],
        ['key' => 'MAY', 'label' => 'M', 'full' => 'May'],
        ['key' => 'JUN', 'label' => 'J', 'full' => 'June'],
        ['key' => 'JUL', 'label' => 'J', 'full' => 'July'],
        ['key' => 'AUG', 'label' => 'A', 'full' => 'August'],
        ['key' => 'SEP', 'label' => 'S', 'full' => 'September'],
        ['key' => 'OCT', 'label' => 'O', 'full' => 'October'],
        ['key' => 'NOV', 'label' => 'N', 'full' => 'November'],
        ['key' => 'DEC', 'label' => 'D', 'full' => 'December'],
    ];

    public function show(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
        ]);

        // Round to 2 decimal places (~1.1 km) to align with NASA POWER grid resolution
        $lat = round((float) $validated['lat'], 2);
        $lng = round((float) $validated['lng'], 2);
        $cacheKey = "nasa_power:ghi:{$lat}:{$lng}";

        $cached = Cache::get($cacheKey);
        if ($cached !== null) {
            return response()->json($cached);
        }

        try {
            $response = Http::timeout(8)
                ->acceptJson()
                ->get('https://power.larc.nasa.gov/api/temporal/climatology/point', [
                    'parameters' => 'ALLSKY_SFC_SW_DWN',
                    'community'  => 'RE',
                    'longitude'  => $lng,
                    'latitude'   => $lat,
                    'format'     => 'JSON',
                ]);

            if (! $response->successful()) {
                return response()->json([
                    'message' => 'NASA POWER upstream unavailable.',
                ], 502);
            }

            $raw = $response->json('properties.parameter.ALLSKY_SFC_SW_DWN', []);
            $annual = isset($raw['ANN']) && is_numeric($raw['ANN']) && $raw['ANN'] > 0
                ? round((float) $raw['ANN'], 2)
                : null;

            if ($annual === null) {
                return response()->json([
                    'message' => 'Invalid irradiance payload received.',
                ], 502);
            }

            $monthly = [];
            foreach (self::MONTHS as $m) {
                $val = isset($raw[$m['key']]) && is_numeric($raw[$m['key']]) && $raw[$m['key']] > 0
                    ? round((float) $raw[$m['key']], 2)
                    : $annual;

                $monthly[] = [
                    'label'  => $m['label'],
                    'full'   => $m['full'],
                    'weight' => $val,
                ];
            }

            $payload = [
                'source'     => 'NASA POWER',
                'lat'        => $lat,
                'lng'        => $lng,
                'annual_ghi' => $annual,
                'monthly'    => $monthly,
            ];

            Cache::put($cacheKey, $payload, now()->addDays(30));

            return response()->json($payload);
        } catch (Throwable) {
            return response()->json([
                'message' => 'Failed to reach NASA POWER service.',
            ], 504);
        }
    }
}
