<?php

namespace Tests\Feature;

use App\Models\Clinic;
use App\Models\Diagnosis;
use App\Models\Drug;
use App\Models\Invoice;
use App\Models\Prescription;
use App\Models\QueueItem;
use App\Models\User;
use App\Services\AppointmentService;
use App\Services\BillingService;
use App\Services\PharmacyService;
use App\Services\QueueService;
use Database\Seeders\PermissionSeeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Concurrency;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

class VisitSmokeTest extends TestCase
{
    public function test_mysql_visit_reaches_a_paid_invoice_with_a_receipt(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Run this visit smoke test against a migrated MySQL database.');
        }

        Queue::fake();
        $this->seed(PermissionSeeder::class);
        $clinic = Clinic::create([
            'name' => 'Visit smoke test',
            'slug' => 'visit-smoke-test',
            'clinic_type' => 'klinik_pratama',
            'feature_flags' => ['walk_in' => true],
        ]);
        $user = User::create([
            'clinic_id' => $clinic->id,
            'name' => 'Visit Staff',
            'email' => 'visit@example.test',
            'password' => 'fixture-password',
            'status' => 'active',
        ]);
        $user->assignRole('owner');
        $doctor = $this->createStaff($clinic, 'dokter');
        $pharmacist = $this->createStaff($clinic, 'apoteker');
        $cashier = $this->createStaff($clinic, 'kasir');

