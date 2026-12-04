{{-- The pad with made-up content, for the settings preview and the test print. --}}
<x-prescriptions.sheet :pad="$pad" :doctor-name="$doctorName" :location="$location" :logo-src="$logoSrc" :signature-src="$signatureSrc" reference="Rx No. RX-SAMPLE · Test print, not a prescription">
    <x-slot:patient-line>
        <span>Name: <strong>Sample Patient</strong></span>
        <span>Age: 42 y</span>
        <span>Sex: M</span>
        <span>Date: {{ now()->format('d/m/Y') }}</span>
        <span>Patient ID: P-10458</span>
    </x-slot:patient-line>

    <div class="rx-body__notes">
        <h3 class="rx-heading">C/C</h3>
        <p>Fever for 3 days<br>Headache</p>
        <h3 class="rx-heading">O/E</h3>
        <p>BP 130/85 mmHg<br>Pulse 78/min<br>Temp 98.6 °F · Wt 72 kg</p>
        <h3 class="rx-heading">Dx</h3>
        <p>Viral fever</p>
        <h3 class="rx-heading">Inv</h3>
        <p>CBC, CRP</p>
    </div>
    <div class="rx-body__rx">
        <p class="rx-symbol" aria-label="Prescription">Rx</p>
        <ol class="rx-medicines">
            <li><strong>Tab. Napa 500 mg</strong><span lang="bn">১+১+১ · খাবারের পর · ৫ দিন</span></li>
            <li><strong>Cap. Seclo 20 mg</strong><span lang="bn">১+০+১ · খাবারের আগে · ১৪ দিন</span></li>
            <li><strong>Tab. Fexo 120 mg</strong><span lang="bn">০+০+১ · খাবারের পর · ৭ দিন</span></li>
        </ol>
        <p class="rx-advice"><strong>Advice:</strong> Plenty of fluids and rest</p>
        <p class="rx-advice"><strong>Next visit:</strong> after 7 days</p>
    </div>
</x-prescriptions.sheet>
