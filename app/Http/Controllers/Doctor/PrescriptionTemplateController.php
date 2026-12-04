<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Controller;
use App\Models\DoctorProfile;
use App\Models\Prescription;
use App\Models\PrescriptionTemplate;
use App\Services\DoctorAccess;
use App\Services\DoctorWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The doctor's saved prescription sets: saved from one of their prescriptions, applied in the writer, listed and
 * deleted here. Doctors only, and only their own.
 */
class PrescriptionTemplateController extends Controller
{
    public function __construct(private readonly DoctorWorkspace $workspace) {}

    public function index(Request $request): View
    {
        $profile = $this->ownProfile($request);

        return view('doctor.prescription-templates.index', [
            'templates' => $profile->prescriptionTemplates()->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, Prescription $prescription): RedirectResponse
    {
        $profile = $this->ownProfile($request);
        $this->workspace->ensureBelongs($profile, $prescription->doctor_profile_id);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('prescription_templates', 'name')->where('doctor_profile_id', $profile->id)],
        ], ['name.unique' => 'You already have a template with this name.']);

        if ($profile->prescriptionTemplates()->count() >= PrescriptionTemplate::MAX_PER_DOCTOR) {
            return back()->withErrors(['name' => 'You have reached the limit of '.PrescriptionTemplate::MAX_PER_DOCTOR.' templates. Delete one first.']);
        }

        $prescription->load('items');
        $profile->prescriptionTemplates()->create([
            'name' => trim($validated['name']),
            'content' => PrescriptionTemplate::contentFrom($prescription),
        ]);

        return back()->with('status', 'Saved as template "'.trim($validated['name']).'". Apply it from any new prescription.');
    }

    public function destroy(Request $request, PrescriptionTemplate $template): RedirectResponse
    {
        $profile = $this->ownProfile($request);
        $this->workspace->ensureBelongs($profile, $template->doctor_profile_id);
        $template->delete();

        return back()->with('status', 'Template deleted.');
    }

    private function ownProfile(Request $request): DoctorProfile
    {
        $profile = $this->workspace->forRequest($request, DoctorAccess::WRITE_PRESCRIPTIONS);
        abort_unless($profile !== null, 403);

        return $profile;
    }
}
