<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Billing\ProcessPaymentRequest;
use App\Models\Invoice;
use App\Models\QueueItem;
use App\Models\User;
use App\Services\BillingService;
use App\Services\ClinicCalendar;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BillingController extends BaseController
{
    public function __construct(private BillingService $billingService, private ClinicCalendar $calendar) {}

    public function pending(Request $request): JsonResponse
    {
        $clinicId = (int) app('clinic_id');

        $queueItems = QueueItem::where('clinic_id', $clinicId)
            ->whereDate('queue_date', $this->calendar->today($clinicId)->toDateString())
            ->whereIn('status', ['done'])
            ->whereDoesntHave('invoice', function ($q): void {
                $q->where('status', 'paid');
            })
            ->with(['patient', 'doctor'])
            ->get();

        return $this->success($queueItems);
    }

    public function show(int $queueItemId): JsonResponse
    {
        $clinicId = (int) app('clinic_id');

        $queueItem = QueueItem::where('clinic_id', $clinicId)->find($queueItemId);

        if (! $queueItem instanceof QueueItem) {
            return $this->notFound('Queue item not found.');
        }

        $invoice = $this->billingService->findInvoice($queueItem);

        return $invoice === null ? $this->notFound('Invoice not found.') : $this->success($invoice);
    }

    public function pay(ProcessPaymentRequest $request, int $queueItemId): JsonResponse
    {
        $clinicId = (int) app('clinic_id');
        $user = $request->user();

        if (! $user instanceof User) {
            return $this->error('UNAUTHENTICATED', 'Not authenticated.', 401);
        }

        $queueItem = QueueItem::where('clinic_id', $clinicId)->find($queueItemId);

        if (! $queueItem instanceof QueueItem) {
            return $this->notFound('Queue item not found.');
        }

        if ($queueItem->patient_id === null) {
            return $this->error('PATIENT_REQUIRED', 'A patient record is required before billing this visit.', 422);
        }

        $validated = $request->validated();

        try {
            $invoice = $this->billingService->getOrCreateInvoice($queueItem);
            $invoice = $this->billingService->processPayment(
                $invoice,
                $user,
                $validated['payment_method'],
                (float) ($validated['discount'] ?? 0)
            );

            return $this->success($invoice);
        } catch (\RuntimeException $e) {
            if ($e->getMessage() === 'ALREADY_PAID') {
                return $this->error('ALREADY_PAID', 'This invoice has already been paid.', 409);
            }

            if ($e->getMessage() === 'DISCOUNT_EXCEEDS_SUBTOTAL') {
                return $this->error('DISCOUNT_EXCEEDS_SUBTOTAL', 'The discount cannot exceed the invoice subtotal.', 422);
            }

            throw $e;
        }
    }

    public function history(Request $request): JsonResponse
    {
        $clinicId = (int) app('clinic_id');

        $query = Invoice::where('clinic_id', $clinicId)
            ->where('status', 'paid')
            ->with(['patient', 'items']);

        if ($request->has('date')) {
            $query->whereDate('paid_at', $request->date);
        }

        $invoices = $query->orderByDesc('paid_at')->paginate(20);

        return $this->paginated($invoices->items(), [
            'page' => $invoices->currentPage(),
            'per_page' => $invoices->perPage(),
            'total' => $invoices->total(),
            'last_page' => $invoices->lastPage(),
        ]);
    }
}
