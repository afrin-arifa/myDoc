<?php

namespace App\Services;

use App\Models\DoctorMedicine;
use App\Models\DoctorProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Keeps a doctor's medicine list. The doctor and their assigned assistants may change it
 * (DoctorAccess::MANAGE_MEDICINES). Printed names ("Tab. Napa 500 mg") are unique per doctor, ignoring case and
 * extra spaces.
 */
class DoctorMedicineService
{
    public function __construct(private readonly DoctorWorkspace $workspace) {}

    /**
     * @param  array<string, mixed>  $attributes  Validated fields (see SaveDoctorMedicineRequest).
     */
    public function add(User $actor, DoctorProfile $doctorProfile, array $attributes): DoctorMedicine
    {
        $doctorProfile = $this->workspace->authorize($actor, $doctorProfile, DoctorAccess::MANAGE_MEDICINES);

        return DB::transaction(function () use ($actor, $doctorProfile, $attributes): DoctorMedicine {
            $this->lockList($doctorProfile);
            $attributes = $this->clean($attributes);
            $this->ensureUnique($doctorProfile, $attributes);

            if ($doctorProfile->medicines()->count() >= DoctorMedicine::MAX_PER_DOCTOR) {
                throw ValidationException::withMessages(['name' => 'This medicine list is full ('.DoctorMedicine::MAX_PER_DOCTOR.'). Delete medicines you no longer use.']);
            }

            $medicine = $doctorProfile->medicines()->make($attributes);
            $medicine->created_by = $actor->id;
            $medicine->save();

            return $medicine;
        });
    }

    /**
     * Save changes. An edited common medicine becomes the doctor's own, so removing the common medicines keeps it.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function update(User $actor, DoctorMedicine $medicine, array $attributes): DoctorMedicine
    {
        $doctorProfile = $this->workspace->authorize($actor, $medicine->doctorProfile, DoctorAccess::MANAGE_MEDICINES);

        return DB::transaction(function () use ($doctorProfile, $medicine, $attributes): DoctorMedicine {
            $this->lockList($doctorProfile);
            $attributes = $this->clean($attributes);
            $this->ensureUnique($doctorProfile, $attributes, $medicine->id);
            $medicine->fill($attributes);
            $medicine->is_common = false;
            $medicine->save();

            return $medicine;
        });
    }

    public function delete(User $actor, DoctorMedicine $medicine): void
    {
        $this->workspace->authorize($actor, $medicine->doctorProfile, DoctorAccess::MANAGE_MEDICINES);
        $medicine->delete();
    }

    /**
     * Remove every common medicine the doctor has not edited. Returns how many were removed.
     */
    public function removeCommon(User $actor, DoctorProfile $doctorProfile): int
    {
        $doctorProfile = $this->workspace->authorize($actor, $doctorProfile, DoctorAccess::MANAGE_MEDICINES);

        return DB::transaction(function () use ($doctorProfile): int {
            $this->lockList($doctorProfile);

            return $doctorProfile->medicines()->where('is_common', true)->delete();
        });
    }

    /**
     * Add back the common medicines missing from the list. Returns how many were added.
     */
    public function restoreCommon(User $actor, DoctorProfile $doctorProfile): int
    {
        $doctorProfile = $this->workspace->authorize($actor, $doctorProfile, DoctorAccess::MANAGE_MEDICINES);

        return DB::transaction(function () use ($doctorProfile): int {
            $this->lockList($doctorProfile);

            return CommonMedicines::addTo($doctorProfile);
        });
    }

    /**
     * Changes to one doctor's list run one at a time, so two people cannot add the same medicine at once.
     */
    private function lockList(DoctorProfile $doctorProfile): void
    {
        DoctorProfile::query()->whereKey($doctorProfile->id)->lockForUpdate()->first();
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function clean(array $attributes): array
    {
        $text = fn (string $key): ?string => filled($attributes[$key] ?? null) ? DoctorMedicine::cleanName((string) $attributes[$key]) : null;
        $unit = $attributes['default_duration_unit'] ?? null;

        return [
            'form' => $attributes['form'] ?? null,
            'name' => DoctorMedicine::cleanName((string) $attributes['name']),
            'strength' => $text('strength'),
            'generic_name' => $text('generic_name'),
            'company' => $text('company'),
            'default_dose' => $text('default_dose'),
            'default_timing' => $attributes['default_timing'] ?? null,
            'default_duration_value' => $unit === 'continue' || blank($attributes['default_duration_value'] ?? null) ? null : (int) $attributes['default_duration_value'],
            'default_duration_unit' => $unit,
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function ensureUnique(DoctorProfile $doctorProfile, array $attributes, ?int $ignoreId = null): void
    {
        $label = DoctorMedicine::labelFor($attributes['form'], $attributes['name'], $attributes['strength']);
        $exists = $doctorProfile->medicines()
            ->whereRaw('lower(label) = ?', [mb_strtolower($label)])
            ->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages(['name' => '"'.$label.'" is already on the medicine list.']);
        }
    }
}
