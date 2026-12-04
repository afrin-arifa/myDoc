<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Controller;
use App\Http\Requests\Doctor\UpdatePrescriptionPadRequest;
use App\Models\DoctorLocation;
use App\Models\DoctorProfile;
use App\Models\PrescriptionPad;
use App\Services\PrescriptionPadImageStorage;
use App\Services\PrescriptionPadService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The doctor's own prescription pad: the settings page with a live preview, and a test page to print on real paper
 * to check the layout (especially the margins of a pre-printed pad). Doctors only.
 */
class PrescriptionPadController extends Controller
{
    public function edit(Request $request, PrescriptionPadImageStorage $images): View
    {
        $profile = $this->ownProfile($request);
        $pad = PrescriptionPad::forDoctor($profile);

        return view('doctor.prescription-pad.edit', [
            'profile' => $profile,
            'pad' => $pad,
            ...$this->pageData($profile, $pad, $images),
        ]);
    }

    public function update(UpdatePrescriptionPadRequest $request, PrescriptionPadService $pads): RedirectResponse
    {
        $pads->save(
            $request->user()->doctorProfile,
            $request->safe()->except(['logo', 'remove_logo', 'signature', 'remove_signature']),
            $request->file('logo'),
            $request->boolean('remove_logo'),
            $request->file('signature'),
            $request->boolean('remove_signature'),
        );

        return to_route('doctor.prescription-pad.edit')->with('status', 'Your prescription pad has been saved.');
    }

    /**
     * A full page with sample content, printed from the browser, to check how the pad comes out on paper.
     */
    public function print(Request $request, PrescriptionPadImageStorage $images): View
    {
        $profile = $this->ownProfile($request);
        $pad = PrescriptionPad::forDoctor($profile);

        return view('doctor.prescription-pad.print', [
            'pad' => $pad,
            ...$this->pageData($profile, $pad, $images),
        ]);
    }

    private function ownProfile(Request $request): DoctorProfile
    {
        $profile = $request->user()->doctorProfile?->load(['user', 'prescriptionPad']);
        abort_unless($profile !== null && $request->user()->can('update', $profile), 403);

        return $profile;
    }

    /**
     * @return array{location: ?DoctorLocation, logoSrc: ?string, signatureSrc: ?string, doctorName: string}
     */
    private function pageData(DoctorProfile $profile, PrescriptionPad $pad, PrescriptionPadImageStorage $images): array
    {
        return [
            'location' => $profile->locations()->active()->orderBy('id')->first(),
            'logoSrc' => $images->dataUri($pad->logo_path),
            'signatureSrc' => $images->dataUri($pad->signature_path),
            'doctorName' => $profile->user->name,
        ];
    }
}
