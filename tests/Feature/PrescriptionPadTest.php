<?php

namespace Tests\Feature;

use App\Models\DoctorLocation;
use App\Models\DoctorProfile;
use App\Models\PrescriptionPad;
use App\Models\User;
use App\Services\PrescriptionPadImageStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PrescriptionPadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(PrescriptionPadImageStorage::DISK);
    }

    public function test_a_doctor_without_a_pad_gets_a_letterhead_built_from_their_profile(): void
    {
        $doctor = $this->doctor();

        $this->actingAs($doctor)->get(route('doctor.prescription-pad.edit'))
            ->assertOk()
            ->assertSee('Prescription pad')
            ->assertSee("Dr. Maya Bennett\nMBBS, FCPS (Medicine)\nConsultant Physician\nBMDC Reg. No. A-12345", false)
            ->assertSee('Not saved yet')
            ->assertSee('Green Life Hospital · House 12, Road 5, Dhanmondi · 01711000000');

        $this->assertDatabaseCount('prescription_pads', 0);
        $this->actingAs($doctor)->get(route('doctor.prescription-pad.print'))
            ->assertOk()
            ->assertSee('<p class="rx-letterhead__line rx-letterhead__name">Dr. Maya Bennett</p>', false)
            ->assertSee('@page { size: 210mm 297mm; margin: 0; }', false);
    }

    public function test_doctor_saves_a_bilingual_letterhead_with_logo_and_signature_and_prints_it(): void
    {
        $doctor = $this->doctor();

        $this->actingAs($doctor)->put(route('doctor.prescription-pad.update'), $this->payload([
            'header_right' => "ডাঃ মায়া বেনেট\nএমবিবিএস, এফসিপিএস",
            'footer_note' => 'Bring this prescription on your next visit',
            'paper_size' => 'a5',
            'logo' => $this->png('clinic-logo.png'),
            'signature' => $this->png('my-signature.png'),
        ]))->assertRedirect(route('doctor.prescription-pad.edit'))->assertSessionHas('status');

        $pad = $doctor->doctorProfile->prescriptionPad()->firstOrFail();
        $this->assertSame('a5', $pad->paper_size);
        $this->assertSame(PrescriptionPad::MODE_LETTERHEAD, $pad->print_mode);
        foreach ([$pad->logo_path, $pad->signature_path] as $path) {
            $this->assertStringStartsWith(PrescriptionPad::IMAGE_DIRECTORY.'/', $path);
            $this->assertStringNotContainsString('logo', $path, 'Uploaded file names are never trusted.');
            Storage::disk(PrescriptionPadImageStorage::DISK)->assertExists($path);
        }

        $page = $this->actingAs($doctor)->get(route('doctor.prescription-pad.print'))->assertOk();
        $page->assertSee('@page { size: 148mm 210mm; margin: 0; }', false)
            ->assertSee('<p class="rx-letterhead__line rx-letterhead__name">ডাঃ মায়া বেনেট</p>', false)
            ->assertSee('এমবিবিএস, এফসিপিএস')
            ->assertSee('Bring this prescription on your next visit')
            ->assertSee('src="data:image/png;base64,', false)
            ->assertSee('Test print, not a prescription')
            ->assertDontSee($pad->logo_path)
            ->assertDontSee($pad->signature_path);
    }

    public function test_images_can_be_replaced_or_removed_and_old_files_are_deleted(): void
    {
        $doctor = $this->doctor();
        $this->actingAs($doctor)->put(route('doctor.prescription-pad.update'), $this->payload(['logo' => $this->png(), 'signature' => $this->png()]));
        $first = $doctor->doctorProfile->prescriptionPad()->firstOrFail();

        $this->actingAs($doctor)->put(route('doctor.prescription-pad.update'), $this->payload(['footer_note' => 'Updated']));
        $this->assertSame($first->logo_path, $first->fresh()->logo_path, 'Saving other fields keeps the images.');

        $this->actingAs($doctor)->put(route('doctor.prescription-pad.update'), $this->payload(['logo' => $this->png(), 'remove_signature' => 1]));
        $second = $first->fresh();
        $this->assertNotSame($first->logo_path, $second->logo_path);
        $this->assertNull($second->signature_path);
        Storage::disk(PrescriptionPadImageStorage::DISK)->assertMissing($first->logo_path);
        Storage::disk(PrescriptionPadImageStorage::DISK)->assertMissing($first->signature_path);
        $this->assertDatabaseCount('prescription_pads', 1);
    }

    public function test_pre_printed_pad_prints_only_the_body_inside_the_doctors_margins(): void
    {
        $doctor = $this->doctor();

        $this->actingAs($doctor)->put(route('doctor.prescription-pad.update'), $this->payload([
            'print_mode' => PrescriptionPad::MODE_PREPRINTED,
            'margin_top_mm' => 60,
            'margin_bottom_mm' => 30,
            'margin_left_mm' => 18,
            'margin_right_mm' => 14,
        ]))->assertRedirect();

        $this->actingAs($doctor)->get(route('doctor.prescription-pad.print'))
            ->assertOk()
            ->assertSee('rx-sheet--preprinted', false)
            ->assertSee('--rx-margin-top: 60mm; --rx-margin-right: 14mm; --rx-margin-bottom: 30mm; --rx-margin-left: 18mm;', false)
            ->assertSee('Pre-printed pad');
    }

    public function test_a_pre_printed_pad_needs_no_letterhead_text_but_a_full_letterhead_does(): void
    {
        $doctor = $this->doctor();

        $this->actingAs($doctor)->put(route('doctor.prescription-pad.update'), $this->payload([
            'print_mode' => PrescriptionPad::MODE_PREPRINTED,
            'header_left' => '',
        ]))->assertSessionHasNoErrors();
        $this->assertNull($doctor->doctorProfile->prescriptionPad()->value('header_left'));

        $this->actingAs($doctor)->put(route('doctor.prescription-pad.update'), $this->payload(['header_left' => '']))
            ->assertSessionHasErrors('header_left');
    }

    public function test_invalid_settings_are_refused(): void
    {
        $doctor = $this->doctor();

        $this->actingAs($doctor)->from(route('doctor.prescription-pad.edit'))->put(route('doctor.prescription-pad.update'), $this->payload([
            'print_mode' => 'fax',
            'paper_size' => 'a3',
            'header_left' => '',
            'margin_top_mm' => 500,
            'margin_left_mm' => -1,
            'logo' => UploadedFile::fake()->create('logo.svg', 10, 'image/svg+xml'),
            'signature' => UploadedFile::fake()->create('signature.pdf', 10, 'application/pdf'),
        ]))->assertRedirect(route('doctor.prescription-pad.edit'))
            ->assertSessionHasErrors(['print_mode', 'paper_size', 'margin_top_mm', 'margin_left_mm', 'logo', 'signature']);

        $this->assertDatabaseCount('prescription_pads', 0);
    }

    public function test_a_doctor_only_ever_changes_their_own_pad(): void
    {
        $doctor = $this->doctor();
        $other = $this->doctor('Dr. Other Person', 'B-99999');

        $this->actingAs($doctor)->put(route('doctor.prescription-pad.update'), $this->payload([
            'doctor_profile_id' => $other->doctorProfile->id,
            'header_left' => 'Mine',
        ]))->assertRedirect();

        $this->assertSame('Mine', $doctor->doctorProfile->prescriptionPad()->value('header_left'));
        $this->assertNull($other->doctorProfile->prescriptionPad()->first());
    }

    public function test_only_doctors_can_open_or_change_a_prescription_pad(): void
    {
        $doctor = $this->doctor();
        $assistant = User::factory()->create(['role' => User::ROLE_ASSISTANT]);
        $assistant->assignedDoctors()->attach($doctor->doctorProfile->id);

        foreach ([$assistant, User::factory()->create(['role' => 'patient']), User::factory()->create(['role' => 'admin'])] as $user) {
            $this->actingAs($user)->get(route('doctor.prescription-pad.edit'))->assertForbidden();
            $this->actingAs($user)->get(route('doctor.prescription-pad.print'))->assertForbidden();
            $this->actingAs($user)->put(route('doctor.prescription-pad.update'), $this->payload())->assertForbidden();
        }
        $this->assertDatabaseCount('prescription_pads', 0);

        auth()->logout();
        $this->get(route('doctor.prescription-pad.edit'))->assertRedirect(route('login'));
        $this->get(route('doctor.prescription-pad.print'))->assertRedirect(route('login'));
    }

    public function test_doctor_navigation_links_to_the_prescription_pad(): void
    {
        $this->actingAs($this->doctor())->get(route('doctor.dashboard'))
            ->assertOk()
            ->assertSee(route('doctor.prescription-pad.edit'));
    }

    /**
     * @param  array<string, mixed>  $override
     * @return array<string, mixed>
     */
    private function payload(array $override = []): array
    {
        return [
            'print_mode' => PrescriptionPad::MODE_LETTERHEAD,
            'paper_size' => 'a4',
            'header_left' => "Dr. Maya Bennett\nMBBS, FCPS (Medicine)",
            'header_right' => null,
            'footer_note' => null,
            'margin_top_mm' => 45,
            'margin_bottom_mm' => 25,
            'margin_left_mm' => 15,
            'margin_right_mm' => 15,
            ...$override,
        ];
    }

    private function png(string $name = 'image.png'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $this->pngBytes(120, 60));
    }

    /**
     * A real PNG built without GD (not installed for PHP 8.5 here), so image validation sees genuine image data.
     */
    private function pngBytes(int $width, int $height): string
    {
        $raw = '';
        for ($row = 0; $row < $height; $row++) {
            $raw .= "\0".str_repeat("\x16\x7d\x91", $width);
        }
        $chunk = fn (string $type, string $data): string => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));

        return "\x89PNG\r\n\x1a\n"
            .$chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0))
            .$chunk('IDAT', gzcompress($raw))
            .$chunk('IEND', '');
    }

    private function doctor(string $name = 'Dr. Maya Bennett', string $license = 'A-12345'): User
    {
        $doctor = User::factory()->create(['role' => 'doctor', 'name' => $name]);
        $profile = DoctorProfile::create([
            'user_id' => $doctor->id,
            'professional_title' => 'Consultant Physician',
            'qualifications' => 'MBBS, FCPS (Medicine)',
            'license_number' => $license,
            'consultation_fee' => 800,
        ]);
        DoctorLocation::factory()->create([
            'doctor_profile_id' => $profile->id,
            'name' => 'Green Life Hospital',
            'address' => 'House 12, Road 5, Dhanmondi',
            'phone' => '01711000000',
        ]);

        return $doctor->load('doctorProfile');
    }
}
