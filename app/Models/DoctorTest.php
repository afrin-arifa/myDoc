<?php

namespace App\Models;

use App\Models\Concerns\HasUrlKey;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A test (investigation) on a doctor's own list, offered as a tick box in the prescription writer. The doctor and
 * their assistants keep the list. Prescriptions store investigations as text, so removing a test never changes a
 * prescription already given. Tests from the specialty starter list are is_common.
 */
#[Fillable(['name'])]
class DoctorTest extends Model
{
    use HasUrlKey;

    /**
     * A list larger than this is a mistake (or abuse), and too long to tick through.
     */
    public const MAX_PER_DOCTOR = 500;

    public const NAME_MAX_LENGTH = 100;

    public function doctorProfile(): BelongsTo
    {
        return $this->belongsTo(DoctorProfile::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * The name as stored: single spaces, no separators that would split it into several tests in the writer.
     */
    public static function cleanName(string $name): string
    {
        return trim((string) preg_replace('/[\s,;]+/u', ' ', $name), " \t-•*.");
    }

    protected function casts(): array
    {
        return [
            'is_common' => 'boolean',
        ];
    }
}
