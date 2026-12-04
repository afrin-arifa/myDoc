<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Prescription;
use App\Models\User;
use App\Services\PrescriptionSheet;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Every final prescription on the platform, read only: search, view and print. Drafts stay private to the doctor.
 */
class AdminPrescriptionController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $search = $filters['search'] ?? null;
        $patientNumber = User::normalizePatientNumber($search);

        $prescriptions = Prescription::query()
            ->where('status', Prescription::STATUS_FINAL)
            ->with(['patient:id,name,patient_number', 'doctorProfile.user:id,name'])
            ->when($filters['from'] ?? null, fn (Builder $query, string $from) => $query->whereDate('finalised_at', '>=', $from))
            ->when($filters['to'] ?? null, fn (Builder $query, string $to) => $query->whereDate('finalised_at', '<=', $to))
            ->when($search, fn (Builder $query) => $query->where(fn (Builder $matches) => $matches
                ->where('number', 'like', "%{$search}%")
                ->orWhereHas('patient', fn (Builder $patients) => $patients
                    ->where('name', 'like', "%{$search}%")
                    ->when($patientNumber, fn (Builder $numbers) => $numbers->orWhere('patient_number', $patientNumber)))
                ->orWhereHas('doctorProfile.user', fn (Builder $doctors) => $doctors->where('name', 'like', "%{$search}%"))))
            ->latest('finalised_at')
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('admin.prescriptions.index', compact('prescriptions', 'filters'));
    }

    public function show(Prescription $prescription, PrescriptionSheet $sheet): View
    {
        Gate::authorize('view', $prescription);

        return view('admin.prescriptions.show', ['prescription' => $prescription->load('appointment'), ...$sheet->for($prescription)]);
    }

    public function print(Prescription $prescription, PrescriptionSheet $sheet): View
    {
        Gate::authorize('view', $prescription);

        return view('prescriptions.print', [
            'prescription' => $prescription,
            'backUrl' => route('admin.prescriptions.show', $prescription),
            ...$sheet->for($prescription),
        ]);
    }
}
