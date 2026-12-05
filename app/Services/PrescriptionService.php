<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\AppointmentNotification;
use App\Models\DoctorProfile;
use App\Models\DoctorWorkspaceEvent;
use App\Models\Prescription;
use App\Models\PrescriptionPad;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Writing prescriptions. Only the doctor writes (DoctorAccess::WRITE_PRESCRIPTIONS); assistants only view and print.
 *
 * Lock order: appointment, then prescription(s). Every check is repeated after locking, so a double click or two
 * tabs cannot create two drafts or finalise twice; the generated unique columns are the last guard.
 */
class PrescriptionService
{
    public function __construct(
        private readonly DoctorWorkspace $workspace,
        private readonly DoctorWorkspaceEventService $events,
        private readonly AppointmentNotificationService $notifications,
        private readonly MedicineSafety $safety,
    ) {}

    /**
     * Create the appointment's draft with the given content. When a draft already exists it is updated instead.
     *
     * @param  array<string, mixed>  $content  Validated fields and items (see SavePrescriptionRequest).
     */
    public function createDraft(User $actor, Appointment $appointment, array $content, ?DoctorProfile $doctorProfile = null): Prescription
    {
        $doctorProfile = $this->workspace->authorize($actor, $doctorProfile, DoctorAccess::WRITE_PRESCRIPTIONS);

        return DB::transaction(function () use ($actor, $appointment, $content, $doctorProfile): Prescription {
            $locked = $this->lockAppointment($doctorProfile, $appointment->id);

            $prescription = Prescription::query()
                ->where('appointment_id', $locked->id)
                ->where('status', Prescription::STATUS_DRAFT)
                ->lockForUpdate()
                ->first();

            if ($prescription === null) {
                if (Prescription::query()->where('appointment_id', $locked->id)->current()->exists()) {
                    throw ValidationException::withMessages(['prescription' => 'This appointment already has a final prescription. Revise it to make changes.']);
                }

                $prescription = new Prescription;
                $prescription->forceFill([
                    'appointment_id' => $locked->id,
                    'doctor_profile_id' => $doctorProfile->id,
                    'patient_id' => $locked->patient_id,
                    'doctor_location_id' => $locked->slot->doctor_location_id,
                    'author_id' => $actor->id,
                ]);
            }

            // A draft an assistant prepared has no author until the doctor first saves it.
            $prescription->author_id ??= $actor->id;
            $this->fill($prescription, $content);

            return $prescription;
        });
    }

    /**
     * Save changes to a draft.
     *
     * @param  array<string, mixed>  $content
     */
    public function updateDraft(User $actor, Prescription $prescription, array $content, ?DoctorProfile $doctorProfile = null): Prescription
    {
        $doctorProfile = $this->workspace->authorize($actor, $doctorProfile, DoctorAccess::WRITE_PRESCRIPTIONS);

        return DB::transaction(function () use ($actor, $prescription, $content, $doctorProfile): Prescription {
            $locked = $this->lockDraft($doctorProfile, $prescription->id);
            $locked->author_id ??= $actor->id;
            $this->fill($locked, $content);

            return $locked;
        });
    }

    /**
     * Prepare the visit before the doctor sees the patient: age, sex, vitals, complaints, allergies and conditions on
     * the appointment's draft (created when there is none). Nothing the doctor wrote (diagnosis, medicines, advice)
     * is touched, and only the doctor can finalise.
     *
     * @param  array<string, mixed>  $intake  Validated intake fields (see SavePrescriptionIntakeRequest).
     */
    public function saveIntake(User $actor, Appointment $appointment, array $intake, ?DoctorProfile $doctorProfile = null): Prescription
    {
        $doctorProfile = $this->workspace->authorize($actor, $doctorProfile, DoctorAccess::PREPARE_PRESCRIPTIONS);

        return DB::transaction(function () use ($actor, $appointment, $intake, $doctorProfile): Prescription {
            $locked = $this->lockAppointment($doctorProfile, $appointment->id);

            $prescription = Prescription::query()
                ->where('appointment_id', $locked->id)
                ->where('status', Prescription::STATUS_DRAFT)
                ->lockForUpdate()
                ->first();

            if ($prescription === null) {
                if (Prescription::query()->where('appointment_id', $locked->id)->current()->exists()) {
                    throw ValidationException::withMessages(['prescription' => 'The doctor has already finalised the prescription for this visit.']);
                }

                $prescription = new Prescription;
                $prescription->forceFill([
                    'appointment_id' => $locked->id,
                    'doctor_profile_id' => $doctorProfile->id,
                    'patient_id' => $locked->patient_id,
                    'doctor_location_id' => $locked->slot->doctor_location_id,
                ]);
            }

            $this->fillIntake($prescription, collect($intake)->only(Prescription::INTAKE_FIELDS)->all());
            $prescription->forceFill(['prepared_by' => $actor->id, 'prepared_at' => now()])->save();

            $this->events->record($actor, $doctorProfile, DoctorWorkspaceEvent::ACTION_PRESCRIPTION_PREPARED, appointment: $locked, context: [
                'prescription_id' => $prescription->id,
            ]);

            return $prescription;
        });
    }

