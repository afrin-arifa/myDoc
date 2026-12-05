<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Controller;
use App\Http\Requests\Doctor\SavePrescriptionRequest;
use App\Models\Appointment;
use App\Models\DoctorMedicine;
use App\Models\DoctorProfile;
use App\Models\MedicalDocument;
use App\Models\Prescription;
use App\Models\PrescriptionTemplate;
use App\Models\User;
use App\Services\CommonInvestigations;
use App\Services\CommonPhrases;
use App\Services\DoctorAccess;
use App\Services\DoctorAppointmentService;
use App\Services\DoctorWorkspace;
use App\Services\MedicineSafety;
use App\Services\PrescriptionService;
use App\Services\PrescriptionSheet;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Prescriptions in a doctor's workspace. The doctor writes, finalises and revises them; the doctor and their
 * assistants (in /assistant/doctors/{doctorProfile}/...) view and print them.
 */
class PrescriptionController extends Controller
{
    /**
     * How many earlier prescriptions and reports the patient summary lists.
     */
    private const SUMMARY_LIMIT = 5;

    public function __construct(
        private readonly DoctorWorkspace $workspace,
        private readonly PrescriptionService $prescriptions,
        private readonly DoctorAppointmentService $appointments,
    ) {}

    public function create(Request $request, Appointment $appointment): View|RedirectResponse
    {
        $profile = $this->contextFor($request, DoctorAccess::WRITE_PRESCRIPTIONS, $appointment->slot?->doctor_profile_id);

        $existing = Prescription::query()
            ->where('appointment_id', $appointment->id)
            ->where(fn ($query) => $query->where('status', Prescription::STATUS_DRAFT)->orWhere(fn ($final) => $final->current()))
            ->orderByRaw("case when status = 'draft' then 0 else 1 end")
            ->first();

        if ($existing !== null) {
            return to_route($existing->isDraft() ? 'doctor.prescriptions.edit' : 'doctor.prescriptions.show', $existing);
        }

        if (! in_array($appointment->status, Prescription::WRITABLE_APPOINTMENT_STATUSES, true)) {
            return to_route('doctor.appointments.show', $appointment)->withErrors(['prescription' => 'Prescriptions can only be written for confirmed or completed appointments.']);
        }

        $appointment->load(['patient', 'slot']);
        $last = Prescription::query()
            ->where('doctor_profile_id', $profile->id)
            ->where('patient_id', $appointment->patient_id)
            ->current()
            ->latest('finalised_at')
            ->first();

        $prescription = new Prescription([
            'patient_age' => $last?->patient_age,
            'patient_sex' => $last?->patient_sex,
        ]);
        $prescription->setRelation('appointment', $appointment);
        $prescription->setRelation('patient', $appointment->patient);
        $prescription->setRelation('items', collect());

        // "Copy last prescription": the treatment part of the patient's latest prescription with this doctor. This
        // visit's complaints, findings and vitals are left for the doctor to write.
        if ($request->query('copy') === 'last' && $last !== null) {
            $prescription->fill($last->only(PrescriptionTemplate::FIELDS));
            $prescription->setRelation('items', $last->items()->get()->map(fn ($item) => $item->replicate()));
        }

        return view('doctor.prescriptions.form', [
            'prescription' => $prescription,
            'appointment' => $appointment,
            'lastPrescription' => $last,
            'copied' => $request->query('copy') === 'last' && $last !== null,
            ...$this->writerData($profile, $appointment->patient),
        ]);
    }

    public function store(SavePrescriptionRequest $request, Appointment $appointment): RedirectResponse
    {
        $prescription = $this->prescriptions->createDraft($request->user(), $appointment, $request->validated());

        return $this->afterSave($request, $prescription);
    }

    public function edit(Request $request, Prescription $prescription): View|RedirectResponse
    {
        $this->contextFor($request, DoctorAccess::WRITE_PRESCRIPTIONS, $prescription->doctor_profile_id);

        if (! $prescription->isDraft()) {
            return to_route('doctor.prescriptions.show', $prescription);
        }

        Gate::authorize('update', $prescription);
        $prescription->load(['appointment.slot', 'patient', 'items', 'revisionOf', 'preparer:id,name']);

        return view('doctor.prescriptions.form', [
            'prescription' => $prescription,
            'appointment' => $prescription->appointment,
            'lastPrescription' => null,
            'copied' => false,
            ...$this->writerData($prescription->doctorProfile, $prescription->patient, $prescription),
        ]);
    }

    public function update(SavePrescriptionRequest $request, Prescription $prescription): RedirectResponse
    {
        $prescription = $this->prescriptions->updateDraft($request->user(), $prescription, $request->validated());

        return $this->afterSave($request, $prescription);
    }

    public function show(Request $request, Prescription $prescription, PrescriptionSheet $sheet, DoctorAccess $access): View
    {
        $profile = $this->contextFor($request, DoctorAccess::VIEW_PRESCRIPTIONS, $prescription->doctor_profile_id);
        Gate::authorize('view', [$prescription, $this->workspace->currentDoctorProfile()]);
        $prescription->load(['appointment.slot', 'revisionOf', 'pendingRevision', 'author:id,name']);

        $appointment = $prescription->appointment;
        $canBookFollowUp = $prescription->isFinal()
            && ! $prescription->isSuperseded()
            && $prescription->next_visit_on !== null
            && $appointment->status === 'completed'
            && $this->workspace->routeAvailable('doctor.appointments.create')
            && $access->canActFor($request->user(), $profile, DoctorAccess::BOOK_APPOINTMENTS)
            && ! Appointment::query()->where('follow_up_of_id', $appointment->id)->whereIn('status', Appointment::ACTIVE_STATUSES)->exists();

        return view('doctor.prescriptions.show', [
            'prescription' => $prescription,
            'canBookFollowUp' => $canBookFollowUp,
            'canWrite' => $access->canActFor($request->user(), $profile, DoctorAccess::WRITE_PRESCRIPTIONS),
            'versions' => Prescription::query()
                ->where('appointment_id', $prescription->appointment_id)
                ->where('status', Prescription::STATUS_FINAL)
                ->orderByDesc('version')
                ->get(['id', 'number', 'version', 'finalised_at', 'superseded_at']),
            ...$sheet->for($prescription),
        ]);
    }

