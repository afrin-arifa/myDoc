@extends('layouts.app')

@section('title', 'Prescription pad | myDoc')

@section('content')
    <div class="doctor-workspace"><div class="container-fluid doctor-workspace__container">
        <div class="doctor-page-header">
            <div>
                <p class="doctor-eyebrow">Prescriptions</p>
                <h1 class="doctor-page-title">Prescription pad</h1>
                <p class="text-secondary mb-0">Set the letterhead printed on your prescriptions, or line the text up with your own printed pad.</p>
            </div>
            <a class="btn btn-outline-primary" href="{{ route('doctor.prescription-pad.print') }}" target="_blank" rel="noopener"><i class="fa-solid fa-print me-2" aria-hidden="true"></i>Print test page</a>
        </div>

        @if (session('status'))
            <x-ui.alert type="success" role="status">{{ session('status') }}</x-ui.alert>
        @endif
        @if ($errors->any())
            <x-ui.alert type="danger" role="alert">Check the highlighted fields and try again.</x-ui.alert>
        @endif

        <div class="row g-4">
            <div class="col-xl-5">
                <form class="doctor-panel" method="POST" action="{{ route('doctor.prescription-pad.update') }}" enctype="multipart/form-data" data-rx-pad-form data-disable-on-submit>
                    @csrf @method('PUT')

                    <fieldset class="mb-4">
                        <legend class="form-label">How do you print?</legend>
                        <div class="rx-choice-grid">
                            @foreach (App\Models\PrescriptionPad::MODES as $mode => $label)
                                <input class="btn-check" type="radio" name="print_mode" id="print_mode_{{ $mode }}" value="{{ $mode }}" data-rx-input="print_mode" @checked(old('print_mode', $pad->print_mode) === $mode)>
                                <label class="rx-choice" for="print_mode_{{ $mode }}">
                                    <strong>{{ $label }}</strong>
                                    <span>{{ $mode === App\Models\PrescriptionPad::MODE_LETTERHEAD ? 'myDoc prints your header on plain paper.' : 'You have printed pads. myDoc prints only the prescription.' }}</span>
                                </label>
                            @endforeach
                        </div>
                        @error('print_mode')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                    </fieldset>

                    <fieldset class="mb-4">
                        <legend class="form-label">Paper size</legend>
                        <div class="d-flex flex-wrap gap-2">
                            @foreach (App\Models\PrescriptionPad::PAPER_SIZES as $size => $paper)
                                <input class="btn-check" type="radio" name="paper_size" id="paper_size_{{ $size }}" value="{{ $size }}" data-rx-input="paper_size" data-width="{{ $paper['width'] }}" data-height="{{ $paper['height'] }}" @checked(old('paper_size', $pad->paper_size) === $size)>
                                <label class="btn btn-outline-primary btn-sm" for="paper_size_{{ $size }}">{{ $paper['label'] }} <span class="text-secondary small">{{ $paper['width'] }} × {{ $paper['height'] }} mm</span></label>
                            @endforeach
                        </div>
                        @error('paper_size')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                    </fieldset>

                    <div data-rx-letterhead-fields>
                        <div class="mb-3">
                            <label class="form-label" for="header_left">English letterhead</label>
                            <textarea class="form-control @error('header_left') is-invalid @enderror" id="header_left" name="header_left" rows="5" maxlength="500" data-rx-input="header_left">{{ old('header_left', $pad->header_left) }}</textarea>
                            <div class="form-text">One item per line. The first line is your name, printed large.</div>
                            @error('header_left')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="header_right">Bangla letterhead <span class="text-secondary fw-normal">(optional)</span></label>
                            <textarea class="form-control @error('header_right') is-invalid @enderror" id="header_right" name="header_right" rows="4" maxlength="500" lang="bn" placeholder="ডাঃ ..." data-rx-input="header_right">{{ old('header_right', $pad->header_right) }}</textarea>
                            <div class="form-text">Printed on the right. Leave empty for an English-only header.</div>
                            @error('header_right')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="footer_note">Footer note <span class="text-secondary fw-normal">(optional)</span></label>
                            <input class="form-control @error('footer_note') is-invalid @enderror" id="footer_note" name="footer_note" maxlength="200" placeholder="Please bring this prescription on your next visit" value="{{ old('footer_note', $pad->footer_note) }}" data-rx-input="footer_note">
                            @error('footer_note')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="logo">Logo <span class="text-secondary fw-normal">(optional)</span></label>
                            <input class="form-control @error('logo') is-invalid @enderror" id="logo" name="logo" type="file" accept="image/png,image/jpeg,image/webp" data-rx-image="logo" data-max-file-bytes="{{ 1024 * 1024 }}" data-max-file-label="1 MB">
                            <div class="form-text">PNG, JPG or WebP, up to 1 MB.</div>
                            <div class="invalid-feedback" data-file-size-error>@error('logo'){{ $message }}@enderror</div>
                            @if ($pad->logo_path)
                                <div class="form-check mt-2"><input class="form-check-input" type="checkbox" id="remove_logo" name="remove_logo" value="1" data-rx-remove="logo"><label class="form-check-label" for="remove_logo">Remove current logo</label></div>
                            @endif
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="signature">Signature image <span class="text-secondary fw-normal">(optional)</span></label>
                        <input class="form-control @error('signature') is-invalid @enderror" id="signature" name="signature" type="file" accept="image/png,image/jpeg,image/webp" data-rx-image="signature" data-max-file-bytes="{{ 1024 * 1024 }}" data-max-file-label="1 MB">
                        <div class="form-text">A PNG with a transparent background looks best. Leave empty to sign by hand.</div>
                        <div class="invalid-feedback" data-file-size-error>@error('signature'){{ $message }}@enderror</div>
                        @if ($pad->signature_path)
                            <div class="form-check mt-2"><input class="form-check-input" type="checkbox" id="remove_signature" name="remove_signature" value="1" data-rx-remove="signature"><label class="form-check-label" for="remove_signature">Remove current signature</label></div>
                        @endif
                    </div>

                    <fieldset class="mb-4" data-rx-margin-fields>
                        <legend class="form-label">Blank space on your printed pad <span class="text-secondary fw-normal">(millimetres)</span></legend>
                        <p class="form-text mt-0">Measure your pad with a ruler: how far from each edge may myDoc start printing?</p>
                        <div class="row g-2">
                            @foreach (['top' => App\Models\PrescriptionPad::MAX_VERTICAL_MARGIN_MM, 'bottom' => App\Models\PrescriptionPad::MAX_VERTICAL_MARGIN_MM, 'left' => App\Models\PrescriptionPad::MAX_SIDE_MARGIN_MM, 'right' => App\Models\PrescriptionPad::MAX_SIDE_MARGIN_MM] as $side => $max)
                                <div class="col-6 col-md-3">
                                    <label class="form-label small" for="margin_{{ $side }}_mm">{{ ucfirst($side) }}</label>
                                    <input class="form-control @error('margin_'.$side.'_mm') is-invalid @enderror" id="margin_{{ $side }}_mm" name="margin_{{ $side }}_mm" type="number" min="0" max="{{ $max }}" step="1" inputmode="numeric" value="{{ old('margin_'.$side.'_mm', $pad->{'margin_'.$side.'_mm'}) }}" data-rx-input="margin_{{ $side }}" required>
                                    @error('margin_'.$side.'_mm')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                            @endforeach
                        </div>
                    </fieldset>

                    <div class="d-flex flex-wrap gap-2">
                        <button class="btn btn-primary" type="submit">Save prescription pad</button>
                        <a class="btn btn-outline-secondary" href="{{ route('doctor.prescription-pad.print') }}" target="_blank" rel="noopener">Print test page</a>
                    </div>
                    @unless ($pad->exists)
                        <p class="form-text mt-3 mb-0">Not saved yet: your prescriptions use this letterhead, built from your profile, until you save your own.</p>
                    @endunless
                </form>
            </div>

            <div class="col-xl-7">
                <section class="doctor-panel rx-preview-panel" aria-labelledby="rx-preview-heading">
                    <div class="doctor-panel__header">
                        <h2 class="doctor-panel__title" id="rx-preview-heading">Preview</h2>
                        <span class="text-secondary small">Updates as you type</span>
                    </div>
                    <div class="rx-preview" data-rx-preview>
                        @include('doctor.prescription-pad.partials.sample-sheet')
                    </div>
                </section>
            </div>
        </div>
    </div></div>
@endsection
