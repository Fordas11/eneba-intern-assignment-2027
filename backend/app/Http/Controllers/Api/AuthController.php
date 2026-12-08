<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\Seller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Token auth with Laravel Sanctum: login creates a random token, stores only its hash in
 * `personal_access_tokens`, and returns the plain value once. The frontend sends it back as
 * "Authorization: Bearer <token>", and the `auth:sanctum` middleware turns it into $request->user().
 */
class AuthController extends Controller
{
    public function register(RegisterRequest $request): JsonResponse
    {
        $data = $request->validated();
        $isSeller = ($data['account_type'] ?? User::BUYER) === User::SELLER;

        // One transaction: a seller account never exists without its store, or the other way round.
        $user = DB::transaction(function () use ($data, $isSeller) {
            // The User model's 'hashed' cast hashes the password on save.
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
                'role' => $isSeller ? User::SELLER : User::BUYER,
            ]);
            if ($isSeller) {
                Seller::create(['name' => trim($data['store_name']), 'user_id' => $user->id]);
            }

            return $user;
        });

        return $this->tokenResponse($user, 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::where('email', $request->email)->first();

        if (! $user || ! Hash::check($request->password, $user->password)) {
            // Same message whether the email or the password was wrong, so the API doesn't reveal which emails exist.
            throw ValidationException::withMessages(['email' => ['These credentials do not match our records.']]);
        }

        return $this->tokenResponse($user);
    }

    public function logout(Request $request): JsonResponse
    {
        // Deletes only the token used for this request; other devices stay signed in.
        $request->user()->currentAccessToken()->delete();

        return response()->json(null, 204);
    }

    public function me(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    private function tokenResponse(User $user, int $status = 200): JsonResponse
    {
        return response()->json([
            'data' => [
                'user' => new UserResource($user),
                'token' => $user->createToken('web')->plainTextToken,
            ],
        ], $status);
    }
}
