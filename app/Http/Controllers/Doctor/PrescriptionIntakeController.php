<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Controller;
use App\Http\Requests\Doctor\SavePrescriptionIntakeRequest;
use App\Models\Appointment;
use App\Models\DoctorProfile;
use App\Models\Prescription;
use App\Services\CommonPhrases;
use App\Services\DoctorAccess;
use App\Services\DoctorWorkspace;
use App\Services\PrescriptionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * "Prepare visit": an assistant enters the patient's age, sex, vitals, complaints, allergies and long-term
 * conditions before the doctor sees them. The doctor then only writes the diagnosis and medicines.
 */
class PrescriptionIntakeController extends Controller
{
    public function __construct(
        private readonly DoctorWorkspace $workspace,
        private readonly PrescriptionService $prescriptions,
    ) {}

    public function edit(Request $request, Appointment $appointment): View|RedirectResponse
    {
        $profile = $this->contextFor($request, $appointment);

        if (! in_array($appointment->status, Prescription::WRITABLE_APPOINTMENT_STATUSES, true)) {
            return redirect($this->workspace->url('doctor.appointments.show', $appointment))
                ->withErrors(['prescription' => 'Visits can only be prepared for confirmed or completed appointments.']);
        }

        if (Prescription::query()->where('appointment_id', $appointment->id)->current()->exists()) {
            return redirect($this->workspace->url('doctor.appointments.show', $appointment))
                ->withErrors(['prescription' => 'The doctor has already finalised the prescription for this visit.']);
        }

        $appointment->load(['patient', 'slot']);
        $draft = Prescription::query()->where('appointment_id', $appointment->id)->where('status', Prescription::STATUS_DRAFT)->first();
        $previous = Prescription::query()
            ->where('doctor_profile_id', $profile->id)
            ->where('patient_id', $appointment->patient_id)
            ->current()
            ->latest('finalised_at')
            ->first(['patient_age', 'patient_sex']);

        return view('doctor.prescriptions.intake', [
            'appointment' => $appointment,
            'patient' => $appointment->patient,
            'intake' => $draft ?? new Prescription(['patient_age' => $previous?->patient_age, 'patient_sex' => $previous?->patient_sex]),
            'doctorProfile' => $profile,
            'complaintSuggestions' => CommonPhrases::suggestionsFor($profile, CommonPhrases::KIND_COMPLAINTS),
        ]);
    }

    public function update(SavePrescriptionIntakeRequest $request, Appointment $appointment): RedirectResponse
    {
        $profile = $this->contextFor($request, $appointment);
        $this->prescriptions->saveIntake($request->user(), $appointment, $request->validated(), $profile);

        return redirect($this->workspace->url('doctor.appointments.show', $appointment))
            ->with('status', 'Visit prepared. '.$profile->user->name.' will see it when writing the prescription.');
    }

    private function contextFor(Request $request, Appointment $appointment): DoctorProfile
    {
        $profile = $this->workspace->forRequest($request, DoctorAccess::PREPARE_PRESCRIPTIONS);
        abort_unless($profile !== null, 403);
        $this->workspace->ensureBelongs($profile, $appointment->slot?->doctor_profile_id);

        return $profile->loadMissing('user');
    }
}
