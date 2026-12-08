<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Expose the roof centroid alongside each PostGIS neighbour so the map can
     * draw microgrid nodes without recomputing geometry on the client.
     */
    public function up(): void
    {
        DB::statement('DROP FUNCTION IF EXISTS get_nearby_solar_roofs(double precision, double precision, integer, bigint)');

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION get_nearby_solar_roofs(
                target_lng double precision,
                target_lat double precision,
                radius_meters integer DEFAULT 500,
                exclude_id bigint DEFAULT NULL
            )
            RETURNS TABLE (
                id bigint,
                building_name text,
                system_kw numeric,
                panel_count integer,
                annual_mwh numeric,
                roof_polygon jsonb,
                boundary_geojson jsonb,
                center_lat double precision,
                center_lng double precision,
                distance_meters double precision
            )
            LANGUAGE sql
            STABLE
            SECURITY DEFINER
            SET search_path = public, extensions
            AS $$
                SELECT
                    r.id,
                    r.building_name,
                    r.system_kw,
                    r.panel_count,
                    r.annual_mwh,
                    r.roof_polygon,
                    ST_AsGeoJSON(r.boundary)::jsonb AS boundary_geojson,
                    ST_Y(ST_Centroid(r.boundary::geometry)) AS center_lat,
                    ST_X(ST_Centroid(r.boundary::geometry)) AS center_lng,
                    ST_Distance(
                        r.boundary,
                        ST_SetSRID(ST_MakePoint(target_lng, target_lat), 4326)::geography
                    ) AS distance_meters
                FROM solar_projects r
                WHERE r.boundary IS NOT NULL
                  AND (exclude_id IS NULL OR r.id <> exclude_id)
                  AND ST_DWithin(
                      r.boundary,
                      ST_SetSRID(ST_MakePoint(target_lng, target_lat), 4326)::geography,
                      radius_meters
                  )
                ORDER BY distance_meters ASC
                LIMIT 25;
            $$;
            SQL);
    }

    public function down(): void
    {
        DB::statement('DROP FUNCTION IF EXISTS get_nearby_solar_roofs(double precision, double precision, integer, bigint)');
    }
};
