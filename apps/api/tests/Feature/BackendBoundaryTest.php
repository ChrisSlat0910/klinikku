<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\PermissionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

class BackendBoundaryTest extends TestCase
{
    public function test_staff_without_the_action_permission_cannot_read_reports(): void
    {
        $staff = new User(['clinic_id' => 1, 'status' => 'active']);
        Sanctum::actingAs($staff);
        $this->mock(PermissionService::class)
            ->shouldReceive('userCan')->once()->with($staff, 'report.view')->andReturn(false);

        $this->getJson('/api/v1/reports/daily')->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');
    }

    public function test_readiness_fails_when_a_dependency_is_unavailable(): void
    {
        DB::shouldReceive('connection')->once()->andThrow(new RuntimeException('Unavailable'));
        Redis::shouldReceive('ping')->once()->andReturn('PONG');

        $this->getJson('/api/health')->assertServiceUnavailable()->assertJsonPath('meta.services.database', 'error');
    }

    public function test_ai_context_rejects_patient_names_before_calling_the_provider(): void
    {
        $staff = new User(['clinic_id' => 1, 'status' => 'active']);
        Sanctum::actingAs($staff);
        $this->mock(PermissionService::class)
            ->shouldReceive('userCan')->once()->with($staff, 'ai.use')->andReturn(true);
        Http::fake();

        $this->postJson('/api/v1/ai/generate', [
            'task' => 'reminder-draft',
            'context' => ['patient_name' => 'Fixture'],
        ])->assertUnprocessable();
        Http::assertNothingSent();
    }
}
