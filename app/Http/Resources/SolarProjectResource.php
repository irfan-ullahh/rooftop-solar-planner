<?php

namespace App\Http\Resources;

use App\Models\SolarProject;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SolarProject */
class SolarProjectResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'session_id' => $this->session_id,
            'building_name' => $this->building_name,
            'lat' => $this->lat,
            'lng' => $this->lng,
            'gross_area_m2' => $this->gross_area_m2,
            'usable_area_m2' => $this->usable_area_m2,
            'panel_count' => $this->panel_count,
            'wattage' => $this->wattage,
            'tilt_angle' => $this->tilt_angle,
            'setback_pct' => $this->setback_pct,
            'azimuth' => $this->azimuth,
            'orientation' => $this->orientation,
            'system_kw' => $this->system_kw,
            'annual_mwh' => $this->annual_mwh,
            'co2_offset_tons' => $this->co2_offset_tons,
            'ghi' => $this->ghi,
            'tariff_pkr' => $this->tariff_pkr,
            'monthly_savings_pkr' => $this->monthly_savings_pkr,
            'total_cost_pkr' => $this->total_cost_pkr,
            'payback_years' => $this->payback_years,
            'row_pitch_m' => $this->row_pitch_m,
            'string_config' => $this->string_config,
            'self_consumption_pct' => $this->self_consumption_pct,
            'export_tariff_pkr' => $this->export_tariff_pkr,
            'self_consumed_kwh' => $this->self_consumed_kwh,
            'exported_kwh' => $this->exported_kwh,
            'roof_polygon' => $this->roof_polygon,
            'obstacles' => $this->obstacles,
            'disabled_panels' => $this->disabled_panels,
            'geojson' => $this->geojson,
            'audit_summary' => $this->audit_summary,
            'ai_audit_summary' => $this->ai_audit_summary,
            'pdf_storage_path' => $this->pdf_storage_path,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
