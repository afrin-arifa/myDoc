<?php

namespace App\Models;

use App\Models\Concerns\HasUrlKey;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A medicine on a doctor's own list, offered in the prescription writer's dropdown: its form (tablet, capsule,
 * syrup…), name, strength, company and generic name, plus an optional usual dose, timing and duration. The printed
 * name ("Tab. Napa 500 mg") is kept in `label` and is unique per doctor.
 *
 * The doctor and their assistants keep the list. Prescriptions store the printed name as text, so editing or
 * deleting a list entry never changes a prescription already given. Entries from the starter list are is_common
 * until edited.
 */
#[Fillable(['form', 'name', 'strength', 'generic_name', 'company', 'default_dose', 'default_timing', 'default_duration_value', 'default_duration_unit'])]
class DoctorMedicine extends Model
{
    use HasUrlKey;

    public const MAX_PER_DOCTOR = 2000;

    /**
     * Dosage forms: label for the form, abbreviation as printed before the name.
     *
     * @var array<string, array{label: string, print: string}>
     */
    public const FORMS = [
        'tablet' => ['label' => 'Tablet', 'print' => 'Tab.'],
        'capsule' => ['label' => 'Capsule', 'print' => 'Cap.'],
        'syrup' => ['label' => 'Syrup', 'print' => 'Syp.'],
        'suspension' => ['label' => 'Suspension', 'print' => 'Susp.'],
        'injection' => ['label' => 'Injection', 'print' => 'Inj.'],
        'drops' => ['label' => 'Drops', 'print' => 'Drop'],
        'cream' => ['label' => 'Cream', 'print' => 'Cream'],
        'ointment' => ['label' => 'Ointment', 'print' => 'Oint.'],
        'gel' => ['label' => 'Gel', 'print' => 'Gel'],
        'lotion' => ['label' => 'Lotion', 'print' => 'Lotion'],
        'inhaler' => ['label' => 'Inhaler', 'print' => 'Inh.'],
        'spray' => ['label' => 'Spray', 'print' => 'Spray'],
        'suppository' => ['label' => 'Suppository', 'print' => 'Supp.'],
        'sachet' => ['label' => 'Sachet', 'print' => 'Sachet'],
        'powder' => ['label' => 'Powder', 'print' => 'Powder'],
    ];

    protected static function booted(): void
    {
        static::saving(function (DoctorMedicine $medicine): void {
            $medicine->label = self::labelFor($medicine->form, (string) $medicine->name, $medicine->strength);
        });
    }

    public function doctorProfile(): BelongsTo
    {
        return $this->belongsTo(DoctorProfile::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * The printed name: form abbreviation, name and strength, e.g. "Tab. Napa 500 mg".
     */
    public static function labelFor(?string $form, string $name, ?string $strength): string
    {
        return self::cleanName(implode(' ', array_filter([self::FORMS[$form]['print'] ?? null, $name, $strength], fn (?string $part): bool => filled($part))));
    }

    /**
     * Single spaces, no leading or trailing space.
     */
    public static function cleanName(string $name): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $name));
    }

    public function formLabel(): ?string
    {
        return self::FORMS[$this->form]['label'] ?? null;
    }

    /**
     * The usual dose, timing and duration as shown in the list, e.g. "1+0+1 · After meal · 7 days".
     */
    public function defaultsLabel(): string
    {
        $duration = match (true) {
            $this->default_duration_unit === 'continue' => PrescriptionItem::DURATION_UNITS['continue']['label'],
            $this->default_duration_value !== null && isset(PrescriptionItem::DURATION_UNITS[$this->default_duration_unit]) => $this->default_duration_value.' '.PrescriptionItem::DURATION_UNITS[$this->default_duration_unit]['label'],
            default => null,
        };

        return collect([$this->default_dose, PrescriptionItem::TIMINGS[$this->default_timing]['label'] ?? null, $duration])
            ->filter(fn (?string $part): bool => filled($part))
            ->implode(' · ');
    }

    /**
     * Generic name and company, e.g. "Paracetamol · Beximco Pharmaceuticals".
     */
    public function detailsLabel(): string
    {
        return collect([$this->generic_name, $this->company])->filter(fn (?string $part): bool => filled($part))->implode(' · ');
    }

    /**
     * What the writer's dropdown needs for this medicine.
     *
     * @return array{name: string, details: string, dose: ?string, timing: ?string, duration_value: ?int, duration_unit: ?string}
     */
    public function forWriter(): array
    {
        return [
            'name' => $this->label,
            'details' => $this->detailsLabel(),
            'generic' => $this->generic_name,
            'dose' => $this->default_dose,
            'timing' => $this->default_timing,
            'duration_value' => $this->default_duration_value,
            'duration_unit' => $this->default_duration_unit,
        ];
    }

    protected function casts(): array
    {
        return [
            'default_duration_value' => 'integer',
            'is_common' => 'boolean',
        ];
    }
}
