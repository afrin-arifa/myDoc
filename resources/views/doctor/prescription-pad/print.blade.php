@php
    $paper = $pad->paper();
@endphp
<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex">
        <title>Test print · Prescription pad | myDoc</title>
        <link rel="icon" href="{{ asset('favicon.svg') }}?v=2" type="image/svg+xml">
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        {{-- The paper itself: the sheet carries its own margins, so the printer adds none. --}}
        <style>@page { size: {{ $paper['width'] }}mm {{ $paper['height'] }}mm; margin: 0; }</style>
    </head>
    <body class="rx-print-body">
        <div class="rx-print-toolbar">
            <a class="btn btn-outline-secondary btn-sm" href="{{ route('doctor.prescription-pad.edit') }}"><i class="fa-solid fa-arrow-left me-2" aria-hidden="true"></i>Back to prescription pad</a>
            <p class="rx-print-toolbar__hint">
                Test print with sample content · {{ $paper['label'] }} · {{ App\Models\PrescriptionPad::MODES[$pad->print_mode] }}.
                In the print dialog choose paper size {{ $paper['label'] }}, scale 100% (not "fit to page") and turn off headers and footers.
            </p>
            <button class="btn btn-primary btn-sm" type="button" data-print-page><i class="fa-solid fa-print me-2" aria-hidden="true"></i>Print</button>
        </div>
        <main class="rx-print-main">
            @include('doctor.prescription-pad.partials.sample-sheet')
        </main>
    </body>
</html>
