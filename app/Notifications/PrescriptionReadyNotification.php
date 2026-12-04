<?php

namespace App\Notifications;

use App\Models\Appointment;
use App\Models\Prescription;

/**
 * Tells the patient their doctor has issued a prescription and where to find it. The email never contains the
 * prescription itself (medicines, diagnosis or advice): the patient signs in to view or print it.
 */
class PrescriptionReadyNotification extends AppointmentMailNotification
{
    public function __construct(Appointment $appointment, public int $prescriptionId)
    {
        parent::__construct($appointment);
    }

    protected function subject(): string
    {
        return 'Your prescription is ready – '.$this->appointment->reference();
    }

    protected function tone(): string
    {
        return 'success';
    }

    protected function heading(): string
    {
        return 'Your prescription is ready';
    }

    protected function introduction(): string
    {
        return $this->doctorName().' has issued your prescription for this appointment. Sign in to view it, print it or save it as a PDF.';
    }

    /**
     * @return array<string, string>
     */
    protected function details(): array
    {
        return [
            'Reference' => $this->appointment->reference(),
            'Doctor' => $this->doctorName(),
            'Patient' => $this->appointment->patient->name,
            'Appointment date' => $this->date($this->appointment->slot),
        ];
    }

    protected function actionUrl(): string
    {
        return route('patient.prescriptions.show', Prescription::urlKey($this->prescriptionId));
    }

    protected function actionLabel(): string
    {
        return 'View prescription';
    }
}
