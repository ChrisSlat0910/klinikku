<?php

use App\Http\Controllers\Api\V1\AiController;
use App\Http\Controllers\Api\V1\AppointmentController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BillingController;
use App\Http\Controllers\Api\V1\ClinicSettingsController;
use App\Http\Controllers\Api\V1\ConsultationRoomController;
use App\Http\Controllers\Api\V1\DisplayController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\Icd10Controller;
use App\Http\Controllers\Api\V1\LabController;
use App\Http\Controllers\Api\V1\PatientAccountClaimController;
use App\Http\Controllers\Api\V1\PatientAuthController;
use App\Http\Controllers\Api\V1\PatientConsentController;
use App\Http\Controllers\Api\V1\PatientController;
use App\Http\Controllers\Api\V1\PharmacyController;
use App\Http\Controllers\Api\V1\PlatformOnboardingController;
use App\Http\Controllers\Api\V1\PlatformOperationsController;
use App\Http\Controllers\Api\V1\PrescriptionController;
use App\Http\Controllers\Api\V1\PublicQueueController;
use App\Http\Controllers\Api\V1\PublicRujukanController;
use App\Http\Controllers\Api\V1\QueueController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\RmeController;
use App\Http\Controllers\Api\V1\RoleController;
use App\Http\Controllers\Api\V1\RujukanController;
use App\Http\Controllers\Api\V1\StaffController;
use App\Http\Controllers\Api\V1\SupportController;
use Illuminate\Support\Facades\Route;

// Health check
Route::get('/health', HealthController::class);

// Staff auth
Route::prefix('v1/auth')->middleware('api')->group(function (): void {
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');
    Route::middleware('auth:sanctum')->group(function (): void {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'me']);
    });
});

// Patient auth
Route::prefix('v1/auth/patient')->middleware('api')->group(function (): void {
    Route::post('/claim', [PatientAccountClaimController::class, 'redeem'])->middleware('throttle:5,1');
    Route::post('/register', [PatientAuthController::class, 'register'])->middleware('throttle:5,1');
    Route::post('/login', [PatientAuthController::class, 'login'])->middleware('throttle:5,1');
    Route::post('/google', [PatientAuthController::class, 'google'])->middleware('throttle:5,1');
    Route::post('/google/link', [PatientAuthController::class, 'linkGoogle'])
        ->middleware(['auth:sanctum', 'throttle:5,1']);
});

Route::patch('/v1/patients/{id}/consent', PatientConsentController::class)
    ->whereNumber('id')
    ->middleware('auth:sanctum');

Route::post('/v1/queue/online', [QueueController::class, 'online'])
    ->middleware(['auth:sanctum', 'clinic', 'feature:online_queue']);

Route::prefix('v1/support')->middleware(['auth:sanctum', 'throttle:60,1'])->group(function (): void {
    Route::post('/logout', [SupportController::class, 'reporterLogout']);
    Route::get('/tickets', [SupportController::class, 'reporterIndex']);
    Route::post('/tickets', [SupportController::class, 'createTicket'])->middleware('throttle:10,1');
    Route::get('/tickets/{id}', [SupportController::class, 'reporterShow'])->whereNumber('id');
    Route::post('/tickets/{id}/messages', [SupportController::class, 'reporterReply'])->whereNumber('id');
});

Route::prefix('v1/platform')->group(function (): void {
    Route::post('/login', [SupportController::class, 'operatorLogin'])->middleware('throttle:5,1');
    Route::post('/clinic-owner/activate', [PlatformOnboardingController::class, 'activateOwner'])->middleware('throttle:5,1,platform-owner-activation');
    Route::middleware(['auth:sanctum', 'throttle:120,1'])->group(function (): void {
        Route::get('/overview', [PlatformOperationsController::class, 'overview']);
        Route::get('/clinics', [PlatformOnboardingController::class, 'clinics']);
        Route::get('/onboarding', [PlatformOnboardingController::class, 'index']);
        Route::post('/onboarding', [PlatformOnboardingController::class, 'store']);
        Route::patch('/onboarding/{id}', [PlatformOnboardingController::class, 'update'])->whereNumber('id');
        Route::get('/incidents', [PlatformOperationsController::class, 'incidents']);
        Route::post('/incidents', [PlatformOperationsController::class, 'createIncident']);
        Route::patch('/incidents/{id}', [PlatformOperationsController::class, 'updateIncident'])->whereNumber('id');
        Route::get('/subscriptions', [PlatformOperationsController::class, 'subscriptions']);
        Route::post('/subscriptions', [PlatformOperationsController::class, 'createSubscription']);
        Route::patch('/subscriptions/{id}', [PlatformOperationsController::class, 'recordPayment'])->whereNumber('id');
        Route::get('/operators', [PlatformOperationsController::class, 'operators']);
        Route::patch('/operators/{id}', [PlatformOperationsController::class, 'updateOperator'])->whereNumber('id');
        Route::get('/configuration', [PlatformOperationsController::class, 'configuration']);
        Route::patch('/configuration', [PlatformOperationsController::class, 'updateConfiguration']);
        Route::post('/logout', [SupportController::class, 'operatorLogout']);
        Route::get('/tickets', [SupportController::class, 'operatorIndex']);
        Route::get('/tickets/{id}', [SupportController::class, 'operatorShow'])->whereNumber('id');
        Route::post('/tickets/{id}/messages', [SupportController::class, 'operatorReply'])->whereNumber('id');
        Route::patch('/tickets/{id}', [SupportController::class, 'updateTicket'])->whereNumber('id');
        Route::post('/tickets/{id}/access', [SupportController::class, 'requestAccess'])->whereNumber('id');
        Route::get('/access', [SupportController::class, 'listAccess']);
        Route::patch('/access/{id}', [SupportController::class, 'changeAccess'])->whereNumber('id');
        Route::get('/access/{id}/diagnostics', [SupportController::class, 'diagnostics'])->whereNumber('id');
        Route::get('/audit', [SupportController::class, 'listAudit']);
    });
});

