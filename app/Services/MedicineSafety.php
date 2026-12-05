<?php

namespace App\Services;

use App\Models\DoctorProfile;
use Illuminate\Support\Collection;

/**
 * Safety warnings for a prescription's medicines: a medicine that matches the patient's recorded allergy (by name,
 * generic name or drug group, so "penicillin" catches amoxicillin), and the same medicine or the same generic
 * written twice. The writer shows them live; finalising needs the doctor to confirm they checked them.
 *
 * Generic names come from the doctor's medicine list (DoctorMedicine), matched by the printed name. This is a
 * reminder to look again, not a drug-interaction database: no warning does not mean the prescription is safe.
 */
class MedicineSafety
{
    /**
     * Drug groups: words that may appear in an allergy => names of medicines in the group (lower case).
     *
     * @var list<array{0: list<string>, 1: list<string>}>
     */
    public const ALLERGY_GROUPS = [
        [['penicillin', 'amoxicillin', 'ampicillin', 'amoxiclav', 'co-amoxiclav'], ['penicillin', 'amoxicillin', 'ampicillin', 'cloxacillin', 'flucloxacillin', 'amoxiclav', 'clavulan', 'piperacillin', 'benzathine']],
        [['cephalosporin', 'cefixime', 'cefuroxime', 'ceftriaxone'], ['cefixime', 'cefuroxime', 'ceftriaxone', 'cefpodoxime', 'cephalexin', 'cephradine', 'cefadroxil', 'cefotaxime', 'ceftazidime', 'cefepime', 'cefaclor']],
        [['sulfa', 'sulpha', 'sulfonamide', 'sulphonamide', 'cotrimoxazole', 'co-trimoxazole'], ['sulfamethoxazole', 'sulphamethoxazole', 'cotrimoxazole', 'co-trimoxazole', 'sulfasalazine', 'sulfadiazine']],
        [['nsaid', 'aspirin', 'ibuprofen', 'diclofenac', 'naproxen', 'painkiller'], ['aspirin', 'acetylsalicylic', 'ibuprofen', 'diclofenac', 'naproxen', 'ketorolac', 'mefenamic', 'aceclofenac', 'etoricoxib', 'celecoxib', 'indomethacin', 'piroxicam', 'ketoprofen', 'flurbiprofen']],
        [['macrolide', 'azithromycin', 'erythromycin', 'clarithromycin'], ['azithromycin', 'clarithromycin', 'erythromycin', 'roxithromycin']],
        [['quinolone', 'ciprofloxacin', 'levofloxacin'], ['ciprofloxacin', 'levofloxacin', 'moxifloxacin', 'ofloxacin', 'norfloxacin']],
        [['tetracycline', 'doxycycline'], ['tetracycline', 'doxycycline', 'minocycline']],
        [['paracetamol', 'acetaminophen'], ['paracetamol', 'acetaminophen']],
        [['opioid', 'morphine', 'codeine', 'tramadol'], ['morphine', 'codeine', 'tramadol', 'pethidine', 'tapentadol']],
        [['metronidazole', 'nitroimidazole'], ['metronidazole', 'tinidazole', 'ornidazole', 'secnidazole']],
    ];

    /**
     * Allergy text that means "no known allergy".
     *
     * @var list<string>
     */
    private const NO_ALLERGY = ['none', 'nil', 'no', 'nkda', 'nka', 'no known allergy', 'no known allergies', 'no known drug allergy', 'not known', 'n/a'];

    /**
     * Warnings for the medicines (printed names, as written) given the patient's allergy text.
     *
     * @param  list<string>  $medicines
     * @return list<string>
     */
    public function warnings(DoctorProfile $profile, ?string $allergies, array $medicines): array
    {
        $medicines = collect($medicines)->map(fn (string $name): string => trim($name))->filter()->values();

        if ($medicines->isEmpty()) {
            return [];
        }

        $generics = $profile->medicines()
            ->whereNotNull('generic_name')
            ->whereIn('label', $medicines->all())
            ->pluck('generic_name', 'label')
            ->mapWithKeys(fn (string $generic, string $label): array => [mb_strtolower($label) => $generic]);

        $items = $medicines->map(fn (string $name): array => [
            'name' => $name,
            'generic' => $generics->get(mb_strtolower($name)),
        ]);

        return [...$this->allergyWarnings($items, $allergies), ...$this->duplicateWarnings($items)];
    }

