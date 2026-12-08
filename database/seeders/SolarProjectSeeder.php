<?php

namespace Database\Seeders;

use App\Models\SolarProject;
use Illuminate\Database\Seeder;

class SolarProjectSeeder extends Seeder
{
    /**
     * Seed realistic Peshawar roofs around UET so the 500m PostGIS
     * neighbourhood microgrid lights up during the live demo.
     */
    public function run(): void
    {
        foreach ($this->roofs() as $roof) {
            SolarProject::query()->updateOrCreate(
                ['building_name' => $roof['building_name'], 'user_id' => null],
                $roof,
            );
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function roofs(): array
    {
        return [
            $this->roof(
                'Al-Noor Commercial Plaza (Demo)',
                71.4810,
                33.9982,
                0.0006,
                0.0005,
                248,
                145.08,
            ),
            $this->roof(
                'UET Innovation Block B (Demo)',
                71.4790,
                33.9974,
                0.0005,
                0.0004,
                192,
                112.32,
            ),
            $this->roof(
                'University Town Rooftop Co-op (Demo)',
                71.4798,
                33.9988,
                0.0005,
                0.00045,
                210,
                122.85,
            ),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function roof(
        string $name,
        float $lng,
        float $lat,
        float $widthDeg,
        float $heightDeg,
        int $panelCount,
        float $systemKw,
    ): array {
        $polygon = [
            ['lat' => $lat, 'lng' => $lng],
            ['lat' => $lat, 'lng' => $lng + $widthDeg],
            ['lat' => $lat + $heightDeg, 'lng' => $lng + $widthDeg],
            ['lat' => $lat + $heightDeg, 'lng' => $lng],
        ];

        $monthlyKwh = (int) round($systemKw * 148.25);
        $monthlySavings = (int) round($monthlyKwh * 60);
        $totalCost = (int) round($systemKw * 85000);

        return [
            'session_id' => null,
            'building_name' => $name,
            'lat' => $lat + ($heightDeg / 2),
            'lng' => $lng + ($widthDeg / 2),
            'gross_area_m2' => round($panelCount * 4.12 / 0.86, 2),
            'usable_area_m2' => round($panelCount * 4.12, 2),
            'panel_count' => $panelCount,
            'wattage' => 585,
            'tilt_angle' => 18,
            'setback_pct' => 14,
            'azimuth' => 180,
            'orientation' => 'portrait',
            'system_kw' => $systemKw,
            'annual_mwh' => round(($monthlyKwh * 12) / 1000, 2),
            'co2_offset_tons' => round($monthlyKwh * 12 * 0.00053, 2),
            'ghi' => 5.28,
            'tariff_pkr' => 60,
            'monthly_savings_pkr' => $monthlySavings,
            'total_cost_pkr' => $totalCost,
            'payback_years' => round($totalCost / max(1, $monthlySavings * 12), 2),
            'row_pitch_m' => 2.85,
            'string_config' => '—',
            'self_consumption_pct' => 75,
            'export_tariff_pkr' => 11,
            'self_consumed_kwh' => (int) round($monthlyKwh * 0.75),
            'exported_kwh' => (int) round($monthlyKwh * 0.25),
            'roof_polygon' => $polygon,
            'obstacles' => [],
            'disabled_panels' => [],
            'audit_summary' => 'Demo seed: structural slab load verified for elevated 18° north-south racking.',
        ];
    }
}
