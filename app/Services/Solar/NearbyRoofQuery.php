<?php

namespace App\Services\Solar;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Executes the PostGIS `get_nearby_solar_roofs` RPC so the neighbourhood
 * microgrid is computed in Postgres against real roof polygons, not in PHP.
 */
final class NearbyRoofQuery
{
    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function within(float $lat, float $lng, int $radiusMeters, ?int $excludeId = null): Collection
    {
        $rows = DB::select(
            'select * from get_nearby_solar_roofs(?, ?, ?, ?)',
            [$lng, $lat, $radiusMeters, $excludeId],
        );

        return collect($rows)
            ->map(fn (object $row): array => [
                'id' => (int) $row->id,
                'building_name' => $row->building_name,
                'system_kw' => (float) $row->system_kw,
                'panel_count' => (int) $row->panel_count,
                'annual_mwh' => (float) $row->annual_mwh,
                'roof_polygon' => $this->decodeJson($row->roof_polygon),
                'geojson' => $this->decodeJson($row->boundary_geojson),
                'lat' => round((float) $row->center_lat, 7),
                'lng' => round((float) $row->center_lng, 7),
                'distance_m' => (int) round((float) $row->distance_meters),
            ])
            ->filter(fn (array $row): bool => $row['geojson'] !== null)
            ->values();
    }

    private function decodeJson(mixed $value): ?array
    {
        if (is_array($value)) {
            return $value;
        }

        if (! is_string($value) || $value === '') {
            return null;
        }

        $decoded = json_decode($value, true);

        return is_array($decoded) ? $decoded : null;
    }
}
