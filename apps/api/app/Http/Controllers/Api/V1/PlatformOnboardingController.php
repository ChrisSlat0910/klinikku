<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Clinic;
use App\Models\PlatformOperator;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

class PlatformOnboardingController extends PlatformController
{
    private const CLINIC_TYPES = ['praktek_mandiri', 'klinik_pratama', 'klinik_utama'];

    private const FIELDS = ['id', 'name', 'slug', 'clinic_type', 'timezone', 'owner_name', 'owner_email', 'status', 'clinic_id', 'invite_expires_at'];

    public function clinics(Request $request): JsonResponse
    {
        $this->operator(PlatformOperator::CLINIC_DIRECTORY);
        $data = $request->validate(['q' => ['sometimes', 'string', 'max:100']]);
        $query = Clinic::query();
        if (! empty($data['q'])) {
            $term = '%'.$data['q'].'%';
            $query->where(fn ($clinic) => $clinic->whereLike('name', $term)->orWhereLike('slug', $term));
        }
        $page = $query->orderBy('name')->orderBy('id')->paginate(25, ['id', 'name', 'slug', 'clinic_type', 'timezone', 'is_active']);

        return $this->paginated($page->items(), $this->pageMeta($page));
    }

    public function index(): JsonResponse
    {
        $this->operator(PlatformOperator::ONBOARDING);
        $page = DB::table('platform_onboarding')->orderByDesc('id')->paginate(25, self::FIELDS);

        return $this->paginated($page->items(), $this->pageMeta($page));
    }

    public function store(Request $request): JsonResponse
    {
        $operator = $this->operator(PlatformOperator::ONBOARDING);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'slug' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', 'unique:clinics,slug'],
            'clinic_type' => ['required', Rule::in(self::CLINIC_TYPES)],
            'timezone' => ['required', Rule::in(['Asia/Jakarta', 'Asia/Makassar', 'Asia/Jayapura'])],
            'owner_name' => ['required', 'string', 'max:160'],
            'owner_email' => ['required', 'email', 'max:255'],
        ]);
        $data['owner_email'] = strtolower($data['owner_email']);
        try {
            return DB::transaction(function () use ($operator, $data): JsonResponse {
                $settings = DB::table('platform_settings')->where('id', 1)->lockForUpdate()->firstOrFail();
                abort_unless((bool) $settings->onboarding_enabled, 409, 'Penerimaan onboarding sedang dijeda.');
                abort_if(User::where('email', $data['owner_email'])->exists(), 409, 'Email pemilik sudah terdaftar.');
                $id = DB::table('platform_onboarding')->insertGetId($data + ['status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
                $this->audit($operator, 'onboarding.created', subject: $id);

                return $this->success(DB::table('platform_onboarding')->where('id', $id)->firstOrFail(self::FIELDS), 201);
            });
        } catch (UniqueConstraintViolationException) {
            abort(409, 'Slug atau email sudah digunakan pada onboarding lain.');
        }
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $operator = $this->operator(PlatformOperator::ONBOARDING);
        $data = $request->validate([
            'action' => ['required', Rule::in(['verify', 'activate', 'reissue'])],
            'reason' => ['required', 'string', 'max:500'],
        ]);
        if ($data['action'] !== 'verify') {
            abort_unless(in_array($operator->role, ['owner', 'admin'], true), 403);
        }
        try {
            return DB::transaction(function () use ($operator, $data, $id): JsonResponse {
                $query = DB::table('platform_onboarding')->where('id', $id);
                $entry = (clone $query)->lockForUpdate()->firstOrFail();
                $code = null;
                if ($data['action'] === 'verify') {
                    abort_unless($entry->status === 'pending', 409, 'Pendaftaran sudah diproses.');
                    $changes = ['status' => 'verified'];
                } elseif ($data['action'] === 'activate') {
                    abort_unless($entry->status === 'verified', 409, 'Aktivasi memerlukan verifikasi terlebih dahulu.');
                    $role = Role::whereNull('clinic_id')->where('name', 'owner')->where('guard_name', 'web')->first();
                    abort_if($role === null, 503, 'Peran pemilik klinik belum dikonfigurasi.');
                    $clinic = Clinic::create([
                        'name' => $entry->name, 'slug' => $entry->slug, 'clinic_type' => $entry->clinic_type,
                        'timezone' => $entry->timezone, 'feature_flags' => ['walk_in' => true], 'is_active' => true,
                    ]);
                    $owner = User::create([
                        'clinic_id' => $clinic->id, 'name' => $entry->owner_name, 'email' => $entry->owner_email,
                        'password' => Str::random(48), 'status' => 'inactive',
                    ]);
                    $owner->assignRole($role);
                    $changes = ['status' => 'activated', 'owner_id' => $owner->id, 'clinic_id' => $clinic->id];
                } else {
                    abort_unless($entry->status === 'activated' && $entry->invite_hash !== null
                        && User::whereKey($entry->owner_id)->where('status', 'inactive')->exists(), 409, 'Akun pemilik sudah aktif.');
                    $changes = [];
                }
                if ($data['action'] !== 'verify') {
                    $code = bin2hex(random_bytes(32));
                    $changes += ['invite_hash' => hash('sha256', $code), 'invite_expires_at' => now()->addDay()];
                }
                $query->update($changes + ['updated_at' => now()]);
                $this->audit($operator, 'onboarding.'.$data['action'], reason: $data['reason'], subject: $id);

                return $this->success((array) $query->firstOrFail(self::FIELDS) + ($code === null ? [] : ['invite_code' => $code]));
            });
        } catch (UniqueConstraintViolationException) {
            abort(409, 'Slug klinik atau email pemilik sudah digunakan.');
        }
    }

    public function activateOwner(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/'],
            'password' => ['required', 'string', 'min:12', 'max:72'],
        ]);
        abort_if(strlen($data['password']) > 72, 422, 'Kata sandi maksimal 72 byte.');

        return DB::transaction(function () use ($data): JsonResponse {
            $query = DB::table('platform_onboarding')->where('invite_hash', hash('sha256', $data['code']));
            $entry = (clone $query)->lockForUpdate()->first();
            abort_if($entry === null || $entry->invite_expires_at === null || Carbon::parse($entry->invite_expires_at)->lte(now())
                || ! Clinic::whereKey($entry->clinic_id)->where('is_active', true)->exists(), 422, 'Kode tidak berlaku atau sudah digunakan.');
            $owner = User::whereKey($entry->owner_id)->where('clinic_id', $entry->clinic_id)->where('status', 'inactive')->lockForUpdate()->first();
            abort_if($owner === null, 422, 'Kode tidak berlaku atau sudah digunakan.');
            $owner->update(['password' => $data['password'], 'status' => 'active']);
            $query->update(['invite_hash' => null, 'invite_expires_at' => null, 'updated_at' => now()]);

            return $this->success(['email' => $owner->email]);
        });
    }
}
