<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ensure PostGIS extension is active in PostgreSQL
        DB::statement('CREATE EXTENSION IF NOT EXISTS postgis WITH SCHEMA extensions');
        DB::statement('SET search_path TO public, extensions');

        Schema::create('solar_projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();

            // Site Metadata & Coordinates
            $table->string('building_name', 160);
            $table->decimal('lat', 10, 7);
            $table->decimal('lng', 10, 7);

            // Roof & Array Specifications
            $table->decimal('gross_area_m2', 10, 2)->default(0);
            $table->decimal('usable_area_m2', 10, 2)->default(0);
            $table->unsignedInteger('panel_count')->default(0);
            $table->unsignedSmallInteger('wattage')->default(550);
            $table->unsignedTinyInteger('tilt_angle')->default(25);
            $table->unsignedTinyInteger('setback_pct')->default(15);
            $table->decimal('azimuth', 5, 1)->default(180.0);
            $table->string('orientation', 16)->default('portrait');

            // Capacity, Yield & Financials
            $table->decimal('system_kw', 10, 2)->default(0);
            $table->decimal('annual_mwh', 10, 2)->default(0);
            $table->decimal('co2_offset_tons', 10, 2)->default(0);
            $table->decimal('ghi', 5, 2)->default(5.30);
            $table->decimal('tariff_pkr', 8, 2)->default(55.00);
            $table->unsignedBigInteger('monthly_savings_pkr')->default(0);
            $table->unsignedBigInteger('total_cost_pkr')->default(0);
            $table->decimal('payback_years', 5, 2)->default(0);

            // CAD Polygon, Obstacles & Muted Panels
            $table->jsonb('roof_polygon');
            $table->jsonb('obstacles')->nullable();
            $table->jsonb('disabled_panels')->nullable();

            $table->timestamps();
        });

        // Add PostGIS Geography Point column + Spatial GIST Index for 500m ST_DWithin queries
        DB::statement('ALTER TABLE solar_projects ADD COLUMN location geography(Point, 4326)');
        DB::statement('CREATE INDEX solar_projects_location_gix ON solar_projects USING GIST (location)');
    }

    public function down(): void
    {
        Schema::dropIfExists('solar_projects');
    }
};
