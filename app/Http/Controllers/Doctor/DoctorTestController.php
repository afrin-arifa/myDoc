<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Controller;
use App\Http\Requests\Doctor\SaveDoctorTestRequest;
use App\Models\DoctorProfile;
use App\Models\DoctorTest;
use App\Services\CommonInvestigations;
use App\Services\DoctorAccess;
use App\Services\DoctorTestService;
use App\Services\DoctorWorkspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * "My tests": the doctor's test list, kept by the doctor and their assistants (in the assistant workspace). Adding
 * also answers JSON, so the prescription writer can add a test without leaving the page.
 */
class DoctorTestController extends Controller
{
    public function __construct(
        private readonly DoctorWorkspace $workspace,
        private readonly DoctorTestService $tests,
    ) {}

    public function index(Request $request): View
    {
        $profile = $this->contextFor($request);
        $profile->loadMissing('specialties:id,name');
        $common = CommonInvestigations::forProfile($profile);
        $onList = $profile->tests()->pluck('name')->map(fn (string $name): string => mb_strtolower($name))->flip();

        return view('doctor.tests.index', [
            'tests' => $profile->tests()->orderBy('name')->get(),
            'specialty' => $profile->specialties->pluck('name')->implode(', '),
            'commonCount' => $profile->tests()->where('is_common', true)->count(),
            'commonMissing' => $common->reject(fn (string $name): bool => $onList->has(mb_strtolower($name)))->count(),
        ]);
    }

    public function store(SaveDoctorTestRequest $request): JsonResponse|RedirectResponse
    {
        $test = $this->tests->add($request->user(), $this->contextFor($request), $request->validated('name'));

        if ($request->expectsJson()) {
            return response()->json(['test' => $test->name], 201);
        }

        return back()->with('status', '"'.$test->name.'" added to the test list.');
    }

    public function destroy(Request $request, DoctorTest $test): RedirectResponse
    {
        $profile = $this->contextFor($request);
        $this->workspace->ensureBelongs($profile, $test->doctor_profile_id);
        $this->tests->delete($request->user(), $test);

        return back()->with('status', '"'.$test->name.'" removed from the list. Prescriptions already written keep it.');
    }

    public function removeCommon(Request $request): RedirectResponse
    {
        $removed = $this->tests->removeCommon($request->user(), $this->contextFor($request));

        return back()->with('status', $removed.' common '.Str::plural('test', $removed).' removed. Tests you added are kept.');
    }

    public function restoreCommon(Request $request): RedirectResponse
    {
        $added = $this->tests->restoreCommon($request->user(), $this->contextFor($request));

        return back()->with('status', $added === 0 ? 'All common tests are already on the list.' : $added.' common '.Str::plural('test', $added).' added.');
    }

    private function contextFor(Request $request): DoctorProfile
    {
        $profile = $this->workspace->forRequest($request, DoctorAccess::MANAGE_TESTS);
        abort_unless($profile !== null, 403);

        return $profile;
    }
}
