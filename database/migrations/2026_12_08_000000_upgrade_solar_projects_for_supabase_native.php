<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Upgrade the roof survey store into a Supabase-native, PostGIS-backed
     * spatial model with realtime support and proposal storage.
     */
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS postgis');

        Schema::create('design_sessions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('room_code', 16)->unique();
            $table->string('city', 64)->default('Peshawar');
            $table->double('center_lat')->default(34.0151);
            $table->double('center_lng')->default(71.5249);
            $table->timestamps();
        });

        Schema::table('solar_projects', function (Blueprint $table): void {
            $table->uuid('session_id')->nullable()->index();
            $table->foreign('session_id')->references('id')->on('design_sessions')->nullOnDelete();
            $table->decimal('row_pitch_m', 6, 2)->nullable();
            $table->string('string_config', 64)->nullable();
            $table->unsignedTinyInteger('self_consumption_pct')->nullable();
            $table->decimal('export_tariff_pkr', 8, 2)->nullable();
            $table->decimal('self_consumed_kwh', 12, 2)->nullable();
            $table->decimal('exported_kwh', 12, 2)->nullable();
            $table->jsonb('geojson')->nullable();
            $table->text('audit_summary')->nullable();
            $table->jsonb('ai_audit_summary')->nullable();
            $table->string('pdf_storage_path')->nullable();
        });

        // The spatial boundary is derived from roof_polygon automatically so
        // every write path (Laravel, Supabase Studio, SQL seeds) stays in sync.
        DB::statement('ALTER TABLE solar_projects ADD COLUMN IF NOT EXISTS boundary geography(Polygon, 4326)');

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION solar_projects_sync_boundary()
            RETURNS trigger
            LANGUAGE plpgsql
            AS $$
            DECLARE
                coords jsonb;
                ring jsonb;
            BEGIN
                IF NEW.roof_polygon IS NULL OR jsonb_typeof(NEW.roof_polygon) <> 'array'
                    OR jsonb_array_length(NEW.roof_polygon) < 3 THEN
                    NEW.boundary := NULL;
                    RETURN NEW;
                END IF;

                SELECT jsonb_agg(
                    jsonb_build_array(
                        (vertex ->> 'lng')::double precision,
                        (vertex ->> 'lat')::double precision
                    )
                )
                INTO coords
                FROM jsonb_array_elements(NEW.roof_polygon) AS vertex;

                ring := coords || jsonb_build_array(coords -> 0);

                NEW.geojson := jsonb_build_object(
                    'type', 'Polygon',
                    'coordinates', jsonb_build_array(ring)
                );

                NEW.boundary := ST_SetSRID(
                    ST_GeomFromGeoJSON(NEW.geojson::text),
                    4326
                )::geography;

                RETURN NEW;
            END;
            $$;
            SQL);

        DB::statement('DROP TRIGGER IF EXISTS solar_projects_sync_boundary ON solar_projects');
        DB::statement(<<<'SQL'
            CREATE TRIGGER solar_projects_sync_boundary
            BEFORE INSERT OR UPDATE OF roof_polygon ON solar_projects
            FOR EACH ROW
            EXECUTE FUNCTION solar_projects_sync_boundary();
            SQL);

        // Backfill any rows created before the trigger existed.
        DB::statement('UPDATE solar_projects SET roof_polygon = roof_polygon WHERE roof_polygon IS NOT NULL');

        DB::statement('CREATE INDEX IF NOT EXISTS solar_projects_boundary_gix ON solar_projects USING GIST (boundary)');
        DB::statement('CREATE INDEX IF NOT EXISTS solar_projects_user_created_idx ON solar_projects (user_id, created_at DESC)');

        // Keep the legacy geography point in sync for any PostGIS tooling that
        // still queries solar_projects.location.
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION solar_projects_sync_location()
            RETURNS trigger
            LANGUAGE plpgsql
            AS $$
            BEGIN
                IF NEW.lat IS NOT NULL AND NEW.lng IS NOT NULL THEN
                    NEW.location := ST_SetSRID(
                        ST_MakePoint(NEW.lng, NEW.lat),
                        4326
                    )::geography;
                END IF;

                RETURN NEW;
            END;
            $$;
            SQL);

        DB::statement('DROP TRIGGER IF EXISTS solar_projects_sync_location ON solar_projects');
        DB::statement(<<<'SQL'
            CREATE TRIGGER solar_projects_sync_location
            BEFORE INSERT OR UPDATE OF lat, lng ON solar_projects
            FOR EACH ROW
            EXECUTE FUNCTION solar_projects_sync_location();
            SQL);

        DB::statement('UPDATE solar_projects SET lat = lat WHERE lat IS NOT NULL');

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

        $this->enableRowLevelSecurity();
        $this->enableRealtime();
        $this->ensureProposalBucket();
    }

    public function down(): void
    {
        DB::statement('DROP FUNCTION IF EXISTS get_nearby_solar_roofs(double precision, double precision, integer, bigint)');
        DB::statement('DROP TRIGGER IF EXISTS solar_projects_sync_boundary ON solar_projects');
        DB::statement('DROP FUNCTION IF EXISTS solar_projects_sync_boundary()');
        DB::statement('DROP TRIGGER IF EXISTS solar_projects_sync_location ON solar_projects');
        DB::statement('DROP FUNCTION IF EXISTS solar_projects_sync_location()');
        DB::statement('DROP INDEX IF EXISTS solar_projects_boundary_gix');
        DB::statement('DROP INDEX IF EXISTS solar_projects_user_created_idx');
        DB::statement('ALTER TABLE solar_projects DROP COLUMN IF EXISTS boundary');

        Schema::table('solar_projects', function (Blueprint $table): void {
            $table->dropColumn([
                'session_id',
                'row_pitch_m',
                'string_config',
                'self_consumption_pct',
                'export_tariff_pkr',
                'self_consumed_kwh',
                'exported_kwh',
                'geojson',
                'audit_summary',
                'ai_audit_summary',
                'pdf_storage_path',
            ]);
        });

        Schema::dropIfExists('design_sessions');
    }

    private function enableRowLevelSecurity(): void
    {
        DB::statement('ALTER TABLE solar_projects ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE design_sessions ENABLE ROW LEVEL SECURITY');

        DB::statement('DROP POLICY IF EXISTS "Solar roofs are publicly readable" ON solar_projects');
        DB::statement(<<<'SQL'
            CREATE POLICY "Solar roofs are publicly readable"
            ON solar_projects FOR SELECT
            USING (true);
            SQL);

        DB::statement('DROP POLICY IF EXISTS "Design sessions are publicly readable" ON design_sessions');
        DB::statement(<<<'SQL'
            CREATE POLICY "Design sessions are publicly readable"
            ON design_sessions FOR SELECT
            USING (true);
            SQL);
    }

    private function enableRealtime(): void
    {
        $publication = DB::selectOne("SELECT 1 AS ok FROM pg_publication WHERE pubname = 'supabase_realtime'");

        if (! $publication) {
            return;
        }

        foreach (['solar_projects', 'design_sessions'] as $table) {
            try {
                DB::statement("ALTER PUBLICATION supabase_realtime ADD TABLE {$table}");
            } catch (Throwable) {
                // Table is already part of the publication.
            }
        }
    }

    private function ensureProposalBucket(): void
    {
        try {
            DB::statement(<<<'SQL'
                INSERT INTO storage.buckets (id, name, public, file_size_limit, allowed_mime_types)
                VALUES ('proposals', 'proposals', false, 10485760, ARRAY['application/pdf'])
                ON CONFLICT (id) DO UPDATE
                SET public = false,
                    file_size_limit = 10485760,
                    allowed_mime_types = ARRAY['application/pdf'];
                SQL);

            DB::statement('DROP POLICY IF EXISTS "Proposal PDFs are readable" ON storage.objects');
            DB::statement(<<<'SQL'
                CREATE POLICY "Proposal PDFs are readable"
                ON storage.objects FOR SELECT
                TO anon, authenticated
                USING (bucket_id = 'proposals');
                SQL);

            DB::statement('DROP POLICY IF EXISTS "Proposal PDFs are uploadable" ON storage.objects');
            DB::statement(<<<'SQL'
                CREATE POLICY "Proposal PDFs are uploadable"
                ON storage.objects FOR INSERT
                TO anon, authenticated
                WITH CHECK (bucket_id = 'proposals');
                SQL);

            DB::statement('DROP POLICY IF EXISTS "Proposal PDFs are replaceable" ON storage.objects');
            DB::statement(<<<'SQL'
                CREATE POLICY "Proposal PDFs are replaceable"
                ON storage.objects FOR UPDATE
                TO anon, authenticated
                USING (bucket_id = 'proposals')
                WITH CHECK (bucket_id = 'proposals');
                SQL);
        } catch (Throwable $exception) {
            report($exception);
        }
    }
};
