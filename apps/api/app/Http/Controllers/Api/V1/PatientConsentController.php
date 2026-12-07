<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\PatientAccount;
use App\Models\PatientConsent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PatientConsentController extends BaseController
{
    public function __invoke(Request $request, int $id): JsonResponse
    {
        $account = Auth::guard('sanctum')->user();
        if (! $account instanceof PatientAccount || (int) $account->patient_id !== $id) {
            return $this->forbidden();
        }

        $validated = $request->validate([
            'clinic_id' => ['required', 'integer', 'exists:clinics,id'],
            'granted' => ['required', 'boolean'],
        ]);
        $granted = $request->boolean('granted');
        $timestamp = now();

        PatientConsent::query()->upsert([[
            'patient_id' => $id,
            'clinic_id' => $validated['clinic_id'],
            'granted' => $granted,
            'granted_at' => $granted ? $timestamp : null,
            'revoked_at' => $granted ? null : $timestamp,
        ]], ['patient_id', 'clinic_id'], ['granted', 'granted_at', 'revoked_at']);

        return $this->success(['consent' => PatientConsent::where('patient_id', $id)
            ->where('clinic_id', $validated['clinic_id'])->firstOrFail()]);
    }
}
