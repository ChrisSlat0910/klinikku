<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Clinic;
use App\Models\PatientAccount;
use App\Models\PlatformOperator;
use App\Models\SupportDiagnosticGrant;
use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Laravel\Sanctum\PersonalAccessToken;

class SupportController extends PlatformController
{
    public function operatorLogin(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:255'], 'password' => ['required', 'string', 'max:72']]);
        $operator = PlatformOperator::where('email', strtolower($data['email']))->first();
        $validPassword = false;
        if (strlen($data['password']) <= 72) {
            if ($operator) {
                $validPassword = Hash::check($data['password'], $operator->password);
            } else {
                // Keep the password hashing cost for addresses without an operator.
                Hash::make($data['password']);
            }
        }
        if (! $validPassword || ! $operator?->is_active || ! in_array($operator->role, PlatformOperator::ROLES, true)) {
            return $this->error('INVALID_CREDENTIALS', 'Email atau kata sandi tidak valid.', 401);
        }

        return DB::transaction(function () use ($operator): JsonResponse {
            $token = $operator->createToken('platform-support', ['platform-support'], now()->addHours(8));
            $this->audit($operator, 'operator.login');

            return $this->success(['operator' => $operator->only('id', 'name', 'role'), 'token' => $token->plainTextToken]);
        });
    }

    public function operatorLogout(): JsonResponse
    {
        return $this->logout($this->operator(PlatformOperator::ROLES)->currentAccessToken());
    }

    public function reporterLogout(): JsonResponse
    {
        $principal = Auth::guard('sanctum')->user();
        abort_unless($principal instanceof User || $principal instanceof PatientAccount, 403);

        return $this->logout($principal->currentAccessToken());
    }

    private function logout(mixed $token): JsonResponse
    {
        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        return $this->success();
    }

    public function reporterIndex(Request $request): JsonResponse
    {
        return $this->ticketList($this->reporterTickets(), $request);
    }

    public function createTicket(Request $request): JsonResponse
    {
        $context = $this->reporterContext();
        $data = $request->validate(['title' => ['required', 'string', 'max:160'], 'message' => ['required', 'string', 'max:4000']]);
        $ticket = SupportTicket::create($data + $context);

        return $this->success($this->ticketDetails($ticket, false), 201);
    }

    public function reporterShow(int $id): JsonResponse
    {
        return $this->success($this->ticketDetails($this->reporterTickets()->findOrFail($id), false));
    }

    public function reporterReply(Request $request, int $id): JsonResponse
    {
        return $this->reply($request, $this->reporterTickets(), $id);
    }

    public function operatorIndex(Request $request): JsonResponse
    {
        $this->operator(PlatformOperator::SUPPORT);

        return $this->ticketList(SupportTicket::query(), $request);
    }

    public function operatorShow(int $id): JsonResponse
    {
        $this->operator(PlatformOperator::SUPPORT);

        return $this->success($this->ticketDetails(SupportTicket::findOrFail($id), true));
    }

    public function operatorReply(Request $request, int $id): JsonResponse
    {
        $operator = $this->operator(PlatformOperator::SUPPORT);

        return $this->reply($request, SupportTicket::query(), $id, $operator);
    }

    public function updateTicket(Request $request, int $id): JsonResponse
    {
        $operator = $this->operator(PlatformOperator::SUPPORT);
        $data = $request->validate(['status' => ['required', Rule::in(SupportTicket::STATUSES)], 'reason' => ['required', 'string', 'max:500']]);

        return DB::transaction(function () use ($id, $operator, $data): JsonResponse {
            $ticket = SupportTicket::lockForUpdate()->findOrFail($id);
            if ($ticket->status !== $data['status']) {
                $ticket->update(['status' => $data['status']]);
                $this->audit($operator, 'ticket.'.$ticket->status, $id, reason: $data['reason']);
                if ($ticket->status === 'resolved') {
                    $revoked = SupportDiagnosticGrant::where('support_ticket_id', $id)
                        ->whereIn('status', ['requested', 'approved', 'active'])->where('expires_at', '>', now())
                        ->update(['status' => 'revoked']);
                    if ($revoked > 0) {
                        $this->audit($operator, 'access.revoked_for_resolved_ticket', $id);
                    }
                }
            }

            return $this->success($this->ticketDetails($ticket, true));
        });
    }