    /**
     * Finalise a draft: it gets its number and a copy of the doctor's pad, and can no longer change. A revision
     * replaces the version it corrects.
     */
    public function finalise(User $actor, Prescription $prescription, ?DoctorProfile $doctorProfile = null, bool $safetyChecked = false): Prescription
    {
        $doctorProfile = $this->workspace->authorize($actor, $doctorProfile, DoctorAccess::WRITE_PRESCRIPTIONS);

        return DB::transaction(function () use ($actor, $prescription, $doctorProfile, $safetyChecked): Prescription {
            $appointment = $this->lockAppointment($doctorProfile, (int) $prescription->appointment_id);
            $locked = $this->lockDraft($doctorProfile, $prescription->id);

            if (! $locked->items()->exists() && blank($locked->advice)) {
                throw ValidationException::withMessages(['items' => 'Add at least one medicine or some advice before finalising.']);
            }

            // Allergy and duplicate warnings stop finalising until the doctor confirms they checked them.
            $warnings = $this->safety->warnings($doctorProfile, $locked->allergies, $locked->items()->pluck('medicine')->all());
            if ($warnings !== [] && ! $safetyChecked) {
                throw ValidationException::withMessages(['safety' => $warnings]);
            }

            if ($locked->revision_of_id !== null) {
                $previous = Prescription::query()->whereKey($locked->revision_of_id)->lockForUpdate()->firstOrFail();
                $previous->forceFill(['superseded_at' => now()])->save();
            }

            $finalisedAt = now();
            $locked->forceFill([
                'status' => Prescription::STATUS_FINAL,
                'number' => Prescription::numberFor($locked->id, $finalisedAt),
                'finalised_at' => $finalisedAt,
                'author_id' => $actor->id,
                'pad' => $this->padSnapshot($doctorProfile, $locked),
            ])->save();

            $this->events->record($actor, $doctorProfile, DoctorWorkspaceEvent::ACTION_PRESCRIPTION_FINALISED, appointment: $appointment, context: [
                'prescription_id' => $locked->id,
                'prescription_number' => $locked->number,
                'prescription_version' => $locked->version,
                'safety_warnings' => count($warnings),
            ]);

            // Email (and SMS if opted in) to the patient once this commits; never with the prescription's contents.
            $this->notifications->record(
                $appointment,
                AppointmentNotification::TYPE_PRESCRIPTION_READY,
                AppointmentNotification::TYPE_PRESCRIPTION_READY.':'.$locked->id,
                ['prescription_id' => $locked->id],
            );

            return $locked;
        });
    }

    /**
     * Start a correction of the current final prescription: a new draft with the same content. The final version
     * stays valid until the revision is finalised. An existing revision draft is returned rather than duplicated.
     */
    public function revise(User $actor, Prescription $prescription, ?DoctorProfile $doctorProfile = null): Prescription
    {
        $doctorProfile = $this->workspace->authorize($actor, $doctorProfile, DoctorAccess::WRITE_PRESCRIPTIONS);

        return DB::transaction(function () use ($actor, $prescription, $doctorProfile): Prescription {
            $this->lockAppointment($doctorProfile, (int) $prescription->appointment_id);
            $original = Prescription::query()
                ->whereKey($prescription->id)
                ->where('doctor_profile_id', $doctorProfile->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $original->isFinal() || $original->isSuperseded()) {
                throw ValidationException::withMessages(['prescription' => 'Only the current final prescription can be revised.']);
            }

            $existing = Prescription::query()
                ->where('appointment_id', $original->appointment_id)
                ->where('status', Prescription::STATUS_DRAFT)
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            $revision = $original->replicate(['status', 'number', 'pad', 'finalised_at', 'superseded_at', 'open_draft_appointment_id', 'current_final_appointment_id']);
            $revision->forceFill([
                'status' => Prescription::STATUS_DRAFT,
                'version' => $original->version + 1,
                'revision_of_id' => $original->id,
                'author_id' => $actor->id,
            ])->save();

            foreach ($original->items as $item) {
                $revision->items()->create($item->only($item->getFillable()));
            }

            return $revision;
        });
    }

