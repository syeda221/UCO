<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function __construct(private readonly AuditService $auditService) {}

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'identifier' => ['required', 'string'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $identifier = trim($validated['identifier']);
        $throttleKey = 'collector-login:'.Str::transliterate(Str::lower($identifier).'|'.$request->ip());

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            $this->auditService->log(
                actorUserId: null,
                action: 'collector_login_throttled',
                entityType: 'user',
                metadata: ['identifier' => $identifier, 'retry_after' => $seconds],
                ipAddress: $request->ip()
            );

            return response()->json([
                'message' => "Too many failed login attempts. Try again in {$seconds} seconds.",
                'retry_after' => $seconds,
            ], 429);
        }

        $user = User::where('email', $identifier)
            ->orWhere('phone', $identifier)
            ->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            RateLimiter::hit($throttleKey, 60);

            return response()->json([
                'message' => 'Invalid credentials.',
            ], 401);
        }

        if (! $user->is_active) {
            return response()->json([
                'message' => 'Collector account is deactivated. Please contact admin.',
            ], 403);
        }

        if (! $user->isCollector()) {
            RateLimiter::hit($throttleKey, 60);

            return response()->json([
                'message' => 'Only collector accounts can sign in to the field app.',
            ], 403);
        }

        RateLimiter::clear($throttleKey);

        $token = $user->createToken($validated['device_name'] ?? 'flutter-collector-app')->plainTextToken;

        $this->auditService->log(
            actorUserId: $user->id,
            action: 'collector_login',
            entityType: 'user',
            entityId: $user->id,
            metadata: ['device_name' => $validated['device_name'] ?? 'flutter-collector-app'],
            ipAddress: $request->ip()
        );

        return response()->json([
            'token' => $token,
            'collector' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'collector_id_number' => $user->collector_id_number,
                'assigned_area' => $user->assigned_area,
                'vehicle_details' => $user->vehicle_details,
                'role' => $user->role,
            ],
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'collector' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'collector_id_number' => $user->collector_id_number,
                'assigned_area' => $user->assigned_area,
                'vehicle_details' => $user->vehicle_details,
                'role' => $user->role,
                'last_synced_at' => $user->last_synced_at?->toIso8601String(),
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()?->currentAccessToken()?->delete();

        return response()->json([
            'message' => 'Logged out successfully.',
        ]);
    }
}
