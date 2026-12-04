<?php

namespace App\Services;

use App\Models\DoctorMedicine;
use App\Models\DoctorProfile;
use Illuminate\Support\Facades\DB;

/**
 * The starter list of 100 common medicines added to every doctor's medicine list (marked is_common). A doctor can
 * remove them all at once and add them back later; a common medicine the doctor edits becomes their own and is never
 * removed in bulk.
 *
 * Brand entries name the brand, strength and manufacturer of widely used Bangladeshi medicines; the rest are generic
 * names without a manufacturer. Doctors should check the list against their own practice: it is a convenience for
 * picking, not a drug reference.
 */
class CommonMedicines
{
    /**
     * [form, name, strength, generic name, company].
     *
     * @var list<array{0: string, 1: string, 2: ?string, 3: ?string, 4: ?string}>
     */
    public const LIST = [
        // Pain and fever
        ['tablet', 'Napa', '500 mg', 'Paracetamol', 'Beximco Pharmaceuticals'],
        ['tablet', 'Napa Extra', '500 mg + 65 mg', 'Paracetamol + Caffeine', 'Beximco Pharmaceuticals'],
        ['syrup', 'Napa', '120 mg/5 ml', 'Paracetamol', 'Beximco Pharmaceuticals'],
        ['suppository', 'Napa', '125 mg', 'Paracetamol', 'Beximco Pharmaceuticals'],
        ['tablet', 'Ace', '500 mg', 'Paracetamol', 'Square Pharmaceuticals'],
        ['tablet', 'Ace Plus', '500 mg + 65 mg', 'Paracetamol + Caffeine', 'Square Pharmaceuticals'],
        ['syrup', 'Ace', '120 mg/5 ml', 'Paracetamol', 'Square Pharmaceuticals'],
        ['tablet', 'Fast', '500 mg', 'Paracetamol', 'ACME Laboratories'],
        ['tablet', 'Rolac', '10 mg', 'Ketorolac', 'Renata'],
        ['tablet', 'Clofenac', '50 mg', 'Diclofenac', 'Square Pharmaceuticals'],
        ['tablet', 'Flexi', '100 mg', 'Aceclofenac', 'Square Pharmaceuticals'],
        ['tablet', 'Naprosyn', '500 mg', 'Naproxen', 'Radiant Pharmaceuticals'],
        ['tablet', 'Tufnil', '200 mg', 'Tolfenamic acid', 'Eskayef Pharmaceuticals'],
        ['tablet', 'Paracetamol', '500 mg', null, null],
        ['syrup', 'Paracetamol', '120 mg/5 ml', null, null],
        ['tablet', 'Ibuprofen', '400 mg', null, null],
        ['tablet', 'Diclofenac', '50 mg', null, null],

        // Stomach
        ['capsule', 'Seclo', '20 mg', 'Omeprazole', 'Square Pharmaceuticals'],
        ['capsule', 'Seclo', '40 mg', 'Omeprazole', 'Square Pharmaceuticals'],
        ['capsule', 'Losectil', '20 mg', 'Omeprazole', 'Eskayef Pharmaceuticals'],
        ['tablet', 'Maxpro', '20 mg', 'Esomeprazole', 'Renata'],
        ['tablet', 'Maxpro', '40 mg', 'Esomeprazole', 'Renata'],
        ['capsule', 'Sergel', '20 mg', 'Esomeprazole', 'Healthcare Pharmaceuticals'],
        ['tablet', 'Nexum', '20 mg', 'Esomeprazole', 'Square Pharmaceuticals'],
        ['tablet', 'Esonix', '20 mg', 'Esomeprazole', 'Incepta Pharmaceuticals'],
        ['tablet', 'Pantonix', '20 mg', 'Pantoprazole', 'Incepta Pharmaceuticals'],
        ['tablet', 'Pantonix', '40 mg', 'Pantoprazole', 'Incepta Pharmaceuticals'],
        ['capsule', 'Omeprazole', '20 mg', null, null],
        ['tablet', 'Esomeprazole', '20 mg', null, null],
        ['tablet', 'Pantoprazole', '40 mg', null, null],
        ['tablet', 'Famotidine', '20 mg', null, null],
        ['tablet', 'Domperidone', '10 mg', null, null],
        ['tablet', 'Ondansetron', '8 mg', null, null],
        ['tablet', 'Hyoscine butylbromide', '10 mg', null, null],
        ['sachet', 'Orsaline-N', null, 'Oral rehydration salts', 'SMC Enterprise'],
        ['sachet', 'Oral rehydration salts', null, null, null],

        // Allergy and asthma
        ['tablet', 'Fexo', '120 mg', 'Fexofenadine', 'Square Pharmaceuticals'],
        ['tablet', 'Fexo', '180 mg', 'Fexofenadine', 'Square Pharmaceuticals'],
        ['tablet', 'Fenadin', '120 mg', 'Fexofenadine', 'Renata'],
        ['tablet', 'Alatrol', '10 mg', 'Cetirizine', 'Square Pharmaceuticals'],
        ['syrup', 'Alatrol', '5 mg/5 ml', 'Cetirizine', 'Square Pharmaceuticals'],
        ['tablet', 'Monas', '10 mg', 'Montelukast', 'ACME Laboratories'],
        ['inhaler', 'Azmasol', '100 mcg', 'Salbutamol', 'Beximco Pharmaceuticals'],
        ['syrup', 'Adovas', null, 'Vasaka (herbal)', 'Square Pharmaceuticals'],
        ['tablet', 'Cetirizine', '10 mg', null, null],
        ['tablet', 'Loratadine', '10 mg', null, null],
        ['tablet', 'Fexofenadine', '120 mg', null, null],
        ['tablet', 'Montelukast', '10 mg', null, null],
        ['tablet', 'Chlorpheniramine', '4 mg', null, null],
        ['inhaler', 'Salbutamol', '100 mcg', null, null],
        ['syrup', 'Salbutamol', '2 mg/5 ml', null, null],
        ['tablet', 'Prednisolone', '5 mg', null, null],

        // Infections
        ['tablet', 'Azithrocin', '500 mg', 'Azithromycin', 'Beximco Pharmaceuticals'],
        ['tablet', 'Zimax', '500 mg', 'Azithromycin', 'Square Pharmaceuticals'],
        ['suspension', 'Zimax', '200 mg/5 ml', 'Azithromycin', 'Square Pharmaceuticals'],
        ['capsule', 'Cef-3', '200 mg', 'Cefixime', 'Square Pharmaceuticals'],
        ['capsule', 'Cef-3', '400 mg', 'Cefixime', 'Square Pharmaceuticals'],
        ['tablet', 'Ciprocin', '500 mg', 'Ciprofloxacin', 'Square Pharmaceuticals'],
        ['tablet', 'Neofloxin', '500 mg', 'Ciprofloxacin', 'Beximco Pharmaceuticals'],
        ['capsule', 'Moxacil', '500 mg', 'Amoxicillin', 'Square Pharmaceuticals'],
        ['capsule', 'Tycil', '500 mg', 'Amoxicillin', 'Beximco Pharmaceuticals'],
        ['tablet', 'Moxaclav', '625 mg', 'Amoxicillin + Clavulanic acid', 'Square Pharmaceuticals'],
        ['tablet', 'Filmet', '400 mg', 'Metronidazole', 'Beximco Pharmaceuticals'],
        ['tablet', 'Amodis', '400 mg', 'Metronidazole', 'Square Pharmaceuticals'],
        ['tablet', 'Almex', '400 mg', 'Albendazole', 'Square Pharmaceuticals'],
        ['tablet', 'Azithromycin', '500 mg', null, null],
        ['capsule', 'Amoxicillin', '500 mg', null, null],
        ['capsule', 'Cefixime', '200 mg', null, null],
        ['tablet', 'Cefuroxime', '500 mg', null, null],
        ['tablet', 'Ciprofloxacin', '500 mg', null, null],
        ['tablet', 'Levofloxacin', '500 mg', null, null],
        ['capsule', 'Doxycycline', '100 mg', null, null],
        ['capsule', 'Flucloxacillin', '500 mg', null, null],
        ['tablet', 'Metronidazole', '400 mg', null, null],
        ['tablet', 'Fluconazole', '150 mg', null, null],
        ['tablet', 'Albendazole', '400 mg', null, null],
        ['cream', 'Clotrimazole', '1%', null, null],
        ['ointment', 'Mupirocin', '2%', null, null],
        ['drops', 'Ciprofloxacin eye drops', '0.3%', null, null],

        // Heart, blood pressure and diabetes
        ['tablet', 'Osartil', '50 mg', 'Losartan', 'Incepta Pharmaceuticals'],
        ['tablet', 'Angilock', '50 mg', 'Losartan', 'Square Pharmaceuticals'],
        ['tablet', 'Camlodin', '5 mg', 'Amlodipine', 'Square Pharmaceuticals'],
        ['tablet', 'Amdocal', '5 mg', 'Amlodipine', 'Beximco Pharmaceuticals'],
        ['tablet', 'Comet', '500 mg', 'Metformin', 'Square Pharmaceuticals'],
        ['tablet', 'Ecosprin', '75 mg', 'Aspirin', 'ACME Laboratories'],
        ['tablet', 'Atova', '10 mg', 'Atorvastatin', 'Beximco Pharmaceuticals'],
        ['tablet', 'Amlodipine', '5 mg', null, null],
        ['tablet', 'Losartan', '50 mg', null, null],
        ['tablet', 'Bisoprolol', '2.5 mg', null, null],
        ['tablet', 'Atorvastatin', '10 mg', null, null],
        ['tablet', 'Metformin', '500 mg', null, null],
        ['tablet', 'Gliclazide', '80 mg', null, null],
        ['tablet', 'Clopidogrel', '75 mg', null, null],
        ['tablet', 'Levothyroxine', '50 mcg', null, null],

        // Vitamins and minerals
        ['tablet', 'Ceevit', '250 mg', 'Vitamin C', 'Square Pharmaceuticals'],
        ['tablet', 'Calbo-D', '500 mg + 200 IU', 'Calcium + Vitamin D3', 'Square Pharmaceuticals'],
        ['tablet', 'Neuro-B', null, 'Vitamin B1 + B6 + B12', 'Square Pharmaceuticals'],
        ['tablet', 'Folic acid', '5 mg', null, null],
        ['capsule', 'Vitamin D3', '20000 IU', null, null],
        ['tablet', 'Zinc sulphate', '20 mg', null, null],
    ];

    /**
     * Add the common medicines the doctor does not have yet (compared by printed name, ignoring case). Returns how
     * many were added.
     */
    public static function addTo(DoctorProfile|int $doctorProfile): int
    {
        $profileId = $doctorProfile instanceof DoctorProfile ? $doctorProfile->id : $doctorProfile;
        $existing = DB::table('doctor_medicines')
            ->where('doctor_profile_id', $profileId)
            ->pluck('label')
            ->map(fn (?string $label): string => mb_strtolower((string) $label))
            ->flip();
        $now = now();

        $rows = collect(self::LIST)
            ->map(fn (array $medicine): array => [
                'doctor_profile_id' => $profileId,
                'form' => $medicine[0],
                'name' => $medicine[1],
                'strength' => $medicine[2],
                'generic_name' => $medicine[3],
                'company' => $medicine[4],
                'label' => DoctorMedicine::labelFor($medicine[0], $medicine[1], $medicine[2]),
                'is_common' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ])
            ->reject(fn (array $row): bool => $existing->has(mb_strtolower($row['label'])))
            ->values();

        foreach ($rows->chunk(100) as $chunk) {
            DB::table('doctor_medicines')->insert($chunk->all());
        }

        return $rows->count();
    }
}
