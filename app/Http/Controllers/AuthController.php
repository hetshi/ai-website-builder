<?php

namespace App\Http\Controllers;

use App\Helpers\ApiResponse;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    use ApiResponse;

    // POST /api/auth/register
    public function register(RegisterRequest $request): JsonResponse
    {
        $user = User::create([
            'name'     => $request->name,
            'email'    => $request->email,
            'password' => Hash::make($request->password),
        ]);

        $token = $user->createToken('auth_token')->plainTextToken;

        return $this->createdResponse(
            [
                'user'         => $this->formatUser($user),
                'access_token' => $token,
                'token_type'   => 'Bearer',
            ],
            'Registration successful. Welcome to AI Website Builder!'
        );
    }

    // POST /api/auth/login
    public function login(LoginRequest $request): JsonResponse
    {
        if (! Auth::attempt($request->only('email', 'password'))) {
            return $this->errorResponse('Invalid email or password.', 401);
        }

        $user  = Auth::user();
        // Revoke all previous tokens on login (single-session)
        $user->tokens()->delete();
        $token = $user->createToken('auth_token')->plainTextToken;

        return $this->successResponse(
            [
                'user'         => $this->formatUser($user),
                'access_token' => $token,
                'token_type'   => 'Bearer',
            ],
            'Login successful.'
        );
    }

    // POST /api/auth/logout
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return $this->successResponse(null, 'Logged out successfully.');
    }

    // GET /api/auth/me
    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load('generatedWebsites');

        return $this->successResponse(
            array_merge(
                $this->formatUser($user),
                [
                    'stats' => [
                        'total_websites'        => $user->generatedWebsites->count(),
                        'today_generations'     => $user->todayGenerationCount(),
                        'daily_limit'           => (int) env('AI_DAILY_LIMIT', 5),
                        'generations_remaining' => max(0, (int) env('AI_DAILY_LIMIT', 5) - $user->todayGenerationCount()),
                    ],
                ]
            ),
            'User profile retrieved.'
        );
    }

    // ─── Private Helpers ─────────────────────────────────────────────────────

    private function formatUser(User $user): array
    {
        return [
            'id'         => $user->id,
            'name'       => $user->name,
            'email'      => $user->email,
            'created_at' => $user->created_at->toIso8601String(),
        ];
    }
}
