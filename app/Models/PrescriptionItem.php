<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One medicine line of a prescription: the medicine as written ("Tab. Napa 500 mg"), the dose pattern
 * (morning + noon + night, e.g. "1+0+1"), when to take it, for how long and any extra instruction. The patient's
 * instructions are printed in Bangla, the medicine name as written.
 */
#[Fillable(['position', 'medicine', 'dose', 'timing', 'duration_value', 'duration_unit', 'instructions'])]
class PrescriptionItem extends Model
{
    /**
     * When to take the medicine: English label for the form, Bangla as printed.
     *
     * @var array<string, array{label: string, bn: string}>
     */
    public const TIMINGS = [
        'after_meal' => ['label' => 'After meal', 'bn' => 'খাবারের পর'],
        'before_meal' => ['label' => 'Before meal', 'bn' => 'খাবারের আগে'],
        'with_meal' => ['label' => 'With meal', 'bn' => 'খাবারের সাথে'],
        'empty_stomach' => ['label' => 'Empty stomach', 'bn' => 'খালি পেটে'],
        'bedtime' => ['label' => 'At bedtime', 'bn' => 'ঘুমানোর আগে'],
        'as_needed' => ['label' => 'When needed', 'bn' => 'প্রয়োজনে'],
    ];

    /**
     * How long: English label for the form, Bangla as printed. "continue" has no number.
     *
     * @var array<string, array{label: string, bn: string}>
     */
    public const DURATION_UNITS = [
        'days' => ['label' => 'days', 'bn' => 'দিন'],
        'weeks' => ['label' => 'weeks', 'bn' => 'সপ্তাহ'],
        'months' => ['label' => 'months', 'bn' => 'মাস'],
        'continue' => ['label' => 'continue', 'bn' => 'চলবে'],
    ];

    /**
     * Dose patterns offered as one-tap choices in the form.
     *
     * @var list<string>
     */
    public const QUICK_DOSES = ['1+0+0', '0+1+0', '0+0+1', '1+0+1', '1+1+1', '1+1+1+1', '½+0+½'];

    private const BANGLA_DIGITS = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];

    public function prescription(): BelongsTo
    {
        return $this->belongsTo(Prescription::class);
    }

    /**
     * The patient's instructions as printed, e.g. "১+০+১ · খাবারের পর · ৫ দিন".
     */
    public function instructionLine(): string
    {
        return collect([
            $this->dose !== null ? self::banglaDigits($this->dose) : null,
            self::TIMINGS[$this->timing]['bn'] ?? null,
            $this->durationLine(),
            $this->instructions,
        ])->filter(fn (?string $part): bool => filled($part))->implode(' · ');
    }

    public function durationLine(): ?string
    {
        if ($this->duration_unit === 'continue') {
            return self::DURATION_UNITS['continue']['bn'];
        }

        if ($this->duration_value === null || ! isset(self::DURATION_UNITS[$this->duration_unit])) {
            return null;
        }

        return self::banglaDigits((string) $this->duration_value).' '.self::DURATION_UNITS[$this->duration_unit]['bn'];
    }

    public static function banglaDigits(string $text): string
    {
        return strtr($text, array_combine(range('0', '9'), self::BANGLA_DIGITS));
    }

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'duration_value' => 'integer',
        ];
    }
}
