<?php

namespace App\Services;

use App\Models\DoctorProfile;
use App\Models\DoctorTest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Keeps a doctor's test list. The doctor and their assigned assistants may change it (DoctorAccess::MANAGE_TESTS).
 * Names are unique per doctor, ignoring case and extra spaces.
 */
class DoctorTestService
{
    public function __construct(private readonly DoctorWorkspace $workspace) {}

    public function add(User $actor, DoctorProfile $doctorProfile, string $name): DoctorTest
    {
        $doctorProfile = $this->workspace->authorize($actor, $doctorProfile, DoctorAccess::MANAGE_TESTS);

        return DB::transaction(function () use ($actor, $doctorProfile, $name): DoctorTest {
            $this->lockList($doctorProfile);
            $name = DoctorTest::cleanName($name);

            if ($name === '') {
                throw ValidationException::withMessages(['name' => 'Type the test name.']);
            }

            if ($doctorProfile->tests()->whereRaw('lower(name) = ?', [mb_strtolower($name)])->exists()) {
                throw ValidationException::withMessages(['name' => '"'.$name.'" is already on the test list.']);
            }

            if ($doctorProfile->tests()->count() >= DoctorTest::MAX_PER_DOCTOR) {
                throw ValidationException::withMessages(['name' => 'This test list is full ('.DoctorTest::MAX_PER_DOCTOR.'). Remove tests you no longer use.']);
            }

            $test = $doctorProfile->tests()->make(['name' => $name]);
            $test->created_by = $actor->id;
            $test->save();

            return $test;
        });
    }

    public function delete(User $actor, DoctorTest $test): void
    {
        $this->workspace->authorize($actor, $test->doctorProfile, DoctorAccess::MANAGE_TESTS);
        $test->delete();
    }

    /**
     * Remove every test that came from the specialty starter list. Returns how many were removed.
     */
    public function removeCommon(User $actor, DoctorProfile $doctorProfile): int
    {
        $doctorProfile = $this->workspace->authorize($actor, $doctorProfile, DoctorAccess::MANAGE_TESTS);

        return DB::transaction(function () use ($doctorProfile): int {
            $this->lockList($doctorProfile);

            return $doctorProfile->tests()->where('is_common', true)->delete();
        });
    }

    /**
     * Add the common tests for the doctor's current specialties that are missing. Returns how many were added.
     */
    public function restoreCommon(User $actor, DoctorProfile $doctorProfile): int
    {
        $doctorProfile = $this->workspace->authorize($actor, $doctorProfile, DoctorAccess::MANAGE_TESTS);

        return DB::transaction(function () use ($doctorProfile): int {
            $this->lockList($doctorProfile);

            return CommonInvestigations::addTo($doctorProfile);
        });
    }

    /**
     * Changes to one doctor's list run one at a time, so two people cannot add the same test at once.
     */
    private function lockList(DoctorProfile $doctorProfile): void
    {
        DoctorProfile::query()->whereKey($doctorProfile->id)->lockForUpdate()->first();
    }
}
