<?php

namespace App\Http\Middleware;

use App\Services\Enums\StatusEnum;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // Admin role (users.role_id = RoleEnum::ADMIN_ID) and an active account; a disabled admin keeps no access.
        if (!$user || !$user->isAdmin() || (int) $user->status !== StatusEnum::ACTIVE) {
            return response()->json([
                'message' => 'Unauthorized',
                'status' => false,
            ], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
