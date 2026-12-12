<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class PlatformOperator extends Authenticatable
{
    use HasApiTokens;

    public const ROLES = ['owner', 'admin', 'cs', 'engineering', 'security', 'auditor', 'onboarding', 'billing'];

    public const CLINIC_DIRECTORY = ['owner', 'admin', 'cs', 'onboarding', 'billing'];

    public const ONBOARDING = ['owner', 'admin', 'onboarding'];

    public const INCIDENT_READ = ['owner', 'admin', 'cs', 'engineering', 'security', 'auditor'];

    public const INCIDENT_WRITE = ['admin', 'engineering', 'security'];

    public const SUBSCRIPTIONS = ['owner', 'billing'];

    public const SUPPORT = ['admin', 'cs', 'engineering'];

    public const APPROVAL = ['owner', 'security'];

    public const AUDIT = ['owner', 'admin', 'security', 'auditor'];

    public const REVOKE = ['owner', 'security', 'admin'];

    protected $fillable = ['name', 'email', 'password', 'role', 'is_active'];

    protected $hidden = ['password'];

    protected $attributes = ['is_active' => true];

    protected $casts = ['password' => 'hashed', 'is_active' => 'boolean'];
}
