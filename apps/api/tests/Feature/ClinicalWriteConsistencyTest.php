<?php

namespace Tests\Feature;

use App\Http\Requests\Queue\RegisterQueueRequest;
use App\Jobs\SendWaNotification;
use App\Models\Clinic;
use App\Models\Drug;
use App\Models\DrugStockMovement;
use App\Models\Invoice;
use App\Models\LabOrder;
use App\Models\LabResult;
use App\Models\PatientAccount;
use App\Models\PlatformOperator;
use App\Models\Prescription;
use App\Models\QueueItem;
use App\Models\User;
use App\Services\AppointmentService;
use App\Services\BillingService;
use App\Services\ClinicRoles;
use App\Services\GoogleIdentity;
use App\Services\LabService;
use App\Services\NotificationService;
use App\Services\PermissionService;
use App\Services\PharmacyService;
use Database\Seeders\PermissionSeeder;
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
    public function test_legacy_cashier_moves_to_front_desk_without_medical_records_access(): void
    {
        (require database_path('migrations/2026_12_09_000001_add_front_desk_role.php'))->up();
        $this->seed(PermissionSeeder::class);
        $clinic = Clinic::create([
            'name' => 'Klinik uji',
            'slug' => 'klinik-uji-front-desk',
            'clinic_type' => 'klinik_pratama',
            'feature_flags' => ['walk_in' => true, 'queue_appointment' => true],
        ]);
        $account = User::create([
            'clinic_id' => $clinic->id,
            'name' => 'Staf Uji',
            'email' => 'front-desk@example.test',
            'password' => 'test-password',
            'status' => 'active',
        ]);

        $account->assignRole(Role::create(['name' => 'kasir', 'guard_name' => 'web']));
        (require database_path('migrations/2026_12_09_000002_merge_cashier_into_front_desk.php'))->up();
        $this->assertFalse(ClinicRoles::visibleTo($clinic->id)->where('name', 'kasir')->exists());

        $login = $this->postJson('/api/v1/auth/login', ['email' => $account->email, 'password' => 'test-password'])->assertOk();
        $this->assertSame(['front_desk'], $login->json('data.user.roles'));
        $this->assertContains('billing.process', $login->json('data.user.permissions'));
        $this->withToken($login->json('data.token'));

        $this->getJson('/api/v1/patients')->assertOk();
        $this->getJson('/api/v1/appointments')->assertOk();
        $this->getJson('/api/v1/billing/pending')->assertOk();
        $this->getJson('/api/v1/rme/patient/1')->assertForbidden();
    }

    public function test_prescription_search_filters_before_pagination_and_doctors_only_see_their_own(): void
    {
        $this->seed(PermissionSeeder::class);
        $this->staff->assignRole('dokter');
        $other = User::forceCreate(['clinic_id' => 1, 'name' => 'Dokter Lain', 'email' => 'other@example.test', 'password' => 'fixture', 'status' => 'active']);
        $other->assignRole('apoteker');
        $data = ['clinic_id' => 1, 'medical_record_id' => 1, 'patient_id' => 1];
        $mine = Prescription::create($data + ['doctor_id' => $this->staff->id, 'status' => 'pending']);
        $elsewhere = Prescription::create($data + ['doctor_id' => $other->id, 'status' => 'dispensed', 'dispensed_at' => '2026-12-08 17:30:00']);
        $drug = Drug::create(['clinic_id' => 1, 'name' => 'Obat Uji', 'unit' => 'tablet', 'stock' => 10]);
        $elsewhere->items()->create(['drug_id' => $drug->id, 'drug_name' => $drug->name, 'quantity' => 2, 'dosage' => 'Uji', 'frequency' => 'Uji', 'duration_days' => 1]);
        for ($index = 0; $index < 20; $index++) {
            Prescription::create($data + ['doctor_id' => $other->id, 'status' => 'dispensed', 'dispensed_at' => '2026-12-08 18:30:00']);
        }

        Sanctum::actingAs($this->staff);
        $this->getJson('/api/v1/pharmacy/prescriptions?status=all')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $mine->id);
        $this->getJson('/api/v1/pharmacy/prescriptions?status=all&drug=Obat')->assertOk()->assertJsonCount(0, 'data');

        Sanctum::actingAs($other);
        $this->getJson('/api/v1/pharmacy/prescriptions?status=dispensed&date_field=dispensed_at')
            ->assertOk()->assertJsonPath('meta.total', 21)->assertJsonPath('meta.last_page', 2);
        $this->getJson('/api/v1/pharmacy/prescriptions?status=dispensed&drug=Obat&search=Demo&date_field=dispensed_at&date_from=2026-12-09&date_to=2026-12-09')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $elsewhere->id);
    }

    public function test_platform_onboarding_provisions_one_clinic_and_a_single_use_owner_invite(): void
    {
        $ownerRole = Role::create(['name' => 'owner', 'guard_name' => 'web']);
        $admin = PlatformOperator::create(['name' => 'Fixture Admin', 'email' => 'onboard@example.test', 'password' => 'fixture-password', 'role' => 'admin']);
        $cs = PlatformOperator::create(['name' => 'Fixture CS', 'email' => 'directory@example.test', 'password' => 'fixture-password', 'role' => 'cs']);
        $data = ['name' => 'Klinik Uji Aktivasi', 'slug' => 'klinik-uji-aktivasi', 'clinic_type' => 'klinik_pratama',
            'timezone' => 'Asia/Makassar', 'owner_name' => 'Owner Fixture', 'owner_email' => 'new-owner@example.test'];
        Sanctum::actingAs($cs, ['platform-support']);
        $this->postJson('/api/v1/platform/onboarding', $data)->assertForbidden();
        Sanctum::actingAs($admin, ['platform-support']);
        $id = $this->postJson('/api/v1/platform/onboarding', $data)->assertCreated()->json('data.id');
        $url = "/api/v1/platform/onboarding/{$id}";
        $this->patchJson($url, ['action' => 'activate', 'reason' => 'Belum verifikasi'])->assertConflict();
        $this->patchJson($url, ['action' => 'verify', 'reason' => 'Kontak pemilik terverifikasi'])->assertOk();
        $activated = $this->patchJson($url, ['action' => 'activate', 'reason' => 'Data lengkap'])->assertOk();
        $clinic = $activated->json('data.clinic_id');
        $invite = $activated->json('data.invite_code');
        $this->patchJson($url, ['action' => 'activate', 'reason' => 'Percobaan ulang'])->assertConflict();
        $this->assertDatabaseHas('clinics', ['id' => $clinic, 'slug' => $data['slug'], 'is_active' => true]);
        $this->assertDatabaseHas('users', ['clinic_id' => $clinic, 'email' => $data['owner_email'], 'status' => 'inactive']);
        $this->postJson('/api/v1/platform/clinic-owner/activate', ['code' => $invite, 'password' => 'fixture-owner-password'])->assertOk();
        $this->postJson('/api/v1/platform/clinic-owner/activate', ['code' => $invite, 'password' => 'fixture-owner-password'])->assertUnprocessable();
        $this->assertTrue(User::where('email', $data['owner_email'])->firstOrFail()->hasRole($ownerRole));
        Sanctum::actingAs($cs, ['platform-support']);
        $this->getJson("/api/v1/platform/clinics?q={$data['slug']}")->assertOk()->assertJsonPath('data.0.id', $clinic)
            ->assertJsonMissingPath('data.0.wa_token')->assertJsonMissingPath('data.0.owner_email');
    }

    public function test_platform_operating_controls_enforce_roles_and_keep_an_audit_trail(): void
    {
        $owner = PlatformOperator::create(['name' => 'Fixture Owner', 'email' => 'operating@example.test', 'password' => 'fixture-password', 'role' => 'owner']);
        $engineering = PlatformOperator::create(['name' => 'Fixture Engineering', 'email' => 'engineering@example.test', 'password' => 'fixture-password', 'role' => 'engineering']);
        $invoice = ['clinic_id' => 1, 'plan' => 'Klinik', 'period' => '2026-12', 'amount' => 399000, 'due_on' => '2026-12-31'];
        Sanctum::actingAs($engineering, ['platform-support']);
        $this->postJson('/api/v1/platform/subscriptions', $invoice)->assertForbidden();
        $incident = $this->postJson('/api/v1/platform/incidents', ['title' => 'Notifikasi tertunda', 'description' => 'Antrean notifikasi perlu diperiksa', 'severity' => 'major', 'clinic_id' => 1])->assertCreated()->json('data.id');
        $this->patchJson("/api/v1/platform/incidents/{$incident}", ['status' => 'resolved', 'reason' => 'Worker sehat'])->assertOk();
        Sanctum::actingAs($owner, ['platform-support']);
        $id = $this->postJson('/api/v1/platform/subscriptions', $invoice)->assertCreated()->json('data.id');
        $this->postJson('/api/v1/platform/subscriptions', $invoice)->assertConflict();
        $this->patchJson("/api/v1/platform/subscriptions/{$id}", ['reference' => 'BANK-FIXTURE-01'])->assertOk()->assertJsonPath('data.status', 'paid');
        $this->patchJson("/api/v1/platform/subscriptions/{$id}", ['reference' => 'BANK-FIXTURE-02'])->assertConflict();
        $this->patchJson("/api/v1/platform/operators/{$owner->id}", ['is_active' => false, 'reason' => 'Self'])->assertForbidden();
        $engineering->createToken('fixture', ['platform-support']);
        $this->patchJson("/api/v1/platform/operators/{$engineering->id}", ['is_active' => false, 'reason' => 'Akses berakhir'])->assertOk();
        $this->assertSame(0, $engineering->tokens()->count());
        $this->patchJson('/api/v1/platform/configuration', ['onboarding_enabled' => false, 'reason' => 'Jeda penerimaan'])->assertOk();
        $this->getJson('/api/v1/platform/audit')->assertOk()->assertJsonFragment(['event' => 'subscription.payment_recorded']);
        Sanctum::actingAs($engineering->refresh(), ['platform-support']);
        $this->getJson('/api/v1/platform/incidents')->assertForbidden();
    }

    public function test_support_tickets_are_private_to_the_reporter_and_internal_replies_stay_private(): void
    {
        Sanctum::actingAs($this->staff);
        $ticket = $this->postJson('/api/v1/support/tickets', ['title' => 'Tautan antrean', 'message' => 'Perlu bantuan'])
            ->assertCreated()->json('data.id');
        $this->getJson('/api/v1/platform/tickets')->assertForbidden();
        $other = User::forceCreate(['clinic_id' => 1, 'name' => 'Other', 'email' => 'other@example.test', 'password' => 'fixture', 'status' => 'active']);
        Sanctum::actingAs($other);
        $this->getJson("/api/v1/support/tickets/{$ticket}")->assertNotFound();

        $operator = PlatformOperator::create(['name' => 'Fixture CS', 'email' => 'cs@example.test', 'password' => 'fixture-password', 'role' => 'cs']);
        Sanctum::actingAs($operator, ['platform-support']);
        $this->getJson('/api/v1/queue')->assertBadRequest();
        $this->postJson("/api/v1/platform/tickets/{$ticket}/messages", ['message' => 'Internal fixture', 'internal' => true])->assertCreated();
        $this->postJson("/api/v1/platform/tickets/{$ticket}/messages", ['message' => 'Balasan fixture', 'internal' => false])->assertCreated();
        $this->patchJson("/api/v1/platform/tickets/{$ticket}", ['status' => 'escalated', 'reason' => 'Butuh dukungan teknis'])->assertOk();
        $this->getJson('/api/v1/platform/audit')->assertForbidden();

        Sanctum::actingAs($this->staff);
        $this->getJson("/api/v1/support/tickets/{$ticket}")->assertOk()->assertJsonPath('data.status', 'escalated')
            ->assertJsonCount(1, 'data.messages')->assertJsonPath('data.messages.0.message', 'Balasan fixture')
            ->assertJsonMissing(['message' => 'Internal fixture']);
    }

    public function test_operator_diagnostics_require_separate_approval_and_expire(): void
    {
        Sanctum::actingAs($this->staff);
        $ticket = $this->postJson('/api/v1/support/tickets', ['title' => 'Status layanan', 'message' => 'Tiket fixture'])
            ->assertCreated()->json('data.id');
        $requester = PlatformOperator::create(['name' => 'Operations', 'email' => 'ops@example.test', 'password' => 'fixture-password', 'role' => 'admin']);
        $approver = PlatformOperator::create(['name' => 'Security', 'email' => 'security@example.test', 'password' => 'fixture-password', 'role' => 'security']);
        Sanctum::actingAs($requester, ['platform-support']);
        $grant = $this->postJson("/api/v1/platform/tickets/{$ticket}/access", ['reason' => 'Periksa status klinik'])
            ->assertCreated()->json('data.id');
        $this->patchJson("/api/v1/platform/access/{$grant}", ['action' => 'approve', 'reason' => 'Self approval'])->assertForbidden();
        $this->getJson("/api/v1/platform/access/{$grant}/diagnostics")->assertForbidden();
        Sanctum::actingAs($approver, ['platform-support']);
        $this->patchJson("/api/v1/platform/access/{$grant}", ['action' => 'approve', 'reason' => 'Cakupan terverifikasi'])->assertOk();
        $this->getJson("/api/v1/platform/access/{$grant}/diagnostics")->assertForbidden();
        Sanctum::actingAs($requester, ['platform-support']);
        $this->patchJson("/api/v1/platform/access/{$grant}", ['action' => 'activate', 'reason' => 'Mulai pemeriksaan'])->assertOk();
        $this->getJson("/api/v1/platform/access/{$grant}/diagnostics")->assertOk()
            ->assertJsonPath('data.clinic.name', 'Demo Clinic')->assertJsonMissingPath('data.clinic.wa_token');
        $this->travel(16)->minutes();
        $this->getJson("/api/v1/platform/access/{$grant}/diagnostics")->assertForbidden();
        $this->getJson('/api/v1/platform/audit')->assertOk()->assertJsonFragment(['event' => 'diagnostics.read']);
    }

    public function test_platform_login_uses_a_revocable_operator_token_and_patient_tickets_use_account_identity(): void
    {
        $patient = PatientAccount::create(['patient_id' => 1, 'password' => 'fixture-password']);
        Sanctum::actingAs($this->staff);
        $staffTicket = $this->postJson('/api/v1/support/tickets', ['title' => 'Staff ticket', 'message' => 'Fixture'])->assertCreated()->json('data.id');
        Sanctum::actingAs($patient);
        $this->getJson("/api/v1/support/tickets/{$staffTicket}")->assertNotFound();
        $this->postJson('/api/v1/support/tickets', ['title' => 'Patient ticket', 'message' => 'Fixture', 'clinic_id' => 999])
            ->assertCreated()->assertJsonPath('data.clinic_id', 1)->assertJsonPath('data.reporter_type', 'patient');

        PlatformOperator::create(['name' => 'Fixture CS', 'email' => 'cs-token@example.test', 'password' => 'fixture-password', 'role' => 'cs']);
        Auth::forgetGuards();
        $token = $this->postJson('/api/v1/platform/login', ['email' => 'cs-token@example.test', 'password' => 'fixture-password'])
            ->assertOk()->assertJsonPath('data.operator.role', 'cs')->json('data.token');
        $this->withToken($token)->getJson('/api/v1/platform/tickets')->assertOk()->assertJsonCount(2, 'data');
        Auth::forgetGuards();
        $this->postJson('/api/v1/platform/logout')->assertOk();
        Auth::forgetGuards();
        $this->getJson('/api/v1/platform/tickets')->assertUnauthorized();
    }

    public function test_doctor_can_create_a_prescription_using_only_stock_from_the_current_clinic(): void
    {
        DB::table('clinics')->insert(['id' => 2, 'name' => 'Second Clinic', 'slug' => 'second', 'clinic_type' => 'klinik_pratama']);
        $localDrug = Drug::create(['clinic_id' => 1, 'name' => 'Local drug', 'unit' => 'tablet', 'stock' => 10, 'category' => 'Fixture category', 'dosage_form' => 'Tablet']);
        $foreignDrug = Drug::create(['clinic_id' => 2, 'name' => 'Foreign drug', 'unit' => 'tablet', 'stock' => 10]);
        $this->staff->refresh();
        Sanctum::actingAs($this->staff);
        $this->mock(PermissionService::class)->shouldReceive('userCan')
            ->withArgs(fn ($user, $permission) => $user->is($this->staff)
                && in_array($permission, ['prescription.create', 'pharmacy.manage', 'prescription.dispense'], true))->andReturn(true);
        $item = ['quantity' => 2, 'dosage' => 'Fixture', 'frequency' => 'Fixture', 'duration_days' => 1];

        $this->getJson('/api/v1/rme/prescription-records?search=Demo')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.patient.name', 'Demo Patient');
        $this->getJson('/api/v1/rme/prescription-drugs?search=category')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $localDrug->id)->assertJsonPath('data.0.dosage_form', 'Tablet');
        $this->patchJson("/api/v1/pharmacy/drugs/{$foreignDrug->id}/catalog", ['category' => 'Updated'])->assertNotFound();
        $this->patchJson("/api/v1/pharmacy/drugs/{$localDrug->id}/catalog", ['category' => 'Updated'])
            ->assertOk()->assertJsonPath('data.category', 'Updated');
        $this->postJson('/api/v1/rme/1/prescriptions', ['items' => [$item + ['drug_id' => $foreignDrug->id]]])
            ->assertUnprocessable();
        $this->assertDatabaseCount('prescriptions', 0);
        $this->postJson('/api/v1/rme/1/prescriptions', ['items' => [$item]])->assertUnprocessable();
        $this->postJson('/api/v1/rme/1/prescriptions', ['items' => [$item + ['drug_id' => $localDrug->id, 'drug_name' => 'Ambiguous']]])->assertUnprocessable();
        $prescription = $this->postJson('/api/v1/rme/1/prescriptions', ['items' => [
            $item + ['drug_id' => $localDrug->id], $item + ['drug_name' => 'Manual fixture'],
        ]])->assertCreated()->assertJsonPath('data.items.0.drug_name', 'Local drug · Tablet')
            ->assertJsonPath('data.items.1.drug_name', 'Manual fixture')->json('data.id');
        $this->assertDatabaseHas('prescriptions', ['medical_record_id' => 1, 'patient_id' => 1, 'status' => 'pending']);
        $this->assertDatabaseHas('drugs', ['id' => $localDrug->id, 'stock' => 10]);
        $this->assertDatabaseHas('prescription_items', ['prescription_id' => $prescription, 'drug_id' => null, 'drug_name' => 'Manual fixture']);
        $this->patchJson("/api/v1/pharmacy/prescriptions/{$prescription}/dispense")->assertOk();
        $this->assertDatabaseHas('drugs', ['id' => $localDrug->id, 'stock' => 8]);
        $this->assertDatabaseCount('drug_stock_movements', 1);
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
                || str_ends_with($file, '_add_catalog_fields_to_drugs.php')
                || str_ends_with($file, '_add_consultation_rooms.php')
                || str_ends_with($file, '_create_platform_support_tables.php')
                || str_ends_with($file, '_create_platform_operations_tables.php')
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
        $this->staff = User::forceCreate(['clinic_id' => 1, 'name' => 'Staff', 'email' => 'staff@example.test', 'password' => 'fixture', 'status' => 'active']);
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
        $foreignStaff = User::forceCreate(['clinic_id' => 2, 'name' => 'Second Staff', 'email' => 'second@example.test', 'password' => 'fixture', 'status' => 'active']);
        Permission::create(['name' => 'report.view', 'guard_name' => 'web']);
        $role = Role::create(['name' => 'Custom Reports', 'guard_name' => 'web', 'clinic_id' => 1]);
        $role->givePermissionTo('report.view');
        $this->staff->assignRole($role);
        $foreignStaff->assignRole($role);

        $permissions = app(PermissionService::class);
        $this->assertTrue($permissions->userCan($this->staff, 'report.view'));
        $this->assertFalse($permissions->userCan($foreignStaff, 'report.view'));
        $this->assertSame(['report.view'], $permissions->effectiveNames($this->staff));
        $this->assertSame([], $permissions->effectiveNames($foreignStaff));

        $permission = Permission::findByName('report.view', 'web');
        DB::table('model_has_permissions')->insert([
            'permission_id' => $permission->id, 'model_type' => User::class,
            'model_id' => $this->staff->id, 'granted' => false,
        ]);

        Sanctum::actingAs($this->staff);
        $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.permissions', [])
            ->assertJsonPath('data.clinic.timezone', 'Asia/Jakarta');
        $this->assertFalse($permissions->userCan($this->staff, 'report.view'));
    }

    public function test_queue_doctor_roster_is_limited_to_active_doctors_in_the_clinic(): void
    {
        DB::table('clinics')->insert(['id' => 2, 'name' => 'Second Clinic', 'slug' => 'second', 'clinic_type' => 'klinik_pratama']);
        $doctor = Role::create(['name' => 'dokter', 'guard_name' => 'web']);
        $this->staff->refresh();
        $this->staff->assignRole($doctor);
        foreach ([[1, 'inactive'], [2, 'active']] as $index => [$clinicId, $status]) {
            User::create([
                'clinic_id' => $clinicId, 'name' => 'Hidden Doctor', 'email' => "hidden{$index}@example.test",
                'password' => 'fixture', 'status' => $status,
            ])->assignRole($doctor);
        }

        Sanctum::actingAs($this->staff);
        $this->mock(PermissionService::class)->shouldReceive('userCan')
            ->with($this->staff, 'queue.view')->andReturn(true);
        $this->getJson('/api/v1/queue/doctors')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $this->staff->id);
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

    public function test_clinic_settings_are_scoped_and_exclude_provider_configuration(): void
    {
        DB::table('clinics')->where('id', 1)->update(['wa_token' => 'fixture-secret']);
        DB::table('clinics')->insert(['id' => 2, 'name' => 'Second Clinic', 'slug' => 'second', 'clinic_type' => 'klinik_pratama']);
        Sanctum::actingAs($this->staff);
        $this->mock(PermissionService::class)->shouldReceive('userCan')->with($this->staff, 'settings.view')->andReturn(true);
        app(PermissionService::class)->shouldReceive('userCan')->with($this->staff, 'settings.edit')->andReturn(true);

        $this->getJson('/api/v1/clinic/settings')->assertOk()->assertJsonPath('data.name', 'Demo Clinic')
            ->assertJsonMissingPath('data.wa_token');
        $this->patchJson('/api/v1/clinic/settings', ['clinic_id' => 2, 'feature_flags' => ['walk_in' => true]])->assertUnprocessable();
        $this->patchJson('/api/v1/clinic/settings', ['name' => 'New Clinic', 'timezone' => 'Asia/Makassar'])
            ->assertOk()->assertJsonPath('data.timezone', 'Asia/Makassar')->assertJsonMissingPath('data.wa_token');
        DB::table('queue_items')->where('id', 1)->update(['queue_date' => now('Asia/Makassar')->toDateString()]);
        $this->patchJson('/api/v1/clinic/settings', ['timezone' => 'Asia/Jayapura'])->assertConflict();
        $this->assertDatabaseHas('clinics', ['id' => 1, 'name' => 'New Clinic', 'wa_token' => 'fixture-secret']);
        $this->assertDatabaseHas('clinics', ['id' => 2, 'name' => 'Second Clinic']);
    }

    public function test_appointment_check_in_reuses_the_same_queue_and_prevents_cancellation(): void
    {
        $this->travelTo(now('Asia/Jakarta')->setDate(2030, 1, 2)->setTime(10, 0));
        Queue::fake();
        DB::table('clinics')->where('id', 1)->update(['feature_flags' => json_encode(['queue_appointment' => true, 'walk_in' => false])]);
        $appointment = ['clinic_id' => 1, 'doctor_id' => $this->staff->id, 'patient_id' => 1, 'scheduled_at' => now(), 'status' => 'confirmed'];
        DB::table('appointments')->insert($appointment);
        DB::table('appointments')->insert(array_replace($appointment, ['scheduled_at' => now()->addDay()]));
        DB::table('appointments')->insert(array_replace($appointment, ['status' => 'cancelled']));
        Sanctum::actingAs($this->staff);
        $permissions = $this->mock(PermissionService::class);
        $permissions->shouldReceive('userCan')->with($this->staff, 'queue.register')->andReturn(true);
        $permissions->shouldReceive('userCan')->with($this->staff, 'queue.call')->andReturn(true);
        $permissions->shouldReceive('userCan')->with($this->staff, 'queue.complete')->andReturn(true);

        $this->postJson('/api/v1/appointments/2/check-in')->assertConflict();
        $this->postJson('/api/v1/appointments/3/check-in')->assertConflict();
        $queueId = $this->postJson('/api/v1/appointments/1/check-in')->assertCreated()
            ->assertJsonPath('data.visit.patient_id', 1)->json('data.visit.id');
        $this->postJson('/api/v1/appointments/1/check-in')->assertOk()->assertJsonPath('data.visit.id', $queueId);
        $this->patchJson('/api/v1/appointments/1/cancel')->assertConflict()->assertJsonPath('error.code', 'CONFLICT');
        $this->patchJson("/api/v1/queue/{$queueId}/call")->assertOk();
        $this->patchJson("/api/v1/queue/{$queueId}/complete")->assertOk();
        $this->assertDatabaseHas('appointments', ['id' => 1, 'queue_item_id' => $queueId, 'status' => 'completed']);
        $this->assertDatabaseCount('queue_items', 2);
    }

    public function test_rooms_cannot_be_shared_by_open_visits_or_assigned_across_clinics(): void
    {
        $this->travelTo(now('Asia/Jakarta')->setDate(2026, 1, 1)->setTime(10, 0));
        DB::table('clinics')->insert(['id' => 2, 'name' => 'Second Clinic', 'slug' => 'second', 'clinic_type' => 'klinik_pratama']);
        $row = DB::table('queue_items')->where('id', 1)->first();
        DB::table('queue_items')->insert(array_replace((array) $row, ['id' => 2, 'queue_number' => 'A02', 'token' => 'fixture2', 'position' => 2]));
        Sanctum::actingAs($this->staff);
        $permissions = $this->mock(PermissionService::class);
        $permissions->shouldReceive('userCan')->with($this->staff, 'settings.edit')->andReturn(true);
        $permissions->shouldReceive('userCan')->with($this->staff, 'queue.call')->andReturn(true);
        $permissions->shouldReceive('userCan')->with($this->staff, 'queue.view')->andReturn(true);
        $permissions->shouldReceive('userCan')->with($this->staff, 'queue.complete')->andReturn(true);

        $room = $this->postJson('/api/v1/clinic/rooms', ['name' => 'Ruang 1'])->assertCreated()->json('data.id');
        $foreign = DB::table('consultation_rooms')->insertGetId(['clinic_id' => 2, 'name' => 'Foreign Room', 'is_active' => true]);
        $this->patchJson('/api/v1/queue/1/room', ['room_id' => $foreign])->assertNotFound();
        $this->patchJson('/api/v1/queue/1/room', ['room_id' => $room])->assertOk()->assertJsonPath('data.room.name', 'Ruang 1');
        $this->getJson('/api/v1/queue/rooms')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.occupied', true);
        $this->patchJson('/api/v1/queue/2/room', ['room_id' => $room])->assertConflict();
        $this->patchJson("/api/v1/clinic/rooms/{$room}", ['is_active' => false])->assertConflict();
        $this->patchJson('/api/v1/queue/1/room', ['room_id' => null])->assertOk();
        $this->patchJson('/api/v1/queue/2/room', ['room_id' => $room])->assertOk();
        $this->patchJson('/api/v1/queue/2/call')->assertOk();
        $this->patchJson('/api/v1/queue/2/complete')->assertOk();
        $this->getJson('/api/v1/queue/rooms')->assertOk()->assertJsonPath('data.0.occupied', false);
        $this->patchJson("/api/v1/clinic/rooms/{$room}", ['is_active' => false])->assertOk();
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