    public function print(Request $request, Prescription $prescription, PrescriptionSheet $sheet): View
    {
        $this->contextFor($request, DoctorAccess::VIEW_PRESCRIPTIONS, $prescription->doctor_profile_id);
        Gate::authorize('view', [$prescription, $this->workspace->currentDoctorProfile()]);
        abort_unless($prescription->isFinal(), 404);

        return view('prescriptions.print', [
            'prescription' => $prescription,
            'backUrl' => $this->workspace->url('doctor.prescriptions.show', $prescription),
            'autoPrint' => $request->boolean('auto'),
            ...$sheet->for($prescription),
        ]);
    }

    public function revise(Request $request, Prescription $prescription): RedirectResponse
    {
        $this->contextFor($request, DoctorAccess::WRITE_PRESCRIPTIONS, $prescription->doctor_profile_id);
        $revision = $this->prescriptions->revise($request->user(), $prescription);

        return to_route('doctor.prescriptions.edit', $revision)
            ->with('status', 'Revision started. The current prescription stays valid until you finalise this one.');
    }

    public function destroy(Request $request, Prescription $prescription): RedirectResponse
    {
        $this->contextFor($request, DoctorAccess::WRITE_PRESCRIPTIONS, $prescription->doctor_profile_id);
        $this->prescriptions->discard($request->user(), $prescription);

        return to_route('doctor.appointments.show', Appointment::urlKey((int) $prescription->appointment_id))
            ->with('status', 'Draft prescription discarded.');
    }

    private function afterSave(SavePrescriptionRequest $request, Prescription $prescription): RedirectResponse
    {
        if (! $request->wantsToFinalise()) {
            return to_route('doctor.prescriptions.edit', $prescription)->with('status', 'Draft saved.');
        }

        try {
            $prescription = $this->prescriptions->finalise($request->user(), $prescription, safetyChecked: $request->boolean('safety_checked'));
        } catch (ValidationException $exception) {
            // The draft is saved; show the reason on its own page (going "back" from a new prescription would
            // pass through the create page, which redirects again and drops the message).
            return to_route('doctor.prescriptions.edit', $prescription)->withErrors($exception->errors())->withInput();
        }

        if ($request->wantsToFinishVisit()) {
            $appointment = $prescription->appointment()->first();

            if ($appointment->status === 'confirmed') {
                $this->appointments->complete($request->user(), $appointment);
            }

            return to_route('doctor.prescriptions.print', [$prescription, 'auto' => 1])
                ->with('status', "Visit finished: prescription {$prescription->number} is final and the appointment is completed.");
        }

        return to_route('doctor.prescriptions.show', $prescription)
            ->with('status', "Prescription {$prescription->number} is final. Print it or find it again from the appointment.");
    }

    /**
     * Everything the writer shows besides the prescription: the doctor's templates and medicine list, and the
     * patient's summary (their last prescriptions with this doctor and their latest reports).
     *
     * @return array<string, mixed>
     */
    private function writerData(DoctorProfile $profile, User $patient, ?Prescription $current = null): array
    {
        return [
            'templates' => $profile->prescriptionTemplates()->orderBy('name')->get(['id', 'name', 'content']),
            'medicines' => $profile->medicines()->orderBy('name')->orderBy('label')->get()->map(fn (DoctorMedicine $medicine): array => $medicine->forWriter())->all(),
            'history' => Prescription::query()
                ->where('doctor_profile_id', $profile->id)
                ->where('patient_id', $patient->id)
                ->current()
                ->when($current, fn ($query) => $query->whereKeyNot($current->revision_of_id ?? 0))
                ->with('items:id,prescription_id,medicine,dose,position')
                ->latest('finalised_at')
                ->limit(self::SUMMARY_LIMIT)
                ->get(['id', 'number', 'diagnosis', 'finalised_at']),
            'documents' => MedicalDocument::query()
                ->where('patient_id', $patient->id)
                ->latest()
                ->limit(self::SUMMARY_LIMIT)
                ->get(),
            'testSuggestions' => CommonInvestigations::suggestionsFor($profile),
            'complaintSuggestions' => CommonPhrases::suggestionsFor($profile, CommonPhrases::KIND_COMPLAINTS),
            'adviceSuggestions' => CommonPhrases::suggestionsFor($profile, CommonPhrases::KIND_ADVICE),
            'allergyGroups' => MedicineSafety::ALLERGY_GROUPS,
        ];
    }

    /**
     * The doctor context for the request, after checking the ability, and that the record belongs to it.
     */
    private function contextFor(Request $request, string $ability, int|string|null $recordDoctorProfileId): DoctorProfile
    {
        $profile = $this->workspace->forRequest($request, $ability);
        abort_unless($profile !== null, 403);
        $this->workspace->ensureBelongs($profile, $recordDoctorProfileId);

        return $profile;
    }
}
