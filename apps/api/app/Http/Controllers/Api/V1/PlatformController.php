<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\PlatformOperator;
use Illuminate\Http\JsonResponse;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

abstract class PlatformController extends BaseController
{
    /** @param list<string> $roles */
    protected function operator(array $roles): PlatformOperator
    {
        $operator = Auth::guard('sanctum')->user();
        abort_unless($operator instanceof PlatformOperator && $operator->is_active
            && $operator->tokenCan('platform-support') && in_array($operator->role, $roles, true), 403);

        return $operator;
    }

    /** @return array{current_page: int, last_page: int, total: int} */
    protected function pageMeta(LengthAwarePaginator $page): array
    {
        return ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()];
    }

    protected function audit(PlatformOperator $operator, string $event, ?int $ticket = null, ?int $grant = null, ?string $reason = null, ?int $subject = null): void
    {
        DB::table('platform_audit_entries')->insert([
            'operator_id' => $operator->id,
            'event' => $event,
            'support_ticket_id' => $ticket,
            'grant_id' => $grant,
            'reason' => $reason,
            'subject_id' => $subject,
            'created_at' => now(),
        ]);
    }

    protected function success(mixed $data = null, int $status = 200): JsonResponse
    {
        return parent::success($data, $status)->header('Cache-Control', 'no-store');
    }

    /** @param array<string, mixed> $meta */
    protected function paginated(mixed $data, array $meta): JsonResponse
    {
        return parent::paginated($data, $meta)->header('Cache-Control', 'no-store');
    }
}
