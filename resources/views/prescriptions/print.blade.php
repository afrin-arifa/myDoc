@php
    $paper = $pad->paper();
@endphp
<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex">
        <title>{{ $prescription->number }} · {{ $prescription->patient->name }} | myDoc</title>
        <link rel="icon" href="{{ asset('favicon.svg') }}?v=2" type="image/svg+xml">
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        {{-- The paper itself: the sheet carries its own margins, so the printer adds none. --}}
        <style>@page { size: {{ $paper['width'] }}mm {{ $paper['height'] }}mm; margin: 0; }</style>
    </head>
    <body class="rx-print-body" @if ($autoPrint ?? false) data-auto-print @endif>
        <div class="rx-print-toolbar">
            <a class="btn btn-outline-secondary btn-sm" href="{{ $backUrl }}"><i class="fa-solid fa-arrow-left me-2" aria-hidden="true"></i>Back</a>
            <p class="rx-print-toolbar__hint">
                {{ $prescription->number }}@if ($prescription->isSuperseded()) · <strong>Replaced by a newer version</strong>@endif ·
                {{ $paper['label'] }}. In the print dialog choose paper size {{ $paper['label'] }}, scale 100% and turn off headers and footers. Choose "Save as PDF" to keep a copy.
            </p>
            @if (session('status'))
                <p class="rx-print-toolbar__status" role="status"><i class="fa-solid fa-circle-check me-1" aria-hidden="true"></i>{{ session('status') }}</p>
            @endif
            <button class="btn btn-primary btn-sm" type="button" data-print-page><i class="fa-solid fa-print me-2" aria-hidden="true"></i>Print</button>
        </div>
        <main class="rx-print-main">
            <x-prescriptions.document :prescription="$prescription" :pad="$pad" :doctor-name="$doctorName" :location="$location" :logo-src="$logoSrc" :signature-src="$signatureSrc" />
        </main>
    </body>
</html>
