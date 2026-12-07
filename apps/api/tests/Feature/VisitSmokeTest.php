<?php

namespace Tests\Feature;

use App\Models\Clinic;
use App\Models\User;
use App\Services\QueueService;
use Database\Seeders\PermissionSeeder;
use Illuminate\Support\Facades\Concurrency;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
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

        $login = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'fixture-password'])->assertOk();
        $this->withToken($login->json('data.token'));

        $patient = $this->postJson('/api/v1/patients', [
            'name' => 'Visit Patient', 'phone' => '0000', 'nik' => '0000000000000001',
        ])->assertCreated()->json('data.id');
        $visit = $this->postJson('/api/v1/queue/register', [
            'doctor_id' => $user->id, 'patient_id' => $patient, 'chief_complaint' => 'Smoke test',
        ])->assertCreated();
        $id = $visit->json('data.id');
        $tracking = $visit->json('data.token');
        $this->getJson("/api/public/queue/{$tracking}")->assertOk()->assertJsonPath('data.status', 'waiting');
        $this->patchJson("/api/v1/queue/{$id}/call")->assertOk();
        $this->patchJson("/api/v1/queue/{$id}/complete")->assertOk();
        $this->getJson("/api/public/queue/{$tracking}")->assertGone();

        $invoice = $this->postJson("/api/v1/billing/{$id}/pay", ['payment_method' => 'tunai'])
            ->assertOk()->assertJsonPath('data.status', 'paid');
        $path = $invoice->json('data.pdf_path');
        $this->assertIsString($path);
        $this->assertFileExists(storage_path('app/public/'.$path));
        $this->getJson("/api/v1/billing/{$id}")->assertOk()->assertJsonPath('data.id', $invoice->json('data.id'));

        $clinicId = $clinic->id;
        $doctorId = $user->id;
        $register = static function () use ($clinicId, $doctorId): array {
            app()->instance('clinic_id', $clinicId);
            Queue::fake();
            $item = app(QueueService::class)->registerWalkIn($clinicId, $doctorId, [
                'patient_name' => 'Concurrent Visitor', 'patient_phone' => '0000', 'chief_complaint' => 'Fixture',
            ]);

            return [$item->queue_number, $item->position];
        };
        [$first, $second] = Concurrency::driver('process')->run([$register, $register]);
        $this->assertNotSame($first[0], $second[0]);
        $this->assertNotSame($first[1], $second[1]);
    }
}
