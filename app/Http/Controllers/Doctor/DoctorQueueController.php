<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Payment;
use App\Models\Prescription;
use App\Services\DoctorAccess;
use App\Services\DoctorWorkspace;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Today's queue: the doctor's confirmed and completed appointments for today in time order, with where each patient
 * is (expected, arrived, prepared, prescription started, done) and the next step for whoever is looking. The same
 * page serves the assistant workspace, where the front desk marks arrivals and prepares visits.
 */
class DoctorQueueController extends Controller
{
    public const STAGE_EXPECTED = 'expected';

    public const STAGE_LATE = 'late';

    public const STAGE_ARRIVED = 'arrived';

    public const STAGE_PREPARED = 'prepared';

    public const STAGE_WRITING = 'writing';

    public const STAGE_DONE = 'done';

    /**
     * @var array<string, array{label: string, tone: string}>
     */
    public const STAGES = [
        self::STAGE_EXPECTED => ['label' => 'Expected', 'tone' => 'secondary'],
        self::STAGE_LATE => ['label' => 'Not arrived', 'tone' => 'warning'],
        self::STAGE_ARRIVED => ['label' => 'Waiting', 'tone' => 'info'],
        self::STAGE_PREPARED => ['label' => 'Ready for doctor', 'tone' => 'primary'],
        self::STAGE_WRITING => ['label' => 'With doctor', 'tone' => 'primary'],
        self::STAGE_DONE => ['label' => 'Done', 'tone' => 'success'],
    ];

    public function __construct(
        private readonly DoctorWorkspace $workspace,
        private readonly DoctorAccess $access,
    ) {}

    public function index(Request $request): View
    {
        $profile = $this->workspace->forRequest($request, DoctorAccess::VIEW_APPOINTMENTS);
        abort_unless($profile !== null, 403);
        $user = $request->user();

        $appointments = Appointment::query()
            ->whereIn('appointments.status', ['confirmed', 'completed'])
            ->join('appointment_slots', 'appointment_slots.id', '=', 'appointments.appointment_slot_id')
            ->where('appointment_slots.doctor_profile_id', $profile->id)
            ->whereBetween('appointment_slots.starts_at', [today(), today()->endOfDay()])
            ->orderBy('appointment_slots.starts_at')
            ->orderBy('appointments.id')
            ->select('appointments.*')
            ->with(['slot.location:id,name', 'patient:id,name,patient_number,phone,allergies,chronic_conditions'])
            ->get();
        $ids = $appointments->pluck('id');

        $prescriptions = Prescription::query()
            ->whereIn('appointment_id', $ids)
            ->where(fn ($query) => $query->current()->orWhere('status', Prescription::STATUS_DRAFT))
            ->get(['id', 'appointment_id', 'status', 'number', 'superseded_at', 'prepared_at', 'author_id'])
            ->groupBy('appointment_id');
        $canViewPayments = $this->access->canActFor($user, $profile, DoctorAccess::VIEW_PAYMENTS);
        $paidIds = $canViewPayments
            ? Payment::query()->whereIn('appointment_id', $ids)->paid()->pluck('appointment_id')->flip()
            : collect();

        $rows = $appointments->map(function (Appointment $appointment) use ($prescriptions, $paidIds, $canViewPayments): array {
            $forAppointment = $prescriptions->get($appointment->id, collect());
            $final = $forAppointment->first(fn (Prescription $prescription): bool => $prescription->isFinal());
            $draft = $forAppointment->first(fn (Prescription $prescription): bool => $prescription->isDraft());

            return [
                'appointment' => $appointment,
                'final' => $final,
                'draft' => $draft,
                'stage' => $this->stageOf($appointment, $final, $draft),
                'paid' => $canViewPayments ? $paidIds->has($appointment->id) : null,
            ];
        });

        $next = $rows->first(fn (array $row): bool => in_array($row['stage'], [self::STAGE_WRITING, self::STAGE_PREPARED, self::STAGE_ARRIVED], true));

        return view('doctor.queue.index', [
            'rows' => $rows,
            'nextId' => $next['appointment']->id ?? null,
            'counts' => [
                'total' => $rows->count(),
                'waiting' => $rows->whereIn('stage', [self::STAGE_ARRIVED, self::STAGE_PREPARED, self::STAGE_WRITING])->count(),
                'expected' => $rows->whereIn('stage', [self::STAGE_EXPECTED, self::STAGE_LATE])->count(),
                'done' => $rows->where('stage', self::STAGE_DONE)->count(),
            ],
            'canMarkArrival' => $this->access->canActFor($user, $profile, DoctorAccess::MARK_ARRIVALS),
            'canWrite' => $this->access->canActFor($user, $profile, DoctorAccess::WRITE_PRESCRIPTIONS),
            'canPrepare' => $this->workspace->inAssistantWorkspace() && $this->access->canActFor($user, $profile, DoctorAccess::PREPARE_PRESCRIPTIONS),
            'canViewPayments' => $canViewPayments,
            'doctorProfile' => $profile,
        ]);
    }

    /**
     * Where the patient is today. A final prescription or a completed appointment is done; otherwise the furthest
     * step reached: a prescription the doctor has started, a visit the assistant prepared, an arrival, or nothing
     * yet (late once the slot has ended).
     */
    private function stageOf(Appointment $appointment, ?Prescription $final, ?Prescription $draft): string
    {
        return match (true) {
            $final !== null || $appointment->status === 'completed' => self::STAGE_DONE,
            $draft !== null && $draft->author_id !== null => self::STAGE_WRITING,
            $draft !== null && $draft->prepared_at !== null => self::STAGE_PREPARED,
            $appointment->arrived_at !== null => self::STAGE_ARRIVED,
            $appointment->slot->ends_at->isPast() => self::STAGE_LATE,
            default => self::STAGE_EXPECTED,
        };
    }
}
