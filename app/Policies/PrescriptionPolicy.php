<?php

namespace App\Policies;

use App\Models\DoctorProfile;
use App\Models\Prescription;
use App\Models\User;
use App\Services\DoctorAccess;

/**
 * Prescriptions are written by the doctor and given to the patient.
 *  - Patients see and print only their own final prescriptions (never drafts).
 *  - The doctor sees all of their own, drafts included, and writes them (DoctorAccess::WRITE_PRESCRIPTIONS).
 *  - Doctor Assistants see and print the doctor's final prescriptions, only inside that doctor's workspace: the
 *    caller passes the doctor selected by the workspace URL, which must be the prescription's doctor.
 *  - Admins see and print every final prescription (read only; they never write or revise).
 *  - Deactivated accounts have no access.
 */
class PrescriptionPolicy
{
    public function __construct(private readonly DoctorAccess $access) {}

    public function view(User $user, Prescription $prescription, ?DoctorProfile $doctorProfile = null): bool
    {
        if ($user->deactivated_at !== null) {
            return false;
        }

        return match ($user->role) {
            'patient' => $prescription->isFinal() && (int) $prescription->patient_id === (int) $user->id,
            'doctor' => $this->access->canActFor($user, (int) $prescription->doctor_profile_id, DoctorAccess::VIEW_PRESCRIPTIONS),
            User::ROLE_ASSISTANT => $prescription->isFinal()
                && $doctorProfile !== null
                && (int) $doctorProfile->id === (int) $prescription->doctor_profile_id
                && $this->access->canActFor($user, $doctorProfile, DoctorAccess::VIEW_PRESCRIPTIONS),
            'admin' => $prescription->isFinal(),
            default => false,
        };
    }

    public function update(User $user, Prescription $prescription): bool
    {
        return $user->deactivated_at === null
            && $prescription->isDraft()
            && $this->access->canActFor($user, (int) $prescription->doctor_profile_id, DoctorAccess::WRITE_PRESCRIPTIONS);
    }
}
