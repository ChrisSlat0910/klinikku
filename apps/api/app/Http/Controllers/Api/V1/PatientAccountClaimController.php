<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Patient;
use App\Models\PatientAccount;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PatientAccountClaimController extends BaseController
{
    public function issue(Request $request, int $id): JsonResponse
    {
        $staff = $request->user();
        if (! $staff instanceof User) {
            return $this->forbidden();
        }

        $request->validate(['identity_verified' => ['required', 'accepted']]);

        return DB::transaction(function () use ($staff, $id): JsonResponse {
            $patient = Patient::where('clinic_id', $staff->clinic_id)->lockForUpdate()->find($id);
            if ($patient === null) {
                return $this->notFound('Patient not found.');
            }
            if ($patient->account()->exists()) {
                return $this->error('ACCOUNT_EXISTS', 'This patient already has an account.', 409);
            }
            if (! preg_match('/^[0-9]{16}$/', $patient->nik ?? '')) {
                return $this->error('PATIENT_NIK_REQUIRED', 'A valid NIK is required before issuing a claim.', 422);
            }

            $secret = bin2hex(random_bytes(32));
            $expiresAt = now()->addMinutes(15);
            DB::table('patient_account_claims')->updateOrInsert(['patient_id' => $id], [
                'verified_by' => $staff->id,
                'token_hash' => hash('sha256', $secret),
                'expires_at' => $expiresAt,
                'used_at' => null,
            ]);

            return $this->success(['claim_token' => $secret, 'expires_at' => $expiresAt->toISOString()], 201)
                ->header('Cache-Control', 'no-store');
        }, 3);
    }

    public function redeem(Request $request): JsonResponse
    {
        $data = $request->validate([
            'claim_token' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:8', 'max:72'],
        ]);
        $hash = hash('sha256', $data['claim_token']);

        try {
            return DB::transaction(function () use ($data, $hash): JsonResponse {
                $claim = DB::table('patient_account_claims')->where('token_hash', $hash)->first();
                $patient = $claim === null ? null : Patient::query()->lockForUpdate()->find((int) $claim->patient_id);
                $claim = DB::table('patient_account_claims')->where('token_hash', $hash)->lockForUpdate()->first();
                if ($patient === null || $claim === null || $claim->used_at !== null
                    || CarbonImmutable::parse($claim->expires_at)->lte(now()) || $patient->account()->exists()) {
                    return $this->error('INVALID_CLAIM', 'The claim code is invalid or expired.', 422);
                }

                $account = PatientAccount::create([
                    'patient_id' => $patient->id,
                    'email' => $data['email'],
                    'password' => $data['password'],
                ]);
                DB::table('patient_account_claims')->where('patient_id', $patient->id)->update(['used_at' => now()]);

                return $this->success(['token' => $account->createToken('mobile')->plainTextToken, 'patient_id' => $patient->id], 201)
                    ->header('Cache-Control', 'no-store');
            }, 3);
        } catch (UniqueConstraintViolationException) {
            return $this->error('ACCOUNT_CONFLICT', 'The account could not be created with these details.', 409);
        }
    }
}
