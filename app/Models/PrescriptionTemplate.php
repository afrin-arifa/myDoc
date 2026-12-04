<?php

namespace App\Models;

use App\Models\Concerns\HasUrlKey;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A doctor's saved prescription set. Only the reusable parts are kept: diagnosis, investigations, advice, next
 * visit and the medicine lines, never anything about a particular patient (no complaints, findings or vitals).
 *
 * @property array{diagnosis: ?string, investigations: ?string, advice: ?string, next_visit: ?string, items: list<array<string, mixed>>} $content
 */
#[Fillable(['name', 'content'])]
class PrescriptionTemplate extends Model
{
    use HasUrlKey;

    public const MAX_PER_DOCTOR = 100;

    /**
     * Prescription fields a template keeps.
     *
     * @var list<string>
     */
    public const FIELDS = ['diagnosis', 'investigations', 'advice', 'next_visit'];

    public function doctorProfile(): BelongsTo
    {
        return $this->belongsTo(DoctorProfile::class);
    }

    /**
     * The reusable content of a prescription.
     *
     * @return array<string, mixed>
     */
    public static function contentFrom(Prescription $prescription): array
    {
        return [
            ...$prescription->only(self::FIELDS),
            'items' => $prescription->items
                ->map(fn (PrescriptionItem $item): array => $item->only(['medicine', 'dose', 'timing', 'duration_value', 'duration_unit', 'instructions']))
                ->values()
                ->all(),
        ];
    }

    protected function casts(): array
    {
        return [
            'content' => 'array',
        ];
    }
}
