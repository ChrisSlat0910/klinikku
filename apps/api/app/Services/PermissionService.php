<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;

class PermissionService
{
    /** @return list<string> */
    public function effectiveNames(User $user): array
    {
        if ($user->status !== 'active') {
            return [];
        }

        $roles = $user->roles()
            ->whereIn('roles.id', ClinicRoles::visibleTo((int) $user->clinic_id)->select('roles.id'))
            ->select('roles.id');

        $allowed = Permission::where('guard_name', 'web')
            ->whereHas('roles', fn ($query) => $query->whereIn('roles.id', $roles))
            ->pluck('name')->mapWithKeys(fn (string $name) => [$name => true]);

        $overrides = DB::table('model_has_permissions')
            ->join('permissions', 'permissions.id', '=', 'model_has_permissions.permission_id')
            ->where('model_has_permissions.model_id', $user->id)
            ->where('model_has_permissions.model_type', User::class)
            ->pluck('model_has_permissions.granted', 'permissions.name');

        return $allowed->replace($overrides)->filter()->keys()->values()->all();
    }

    public function userCan(User $user, string $permission): bool
    {
        // Layer 3: Check per-user explicit REVOKE (wins over everything)
        $explicit = DB::table('model_has_permissions')
            ->join('permissions', 'permissions.id', '=', 'model_has_permissions.permission_id')
            ->where('model_has_permissions.model_id', $user->id)
            ->where('model_has_permissions.model_type', User::class)
            ->where('permissions.name', $permission)
            ->select('model_has_permissions.granted')
            ->first();

        if ($explicit !== null) {
            // REVOKE (granted = false) always wins
            if (! $explicit->granted) {
                return false;
            }

            // Explicit GRANT
            return true;
        }

        // Layer 2: Check role permissions
        return $user->roles()
            ->whereIn('roles.id', ClinicRoles::visibleTo((int) $user->clinic_id)->select('roles.id'))
            ->whereHas('permissions', fn ($query) => $query->where('name', $permission)->where('guard_name', 'web'))
            ->exists();
    }
}
