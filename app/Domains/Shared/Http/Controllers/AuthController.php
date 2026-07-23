<?php

namespace App\Domains\Shared\Http\Controllers;

use App\Domains\Shared\Enums\Role;
use App\Domains\Shared\Http\Requests\LoginRequest;
use App\Domains\Shared\Http\Requests\RegisterRequest;
use App\Domains\Shared\Http\Resources\UserResource;
use App\Domains\Shared\Support\ApiResponse;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Authentication for all account types (Session 0 / Shared).
 *
 * Issues Sanctum personal-access tokens for Bearer auth so the Cloudflare
 * frontend can call the API cross-origin. See docs/API.md for the envelope.
 */
class AuthController extends Controller
{
    /**
     * POST /api/auth/register — create an account and return a token.
     */
    public function register(RegisterRequest $request): JsonResponse
    {
        $data = $request->validated();

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'], // hashed by the model cast
            'role' => $data['role'] ?? Role::Candidate->value,
        ]);

        $token = $user->createToken($this->tokenName($request))->plainTextToken;

        return ApiResponse::success([
            'user' => new UserResource($user),
            'token' => $token,
            'token_type' => 'Bearer',
        ], status: 201);
    }

    /**
     * POST /api/auth/login — verify credentials and return a token.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $data = $request->validated();

        $user = User::where('email', $data['email'])->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            // Generic message — never reveal which of email/password was wrong.
            throw ValidationException::withMessages([
                'email' => [__('auth.failed')],
            ]);
        }

        $token = $user->createToken($this->tokenName($request))->plainTextToken;

        return ApiResponse::success([
            'user' => new UserResource($user),
            'token' => $token,
            'token_type' => 'Bearer',
        ]);
    }

    /**
     * GET /api/me — the authenticated user (auth:sanctum).
     */
    public function me(Request $request): JsonResponse
    {
        return ApiResponse::success([
            'user' => new UserResource($request->user()),
        ]);
    }

    /**
     * POST /api/auth/logout — revoke the token used for this request.
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return ApiResponse::success(['message' => 'Logged out.']);
    }

    private function tokenName(Request $request): string
    {
        return (string) ($request->input('device_name') ?: 'api');
    }
}
