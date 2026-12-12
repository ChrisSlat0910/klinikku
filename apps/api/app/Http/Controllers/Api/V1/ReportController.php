<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Invoice;
use App\Models\QueueItem;
use App\Services\ClinicCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportController extends BaseController
{
    public function __construct(private ClinicCalendar $calendar) {}

    public function daily(Request $request): JsonResponse
    {
        $clinicId = (int) app('clinic_id');
        $date = $request->validate(['date' => ['sometimes', 'date_format:Y-m-d']])['date']
            ?? $this->calendar->today($clinicId)->toDateString();
        $day = CarbonImmutable::parse($date, $this->calendar->timezone($clinicId))->startOfDay();

        $totalPatients = QueueItem::where('clinic_id', $clinicId)
            ->whereDate('queue_date', $date)
            ->count();

        $completedQueues = QueueItem::where('clinic_id', $clinicId)
            ->whereDate('queue_date', $date)
            ->where('status', 'done')
            ->count();

        $revenue = Invoice::where('clinic_id', $clinicId)
            ->where('status', 'paid')
            ->where('paid_at', '>=', $day->utc())
            ->where('paid_at', '<', $day->addDay()->utc())
            ->sum('total');

        $byDoctor = QueueItem::where('clinic_id', $clinicId)
            ->whereDate('queue_date', $date)
            ->select('doctor_id', DB::raw('count(*) as total'))
            ->groupBy('doctor_id')
            ->with('doctor:id,name')
            ->get();

        return $this->success([
            'date' => $date,
            'total_patients' => $totalPatients,
            'completed_queues' => $completedQueues,
            'pending_queues' => $totalPatients - $completedQueues,
            'revenue' => (float) $revenue,
            'by_doctor' => $byDoctor,
        ]);
    }

    public function bpjs(Request $request): JsonResponse
    {
        $clinicId = (int) app('clinic_id');
        $month = $request->get('month', now()->format('Y-m'));

        $records = DB::select("
            SELECT
                mr.id,
                p.nik,
                p.name as patient_name,
                p.dob,
                d.code as icd10_code,
                d.name_id as diagnosis_name,
                mr.created_at as visit_date
            FROM medical_records mr
            JOIN patients p ON mr.patient_id = p.id
            JOIN medical_record_diagnoses mrd ON mrd.medical_record_id = mr.id
            JOIN diagnoses d ON mrd.diagnosis_id = d.id
            WHERE mr.clinic_id = ?
            AND DATE_FORMAT(mr.created_at, '%Y-%m') = ?
            AND mrd.type = 'primary'
            ORDER BY mr.created_at
        ", [$clinicId, $month]);

        return $this->success([
            'month' => $month,
            'total_records' => count($records),
            'records' => $records,
        ]);
    }

    public function export(Request $request): JsonResponse
    {
        $clinicId = (int) app('clinic_id');
        $today = $this->calendar->today($clinicId);
        $validated = validator([
            'start_date' => $request->query('start_date', $today->startOfMonth()->toDateString()),
            'end_date' => $request->query('end_date', $today->toDateString()),
        ], [
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ])->validate();
        $startDate = $validated['start_date'];
        $endDate = $validated['end_date'];
        $zone = $today->timezone;

        $invoices = Invoice::where('clinic_id', $clinicId)
            ->where('status', 'paid')
            ->where('paid_at', '>=', CarbonImmutable::parse($startDate, $zone)->startOfDay()->utc())
            ->where('paid_at', '<', CarbonImmutable::parse($endDate, $zone)->addDay()->startOfDay()->utc())
            ->with(['patient', 'items'])
            ->get();

        $totalRevenue = $invoices->sum('total');

        return $this->success([
            'start_date' => $startDate,
            'end_date' => $endDate,
            'total_invoices' => $invoices->count(),
            'total_revenue' => (float) $totalRevenue,
            'invoices' => $invoices,
        ]);
    }
}
