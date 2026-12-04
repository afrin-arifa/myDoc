<?php

namespace App\Http\Controllers;

use App\Models\Prescription;
use App\Services\PrescriptionSheet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * A patient's own final prescriptions: listed with their medical records, viewed and printed.
 */
class PatientPrescriptionController extends Controller
{
    public function show(Request $request, Prescription $prescription, PrescriptionSheet $sheet): View
    {
        Gate::authorize('view', $prescription);
        $prescription->load(['appointment']);

        return view('patient.prescriptions.show', [
            'prescription' => $prescription,
            'replacement' => $prescription->isSuperseded()
                ? Prescription::query()->where('appointment_id', $prescription->appointment_id)->current()->first(['id', 'number'])
                : null,
            ...$sheet->for($prescription),
        ]);
    }

    public function print(Request $request, Prescription $prescription, PrescriptionSheet $sheet): View
    {
        Gate::authorize('view', $prescription);

        return view('prescriptions.print', [
            'prescription' => $prescription,
            'backUrl' => route('patient.prescriptions.show', $prescription),
            ...$sheet->for($prescription),
        ]);
    }
}