        $login = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'fixture-password'])->assertOk();
        $this->withToken($login->json('data.token'));

        $patient = $this->postJson('/api/v1/patients', [
            'name' => 'Visit Patient', 'phone' => '0000', 'nik' => '0000000000000001',
        ])->assertCreated()->json('data.id');
        $visit = $this->postJson('/api/v1/queue/register', [
            'doctor_id' => $doctor->id, 'patient_id' => $patient, 'chief_complaint' => 'Smoke test',
        ])->assertCreated();
        $id = $visit->json('data.id');
        $tracking = $visit->json('data.token');
        $this->getJson("/api/public/queue/{$tracking}")->assertOk()->assertJsonPath('data.status', 'waiting');
        $this->patchJson("/api/v1/queue/{$id}/call")->assertOk();
        $this->signIn($doctor);
        $diagnosis = Diagnosis::create(['code' => 'Z00.0', 'name_id' => 'Pemeriksaan umum', 'name_en' => 'General examination']);
        $record = $this->postJson('/api/v1/rme', [
            'queue_item_id' => $id, 'patient_id' => $patient, 'subjective' => 'Fixture',
            'objective' => 'Fixture', 'assessment' => 'Fixture', 'plan' => 'Fixture',
            'diagnoses' => [['diagnosis_id' => $diagnosis->id, 'type' => 'primary']],
        ])->assertCreated()->json('data.id');
        $this->patchJson("/api/v1/queue/{$id}/complete")->assertOk();
        $this->getJson("/api/public/queue/{$tracking}")->assertGone();

        $drug = Drug::create(['clinic_id' => $clinic->id, 'name' => 'Fixture', 'unit' => 'tablet', 'stock' => 10]);
        $prescription = $this->prescription($clinic->id, $doctor->id, $patient, $record, $drug);
        $this->signIn($pharmacist);
        $this->patchJson("/api/v1/pharmacy/prescriptions/{$prescription->id}/dispense")
            ->assertOk()->assertJsonPath('data.status', 'dispensed');
        $this->signIn($cashier);
        $invoice = $this->postJson("/api/v1/billing/{$id}/pay", ['payment_method' => 'tunai'])
            ->assertOk()->assertJsonPath('data.status', 'paid');
        $path = $invoice->json('data.pdf_path');
        $this->assertIsString($path);
        $this->assertFileExists(storage_path('app/public/'.$path));
        $this->assertContains('drug', array_column($invoice->json('data.items'), 'type'));
        $this->getJson("/api/v1/billing/{$id}")->assertOk()->assertJsonPath('data.id', $invoice->json('data.id'));
        $guestId = QueueItem::withoutClinicScope()->create([
            'clinic_id' => $clinic->id, 'doctor_id' => $doctor->id, 'queue_number' => 'G001',
            'token' => 'guest-fixture', 'queue_date' => now()->toDateString(), 'position' => 0,
            'status' => 'done', 'patient_name' => 'Guest', 'patient_phone' => '0000', 'chief_complaint' => 'Fixture',
        ])->id;
        $this->postJson("/api/v1/billing/{$guestId}/pay", ['payment_method' => 'tunai'])
            ->assertUnprocessable()->assertJsonPath('error.code', 'PATIENT_REQUIRED');
        $this->assertDatabaseMissing('invoices', ['queue_item_id' => $guestId]);

        $clinicId = $clinic->id;
        $doctorId = $doctor->id;
        $register = static function () use ($clinicId, $doctorId, $patient): array {
            app()->instance('clinic_id', $clinicId);
            Queue::fake();
            $item = app(QueueService::class)->registerWalkIn($clinicId, $doctorId, [
                'patient_id' => $patient,
                'patient_name' => 'Concurrent Visitor', 'patient_phone' => '0000', 'chief_complaint' => 'Fixture',
            ]);

            return [$item->queue_number, $item->position, $item->id];
        };
        [$first, $second] = Concurrency::driver('process')->run([$register, $register]);
        $this->assertNotSame($first[0], $second[0]);
        $this->assertNotSame($first[1], $second[1]);

        $cashierId = $cashier->id;
        $payQueueId = $first[2];
        $this->assertRace(static function () use ($clinicId, $cashierId, $payQueueId): void {
            app()->instance('clinic_id', $clinicId);
            $billing = app(BillingService::class);
            $invoice = $billing->getOrCreateInvoice(QueueItem::findOrFail($payQueueId));
            $billing->processPayment($invoice, User::findOrFail($cashierId), 'tunai');
        }, 'ALREADY_PAID');
        $this->assertSame(1, Invoice::withoutClinicScope()->where('queue_item_id', $payQueueId)->where('status', 'paid')->count());

        $this->assertRace(static function () use ($clinicId, $doctorId, $patient): void {
            app()->instance('clinic_id', $clinicId);
            Queue::fake();
            app(AppointmentService::class)->book($clinicId, [
                'doctor_id' => $doctorId, 'patient_id' => $patient, 'scheduled_at' => '2035-01-01T10:00:00+07:00',
            ]);
        }, 'SLOT_NO_LONGER_AVAILABLE');
        $this->assertDatabaseHas('appointments', ['clinic_id' => $clinicId, 'doctor_id' => $doctorId, 'status' => 'confirmed']);
        $this->assertSame(1, DB::table('appointments')->where('clinic_id', $clinicId)->count());

        $pendingId = $this->prescription($clinicId, $doctorId, $patient, $record, $drug)->id;
        $pharmacistId = $pharmacist->id;
        $this->assertRace(static function () use ($clinicId, $pendingId, $pharmacistId): void {
            app()->instance('clinic_id', $clinicId);
            Queue::fake();
            app(PharmacyService::class)->dispense(Prescription::findOrFail($pendingId), User::findOrFail($pharmacistId));
        }, 'ALREADY_DISPENSED');
        $this->assertDatabaseHas('drugs', ['id' => $drug->id, 'stock' => 6]);
        $this->assertSame(1, DB::table('drug_stock_movements')->where('reference', "prescription:{$pendingId}")->count());
    }

    private function createStaff(Clinic $clinic, string $role): User
    {
        $staff = User::create([
            'clinic_id' => $clinic->id, 'name' => $role, 'email' => "{$role}@example.test",
            'password' => 'fixture-password', 'status' => 'active',
        ]);
        $staff->assignRole($role);

        return $staff;
    }

    private function signIn(User $staff): void
    {
        Auth::forgetGuards();
        $this->flushHeaders();
        $login = $this->postJson('/api/v1/auth/login', ['email' => $staff->email, 'password' => 'fixture-password'])->assertOk();
        $this->withToken($login->json('data.token'));
    }

    private function prescription(int $clinicId, int $doctorId, int $patientId, int $recordId, Drug $drug): Prescription
    {
        $prescription = Prescription::create([
            'clinic_id' => $clinicId, 'doctor_id' => $doctorId, 'patient_id' => $patientId,
            'medical_record_id' => $recordId, 'status' => 'pending',
        ]);
        $prescription->items()->create([
            'drug_id' => $drug->id, 'drug_name' => $drug->name, 'quantity' => 2,
            'dosage' => 'Fixture', 'frequency' => 'Fixture', 'duration_days' => 1,
        ]);

        return $prescription;
    }

    private function assertRace(\Closure $operation, string $conflict): void
    {
        $attempt = static function () use ($operation): string {
            try {
                $operation();

                return 'success';
            } catch (RuntimeException $exception) {
                return $exception->getMessage();
            }
        };

        $this->assertEqualsCanonicalizing(['success', $conflict], Concurrency::driver('process')->run([$attempt, $attempt]));
    }
}
