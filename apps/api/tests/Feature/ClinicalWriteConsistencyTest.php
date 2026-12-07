<?php

namespace Tests\Feature;

use App\Models\Drug;
use App\Models\DrugStockMovement;
use App\Models\LabOrder;
use App\Models\LabResult;
use App\Models\Prescription;
use App\Models\User;
use App\Services\LabService;
use App\Services\NotificationService;
use App\Services\PharmacyService;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class ClinicalWriteConsistencyTest extends TestCase
{
    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();

        // These workflows do not use the MySQL-specific diagnosis search tables.
        $tables = ['clinics', 'patients', 'users', 'queue_items', 'medical_records',
            'prescriptions', 'prescription_items', 'lab_orders', 'lab_results',
            'drugs', 'drug_stock_movements'];
        foreach (glob(database_path('migrations/*.php')) as $file) {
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
