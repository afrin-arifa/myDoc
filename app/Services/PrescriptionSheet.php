<?php

namespace App\Services;

use App\Models\DoctorLocation;
use App\Models\Prescription;
use App\Models\PrescriptionPad;

/**
 * Everything the printed page of a prescription needs besides the prescription itself: the pad (the copy taken
 * when it was finalised, or the doctor's current pad for a draft), its images embedded as data URIs, the chamber
 * and the doctor's name. Prepared here so the views never touch the database or the disk.
 */
class PrescriptionSheet
{
    public function __construct(private readonly PrescriptionPadImageStorage $images) {}

    /**
     * @return array{pad: PrescriptionPad, logoSrc: ?string, signatureSrc: ?string, location: ?DoctorLocation, doctorName: string}
     */
    public function for(Prescription $prescription): array
    {
        $prescription->loadMissing(['doctorProfile.user', 'doctorProfile.prescriptionPad', 'location', 'patient', 'items']);
        $pad = $prescription->padForPrint();

        return [
            'pad' => $pad,
            'logoSrc' => $this->images->dataUri($pad->logo_path),
            'signatureSrc' => $this->images->dataUri($pad->signature_path),
            'location' => $prescription->location,
            'doctorName' => $prescription->doctorProfile->user->name,
        ];
    }
}
