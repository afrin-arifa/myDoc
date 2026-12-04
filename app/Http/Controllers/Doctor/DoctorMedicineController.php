<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Controller;
use App\Http\Requests\Doctor\SaveDoctorMedicineRequest;
use App\Models\DoctorMedicine;
use App\Models\DoctorProfile;
use App\Services\CommonMedicines;
use App\Services\DoctorAccess;
use App\Services\DoctorMedicineService;
use App\Services\DoctorWorkspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * "My medicines": the doctor's medicine list, kept by the doctor and their assistants (in the assistant workspace).
 * Adding also answers JSON, so the prescription writer can add a medicine without leaving the page.
 */
class DoctorMedicineController extends Controller
{
    public function __construct(
        private readonly DoctorWorkspace $workspace,
        private readonly DoctorMedicineService $medicines,
    ) {}

    public function index(Request $request): View
    {
        $profile = $this->contextFor($request);
        $search = $request->validate(['search' => ['nullable', 'string', 'max:100']])['search'] ?? null;

        $commonCount = $profile->medicines()->where('is_common', true)->count();

        return view('doctor.medicines.index', [
            'medicines' => $profile->medicines()
                ->when($search, fn (Builder $query) => $query->where(fn (Builder $matches) => $matches
                    ->where('label', 'like', '%'.$search.'%')
                    ->orWhere('generic_name', 'like', '%'.$search.'%')
                    ->orWhere('company', 'like', '%'.$search.'%')))
                ->orderBy('name')
                ->orderBy('label')
                ->paginate(50)
                ->withQueryString(),
            'search' => $search,
            'total' => $profile->medicines()->count(),
            'commonCount' => $commonCount,
            'commonAvailable' => count(CommonMedicines::LIST),
        ]);
    }

    public function store(SaveDoctorMedicineRequest $request): JsonResponse|RedirectResponse
    {
        $medicine = $this->medicines->add($request->user(), $this->contextFor($request), $request->validated());

        if ($request->expectsJson()) {
            return response()->json(['medicine' => $medicine->forWriter()], 201);
        }

        return back()->with('status', '"'.$medicine->label.'" added to the medicine list.');
    }

    public function update(SaveDoctorMedicineRequest $request, DoctorMedicine $medicine): RedirectResponse
    {
        $profile = $this->contextFor($request);
        $this->workspace->ensureBelongs($profile, $medicine->doctor_profile_id);
        $this->medicines->update($request->user(), $medicine, $request->validated());

        return back()->with('status', '"'.$medicine->label.'" updated.');
    }

    public function destroy(Request $request, DoctorMedicine $medicine): RedirectResponse
    {
        $profile = $this->contextFor($request);
        $this->workspace->ensureBelongs($profile, $medicine->doctor_profile_id);
        $this->medicines->delete($request->user(), $medicine);

        return back()->with('status', '"'.$medicine->label.'" removed from the list. Prescriptions already written keep it.');
    }

    public function removeCommon(Request $request): RedirectResponse
    {
        $removed = $this->medicines->removeCommon($request->user(), $this->contextFor($request));

        return back()->with('status', $removed.' common '.Str::plural('medicine', $removed).' removed. Medicines you added or edited are kept.');
    }

    public function restoreCommon(Request $request): RedirectResponse
    {
        $added = $this->medicines->restoreCommon($request->user(), $this->contextFor($request));

        return back()->with('status', $added === 0 ? 'All common medicines are already on the list.' : $added.' common '.Str::plural('medicine', $added).' added.');
    }

    private function contextFor(Request $request): DoctorProfile
    {
        $profile = $this->workspace->forRequest($request, DoctorAccess::MANAGE_MEDICINES);
        abort_unless($profile !== null, 403);

        return $profile;
    }
}
