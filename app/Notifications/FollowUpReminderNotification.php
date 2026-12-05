<?php

namespace App\Notifications;

use App\Models\Appointment;
use Illuminate\Support\Carbon;

/**
 * Reminds the patient, the day before, that their doctor asked to see them again and they have not booked the visit
 * yet. Only the doctor, the date and the earlier appointment's reference: never the prescription's contents.
 */
class FollowUpReminderNotification extends AppointmentMailNotification
{
    public function __construct(Appointment $appointment, public string $followUpOn)
    {
        parent::__construct($appointment);
    }

    protected function subject(): string
    {
        return 'Time to book your follow-up with '.$this->doctorName();
    }

    protected function tone(): string
    {
        return 'info';
    }

    protected function heading(): string
    {
        return 'Your follow-up visit';
    }

    protected function introduction(): string
    {
        return $this->doctorName().' asked to see you again on '.$this->followUpDate().'. You have not booked this visit yet: choose a time on myDoc.';
    }

    /**
     * @return array<string, string>
     */
    protected function details(): array
    {
        return [
            'Doctor' => $this->doctorName(),
            'Patient' => $this->appointment->patient->name,
            'Follow-up date' => $this->followUpDate(),
            'Earlier visit' => $this->appointment->reference().' · '.$this->date($this->appointment->slot),
        ];
    }

    protected function actionUrl(): string
    {
        $profile = $this->appointment->slot->doctorProfile;

        return $profile->isPubliclyListed() ? route('doctors.show', $profile) : route('patient.appointments.index');
    }

    protected function actionLabel(): string
    {
        return 'Book your visit';
    }

    private function followUpDate(): string
    {
        return Carbon::parse($this->followUpOn, config('app.timezone', 'UTC'))->format('l, F j, Y');
    }
}
