@props([
    'pad',
    'doctorName',
    'location' => null,
    'logoSrc' => null,
    'signatureSrc' => null,
    'patientLine' => null,
    'reference' => null,
])
{{--
    One printed prescription page. Used by the pad settings preview, the test print and (later) real prescriptions,
    so the preview always matches paper. Sizes are in millimetres; @page in the print view sets the paper itself.
--}}
@php
    $paper = $pad->paper();
    $margins = $pad->pageMargins();
    $leftLines = App\Models\PrescriptionPad::lines($pad->header_left);
    $rightLines = App\Models\PrescriptionPad::lines($pad->header_right);
    $chamber = $location ? collect([$location->name, $location->address, $location->phone])->filter()->implode(' · ') : null;
@endphp
<article {{ $attributes->class(['rx-sheet', 'rx-sheet--preprinted' => $pad->isPreprinted()]) }}
    data-rx-sheet
    style="--rx-width: {{ $paper['width'] }}mm; --rx-height: {{ $paper['height'] }}mm; --rx-margin-top: {{ $margins['top'] }}mm; --rx-margin-right: {{ $margins['right'] }}mm; --rx-margin-bottom: {{ $margins['bottom'] }}mm; --rx-margin-left: {{ $margins['left'] }}mm;"
    aria-label="Prescription page">
    <div class="rx-sheet__preprinted-zone" aria-hidden="true">Your printed header</div>

    <header class="rx-letterhead" data-rx-letterhead>
        <div class="rx-letterhead__block" data-rx-header="left">
            @foreach ($leftLines as $line)
                <p @class(['rx-letterhead__line', 'rx-letterhead__name' => $loop->first])>{{ $line }}</p>
            @endforeach
        </div>
        <div class="rx-letterhead__logo" data-rx-logo-wrap @if (! $logoSrc) hidden @endif>
            <img src="{{ $logoSrc ?? '' }}" alt="" data-rx-logo>
        </div>
        <div class="rx-letterhead__block rx-letterhead__block--end" lang="bn" data-rx-header="right">
            @foreach ($rightLines as $line)
                <p @class(['rx-letterhead__line', 'rx-letterhead__name' => $loop->first])>{{ $line }}</p>
            @endforeach
        </div>
    </header>
    @if ($chamber)
        <p class="rx-letterhead__chamber" data-rx-chamber>{{ $chamber }}</p>
    @endif

    <div class="rx-patient">{{ $patientLine }}</div>

    <div class="rx-body">{{ $slot }}</div>

    <footer class="rx-footer">
        <div class="rx-footer__info">
            <p class="rx-footer__note" data-rx-footer-note @if (blank($pad->footer_note)) hidden @endif>{{ $pad->footer_note }}</p>
            @if ($reference)
                <p class="rx-footer__reference">{{ $reference }}</p>
            @endif
        </div>
        <div class="rx-signature">
            <img class="rx-signature__image" src="{{ $signatureSrc ?? '' }}" alt="" data-rx-signature @if (! $signatureSrc) hidden @endif>
            <p class="rx-signature__name">{{ $doctorName }}</p>
            <p class="rx-signature__label">Signature</p>
        </div>
    </footer>
</article>
