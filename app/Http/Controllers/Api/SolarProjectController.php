<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\NearbyRoofRequest;
use App\Http\Requests\StoreSolarProjectRequest;
use App\Http\Requests\UpdateSolarProjectRequest;
use App\Http\Resources\SolarProjectResource;
use App\Models\SolarProject;
use App\Services\Solar\NearbyRoofQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SolarProjectController extends Controller
{
    /**
     * List roof surveys owned by the authenticated surveyor.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user === null) {
            return response()->json(['projects' => []]);
        }

        $projects = SolarProject::query()
            ->ownedBy($user->id)
            ->latest()
            ->limit(50)
            ->get();

        return response()->json([
            'projects' => SolarProjectResource::collection($projects)->resolve($request),
        ]);
    }

    /**
     * Persist a new roof survey. The PostGIS boundary + GeoJSON are derived
     * from roof_polygon by a database trigger inside Supabase Postgres.
     */
    public function store(StoreSolarProjectRequest $request): JsonResponse
    {
        $project = SolarProject::create([
            ...$request->validated(),
            'user_id' => $request->user()->id,
        ]);

        return response()->json([
            'message' => 'Roof survey saved successfully.',
            'project' => (new SolarProjectResource($project->refresh()))->resolve($request),
        ], 201);
    }

    public function update(UpdateSolarProjectRequest $request, SolarProject $solarProject): JsonResponse
    {
        $this->authorizeOwnership($request, $solarProject);

        $solarProject->update($request->validated());

        return response()->json([
            'message' => 'Roof survey updated successfully.',
            'project' => (new SolarProjectResource($solarProject->refresh()))->resolve($request),
        ]);
    }

    /**
     * Find neighbouring roofs inside a radius using the PostGIS RPC.
     */
    public function nearby(NearbyRoofRequest $request, NearbyRoofQuery $query): JsonResponse
    {
        $neighbors = $query->within(
            lat: (float) $request->validated('lat'),
            lng: (float) $request->validated('lng'),
            radiusMeters: $request->radius(),
            excludeId: $request->filled('exclude_id') ? (int) $request->validated('exclude_id') : null,
        );

        return response()->json([
            'neighbors' => $neighbors,
            'summary' => [
                'count' => $neighbors->count(),
                'communityKw' => round((float) $neighbors->sum('system_kw'), 2),
                'communityAnnualMwh' => round((float) $neighbors->sum('annual_mwh'), 2),
            ],
        ]);
    }

    public function destroy(Request $request, SolarProject $solarProject): JsonResponse
    {
        $this->authorizeOwnership($request, $solarProject);

        $solarProject->delete();

        return response()->json(['message' => 'Roof project removed.']);
    }

    private function authorizeOwnership(Request $request, SolarProject $project): void
    {
        abort_unless(
            $request->user() !== null && $project->user_id === $request->user()->id,
            403,
            'Unauthorized',
        );
    }
}
