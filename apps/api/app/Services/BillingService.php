<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\QueueItem;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class BillingService
{
    public function __construct(private ClinicCalendar $calendar) {}

    public function getOrCreateInvoice(QueueItem $queueItem): Invoice
    {
        return DB::transaction(function () use ($queueItem): Invoice {
            $queueItem = QueueItem::query()->lockForUpdate()->findOrFail($queueItem->id);
            $existing = $this->findInvoice($queueItem);
            if ($existing instanceof Invoice) {
                return $existing;
            }

            $invoice = Invoice::create([
                'clinic_id' => $queueItem->clinic_id,
                'queue_item_id' => $queueItem->id,
                'patient_id' => $queueItem->patient_id,
                'invoice_number' => 'INV-'.$this->calendar->today($queueItem->clinic_id)->format('Ymd').'-'.Str::ulid(),
                'subtotal' => 0,
                'discount' => 0,
                'total' => 0,
                'status' => 'pending',
            ]);

            // Add consultation fee
            InvoiceItem::create([
                'invoice_id' => $invoice->id,
                'type' => 'consultation',
                'description' => 'Biaya konsultasi',
                'quantity' => 1,
                'unit_price' => 75000,
                'subtotal' => 75000,
            ]);

            // Add drug items from dispensed prescriptions
            $medicalRecord = $queueItem->medicalRecord;
            if ($medicalRecord !== null) {
                $prescriptions = $medicalRecord->prescriptions()
                    ->where('status', 'dispensed')
                    ->with('items')
                    ->get();

                foreach ($prescriptions as $prescription) {
                    foreach ($prescription->items as $item) {
                        InvoiceItem::create([
                            'invoice_id' => $invoice->id,
                            'type' => 'drug',
                            'description' => $item->drug_name,
                            'quantity' => $item->quantity,
                            'unit_price' => 5000,
                            'subtotal' => $item->quantity * 5000,
                        ]);
                    }
                }
            }

            $subtotal = InvoiceItem::where('invoice_id', $invoice->id)->sum('subtotal');
            $invoice->update([
                'subtotal' => $subtotal,
                'total' => $subtotal,
            ]);

            return $invoice->load(['items', 'patient']);
        }, 3);
    }

    public function findInvoice(QueueItem $queueItem): ?Invoice
    {
        return Invoice::where('clinic_id', $queueItem->clinic_id)
            ->where('queue_item_id', $queueItem->id)
            ->with(['items', 'patient'])
            ->orderByRaw("CASE WHEN status = 'paid' THEN 0 ELSE 1 END")
            ->orderBy('id')
            ->first();
    }

    public function processPayment(Invoice $invoice, User $kasir, string $paymentMethod, float $discount = 0): Invoice
    {
        $invoice = DB::transaction(function () use ($invoice, $kasir, $paymentMethod, $discount): Invoice {
            $lockedInvoice = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);
            if ($lockedInvoice->status === 'paid') {
                throw new \RuntimeException('ALREADY_PAID');
            }

            $total = (float) $lockedInvoice->subtotal - $discount;
            if ($total < 0) {
                throw new \RuntimeException('DISCOUNT_EXCEEDS_SUBTOTAL');
            }

            $lockedInvoice->update([
                'cashier_id' => $kasir->id,
                'payment_method' => $paymentMethod,
                'discount' => $discount,
                'total' => $total,
                'status' => 'paid',
                'paid_at' => now(),
            ]);

            return $lockedInvoice;
        }, 3);

        $invoice->load(['items', 'patient', 'clinic']);

        // Generate PDF kwitansi
        $this->generateKwitansi($invoice);

        return $invoice->fresh(['items', 'patient']);
    }

    private function generateKwitansi(Invoice $invoice): void
    {
        try {
            $pdf = Pdf::loadView('pdf.kwitansi', ['invoice' => $invoice]);
            $path = storage_path('app/public/kwitansi/'.$invoice->invoice_number.'.pdf');

            if (! is_dir(dirname($path))) {
                mkdir(dirname($path), 0755, true);
            }

            $pdf->save($path);

            $invoice->update(['pdf_path' => 'kwitansi/'.$invoice->invoice_number.'.pdf']);
        } catch (\Exception $e) {
            // PDF generation failure should not block payment
            Log::error('Kwitansi PDF generation failed: '.$e->getMessage());
        }
    }
}
