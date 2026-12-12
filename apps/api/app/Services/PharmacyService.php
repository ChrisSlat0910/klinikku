<?php

namespace App\Services;

use App\Events\PrescriptionReady;
use App\Models\Drug;
use App\Models\DrugStockMovement;
use App\Models\Prescription;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class PharmacyService
{
    public function dispense(Prescription $prescription, User $apoteker): Prescription
    {
        $prescription = DB::transaction(function () use ($prescription, $apoteker): Prescription {
            $lockedPrescription = Prescription::query()->lockForUpdate()->findOrFail($prescription->id);

            if ($lockedPrescription->status === 'dispensed') {
                throw new \RuntimeException('ALREADY_DISPENSED');
            }

            $this->deductPrescriptionStock($lockedPrescription, $apoteker);
            $lockedPrescription->update([
                'status' => 'dispensed',
                'dispensed_by' => $apoteker->id,
                'dispensed_at' => now(),
            ]);

            return $lockedPrescription;
        }, 3);

        broadcast(new PrescriptionReady(
            $prescription->clinic_id,
            $prescription->id,
            $prescription->patient !== null ? $prescription->patient->name : 'Pasien',
            '-'
        ));

        return $prescription->fresh(['items', 'patient', 'doctor']);
    }

    private function deductPrescriptionStock(Prescription $prescription, User $apoteker): void
    {
        foreach ($prescription->items()->orderBy('drug_id')->orderBy('id')->get() as $item) {
            if ($item->drug_id !== null) {
                $drug = Drug::query()->lockForUpdate()->find($item->drug_id);
                if ($drug instanceof Drug) {
                    if ($drug->stock < $item->quantity) {
                        throw new \RuntimeException("INSUFFICIENT_STOCK:{$drug->name}");
                    }

                    $stockBefore = $drug->stock;
                    $drug->decrement('stock', $item->quantity);

                    DrugStockMovement::create([
                        'drug_id' => $drug->id,
                        'user_id' => $apoteker->id,
                        'type' => 'out',
                        'quantity' => $item->quantity,
                        'stock_before' => $stockBefore,
                        'stock_after' => $drug->stock,
                        'reference' => "prescription:{$prescription->id}",
                    ]);
                }
            }
        }
    }

    public function adjustStock(Drug $drug, User $user, string $type, int $quantity, ?string $notes): Drug
    {
        return DB::transaction(function () use ($drug, $user, $type, $quantity, $notes): Drug {
            $lockedDrug = Drug::query()->lockForUpdate()->findOrFail($drug->id);
            $stockBefore = $lockedDrug->stock;

            if ($type === 'in') {
                $lockedDrug->increment('stock', $quantity);
            } elseif ($type === 'out') {
                if ($stockBefore < $quantity) {
                    throw new \RuntimeException('INSUFFICIENT_STOCK');
                }
                $lockedDrug->decrement('stock', $quantity);
            } else {
                $lockedDrug->update(['stock' => $quantity]);
            }

            DrugStockMovement::create([
                'drug_id' => $lockedDrug->id,
                'user_id' => $user->id,
                'type' => $type,
                'quantity' => $quantity,
                'stock_before' => $stockBefore,
                'stock_after' => $lockedDrug->stock,
                'notes' => $notes,
            ]);

            return $lockedDrug->fresh();
        }, 3);
    }
}
