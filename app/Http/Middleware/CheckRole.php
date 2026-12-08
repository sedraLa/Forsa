<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        $allowed = array_map(fn(string $r) => UserRole::from($r), $roles);

        if (! in_array($user->role, $allowed)) {
            return response()->json([
                'message' => 'ليس لديك صلاحية للوصول إلى هذا المورد.',
            ], 403);
        }

        return $next($request);
    }
}
