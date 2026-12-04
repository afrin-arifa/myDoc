<?php

namespace App\Services;

use App\Models\DoctorProfile;
use App\Models\PrescriptionPad;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Saves a doctor's prescription pad. Only the doctor edits their own pad; the caller authorizes that.
 */
class PrescriptionPadService
{
    public function __construct(private readonly PrescriptionPadImageStorage $images) {}

    /**
     * @param  array{print_mode: string, paper_size: string, header_left: string, header_right?: string|null, footer_note?: string|null, margin_top_mm: int|string, margin_bottom_mm: int|string, margin_left_mm: int|string, margin_right_mm: int|string}  $attributes
     */
    public function save(
        DoctorProfile $profile,
        array $attributes,
        ?UploadedFile $logo = null,
        bool $removeLogo = false,
        ?UploadedFile $signature = null,
        bool $removeSignature = false,
    ): PrescriptionPad {
        return DB::transaction(function () use ($profile, $attributes, $logo, $removeLogo, $signature, $removeSignature): PrescriptionPad {
            $pad = PrescriptionPad::query()->where('doctor_profile_id', $profile->id)->lockForUpdate()->first()
                ?? (new PrescriptionPad)->forceFill(['doctor_profile_id' => $profile->id]);
            $pad->fill($attributes)->save();

            $this->applyImage($pad, 'logo_path', $logo, $removeLogo);
            $this->applyImage($pad, 'signature_path', $signature, $removeSignature);

            return $pad;
        });
    }

    private function applyImage(PrescriptionPad $pad, string $column, ?UploadedFile $file, bool $remove): void
    {
        if ($file !== null) {
            $this->images->replace($pad, $file, $column);
        } elseif ($remove) {
            $this->images->remove($pad, $column);
        }
    }
}
