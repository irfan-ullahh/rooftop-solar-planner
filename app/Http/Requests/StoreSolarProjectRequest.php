<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreSolarProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->baseRules();
    }

    /**
     * @return array<string, mixed>
     */
    protected function baseRules(): array
    {
        return [
            'session_id' => ['nullable', 'uuid', 'exists:design_sessions,id'],
            'building_name' => ['required', 'string', 'max:160'],
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],

            'gross_area_m2' => ['required', 'numeric', 'min:0', 'max:10000000'],
            'usable_area_m2' => ['required', 'numeric', 'min:0', 'max:10000000'],
            'panel_count' => ['required', 'integer', 'min:0', 'max:20000'],
            'wattage' => ['required', 'integer', 'between:100,1000'],
            'tilt_angle' => ['required', 'integer', 'between:0,90'],
            'setback_pct' => ['required', 'integer', 'between:0,80'],
            'azimuth' => ['nullable', 'numeric', 'between:0,360'],
            'orientation' => ['required', 'string', 'in:portrait,landscape'],

            'system_kw' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'annual_mwh' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'co2_offset_tons' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'ghi' => ['nullable', 'numeric', 'between:0,12'],
            'tariff_pkr' => ['nullable', 'numeric', 'between:0,1000'],
            'monthly_savings_pkr' => ['nullable', 'integer', 'min:0'],
            'total_cost_pkr' => ['nullable', 'integer', 'min:0'],
            'payback_years' => ['nullable', 'numeric', 'between:0,100'],

            'row_pitch_m' => ['nullable', 'numeric', 'between:0,50'],
            'string_config' => ['nullable', 'string', 'max:64'],
            'self_consumption_pct' => ['nullable', 'integer', 'between:0,100'],
            'export_tariff_pkr' => ['nullable', 'numeric', 'between:0,1000'],
            'self_consumed_kwh' => ['nullable', 'numeric', 'min:0'],
            'exported_kwh' => ['nullable', 'numeric', 'min:0'],

            'roof_polygon' => ['required', 'array', 'between:3,64'],
            'roof_polygon.*.lat' => ['required', 'numeric', 'between:-90,90'],
            'roof_polygon.*.lng' => ['required', 'numeric', 'between:-180,180'],

            'obstacles' => ['nullable', 'array', 'max:50'],
            'obstacles.*.id' => ['nullable'],
            'obstacles.*.area' => ['nullable', 'numeric', 'min:0'],
            'obstacles.*.vertices' => ['required', 'array', 'between:3,64'],
            'obstacles.*.vertices.*.lat' => ['required', 'numeric', 'between:-90,90'],
            'obstacles.*.vertices.*.lng' => ['required', 'numeric', 'between:-180,180'],

            'disabled_panels' => ['nullable', 'array', 'max:5000'],
            'disabled_panels.*' => ['string', 'max:64'],

            'geojson' => ['nullable', 'array'],
            'audit_summary' => ['nullable', 'string', 'max:5000'],
            'ai_audit_summary' => ['nullable', 'array'],
            'pdf_storage_path' => ['nullable', 'string', 'max:255'],
        ];
    }
}
