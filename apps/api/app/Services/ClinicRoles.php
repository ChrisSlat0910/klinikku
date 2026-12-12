<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Spatie\Permission\Models\Role;

class ClinicRoles
{
    public const PRESETS = ['owner', 'dokter', 'dokter_pj', 'perawat', 'front_desk', 'apoteker', 'analis', 'admin'];

    /** @return Builder<Role> */
    public static function visibleTo(int $clinicId): Builder
    {
        return Role::where('guard_name', 'web')->where(fn (Builder $query) => self::applyVisibility($query, $clinicId));
    }

    public static function assignableRule(int $clinicId): Exists
    {
        return Rule::exists('roles', 'name')->where('guard_name', 'web')
            ->where(fn (QueryBuilder $query) => $query->where(fn (QueryBuilder $nested) => self::applyVisibility($nested, $clinicId)));
    }

    private static function applyVisibility(Builder|QueryBuilder $query, int $clinicId): void
    {
        $query->where('clinic_id', $clinicId)
            ->orWhere(fn ($preset) => $preset->whereNull('clinic_id')->whereIn('name', self::PRESETS));
    }
}