    public function listAccess(): JsonResponse
    {
        $operator = $this->operator([...PlatformOperator::SUPPORT, ...PlatformOperator::APPROVAL]);
        $query = SupportDiagnosticGrant::query();
        if (! in_array($operator->role, PlatformOperator::REVOKE, true)) {
            $query->where('requested_by', $operator->id);
        }

        $page = $query->latest('id')->paginate(25);

        return $this->paginated($page->getCollection()->map($this->grantData(...)), $this->pageMeta($page));
    }

    public function requestAccess(Request $request, int $id): JsonResponse
    {
        $operator = $this->operator(PlatformOperator::SUPPORT);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        return DB::transaction(function () use ($id, $operator, $data): JsonResponse {
            $ticket = SupportTicket::lockForUpdate()->findOrFail($id);
            abort_if($ticket->status === 'resolved', 409, 'Tiket sudah selesai.');
            $pending = SupportDiagnosticGrant::where('support_ticket_id', $id)->where('requested_by', $operator->id)
                ->whereIn('status', ['requested', 'approved', 'active'])->where('expires_at', '>', now())->exists();
            abort_if($pending, 409, 'Permintaan akses masih berlaku.');
            $grant = SupportDiagnosticGrant::create([
                'support_ticket_id' => $id,
                'requested_by' => $operator->id,
                'reason' => $data['reason'],
                'expires_at' => now()->addDay(),
            ]);
            $this->audit($operator, 'access.request', $id, $grant->id, $data['reason']);

            return $this->success($this->grantData($grant), 201);
        });
    }