    /**
     * Throw a draft away. Final prescriptions are never deleted.
     */
    public function discard(User $actor, Prescription $prescription, ?DoctorProfile $doctorProfile = null): void
    {
        $doctorProfile = $this->workspace->authorize($actor, $doctorProfile, DoctorAccess::WRITE_PRESCRIPTIONS);

        DB::transaction(function () use ($prescription, $doctorProfile): void {
            $this->lockDraft($doctorProfile, $prescription->id)->delete();
        });
    }

    /**
     * @param  array<string, mixed>  $content
     */
    private function fill(Prescription $prescription, array $content): void
    {
        $this->fillIntake($prescription, $content);
        $prescription->fill(collect($content)->only(array_diff($prescription->getFillable(), Prescription::INTAKE_FIELDS))->all());
        $prescription->save();

        $prescription->items()->delete();
        collect($content['items'] ?? [])
            ->filter(fn (array $item): bool => filled($item['medicine'] ?? null))
            ->values()
            ->each(fn (array $item, int $index) => $prescription->items()->create([
                'position' => $index + 1,
                'medicine' => trim($item['medicine']),
                'dose' => filled($item['dose'] ?? null) ? trim($item['dose']) : null,
                'timing' => $item['timing'] ?? null,
                'duration_value' => ($item['duration_unit'] ?? null) === 'continue' ? null : ($item['duration_value'] ?? null),
                'duration_unit' => $item['duration_unit'] ?? null,
                'instructions' => filled($item['instructions'] ?? null) ? trim($item['instructions']) : null,
            ]));
    }

    /**
     * Age, sex, vitals, complaints, allergies and conditions. Allergies and conditions are also kept on the patient's
     * record, so the next prescription (with any doctor caring for them) starts with them.
     *
     * @param  array<string, mixed>  $content
     */
    private function fillIntake(Prescription $prescription, array $content): void
    {
        $prescription->fill(collect($content)->only(array_diff(Prescription::INTAKE_FIELDS, ['vitals']))->all());

        if (array_key_exists('vitals', $content)) {
            $vitals = collect($content['vitals'] ?? [])
                ->only(array_keys(Prescription::VITALS))
                ->map(fn (mixed $value): ?string => filled($value) ? trim((string) $value) : null)
                ->filter()
                ->all();
            $prescription->vitals = $vitals === [] ? null : $vitals;
        }

        $alerts = collect($content)->only(['allergies', 'chronic_conditions']);

        if ($alerts->isNotEmpty()) {
            $patient = User::query()->whereKey($prescription->patient_id)->lockForUpdate()->firstOrFail();
            $patient->forceFill($alerts->map(fn (?string $value): ?string => filled($value) ? trim($value) : null)->all())->save();
        }
    }

    /**
     * The appointment, locked, after checking it belongs to the doctor and a prescription may be written for it.
     */
    private function lockAppointment(DoctorProfile $doctorProfile, int $appointmentId): Appointment
    {
        $appointment = Appointment::query()->whereKey($appointmentId)->with('slot')->lockForUpdate()->first();
        $this->workspace->ensureBelongs($doctorProfile, $appointment?->slot?->doctor_profile_id);

        if (! in_array($appointment->status, Prescription::WRITABLE_APPOINTMENT_STATUSES, true)) {
            throw ValidationException::withMessages(['prescription' => 'Prescriptions can only be written for confirmed or completed appointments.']);
        }

        return $appointment;
    }

    private function lockDraft(DoctorProfile $doctorProfile, int $prescriptionId): Prescription
    {
        $prescription = Prescription::query()->whereKey($prescriptionId)->lockForUpdate()->first();
        $this->workspace->ensureBelongs($doctorProfile, $prescription?->doctor_profile_id);

        if (! $prescription->isDraft()) {
            throw ValidationException::withMessages(['prescription' => 'This prescription is final and can no longer be changed.']);
        }

        return $prescription;
    }

    /**
     * The doctor's pad as it is now, with its images copied next to the prescription so replacing them on the pad
     * later does not change this prescription.
     *
     * @return array<string, mixed>
     */
    private function padSnapshot(DoctorProfile $doctorProfile, Prescription $prescription): array
    {
        $pad = PrescriptionPad::forDoctor($doctorProfile->loadMissing(['user', 'prescriptionPad']));
        $snapshot = collect($pad->getAttributes())->only($pad->getFillable())->all();
        $disk = Storage::disk(PrescriptionPadImageStorage::DISK);

        foreach (['logo_path', 'signature_path'] as $column) {
            $source = $pad->getAttribute($column);
            $snapshot[$column] = null;

            if ($source !== null && $disk->exists($source)) {
                $target = PrescriptionPad::IMAGE_DIRECTORY.'/prescriptions/'.$prescription->id.'-'.basename($source);
                $disk->copy($source, $target);
                $snapshot[$column] = $target;
            }
        }

        return $snapshot;
    }
}
