@props(['prescription', 'pad', 'doctorName', 'location' => null, 'logoSrc' => null, 'signatureSrc' => null])
{{-- A prescription on its page. Everything is escaped text; the sheet adds the letterhead, chamber and signature. --}}
@php
    $date = $prescription->finalised_at ?? now();
    $reference = $prescription->isFinal()
        ? 'Rx No. '.$prescription->number.($prescription->version > 1 ? ' · Version '.$prescription->version : '')
        : 'Draft, not a valid prescription';
    $notes = [
        'Hx' => $prescription->chronic_conditions,
        'C/C' => $prescription->complaints,
        'O/E' => collect([implode("\n", $prescription->vitalLines()), $prescription->examination])->filter()->implode("\n"),
        'Dx' => $prescription->diagnosis,
        'Inv' => $prescription->investigations,
    ];
@endphp
<x-prescriptions.sheet :pad="$pad" :doctor-name="$doctorName" :location="$location" :logo-src="$logoSrc" :signature-src="$signatureSrc" :reference="$reference" {{ $attributes->class(['rx-sheet--draft' => $prescription->isDraft()]) }}>
    <x-slot:patient-line>
        <span>Name: <strong>{{ $prescription->patient->name }}</strong></span>
        @if ($prescription->patient_age)<span>Age: {{ $prescription->patient_age }}</span>@endif
        @if ($prescription->sexLabel())<span>Sex: {{ $prescription->sexLabel() }}</span>@endif
        <span>Date: {{ $date->format('d/m/Y') }}</span>
        @if ($prescription->patient->patient_number)<span>Patient ID: {{ $prescription->patient->patient_number }}</span>@endif
    </x-slot:patient-line>

    <div class="rx-body__notes">
        @if (filled($prescription->allergies))
            <p class="rx-allergy"><strong>Allergy:</strong> {{ $prescription->allergies }}</p>
        @endif
        @foreach ($notes as $heading => $text)
            @if (filled($text))
                <h3 class="rx-heading">{{ $heading }}</h3>
                <p class="rx-text">{{ $text }}</p>
            @endif
        @endforeach
    </div>
    <div class="rx-body__rx">
        <p class="rx-symbol" aria-label="Prescription">Rx</p>
        @if ($prescription->items->isNotEmpty())
            <ol class="rx-medicines">
                @foreach ($prescription->items as $item)
                    <li><strong>{{ $item->medicine }}</strong>@if ($item->instructionLine() !== '')<span lang="bn">{{ $item->instructionLine() }}</span>@endif</li>
                @endforeach
            </ol>
        @endif
        @if (filled($prescription->advice))
            <p class="rx-advice"><strong>Advice:</strong></p>
            <p class="rx-text rx-advice">{{ $prescription->advice }}</p>
        @endif
        @if (filled($prescription->next_visit))
            <p class="rx-advice"><strong>Next visit:</strong> {{ $prescription->next_visit }}</p>
        @endif
    </div>
</x-prescriptions.sheet>
