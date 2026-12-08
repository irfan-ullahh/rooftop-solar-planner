<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SolarProject extends Model
{
    protected $fillable = [
        'user_id',
        'session_id',
        'building_name',
        'lat',
        'lng',
        'gross_area_m2',
        'usable_area_m2',
        'panel_count',
        'wattage',
        'tilt_angle',
        'setback_pct',
        'azimuth',
        'orientation',
        'system_kw',
        'annual_mwh',
        'co2_offset_tons',
        'ghi',
        'tariff_pkr',
        'monthly_savings_pkr',
        'total_cost_pkr',
        'payback_years',
        'row_pitch_m',
        'string_config',
        'self_consumption_pct',
        'export_tariff_pkr',
        'self_consumed_kwh',
        'exported_kwh',
        'roof_polygon',
        'obstacles',
        'disabled_panels',
        'geojson',
        'audit_summary',
        'ai_audit_summary',
        'pdf_storage_path',
    ];

    protected $hidden = [
        'location', // Binary PostGIS point, serialized via lat/lng instead.
        'boundary', // Binary PostGIS polygon, serialized via roof_polygon/geojson.
    ];

    protected function casts(): array
    {
        return [
            'lat' => 'float',
            'lng' => 'float',
            'gross_area_m2' => 'float',
            'usable_area_m2' => 'float',
            'panel_count' => 'integer',
            'wattage' => 'integer',
            'tilt_angle' => 'integer',
            'setback_pct' => 'integer',
            'azimuth' => 'float',
            'system_kw' => 'float',
            'annual_mwh' => 'float',
            'co2_offset_tons' => 'float',
            'ghi' => 'float',
            'tariff_pkr' => 'float',
            'monthly_savings_pkr' => 'integer',
            'total_cost_pkr' => 'integer',
            'payback_years' => 'float',
            'row_pitch_m' => 'float',
            'self_consumption_pct' => 'integer',
            'export_tariff_pkr' => 'float',
            'self_consumed_kwh' => 'float',
            'exported_kwh' => 'float',
            'roof_polygon' => 'array',
            'obstacles' => 'array',
            'disabled_panels' => 'array',
            'geojson' => 'array',
            'ai_audit_summary' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function designSession(): BelongsTo
    {
        return $this->belongsTo(DesignSession::class, 'session_id');
    }

    /** @param  Builder<self>  $query */
    public function scopeOwnedBy(Builder $query, ?int $userId): Builder
    {
        return $query->where('user_id', $userId);
    }
}
