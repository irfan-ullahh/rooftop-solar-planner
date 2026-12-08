<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\SolarProjectResource;
use App\Models\DesignSession;
use App\Models\SolarProject;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class DesignSessionController extends Controller
{
    /**
     * Create a shareable Realtime co-design room for the current roof.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'center_lat' => ['nullable', 'numeric', 'between:-90,90'],
            'center_lng' => ['nullable', 'numeric', 'between:-180,180'],
            'project_id' => ['nullable', 'integer', 'exists:solar_projects,id'],
        ]);

        $session = DesignSession::create([
            'room_code' => $this->uniqueRoomCode(),
            'city' => 'Peshawar',
            'center_lat' => (float) ($validated['center_lat'] ?? 34.0151),
            'center_lng' => (float) ($validated['center_lng'] ?? 71.5249),
        ]);

        if ($request->user() && isset($validated['project_id'])) {
            SolarProject::query()
                ->ownedBy($request->user()->id)
                ->whereKey($validated['project_id'])
                ->update(['session_id' => $session->id]);
        }

        return response()->json([
            'session' => $this->payload($session, $request),
        ], 201);
    }

    public function show(Request $request, string $roomCode): JsonResponse
    {
        $session = DesignSession::query()
            ->where('room_code', Str::upper($roomCode))
            ->firstOrFail();

        return response()->json([
            'session' => $this->payload($session, $request),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(DesignSession $session, Request $request): array
    {
        $latestProject = SolarProject::query()
            ->where('session_id', $session->id)
            ->latest('updated_at')
            ->first();

        return [
            'id' => $session->id,
            'room_code' => $session->room_code,
            'city' => $session->city,
            'center_lat' => $session->center_lat,
            'center_lng' => $session->center_lng,
            'created_at' => $session->created_at?->toIso8601String(),
            'latest_project' => $latestProject
                ? (new SolarProjectResource($latestProject))->resolve($request)
                : null,
        ];
    }

    private function uniqueRoomCode(): string
    {
        do {
            $code = Str::upper(Str::random(6));
        } while (DesignSession::query()->where('room_code', $code)->exists());

        return $code;
    }
}
