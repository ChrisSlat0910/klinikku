<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Clinic;
use App\Models\PlatformOperator;
use App\Models\SupportTicket;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PlatformOperationsController extends PlatformController
{
    public function overview(): JsonResponse
    {
        $this->operator(['owner', 'admin']);

        return $this->success([
            'clinics' => Clinic::where('is_active', true)->count(),
            'tickets' => SupportTicket::where('status', '!=', 'resolved')->count(),
            'onboarding' => DB::table('platform_onboarding')->whereIn('status', ['pending', 'verified'])->count(),
            'incidents' => DB::table('platform_incidents')->where('status', '!=', 'resolved')->count(),
        ]);
    }

    public function incidents(): JsonResponse
    {
        $this->operator(PlatformOperator::INCIDENT_READ);
        $page = DB::table('platform_incidents as incident')
            ->leftJoin('clinics as clinic', 'clinic.id', '=', 'incident.clinic_id')
            ->select('incident.*', 'clinic.name as clinic_name')->orderByDesc('incident.id')->paginate(25);

        return $this->paginated($page->items(), $this->pageMeta($page));
    }

    public function createIncident(Request $request): JsonResponse
    {
        $operator = $this->operator(PlatformOperator::INCIDENT_WRITE);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'description' => ['required', 'string', 'max:4000'],
            'severity' => ['required', Rule::in(['minor', 'major', 'critical'])],
            'clinic_id' => ['nullable', 'integer', 'exists:clinics,id'],
        ]);

        return DB::transaction(function () use ($data, $operator): JsonResponse {
            $table = DB::table('platform_incidents');
            $id = $table->insertGetId($data + ['status' => 'investigating', 'created_at' => now(), 'updated_at' => now()]);
            $this->audit($operator, 'incident.created', subject: $id);

            return $this->success($table->find($id), 201);
        });
    }

    public function updateIncident(Request $request, int $id): JsonResponse
    {
        $operator = $this->operator(PlatformOperator::INCIDENT_WRITE);
        $data = $request->validate([
            'status' => ['required', Rule::in(['investigating', 'monitoring', 'resolved'])],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        return DB::transaction(function () use ($operator, $data, $id): JsonResponse {
            $query = DB::table('platform_incidents')->where('id', $id);
            $incident = (clone $query)->lockForUpdate()->firstOrFail();
            if ($incident->status !== $data['status']) {
                $query->update(['status' => $data['status'], 'resolution' => $data['status'] === 'resolved' ? $data['reason'] : null, 'updated_at' => now()]);
                $this->audit($operator, 'incident.'.$data['status'], reason: $data['reason'], subject: $id);
            }

            return $this->success($query->firstOrFail());
        });
    }

    public function subscriptions(): JsonResponse
    {
        $this->operator(PlatformOperator::SUBSCRIPTIONS);
        $page = DB::table('platform_subscriptions as subscription')->join('clinics as clinic', 'clinic.id', '=', 'subscription.clinic_id')
            ->select('subscription.*', 'clinic.name as clinic_name')->orderByDesc('subscription.period')->orderByDesc('subscription.id')->paginate(25);

        return $this->paginated($page->items(), $this->pageMeta($page));
    }

    public function createSubscription(Request $request): JsonResponse
    {
        $operator = $this->operator(PlatformOperator::SUBSCRIPTIONS);
        $data = $request->validate([
            'clinic_id' => ['required', 'integer', 'exists:clinics,id'],
            'plan' => ['required', 'string', 'max:100'],
            'period' => ['required', 'date_format:Y-m'],
            'amount' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'due_on' => ['required', 'date_format:Y-m-d'],
        ]);
        try {
            return DB::transaction(function () use ($operator, $data): JsonResponse {
                $table = DB::table('platform_subscriptions');
                $id = $table->insertGetId($data + ['status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
                $this->audit($operator, 'subscription.created', subject: $id);

                return $this->success($table->find($id), 201);
            });
        } catch (UniqueConstraintViolationException) {
            abort(409, 'Tagihan untuk klinik dan periode ini sudah ada.');
        }
    }

    public function recordPayment(Request $request, int $id): JsonResponse
    {
        $operator = $this->operator(PlatformOperator::SUBSCRIPTIONS);
        $data = $request->validate(['reference' => ['required', 'string', 'max:120']]);
        try {
            return DB::transaction(function () use ($operator, $data, $id): JsonResponse {
                $query = DB::table('platform_subscriptions')->where('id', $id);
                $invoice = (clone $query)->lockForUpdate()->firstOrFail();
                if ($invoice->status === 'paid') {
                    abort_unless($invoice->payment_reference === $data['reference'], 409, 'Tagihan sudah lunas.');

                    return $this->success($invoice);
                }
                $query->update(['status' => 'paid', 'payment_reference' => $data['reference'], 'paid_at' => now(), 'updated_at' => now()]);
                $this->audit($operator, 'subscription.payment_recorded', subject: $id);

                return $this->success($query->firstOrFail());
            });
        } catch (UniqueConstraintViolationException) {
            abort(409, 'Referensi pembayaran sudah digunakan.');
        }
    }

    public function operators(): JsonResponse
    {
        $this->operator(['owner']);
        $page = PlatformOperator::orderBy('name')->orderBy('id')->paginate(25, ['id', 'name', 'email', 'role', 'is_active']);

        return $this->paginated($page->items(), $this->pageMeta($page));
    }

    public function updateOperator(Request $request, int $id): JsonResponse
    {
        $operator = $this->operator(['owner']);
        abort_if($operator->id === $id, 403);
        $data = $request->validate([
            'role' => ['required_without:is_active', Rule::in(array_diff(PlatformOperator::ROLES, ['owner']))],
            'is_active' => ['required_without:role', 'boolean'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        return DB::transaction(function () use ($operator, $data, $id): JsonResponse {
            $account = PlatformOperator::lockForUpdate()->findOrFail($id);
            abort_if($account->role === 'owner', 403);
            $account->fill(array_intersect_key($data, ['role' => true, 'is_active' => true]));
            if ($account->isDirty()) {
                $account->save();
                $account->tokens()->delete();
                DB::table('support_diagnostic_grants')->where('requested_by', $id)
                    ->whereIn('status', ['requested', 'approved', 'active'])->where('expires_at', '>', now())
                    ->update(['status' => 'revoked', 'updated_at' => now()]);
                $this->audit($operator, 'operator.updated', reason: $data['reason'], subject: $id);
            }

            return $this->success($account->only('id', 'name', 'email', 'role', 'is_active'));
        });
    }

    public function configuration(): JsonResponse
    {
        $this->operator(['owner']);

        return $this->success(['onboarding_enabled' => (bool) DB::table('platform_settings')->where('id', 1)->value('onboarding_enabled')]);
    }

    public function updateConfiguration(Request $request): JsonResponse
    {
        $operator = $this->operator(['owner']);
        $data = $request->validate(['onboarding_enabled' => ['required', 'boolean'], 'reason' => ['required', 'string', 'max:500']]);

        return DB::transaction(function () use ($operator, $data): JsonResponse {
            $query = DB::table('platform_settings')->where('id', 1);
            $settings = (clone $query)->lockForUpdate()->firstOrFail();
            $enabled = (bool) $data['onboarding_enabled'];
            if ((bool) $settings->onboarding_enabled !== $enabled) {
                $query->update(['onboarding_enabled' => $enabled]);
                $this->audit($operator, $enabled ? 'configuration.onboarding_enabled' : 'configuration.onboarding_paused', reason: $data['reason']);
            }

            return $this->success(['onboarding_enabled' => $enabled]);
        });
    }
}
