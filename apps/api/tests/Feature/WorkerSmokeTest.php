<?php

namespace Tests\Feature;

use App\Models\Clinic;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class WorkerSmokeTest extends TestCase
{
    public function test_redis_worker_delivers_a_recovered_notification(): void
    {
        if (config('queue.default') !== 'redis' || config('services.fonnte.url') !== 'http://127.0.0.1:8091') {
            $this->markTestSkipped('Run with the CI Redis worker and local provider fixture.');
        }

        $clinic = Clinic::create([
            'name' => 'Worker smoke test', 'slug' => 'worker-smoke-test', 'clinic_type' => 'klinik_pratama',
        ]);
        $id = DB::table('wa_notifications')->insertGetId([
            'clinic_id' => $clinic->id, 'phone' => '0000', 'type' => 'appointment_confirmed',
            'message' => 'Worker smoke fixture', 'status' => 'pending',
            'event_key' => hash('sha256', 'worker-smoke-'.$clinic->id),
            'created_at' => now()->subMinutes(10), 'updated_at' => now()->subMinutes(10),
        ]);

        $this->artisan('schedule:list')->expectsOutputToContain('notifications:recover-pending')->assertSuccessful();
        $this->artisan('notifications:recover-pending')->assertSuccessful();
        $worker = Process::timeout(20)->run([PHP_BINARY, 'artisan', 'queue:work', 'redis', '--once', '--no-interaction']);
        $this->assertTrue($worker->successful(), $worker->errorOutput());
        $this->assertDatabaseHas('wa_notifications', ['id' => $id, 'status' => 'sent', 'attempts' => 1]);
    }
}
