<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class EnsureStudentToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $token = $user instanceof User ? $user->currentAccessToken() : null;

        abort_unless($token instanceof PersonalAccessToken, 401);
        abort_unless($user->isActiveStudent() && $token->can('student'), 403);

        return $next($request);
    }
}