// Protected v1 routes
Route::prefix('v1')->middleware(['api', 'auth:sanctum', 'clinic'])->group(function (): void {
    Route::get('/clinic/settings', [ClinicSettingsController::class, 'show'])->middleware('staff.permission:settings.view');
    Route::patch('/clinic/settings', [ClinicSettingsController::class, 'update'])->middleware('staff.permission:settings.edit');
    Route::get('/clinic/rooms', [ConsultationRoomController::class, 'index'])->middleware('staff.permission:settings.view');
    Route::post('/clinic/rooms', [ConsultationRoomController::class, 'store'])->middleware('staff.permission:settings.edit');
    Route::patch('/clinic/rooms/{id}', [ConsultationRoomController::class, 'update'])->whereNumber('id')->middleware('staff.permission:settings.edit');

    Route::prefix('patients')->middleware('staff.permission:queue.register')->group(function (): void {
        Route::post('/{id}/account-claims', [PatientAccountClaimController::class, 'issue'])
            ->whereNumber('id')->middleware('throttle:10,1');
        Route::get('/', [PatientController::class, 'index']);
        Route::get('/lookup', [PatientController::class, 'lookup']);
        Route::get('/{id}', [PatientController::class, 'show'])->whereNumber('id');
        Route::post('/', [PatientController::class, 'store']);
    });

    // Queue management
    Route::prefix('queue')->group(function (): void {
        Route::get('/doctors', [QueueController::class, 'doctors'])->middleware('staff.permission:queue.view');
        Route::get('/rooms', [ConsultationRoomController::class, 'available'])->middleware('staff.permission:queue.view');
        Route::get('/', [QueueController::class, 'index'])->middleware('staff.permission:queue.view');
        Route::post('/register', [QueueController::class, 'register'])->middleware('feature:walk_in')->middleware('staff.permission:queue.register');
        Route::patch('/{id}/call', [QueueController::class, 'call'])->middleware('staff.permission:queue.call');
        Route::patch('/{id}/complete', [QueueController::class, 'complete'])->middleware('staff.permission:queue.complete');
        Route::patch('/{id}/transfer', [QueueController::class, 'transfer'])->middleware('staff.permission:queue.transfer');
        Route::patch('/{id}/room', [QueueController::class, 'assignRoom'])->whereNumber('id')->middleware('staff.permission:queue.call');
        Route::post('/{id}/vital-signs', [QueueController::class, 'vitalSigns'])->middleware('staff.permission:queue.register');
    });

    // RME
    Route::prefix('rme')->group(function (): void {
        Route::get('/prescription-records', [PrescriptionController::class, 'records'])
            ->middleware('staff.permission:prescription.create');
        Route::get('/prescription-drugs', [PrescriptionController::class, 'catalog'])
            ->middleware('staff.permission:prescription.create');
        Route::post('/{id}/prescriptions', [PrescriptionController::class, 'store'])
            ->whereNumber('id')->middleware('staff.permission:prescription.create');
        Route::post('/', [RmeController::class, 'store'])->middleware('staff.permission:rme.create');
        Route::get('/patient/{patientId}', [RmeController::class, 'index'])->middleware('staff.permission:rme.view');
        Route::get('/{id}', [RmeController::class, 'show'])->middleware('staff.permission:rme.view');
    });

    // ICD-10 search
    Route::get('/icd10/search', [Icd10Controller::class, 'search'])->middleware('staff.permission:rme.view');

    // Appointments
    Route::prefix('appointments')->middleware('feature:queue_appointment')->group(function (): void {
        Route::get('/slots', [AppointmentController::class, 'slots'])->middleware('staff.permission:queue.view');
        Route::get('/', [AppointmentController::class, 'index'])->middleware('staff.permission:queue.view');
        Route::post('/', [AppointmentController::class, 'store'])->middleware('staff.permission:queue.register');
        Route::post('/{id}/check-in', [AppointmentController::class, 'checkIn'])->whereNumber('id')->middleware('staff.permission:queue.register');
        Route::patch('/{id}/cancel', [AppointmentController::class, 'cancel'])->middleware('staff.permission:queue.register');
    });

    // Rujukan digital
    Route::prefix('referral')->group(function (): void {
        Route::get('/', [RujukanController::class, 'index'])->middleware('staff.permission:referral.view');
        Route::post('/', [RujukanController::class, 'store'])->middleware('staff.permission:referral.create');
    });

    // Pharmacy
    Route::prefix('pharmacy')->group(function (): void {
        Route::get('/prescriptions', [PharmacyController::class, 'prescriptions'])->middleware('staff.permission:prescription.view');
        Route::patch('/prescriptions/{id}/dispense', [PharmacyController::class, 'dispense'])->middleware('staff.permission:prescription.dispense');
        Route::get('/drugs', [PharmacyController::class, 'drugs'])->middleware('staff.permission:pharmacy.view');
        Route::post('/drugs', [PharmacyController::class, 'createDrug'])->middleware('staff.permission:pharmacy.manage');
        Route::patch('/drugs/{id}/stock', [PharmacyController::class, 'adjustStock'])->middleware('staff.permission:pharmacy.manage');
        Route::patch('/drugs/{id}/catalog', [PharmacyController::class, 'updateCatalog'])->middleware('staff.permission:pharmacy.manage');
    });

    // Billing
    Route::prefix('billing')->group(function (): void {
        Route::get('/pending', [BillingController::class, 'pending'])->middleware('staff.permission:billing.view');
        Route::get('/history', [BillingController::class, 'history'])->middleware('staff.permission:billing.view');
        Route::get('/{queueItemId}', [BillingController::class, 'show'])->middleware('staff.permission:billing.view');
        Route::post('/{queueItemId}/pay', [BillingController::class, 'pay'])->middleware('staff.permission:billing.process');
    });

    // Lab
    Route::prefix('lab')->middleware('feature:lab')->group(function (): void {
        Route::get('/orders', [LabController::class, 'index'])->middleware('staff.permission:lab.view');
        Route::post('/orders', [LabController::class, 'store'])->middleware('staff.permission:lab.create');
        Route::post('/orders/{id}/results', [LabController::class, 'submitResult'])->middleware('staff.permission:lab.result');
    });

    // Reports
    Route::prefix('reports')->group(function (): void {
        Route::get('/daily', [ReportController::class, 'daily'])->middleware('staff.permission:report.view');
        Route::get('/bpjs', [ReportController::class, 'bpjs'])->middleware('feature:bpjs_reporting')->middleware('staff.permission:report.export');
        Route::get('/export', [ReportController::class, 'export'])->middleware('staff.permission:report.export');
    });

    // AI assistant
    Route::post('/ai/generate', [AiController::class, 'generate'])->middleware('staff.permission:ai.use');

    // Staff management
    Route::prefix('staff')->group(function (): void {
        Route::get('/', [StaffController::class, 'index'])->middleware('staff.permission:staff.view');
        Route::post('/', [StaffController::class, 'store'])->middleware('staff.permission:staff.create,owner');
        Route::get('/{id}', [StaffController::class, 'show'])->middleware('staff.permission:staff.view');
        Route::patch('/{id}', [StaffController::class, 'update'])->middleware('staff.permission:staff.edit');
        Route::delete('/{id}', [StaffController::class, 'destroy'])->middleware('staff.permission:staff.delete');
    });

    // Roles and permissions
    Route::prefix('roles')->group(function (): void {
        Route::get('/', [RoleController::class, 'index'])->middleware('staff.permission:role.view');
        Route::post('/', [RoleController::class, 'store'])->middleware('staff.permission:role.create,owner');
        Route::patch('/{id}', [RoleController::class, 'update'])->middleware('staff.permission:role.edit,owner');
        Route::delete('/{id}', [RoleController::class, 'destroy'])->middleware('staff.permission:role.delete,owner');
        Route::post('/assign/{userId}', [RoleController::class, 'assign'])->middleware('staff.permission:role.assign,owner');
    });

    Route::get('/permissions', [RoleController::class, 'permissions'])->middleware('staff.permission:role.view');
});

// Public routes (no auth)
Route::prefix('public')->group(function (): void {
    Route::get('/queue/{token}', [PublicQueueController::class, 'track']);
    Route::get('/referral/verify/{code}', [PublicRujukanController::class, 'verify']);
    Route::get('/display/{clinicId}/{doctorId}', [DisplayController::class, 'show']);
});
