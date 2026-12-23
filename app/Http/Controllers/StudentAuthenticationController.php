<?php

namespace App\Http\Controllers;

use App\Http\Requests\StudentLoginRequest;
use App\Http\Resources\StudentProfileResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;

class StudentAuthenticationController extends Controller
{
    public function login(StudentLoginRequest $request): JsonResponse
    {
        $credentials = $request->safe()->only(['email', 'password']);
        $guard = Auth::guard('web');
        $valid = $guard->validate($credentials);
        $student = $guard->getLastAttempted();

        abort_unless($valid && $student instanceof User && $student->isActiveStudent(), 401, 'Kredensial tidak valid.');

        $expiresAt = now()->addDays(30);
        $token = $student->createToken($request->validated('device_name'), ['student'], $expiresAt);

        return response()->json([
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $expiresAt->toIso8601String(),
        ])->header('Cache-Control', 'no-store');
    }

    public function profile(Request $request): StudentProfileResource
    {
        return new StudentProfileResource($request->user());
    }

    public function logout(Request $request): Response
    {
        $user = $request->user();
        $token = $user instanceof User ? $user->currentAccessToken() : null;
        abort_unless($token instanceof PersonalAccessToken, 401);

        $token->delete();

        return response()->noContent();
    }
}