    /**
     * The separate allergies in the patient's allergy text, as written, without "no known allergy" entries.
     *
     * @return list<string>
     */
    public static function allergyTerms(?string $allergies): array
    {
        return collect(preg_split('/[\r\n,;\/]+|\.\s+|\s+and\s+/iu', (string) $allergies) ?: [])
            ->map(fn (string $term): string => trim((string) preg_replace('/\b(allerg(y|ic|ies)|to|drugs?|group)\b/iu', '', $term), " \t.-:"))
            ->filter(fn (string $term): bool => mb_strlen($term) >= 3 && ! in_array(mb_strtolower($term), self::NO_ALLERGY, true))
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, array{name: string, generic: ?string}>  $items
     * @return list<string>
     */
    private function allergyWarnings(Collection $items, ?string $allergies): array
    {
        $warnings = [];

        foreach (self::allergyTerms($allergies) as $term) {
            $needles = $this->needlesFor(mb_strtolower($term));

            foreach ($items as $item) {
                $haystack = mb_strtolower($item['name'].' '.$item['generic']);

                if (collect($needles)->contains(fn (string $needle): bool => str_contains($haystack, $needle))) {
                    $warnings[] = $this->describe($item).': the patient is allergic to '.$term.'.';
                }
            }
        }

        return array_values(array_unique($warnings));
    }

    /**
     * @param  Collection<int, array{name: string, generic: ?string}>  $items
     * @return list<string>
     */
    private function duplicateWarnings(Collection $items): array
    {
        $warnings = [];

        $items->groupBy(fn (array $item): string => mb_strtolower($item['name']))
            ->filter(fn (Collection $same): bool => $same->count() > 1)
            ->each(function (Collection $same) use (&$warnings): void {
                $warnings[] = $same->first()['name'].' is written '.$same->count().' times.';
            });

        $unique = $items->unique(fn (array $item): string => mb_strtolower($item['name']))->values();
        $byIngredient = [];
        foreach ($unique as $item) {
            foreach (self::ingredients($item['generic']) as $ingredient) {
                $byIngredient[$ingredient][] = $item['name'];
            }
        }

        foreach ($byIngredient as $ingredient => $names) {
            if (count($names) > 1) {
                $warnings[] = implode(' and ', $names).' both contain '.ucfirst($ingredient).'.';
            }
        }

        return $warnings;
    }

    /**
     * The medicine names to look for: the allergy itself, plus every medicine in a group it names.
     *
     * @return list<string>
     */
    private function needlesFor(string $term): array
    {
        $needles = [$term];

        foreach (self::ALLERGY_GROUPS as [$keys, $members]) {
            if (collect($keys)->contains(fn (string $key): bool => str_contains($term, $key))) {
                $needles = [...$needles, ...$members];
            }
        }

        return array_values(array_unique($needles));
    }

    /**
     * The active ingredients of a generic name ("Paracetamol + Caffeine" has two), lower case.
     *
     * @return list<string>
     */
    private static function ingredients(?string $generic): array
    {
        return collect(preg_split('/\s*\+\s*/', (string) $generic) ?: [])
            ->map(fn (string $part): string => mb_strtolower(trim($part)))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @param  array{name: string, generic: ?string}  $item
     */
    private function describe(array $item): string
    {
        return $item['generic'] !== null && ! str_contains(mb_strtolower($item['name']), mb_strtolower($item['generic']))
            ? $item['name'].' ('.$item['generic'].')'
            : $item['name'];
    }
}