    public function changeAccess(Request $request, int $id): JsonResponse
    {
        $operator = $this->operator([...PlatformOperator::SUPPORT, ...PlatformOperator::APPROVAL]);
        $data = $request->validate([
            'action' => ['required', Rule::in(['approve', 'deny', 'activate', 'revoke'])],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        return DB::transaction(function () use ($id, $operator, $data): JsonResponse {
            $grant = SupportDiagnosticGrant::lockForUpdate()->findOrFail($id);
            $isRequester = $grant->requested_by === $operator->id;
            $canApprove = ! $isRequester && in_array($operator->role, PlatformOperator::APPROVAL, true);
            $status = $grant->currentStatus();
            $changes = match ($data['action']) {
                'approve' => $canApprove && $status === 'requested'
                    ? ['status' => 'approved', 'approved_by' => $operator->id, 'expires_at' => now()->addHour()] : null,
                'deny' => $canApprove && $status === 'requested'
                    ? ['status' => 'denied', 'approved_by' => $operator->id] : null,
                'activate' => $isRequester && $status === 'approved' && in_array($operator->role, PlatformOperator::SUPPORT, true)
                    ? ['status' => 'active', 'expires_at' => now()->addMinutes(15)] : null,
                'revoke' => in_array($operator->role, PlatformOperator::REVOKE, true) && in_array($status, ['requested', 'approved', 'active'], true)
                    ? ['status' => 'revoked'] : null,
                default => null,
            };
            abort_if($changes === null, 403);
            $grant->update($changes);
            $this->audit($operator, 'access.'.$data['action'], $grant->support_ticket_id, $grant->id, $data['reason']);

            return $this->success($this->grantData($grant));
        });
    }

    public function diagnostics(int $id): JsonResponse
    {
        $operator = $this->operator(PlatformOperator::SUPPORT);

        return DB::transaction(function () use ($id, $operator): JsonResponse {
            $grant = SupportDiagnosticGrant::lockForUpdate()->findOrFail($id);
            abort_unless($grant->requested_by === $operator->id && $grant->currentStatus() === 'active', 403);
            $ticket = $grant->ticket()->firstOrFail();
            abort_if($ticket->status === 'resolved', 403);
            $clinic = $ticket->clinic()->firstOrFail(['id', 'name', 'clinic_type', 'is_active']);
            $counts = DB::table('wa_notifications')->where('clinic_id', $clinic->id)
                ->where('created_at', '>=', now()->subDay())
                ->whereIn('status', ['pending', 'failed', 'sent'])
                ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
            $this->audit($operator, 'diagnostics.read', $ticket->id, $grant->id);

            return $this->success([
                'clinic' => $clinic->only('id', 'name', 'clinic_type', 'is_active'),
                'notifications' => [
                    'pending' => (int) $counts->get('pending', 0),
                    'failed' => (int) $counts->get('failed', 0),
                    'sent' => (int) $counts->get('sent', 0),
                ],
            ]);
        });
    }

    public function listAudit(): JsonResponse
    {
        $this->operator(PlatformOperator::AUDIT);
        $page = DB::table('platform_audit_entries as audit')
            ->join('platform_operators as operator', 'operator.id', '=', 'audit.operator_id')
            ->select('audit.id', 'audit.operator_id', 'operator.name as operator_name', 'audit.support_ticket_id', 'audit.grant_id', 'audit.subject_id', 'audit.event', 'audit.reason', 'audit.created_at')
            ->orderByDesc('audit.id')->paginate(25);

        return $this->paginated($page->getCollection()->map(function ($entry) {
            $entry->created_at = Carbon::parse($entry->created_at)->toISOString();

            return $entry;
        }), $this->pageMeta($page));
    }

    /** @return array{clinic_id: int, reporter_type: string, reporter_id: int} */
    private function reporterContext(): array
    {
        $reporter = Auth::guard('sanctum')->user();
        if ($reporter instanceof User && $reporter->status === 'active') {
            $context = ['clinic_id' => $reporter->clinic_id, 'reporter_type' => 'clinic', 'reporter_id' => $reporter->id];
        } elseif ($reporter instanceof PatientAccount) {
            $context = ['clinic_id' => $reporter->patient?->clinic_id, 'reporter_type' => 'patient', 'reporter_id' => $reporter->id];
        } else {
            abort(403);
        }

        abort_unless($context['clinic_id'] !== null && Clinic::whereKey($context['clinic_id'])->where('is_active', true)->exists(), 403);

        return $context;
    }

    /** @return Builder<SupportTicket> */
    private function reporterTickets(): Builder
    {
        return SupportTicket::where($this->reporterContext());
    }

    /** @param Builder<SupportTicket> $query */
    private function ticketList(Builder $query, Request $request): JsonResponse
    {
        $data = $request->validate(['status' => ['sometimes', Rule::in(SupportTicket::STATUSES)]]);
        if (isset($data['status'])) {
            $query->where('status', $data['status']);
        }
        $page = $query->with('clinic:id,name')->orderByDesc('updated_at')->orderByDesc('id')
            ->paginate(25, ['id', 'clinic_id', 'reporter_type', 'title', 'status', 'created_at', 'updated_at']);

        return $this->paginated($page->items(), $this->pageMeta($page));
    }

    /** @param Builder<SupportTicket> $query */
    private function reply(Request $request, Builder $query, int $id, ?PlatformOperator $operator = null): JsonResponse
    {
        $data = $request->validate([
            'message' => ['required', 'string', 'max:4000'],
            'internal' => $operator ? ['sometimes', 'boolean'] : ['prohibited'],
        ]);

        return DB::transaction(function () use ($query, $id, $operator, $data): JsonResponse {
            $ticket = $query->lockForUpdate()->findOrFail($id);
            abort_if($ticket->status === 'resolved', 409, 'Tiket sudah selesai.');
            $internal = (bool) ($data['internal'] ?? false);
            $message = $ticket->messages()->create(['operator_id' => $operator?->id, 'message' => $data['message'], 'internal' => $internal]);
            if ($operator) {
                $this->audit($operator, $internal ? 'ticket.internal_note' : 'ticket.reply', $id);
            } elseif ($ticket->status === 'waiting_reply') {
                $ticket->status = 'in_progress';
            }
            $ticket->touch();

            return $this->success($this->messageData($message), 201);
        });
    }

    /** @return array<string, mixed> */
    private function ticketDetails(SupportTicket $ticket, bool $operator): array
    {
        $messages = $ticket->messages();
        if (! $operator) {
            $messages->where('internal', false);
        }
        $page = $messages->orderByDesc('id')->paginate(50, pageName: 'message_page');

        return $ticket->only('id', 'clinic_id', 'reporter_type', 'title', 'status', 'message', 'created_at', 'updated_at') + [
            'clinic' => $ticket->clinic()->first(['id', 'name']),
            'messages' => $page->getCollection()->reverse()->values()->map($this->messageData(...)),
            'message_meta' => $this->pageMeta($page),
        ];
    }

    /** @return array<string, mixed> */
    private function messageData(SupportTicketMessage $message): array
    {
        return $message->only('id', 'message', 'internal', 'created_at') + [
            'author' => $message->operator_id ? 'operator' : 'reporter',
        ];
    }

    /** @return array<string, mixed> */
    private function grantData(SupportDiagnosticGrant $grant): array
    {
        return $grant->only('id', 'support_ticket_id', 'requested_by', 'approved_by', 'reason', 'expires_at') + [
            'status' => $grant->currentStatus(),
        ];
    }
}
