<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A doctor's prescription pad: what is printed around the body of every prescription.
 *
 * In "letterhead" mode myDoc prints the whole page on plain paper: the doctor's English block on the left, the Bangla
 * block on the right (first line of each in large type), the logo, chamber, footer note and signature. In
 * "preprinted" mode the doctor already has paper with their own header, so only the body is printed, inside the
 * margins they set, so it lands below and inside their printed design.
 *
 * A doctor without a saved pad uses defaultFor(): a letterhead built from their profile.
 */
#[Fillable([
    'print_mode',
    'paper_size',
    'header_left',
    'header_right',
    'footer_note',
    'margin_top_mm',
    'margin_bottom_mm',
    'margin_left_mm',
    'margin_right_mm',
])]
class PrescriptionPad extends Model
{
    public const MODE_LETTERHEAD = 'letterhead';

    public const MODE_PREPRINTED = 'preprinted';

    /**
     * @var array<string, string>
     */
    public const MODES = [
        self::MODE_LETTERHEAD => 'Full letterhead',
        self::MODE_PREPRINTED => 'Pre-printed pad',
    ];

    /**
     * Paper sizes and their width and height in millimetres.
     *
     * @var array<string, array{label: string, width: int, height: int}>
     */
    public const PAPER_SIZES = [
        'a4' => ['label' => 'A4', 'width' => 210, 'height' => 297],
        'a5' => ['label' => 'A5', 'width' => 148, 'height' => 210],
        'letter' => ['label' => 'Letter', 'width' => 216, 'height' => 279],
    ];

    /**
     * Page margins in letterhead mode, where myDoc prints everything itself.
     */
    public const LETTERHEAD_MARGIN_MM = 12;

    public const MAX_VERTICAL_MARGIN_MM = 120;

    public const MAX_SIDE_MARGIN_MM = 60;

    /**
     * Image storage folder on the private disk for logos and signatures.
     */
    public const IMAGE_DIRECTORY = 'prescription-pads';

    protected $attributes = [
        'print_mode' => self::MODE_LETTERHEAD,
        'paper_size' => 'a4',
        'margin_top_mm' => 45,
        'margin_bottom_mm' => 25,
        'margin_left_mm' => 15,
        'margin_right_mm' => 15,
    ];

    /**
     * The doctor's saved pad, or an unsaved one with a letterhead built from their profile.
     */
    public static function forDoctor(DoctorProfile $profile): self
    {
        return $profile->prescriptionPad ?? self::defaultFor($profile);
    }

    /**
     * An unsaved pad for a doctor who has not set one up: name, qualifications, title and registration number on the
     * left; the Bangla block is left for the doctor to write.
     */
    public static function defaultFor(DoctorProfile $profile): self
    {
        $pad = new self([
            'header_left' => self::defaultHeaderLeft($profile),
        ]);
        $pad->doctor_profile_id = $profile->id;
        $pad->setRelation('doctorProfile', $profile);

        return $pad;
    }

    public static function defaultHeaderLeft(DoctorProfile $profile): string
    {
        return collect([
            $profile->user?->name,
            $profile->qualifications,
            $profile->professional_title,
            $profile->license_number ? 'BMDC Reg. No. '.$profile->license_number : null,
        ])->filter(fn (?string $line): bool => filled($line))->implode("\n");
    }

    public function doctorProfile(): BelongsTo
    {
        return $this->belongsTo(DoctorProfile::class);
    }

    public function isPreprinted(): bool
    {
        return $this->print_mode === self::MODE_PREPRINTED;
    }

    /**
     * The non-empty lines of a header block. The first line is printed as the heading.
     *
     * @return list<string>
     */
    public static function lines(?string $block): array
    {
        return array_values(array_filter(
            array_map('trim', preg_split('/\R/', (string) $block) ?: []),
            fn (string $line): bool => $line !== '',
        ));
    }

    /**
     * @return array{label: string, width: int, height: int}
     */
    public function paper(): array
    {
        return self::PAPER_SIZES[$this->paper_size] ?? self::PAPER_SIZES['a4'];
    }

    /**
     * Page margins in millimetres for the current print mode.
     *
     * @return array{top: int, right: int, bottom: int, left: int}
     */
    public function pageMargins(): array
    {
        if (! $this->isPreprinted()) {
            return array_fill_keys(['top', 'right', 'bottom', 'left'], self::LETTERHEAD_MARGIN_MM);
        }

        return [
            'top' => (int) $this->margin_top_mm,
            'right' => (int) $this->margin_right_mm,
            'bottom' => (int) $this->margin_bottom_mm,
            'left' => (int) $this->margin_left_mm,
        ];
    }

    protected function casts(): array
    {
        return [
            'margin_top_mm' => 'integer',
            'margin_bottom_mm' => 'integer',
            'margin_left_mm' => 'integer',
            'margin_right_mm' => 'integer',
        ];
    }
}
