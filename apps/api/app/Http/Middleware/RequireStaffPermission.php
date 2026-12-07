<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\PermissionService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireStaffPermission
{
    public function __construct(private PermissionService $permissions) {}

    public function handle(Request $request, Closure $next, string $permission, ?string $requiredRole = null): Response
    {
        $user = $request->user();
        if ($user instanceof User && $user->status === 'active'
            && ($requiredRole === null || $user->hasRole($requiredRole))
            && $this->permissions->userCan($user, $permission)) {
            return $next($request);
        }

        return response()->json([
            'success' => false,
            'data' => null,
            'error' => ['code' => 'FORBIDDEN', 'message' => 'Permission denied.'],
            'meta' => null,
        ], 403);
    }
}
