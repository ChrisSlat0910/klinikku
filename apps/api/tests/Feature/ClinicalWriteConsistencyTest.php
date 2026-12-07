<?php

namespace Tests\Feature;

use App\Http\Requests\Queue\RegisterQueueRequest;
use App\Jobs\SendWaNotification;
use App\Models\Drug;
use App\Models\DrugStockMovement;
use App\Models\Invoice;
use App\Models\LabOrder;
use App\Models\LabResult;
use App\Models\PatientAccount;
use App\Models\Prescription;
use App\Models\QueueItem;
use App\Models\User;
use App\Services\AppointmentService;
use App\Services\BillingService;
use App\Services\GoogleIdentity;
use App\Services\LabService;
use App\Services\NotificationService;
use App\Services\PermissionService;
use App\Services\PharmacyService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Validator;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ClinicalWriteConsistencyTest extends TestCase
{
    public function test_doctor_can_create_a_prescription_using_only_stock_from_the_current_clinic(): void
    {
        DB::table('clinics')->insert(['id' => 2, 'name' => 'Second Clinic', 'slug' => 'second', 'clinic_type' => 'klinik_pratama']);
        $localDrug = Drug::create(['clinic_id' => 1, 'name' => 'Local drug', 'unit' => 'tablet', 'stock' => 10]);
        $foreignDrug = Drug::create(['clinic_id' => 2, 'name' => 'Foreign drug', 'unit' => 'tablet', 'stock' => 10]);
        $this->staff->refresh();
        Sanctum::actingAs($this->staff);
        $this->mock(PermissionService::class)->shouldReceive('userCan')
            ->with($this->staff, 'prescription.create')->andReturn(true);
        $item = ['quantity' => 2, 'dosage' => 'Fixture', 'frequency' => 'Fixture', 'duration_days' => 1];

        $this->getJson('/api/v1/rme/prescription-drugs?search=drug')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $localDrug->id);
        $this->postJson('/api/v1/rme/1/prescriptions', ['items' => [$item + ['drug_id' => $foreignDrug->id]]])
            ->assertUnprocessable();
        $this->assertDatabaseCount('prescriptions', 0);
        $this->postJson('/api/v1/rme/1/prescriptions', ['items' => [$item + ['drug_id' => $localDrug->id]]])
            ->assertCreated()->assertJsonPath('data.items.0.drug_name', 'Local drug');
        $this->assertDatabaseHas('prescriptions', ['medical_record_id' => 1, 'patient_id' => 1, 'status' => 'pending']);
        $this->assertDatabaseHas('drugs', ['id' => $localDrug->id, 'stock' => 10]);
    }

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();

        // These workflows do not use the MySQL-specific diagnosis search tables.
        $tables = ['clinics', 'patients', 'users', 'queue_items', 'medical_records',
            'prescriptions', 'prescription_items', 'lab_orders', 'lab_results',
            'drugs', 'drug_stock_movements', 'invoices', 'invoice_items', 'appointments', 'patient_accounts',
            'patient_consents', 'wa_notifications', 'staff_schedules'];
        foreach (glob(database_path('migrations/*.php')) as $file) {
            if (str_ends_with($file, '_create_permission_tables.php')
                || str_ends_with($file, '_add_granted_to_model_has_permissions_table.php')
                || str_ends_with($file, '_add_clinic_to_roles_table.php')
                || str_ends_with($file, '_add_event_key_to_wa_notifications_table.php')
                || str_ends_with($file, '_add_timezone_to_clinics_table.php')
                || str_ends_with($file, '_create_patient_account_claims_table.php')
                || str_ends_with($file, '_add_google_subject_to_patient_accounts_table.php')
                || str_ends_with($file, '_create_personal_access_tokens_table.php')) {
                (require $file)->up();
            }
            foreach ($tables as $table) {
                if (str_ends_with($file, "_create_{$table}_table.php")) {
                    (require $file)->up();
                }
            }
        }

        DB::table('clinics')->insert(['id' => 1, 'name' => 'Demo Clinic', 'slug' => 'demo', 'clinic_type' => 'klinik_pratama']);
        app()->instance('clinic_id', 1);
        $this->staff = User::forceCreate(['clinic_id' => 1, 'name' => 'Staff', 'email' => 'staff@example.test', 'password' => 'fixture']);
        DB::table('patients')->insert(['id' => 1, 'clinic_id' => 1, 'name' => 'Demo Patient', 'phone' => '0000']);
        DB::table('queue_items')->insert([
            'id' => 1, 'clinic_id' => 1, 'patient_id' => 1, 'doctor_id' => $this->staff->id,
            'queue_number' => 'A01', 'token' => 'fixture', 'queue_date' => '2026-01-01', 'position' => 1,
            'patient_name' => 'Demo Patient', 'patient_phone' => '0000', 'chief_complaint' => 'fixture',
        ]);
        DB::table('medical_records')->insert([
            'id' => 1, 'clinic_id' => 1, 'queue_item_id' => 1, 'patient_id' => 1, 'doctor_id' => $this->staff->id,
            'subjective' => 'fixture', 'objective' => 'fixture', 'assessment' => 'fixture', 'plan' => 'fixture',
        ]);
    }

    public function test_whatsapp_recovers_after_a_provider_error_and_deduplicates_each_business_event(): void
    {
        Queue::fake();
        Http::preventStrayRequests();
        Http::fake(['https://wa.example.test/send' => Http::sequence()->pushStatus(503)->push(['status' => true])]);
        config(['services.fonnte.token' => 'fixture', 'services.fonnte.url' => 'https://wa.example.test']);

        $service = app(NotificationService::class);
        $service->sendWa(1, '0000', 'appointment_confirmed', 'Fixture message', '100');
        $service->sendWa(1, '0000', 'appointment_confirmed', 'Fixture message', '100');
        $service->sendWa(1, '0000', 'appointment_confirmed', 'Fixture message', '101');
        $this->assertDatabaseCount('wa_notifications', 2);
        Http::assertNothingSent();
        Queue::assertPushed(SendWaNotification::class);

        $job = new SendWaNotification((int) DB::table('wa_notifications')->min('id'));
        try {
            $job->handle();
            $this->fail('Expected the first delivery to fail.');
        } catch (RuntimeException $exception) {
            $this->assertSame('WhatsApp provider rejected delivery.', $exception->getMessage());
        }

        $job->handle();
        $job->handle();
        Http::assertSentCount(2);
        $this->assertDatabaseHas('wa_notifications', ['id' => $job->notificationId, 'status' => 'sent', 'attempts' => 2]);

        $pendingId = DB::table('wa_notifications')->where('status', 'pending')->value('id');
        DB::table('wa_notifications')->where('id', $pendingId)->update(['updated_at' => now()->subMinutes(6)]);
        Queue::fake();
        $this->artisan('notifications:recover-pending')->assertSuccessful();
        Queue::assertPushed(SendWaNotification::class, fn (SendWaNotification $notification) => $notification->notificationId === $pendingId);
    }

    public function test_custom_role_permissions_apply_only_in_the_owning_clinic(): void
    {
        DB::table('clinics')->insert(['id' => 2, 'name' => 'Second Clinic', 'slug' => 'second', 'clinic_type' => 'klinik_pratama']);
        $foreignStaff = User::forceCreate(['clinic_id' => 2, 'name' => 'Second Staff', 'email' => 'second@example.test', 'password' => 'fixture']);
        Permission::create(['name' => 'report.view', 'guard_name' => 'web']);
        $role = Role::create(['name' => 'Custom Reports', 'guard_name' => 'web', 'clinic_id' => 1]);
        $role->givePermissionTo('report.view');
        $this->staff->assignRole($role);
        $foreignStaff->assignRole($role);

        $permissions = app(PermissionService::class);
        $this->assertTrue($permissions->userCan($this->staff, 'report.view'));
        $this->assertFalse($permissions->userCan($foreignStaff, 'report.view'));
    }

    public function test_insufficient_stock_rolls_back_and_the_prescription_can_be_retried_once(): void
    {
        $prescription = Prescription::create([
            'clinic_id' => 1, 'medical_record_id' => 1, 'patient_id' => 1, 'doctor_id' => $this->staff->id, 'status' => 'pending',
        ]);
        foreach ([10, 1] as $index => $stock) {
            $drug = Drug::create(['clinic_id' => 1, 'name' => 'Fixture '.$index, 'unit' => 'tablet', 'stock' => $stock]);
            $prescription->items()->create([
                'drug_id' => $drug->id, 'drug_name' => $drug->name, 'quantity' => 2,
                'dosage' => 'fixture', 'frequency' => 'fixture', 'duration_days' => 1,
            ]);
        }

        try {
            app(PharmacyService::class)->dispense($prescription, $this->staff);
            $this->fail('Expected insufficient stock.');
        } catch (RuntimeException $exception) {
            $this->assertSame('INSUFFICIENT_STOCK:Fixture 1', $exception->getMessage());
        }

        $this->assertDatabaseHas('drugs', ['name' => 'Fixture 0', 'stock' => 10]);
        $this->assertDatabaseCount('drug_stock_movements', 0);
        $this->assertDatabaseHas('prescriptions', ['id' => $prescription->id, 'status' => 'pending']);

        Drug::where('name', 'Fixture 1')->update(['stock' => 5]);
        app(PharmacyService::class)->dispense($prescription, $this->staff);

        try {
            app(PharmacyService::class)->dispense($prescription, $this->staff);
            $this->fail('Expected repeated dispensing to be rejected.');
        } catch (RuntimeException $exception) {
            $this->assertSame('ALREADY_DISPENSED', $exception->getMessage());
        }

        $this->assertDatabaseHas('drugs', ['name' => 'Fixture 0', 'stock' => 8]);
        $this->assertDatabaseHas('drugs', ['name' => 'Fixture 1', 'stock' => 3]);
        $this->assertDatabaseCount('drug_stock_movements', 2);
        $this->assertDatabaseHas('prescriptions', ['id' => $prescription->id, 'status' => 'dispensed']);
    }

    public function test_queue_registration_requires_doctor_and_patient_from_the_current_clinic(): void
    {
        DB::table('clinics')->insert(['id' => 2, 'name' => 'Second Clinic', 'slug' => 'second', 'clinic_type' => 'klinik_pratama']);
        $doctor = User::forceCreate(['clinic_id' => 2, 'name' => 'Second Doctor', 'email' => 'doctor@example.test', 'password' => 'fixture']);
        DB::table('patients')->insert(['id' => 2, 'clinic_id' => 2, 'name' => 'Second Patient', 'phone' => '0000']);

        $rules = (new RegisterQueueRequest)->rules();
        $local = Validator::make(['doctor_id' => $this->staff->id, 'patient_id' => 1], $rules);
        $foreign = Validator::make(['doctor_id' => $doctor->id, 'patient_id' => 2], $rules);

        $this->assertFalse($local->errors()->has('doctor_id'));
        $this->assertFalse($local->errors()->has('patient_id'));
        $this->assertTrue($foreign->errors()->has('doctor_id'));
        $this->assertTrue($foreign->errors()->has('patient_id'));
    }

    public function test_stock_adjustment_rolls_back_when_the_movement_cannot_be_recorded(): void
    {
        $drug = Drug::create(['clinic_id' => 1, 'name' => 'Fixture', 'unit' => 'tablet', 'stock' => 10]);
        DrugStockMovement::creating(static function (): never {
            throw new RuntimeException('Movement storage failed.');
        });

        try {
            app(PharmacyService::class)->adjustStock($drug, $this->staff, 'out', 2, null);
            $this->fail('Expected movement storage to fail.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Movement storage failed.', $exception->getMessage());
        }

        $this->assertDatabaseHas('drugs', ['id' => $drug->id, 'stock' => 10]);
        $this->assertDatabaseCount('drug_stock_movements', 0);
    }

    public function test_reading_a_missing_invoice_does_not_create_a_bill(): void
    {
        $this->staff->refresh();
        Sanctum::actingAs($this->staff);
        $this->mock(PermissionService::class)
            ->shouldReceive('userCan')->once()->with($this->staff, 'billing.view')->andReturn(true);

        $this->getJson('/api/v1/billing/1')->assertNotFound();
        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_patient_directory_can_register_and_find_patients_in_its_own_clinic(): void
    {
        DB::table('clinics')->insert(['id' => 2, 'name' => 'Second Clinic', 'slug' => 'second', 'clinic_type' => 'klinik_pratama']);
        DB::table('patients')->insert(['id' => 2, 'clinic_id' => 2, 'name' => 'Second Patient', 'phone' => '0000']);
        $this->staff->refresh();
        Sanctum::actingAs($this->staff);
        $this->mock(PermissionService::class)
            ->shouldReceive('userCan')->with($this->staff, 'queue.register')->andReturn(true);

        $patient = ['name' => 'New Patient', 'phone' => '0000', 'nik' => '0000000000000001'];
        $this->getJson('/api/v1/patients/2')->assertNotFound();
        $this->postJson('/api/v1/patients', $patient)->assertCreated()->assertJsonPath('data.name', 'New Patient');
        $this->postJson('/api/v1/patients', $patient)->assertConflict();
        $this->getJson('/api/v1/patients/lookup?nik='.$patient['nik'])->assertOk()->assertJsonPath('data.name', 'New Patient');
        $this->getJson('/api/v1/patients')->assertOk()->assertJsonPath('meta.total', 2);
    }

    public function test_appointment_rejects_overlaps_and_allows_adjacent_bookings(): void
    {
        Queue::fake();
        $this->mock(NotificationService::class)->shouldReceive('sendWa')->twice()->andReturn(true);
        $service = app(AppointmentService::class);
        $slot = ['doctor_id' => $this->staff->id, 'patient_id' => 1, 'duration_minutes' => 30];
        $service->book(1, $slot + ['scheduled_at' => '2030-01-01T10:00:00+07:00']);

        try {
            $service->book(1, $slot + ['scheduled_at' => '2030-01-01T03:15:00Z']);
            $this->fail('Expected overlapping booking to be rejected.');
        } catch (RuntimeException $exception) {
            $this->assertSame('SLOT_NO_LONGER_AVAILABLE', $exception->getMessage());
        }

        $service->book(1, $slot + ['scheduled_at' => '2030-01-01T03:30:00Z']);
        $this->assertDatabaseCount('appointments', 2);
    }

    public function test_appointment_slots_use_the_clinic_timezone_and_doctor_shift(): void
    {
        DB::table('clinics')->where('id', 1)->update(['timezone' => 'Asia/Makassar']);
        DB::table('staff_schedules')->insert([
            'clinic_id' => 1, 'user_id' => $this->staff->id, 'day_of_week' => 'tue',
            'start_time' => '10:00:00', 'end_time' => '10:30:00',
        ]);
        $service = app(AppointmentService::class);
        $slots = $service->getAvailableSlots(1, $this->staff->id, '2030-01-01');

        $this->assertSame(['10:00', '10:15'], array_column($slots, 'time'));
        $this->assertSame('2030-01-01T02:00:00.000000Z', $slots[0]['datetime']);
        $this->assertSame([], $service->getAvailableSlots(1, $this->staff->id, '2030-01-02'));
    }

    public function test_public_registration_does_not_link_an_existing_patient_record(): void
    {
        DB::table('patients')->where('id', 1)->update(['nik' => '0000000000000001']);

        $this->postJson('/api/v1/auth/patient/register', [
            'clinic_id' => 1, 'nik' => '0000000000000001', 'name' => 'Demo Patient', 'phone' => '0000',
            'email' => 'patient@example.test', 'password' => 'fixture-password',
        ])->assertConflict()->assertJsonPath('error.code', 'ACCOUNT_LINK_REQUIRED');

        $this->assertDatabaseCount('patient_accounts', 0);
    }

    public function test_only_the_patient_account_can_grant_and_revoke_its_consent(): void
    {
        DB::table('clinics')->insert(['id' => 2, 'name' => 'Second Clinic', 'slug' => 'second', 'clinic_type' => 'klinik_pratama']);
        $request = ['clinic_id' => 2, 'granted' => true];
        Sanctum::actingAs($this->staff);
        $this->patchJson('/api/v1/patients/1/consent', $request)->assertForbidden();

        $account = PatientAccount::create(['patient_id' => 1, 'email' => 'patient@example.test', 'password' => 'fixture']);
        Sanctum::actingAs($account);
        $this->patchJson('/api/v1/patients/2/consent', $request)->assertForbidden();
        $this->patchJson('/api/v1/patients/1/consent', $request)->assertOk()->assertJsonPath('data.consent.granted', true);
        $this->patchJson('/api/v1/patients/1/consent', ['clinic_id' => 2, 'granted' => false])
            ->assertOk()->assertJsonPath('data.consent.granted', false);
        $this->assertDatabaseCount('patient_consents', 1);
    }

    public function test_staff_verified_claim_expires_and_cannot_be_reused(): void
    {
        DB::table('patients')->where('id', 1)->update(['nik' => '0000000000000001']);
        $this->staff->refresh();
        Sanctum::actingAs($this->staff);
        $this->mock(PermissionService::class)->shouldReceive('userCan')
            ->with($this->staff, 'queue.register')->andReturn(true);

        $this->postJson('/api/v1/patients/1/account-claims')->assertUnprocessable();
        $expired = $this->postJson('/api/v1/patients/1/account-claims', ['identity_verified' => true])
            ->assertCreated()->json('data.claim_token');
        $this->travel(16)->minutes();
        $details = ['email' => 'claim@example.test', 'password' => 'fixture-password'];
        $this->postJson('/api/v1/auth/patient/claim', $details + ['claim_token' => $expired])
            ->assertUnprocessable()->assertJsonPath('error.code', 'INVALID_CLAIM');

        $token = $this->postJson('/api/v1/patients/1/account-claims', ['identity_verified' => true])
            ->assertCreated()->json('data.claim_token');
        $this->assertDatabaseHas('patient_account_claims', ['patient_id' => 1, 'token_hash' => hash('sha256', $token)]);
        $this->postJson('/api/v1/auth/patient/claim', $details + ['claim_token' => $token])
            ->assertCreated()->assertJsonPath('data.patient_id', 1);
        $this->postJson('/api/v1/auth/patient/claim', $details + ['claim_token' => $token])
            ->assertUnprocessable()->assertJsonPath('error.code', 'INVALID_CLAIM');
        $this->assertDatabaseCount('patient_accounts', 1);
    }

    public function test_google_sign_in_requires_a_verified_subject_linked_by_the_patient(): void
    {
        $account = PatientAccount::create(['patient_id' => 1, 'email' => 'patient@example.test', 'password' => 'fixture-password']);
        $google = $this->mock(GoogleIdentity::class);
        $google->shouldReceive('configured')->andReturn(true);
        $google->shouldReceive('subject')->with('verified-token')->andReturn('google-subject');
        $token = ['id_token' => 'verified-token'];
        $this->postJson('/api/v1/auth/patient/google', $token + ['clinic_id' => 1])->assertUnauthorized();
        Sanctum::actingAs($account);
        $this->postJson('/api/v1/auth/patient/google/link', $token + ['password' => 'wrong'])->assertUnauthorized();
        $this->postJson('/api/v1/auth/patient/google/link', $token + ['password' => 'fixture-password'])->assertOk();
        Auth::forgetGuards();
        $this->postJson('/api/v1/auth/patient/google', $token + ['clinic_id' => 2])->assertUnauthorized();
        $this->postJson('/api/v1/auth/patient/google', $token + ['clinic_id' => 1])
            ->assertOk()->assertJsonPath('data.patient.id', 1);
    }

    public function test_online_queue_uses_the_authenticated_patient_instead_of_overlapping_staff_ids(): void
    {
        DB::table('clinics')->where('id', 1)->update(['feature_flags' => json_encode(['online_queue' => true])]);
        $patient = PatientAccount::create(['patient_id' => 1, 'email' => 'patient@example.test', 'password' => 'fixture']);
        $input = ['doctor_id' => $this->staff->id, 'chief_complaint' => 'Fixture'];
        Queue::fake();

        Sanctum::actingAs($this->staff);
        $this->postJson('/api/v1/queue/online', $input)->assertForbidden();

        Sanctum::actingAs($patient);
        $this->postJson('/api/v1/queue/online', $input)->assertCreated()->assertJsonPath('data.patient_id', 1);
    }

    public function test_paid_invoice_is_reused_and_cannot_be_paid_again_from_stale_state(): void
    {
        $billing = app(BillingService::class);
        $queue = QueueItem::findOrFail(1);
        $invoice = $billing->getOrCreateInvoice($queue);
        Invoice::whereKey($invoice->id)->update(['status' => 'paid']);

        $this->assertSame($invoice->id, $billing->getOrCreateInvoice($queue)->id);
        try {
            $billing->processPayment($invoice, $this->staff, 'cash');
            $this->fail('Expected repeat payment to be rejected.');
        } catch (RuntimeException $exception) {
            $this->assertSame('ALREADY_PAID', $exception->getMessage());
        }

        $this->assertDatabaseCount('invoices', 1);
    }

    public function test_lab_order_stays_pending_when_storing_the_result_fails(): void
    {
        $order = LabOrder::create([
            'clinic_id' => 1, 'medical_record_id' => 1, 'patient_id' => 1, 'doctor_id' => $this->staff->id,
            'tests_requested' => ['fixture'], 'status' => 'pending',
        ]);
        LabResult::creating(static function (): never {
            throw new RuntimeException('Result storage failed.');
        });

        try {
            app(LabService::class)->submitResult($order, $this->staff, ['results' => ['fixture' => 'value']]);
            $this->fail('Expected result storage to fail.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Result storage failed.', $exception->getMessage());
        }

        $this->assertDatabaseHas('lab_orders', ['id' => $order->id, 'status' => 'pending']);
        $this->assertDatabaseCount('lab_results', 0);
    }

    public function test_lab_accepts_only_one_result_per_order(): void
    {
        $order = LabOrder::create([
            'clinic_id' => 1, 'medical_record_id' => 1, 'patient_id' => 1, 'doctor_id' => $this->staff->id,
            'tests_requested' => ['fixture'], 'status' => 'pending',
        ]);
        $this->mock(NotificationService::class)->shouldReceive('sendWa')->once()->andReturn(true);
        $service = app(LabService::class);
        $data = ['results' => ['fixture' => 'value']];

        $service->submitResult($order, $this->staff, $data);

        try {
            $service->submitResult($order, $this->staff, $data);
            $this->fail('Expected repeated submission to be rejected.');
        } catch (RuntimeException $exception) {
            $this->assertSame('LAB_RESULT_ALREADY_SUBMITTED', $exception->getMessage());
        }

        $this->assertDatabaseHas('lab_orders', ['id' => $order->id, 'status' => 'completed']);
        $this->assertDatabaseCount('lab_results', 1);
    }
}
