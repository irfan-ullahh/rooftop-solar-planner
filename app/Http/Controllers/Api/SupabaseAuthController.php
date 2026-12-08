<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class SupabaseAuthController extends Controller
{
    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'user' => $user ? [
                'id'     => $user->id,
                'name'   => $user->name,
                'email'  => $user->email,
                'avatar' => session('auth_avatar'),
            ] : null,
        ]);
    }

    public function sync(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'access_token' => ['required', 'string'],
        ]);

        $supabaseUrl = rtrim((string) config('services.supabase.url'), '/');
        $supabaseKey = (string) config('services.supabase.key');

        if ($supabaseUrl === '' || $supabaseKey === '') {
            return response()->json(['message' => 'Supabase authentication is not configured on the server.'], 503);
        }

        $response = Http::withHeaders([
            'apikey' => $supabaseKey,
        ])->withToken($validated['access_token'])
          ->get("{$supabaseUrl}/auth/v1/user");

        if (! $response->successful()) {
            return response()->json(['message' => 'Invalid or expired Supabase session.'], 401);
        }

        $sbUser = $response->json();
        $email = $sbUser['email'] ?? null;

        if (! $email) {
            return response()->json(['message' => 'OAuth provider did not return an email address.'], 422);
        }

        $meta = $sbUser['user_metadata'] ?? [];
        $name = $meta['full_name'] ?? $meta['name'] ?? $meta['user_name'] ?? Str::before($email, '@');
        $avatar = $meta['avatar_url'] ?? $meta['picture'] ?? null;

        $user = User::updateOrCreate(
            ['email' => $email],
            [
                'name'     => $name,
                'password' => Hash::make(Str::random(40)),
            ]
        );

        Auth::login($user, remember: true);
        $request->session()->regenerate();
        session(['auth_avatar' => $avatar]);

        return response()->json([
            'user' => [
                'id'     => $user->id,
                'name'   => $user->name,
                'email'  => $user->email,
                'avatar' => $avatar,
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['message' => 'Signed out.']);
    }
}
