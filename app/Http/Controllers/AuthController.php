<?php

namespace App\Http\Controllers;

use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $input = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::query()->where('email', data_get($input, 'email'))->first();

        if (! $user || ! Hash::check(data_get($input, 'password'), $user->password)) {
            return $this->error('Invalid credentials.', 'invalid_credentials', 401);
        }

        $token = $user->createToken('app')->plainTextToken;

        return $this->data([
            'token' => $token,
            'user' => UserResource::make($user),
            'tenant_id' => $user->tenant_id,
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return $this->data([
            'user' => UserResource::make($request->user()),
            'tenant_id' => $request->user()->tenant_id,
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return $this->data(['ok' => true]);
    }
}
