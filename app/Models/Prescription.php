<?php

namespace App\Models;

use App\Models\Concerns\HasUrlKey;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A prescription a doctor writes for one appointment.
 *
 * Drafts can be edited and discarded. A final prescription never changes: it carries a number (RX-2612-00457), the
 * time it was finalised and a copy of the doctor's pad. A correction is a new draft with revision_of_id set; once that
 * is finalised the earlier version is marked superseded and stays on record.
 */
#[Fillable([
    'patient_age',
    'patient_sex',
    'vitals',
    'allergies',
    'chronic_conditions',
    'complaints',
    'examination',
    'diagnosis',
    'investigations',
    'advice',
    'next_visit',
    'next_visit_on',
])]
class Prescription extends Model
{
    use HasUrlKey;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_FINAL = 'final';

    /**
     * Appointments a prescription may be written for: the visit is confirmed or has taken place.
     *
     * @var list<string>
     */
    public const WRITABLE_APPOINTMENT_STATUSES = ['confirmed', 'completed'];

    /**
     * Vital signs recorded on a prescription: label and unit as printed.
     *
     * @var array<string, array{label: string, unit: string, placeholder: string}>
     */
    public const VITALS = [
        'bp' => ['label' => 'BP', 'unit' => 'mmHg', 'placeholder' => '120/80'],
        'pulse' => ['label' => 'Pulse', 'unit' => '/min', 'placeholder' => '78'],
        'temperature' => ['label' => 'Temp', 'unit' => '°F', 'placeholder' => '98.6'],
        'weight' => ['label' => 'Wt', 'unit' => 'kg', 'placeholder' => '70'],
        'spo2' => ['label' => 'SpO₂', 'unit' => '%', 'placeholder' => '98'],
    ];

    /**
     * @var array<string, string>
     */
    public const SEXES = [
        'male' => 'Male',
        'female' => 'Female',
        'other' => 'Other',
    ];

    /**
     * Fields an assistant may fill in before the visit. Everything else is the doctor's.
     *
     * @var list<string>
     */
    public const INTAKE_FIELDS = ['patient_age', 'patient_sex', 'vitals', 'complaints', 'allergies', 'chronic_conditions'];

    /**
     * One-tap next-visit choices: label printed and days from today.
     *
     * @var array<string, int>
     */
    public const NEXT_VISIT_CHOICES = [
        'After 3 days' => 3,
        'After 7 days' => 7,
        'After 14 days' => 14,
        'After 1 month' => 30,
        'After 3 months' => 90,
    ];

    /**
     * Most medicine lines one prescription may hold.
     */
    public const MAX_ITEMS = 30;

    protected $attributes = [
        'status' => self::STATUS_DRAFT,
        'version' => 1,
    ];

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function doctorProfile(): BelongsTo
    {
        return $this->belongsTo(DoctorProfile::class);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'patient_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(DoctorLocation::class, 'doctor_location_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /**
     * The assistant (or doctor) who entered age, sex, vitals and complaints before the visit.
     */
    public function preparer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prepared_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PrescriptionItem::class)->orderBy('position');
    }

    public function revisionOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'revision_of_id');
    }

    /**
     * The draft that will replace this final prescription, if a revision has been started.
     */
    public function pendingRevision(): HasOne
    {
        return $this->hasOne(self::class, 'revision_of_id')->where('status', self::STATUS_DRAFT);
    }

    /**
     * Final prescriptions that have not been replaced by a newer version.
     *
     * @param  Builder<Prescription>  $query
     */
    public function scopeCurrent(Builder $query): void
    {
        $query->where('prescriptions.status', self::STATUS_FINAL)->whereNull('prescriptions.superseded_at');
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isFinal(): bool
    {
        return $this->status === self::STATUS_FINAL;
    }

    public function isSuperseded(): bool
    {
        return $this->superseded_at !== null;
    }

    /**
     * The printed prescription number, e.g. "RX-2612-00457": year and month of finalising, then the record id.
     */
    public static function numberFor(int $id, \DateTimeInterface $finalisedAt): string
    {
        return 'RX-'.$finalisedAt->format('ym').'-'.str_pad((string) $id, 5, '0', STR_PAD_LEFT);
    }

    /**
     * The pad to print with: the copy taken when it was finalised, or the doctor's current pad for a draft.
     */
    public function padForPrint(): PrescriptionPad
    {
        if ($this->pad === null) {
            return PrescriptionPad::forDoctor($this->doctorProfile);
        }

        $pad = new PrescriptionPad(collect($this->pad)->only((new PrescriptionPad)->getFillable())->all());
        $pad->forceFill([
            'doctor_profile_id' => $this->doctor_profile_id,
            'logo_path' => $this->pad['logo_path'] ?? null,
            'signature_path' => $this->pad['signature_path'] ?? null,
        ]);

        return $pad;
    }

    /**
     * Vital signs that were filled in, as printed ("BP 130/85 mmHg").
     *
     * @return list<string>
     */
    public function vitalLines(): array
    {
        return collect(self::VITALS)
            ->filter(fn (array $vital, string $key): bool => filled($this->vitals[$key] ?? null))
            ->map(fn (array $vital, string $key): string => $vital['label'].' '.$this->vitals[$key].' '.$vital['unit'])
            ->values()
            ->all();
    }

    /**
     * The patient line's sex as printed ("M", "F"), or null.
     */
    public function sexLabel(): ?string
    {
        return match ($this->patient_sex) {
            'male' => 'M',
            'female' => 'F',
            'other' => 'Other',
            default => null,
        };
    }

    protected function casts(): array
    {
        return [
            'vitals' => 'array',
            'pad' => 'array',
            'version' => 'integer',
            'finalised_at' => 'datetime',
            'superseded_at' => 'datetime',
            'prepared_at' => 'datetime',
            'next_visit_on' => 'date',
        ];
    }
}
