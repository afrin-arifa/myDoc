<?php

namespace App\Services;

use App\Models\DoctorProfile;
use App\Models\DoctorTest;
use App\Models\Prescription;
use Illuminate\Support\Collection;

/**
 * Common tests (investigations) for each specialty, the starter list added to a doctor's own test list
 * (DoctorTest, marked is_common), and the tick-box suggestions in the prescription writer: the doctor's most frequent
 * tests first, then the rest of their list. Ticking a box only adds the test name to the free-text investigations
 * field, so the doctor can still type anything.
 *
 * Specialties are names an administrator types, so they are matched by keyword ("Cardiology" and "Heart diseases"
 * both match the cardiology list). A doctor with no matching specialty gets the general list. The lists are a
 * convenience for picking, not clinical guidance.
 */
class CommonInvestigations
{
    /**
     * Tests most doctors order. Used for general practice and internal medicine, and when no specialty matches.
     *
     * @var list<string>
     */
    public const GENERAL = [
        'CBC', 'ESR', 'CRP', 'RBS', 'FBS', '2HABF', 'HbA1c', 'Lipid profile', 'S. creatinine', 'SGPT (ALT)',
        'S. electrolytes', 'TSH', 'Urine R/E', 'Stool R/E', 'Chest X-ray P/A view', 'ECG', 'USG of whole abdomen',
        'Widal test', 'Dengue NS1 antigen', 'HBsAg',
    ];

    /**
     * Keywords (lower case, matched inside the specialty name) => that specialty's common tests.
     *
     * @var list<array{0: list<string>, 1: list<string>}>
     */
    public const BY_SPECIALTY = [
        [['cardio', 'heart'], ['ECG', 'Echocardiography', 'Troponin I', 'CK-MB', 'Lipid profile', 'ETT', 'NT-proBNP', 'Chest X-ray P/A view', 'S. electrolytes', 'Holter monitoring', 'RBS', 'S. creatinine']],
        [['gyn', 'obst', 'women', 'maternity'], ['Urine for pregnancy test', 'USG of pregnancy profile', 'USG of lower abdomen', 'Hb%', 'Blood grouping & Rh typing', 'HBsAg', 'VDRL', 'OGTT', 'TSH', 'Urine R/E', 'Pap smear', 'CBC']],
        [['pediatr', 'paediatr', 'child', 'neonat'], ['CBC', 'CRP', 'Urine R/E', 'Stool R/E', 'S. bilirubin', 'Blood culture', 'Chest X-ray P/A view', 'RBS', 'Widal test', 'Dengue NS1 antigen', 'S. electrolytes']],
        [['ortho', 'bone', 'joint', 'rheumat'], ['X-ray (region)', 'RA test', 'Anti-CCP', 'S. uric acid', 'S. calcium', 'Vitamin D', 'ESR', 'CRP', 'MRI (region)', 'BMD (DEXA)']],
        [['derma', 'skin', 'venereo'], ['Skin scraping for fungus (KOH)', 'CBC', 'RBS', 'SGPT (ALT)', 'S. IgE', 'VDRL', 'TPHA', 'Patch test', 'Skin biopsy']],
        [['ent', 'otolaryng', 'ear', 'nose', 'throat'], ['X-ray PNS (OM view)', 'Pure tone audiometry', 'Tympanometry', 'Throat swab C/S', 'X-ray soft tissue neck (lateral)', 'CT scan of PNS', 'CBC']],
        [['neuro', 'brain', 'stroke'], ['CT scan of brain', 'MRI of brain', 'EEG', 'NCS', 'EMG', 'S. electrolytes', 'Vitamin B12', 'RBS', 'Lipid profile', 'Carotid Doppler']],
        [['endocrin', 'diabet', 'hormone', 'thyroid'], ['FBS', '2HABF', 'HbA1c', 'TSH', 'FT4', 'FT3', 'Lipid profile', 'S. creatinine', 'Urine for microalbumin', 'Vitamin D', 'S. cortisol']],
        [['gastro', 'liver', 'hepat'], ['LFT', 'SGPT (ALT)', 'HBsAg', 'Anti-HCV', 'USG of whole abdomen', 'Endoscopy of upper GIT', 'Colonoscopy', 'Stool R/E', 'Stool for occult blood', 'S. lipase', 'H. pylori antigen']],
        [['nephro', 'kidney', 'renal'], ['S. creatinine', 'Blood urea', 'S. electrolytes', 'eGFR', 'Urine R/E', 'Urine ACR', 'USG of KUB', 'S. uric acid', 'S. calcium', 'S. phosphate']],
        [['urolog'], ['USG of KUB with PVR', 'Urine R/E', 'Urine C/S', 'S. PSA', 'S. creatinine', 'X-ray KUB', 'Uroflowmetry']],
        [['chest', 'pulmo', 'respir', 'lung', 'asthma'], ['Chest X-ray P/A view', 'Sputum for AFB', 'GeneXpert MTB/RIF', 'Spirometry', 'CBC', 'S. IgE', 'CT scan of chest', 'ABG']],
        [['psych', 'mental'], ['TSH', 'CBC', 'RBS', 'S. electrolytes', 'LFT', 'ECG', 'Urine drug screen']],
        [['eye', 'ophthal'], ['Visual acuity', 'IOP', 'Fundoscopy', 'Slit lamp examination', 'OCT', 'RBS', 'HbA1c']],
        [['dent', 'oral', 'maxillo'], ['OPG X-ray', 'IOPA X-ray', 'CBC', 'RBS', 'BT CT', 'HBsAg']],
        [['onco', 'cancer', 'tumour', 'tumor'], ['CBC', 'LFT', 'S. creatinine', 'CT scan (region)', 'FNAC', 'Biopsy', 'CEA', 'CA-125', 'S. PSA']],
        [['surg'], ['CBC', 'RBS', 'S. creatinine', 'BT CT', 'Blood grouping & Rh typing', 'HBsAg', 'Anti-HCV', 'ECG', 'Chest X-ray P/A view', 'USG of whole abdomen']],
        // Last, so a "Chest Medicine" doctor sees the chest tests first.
        [['general', 'family', 'internal', 'medicine'], self::GENERAL],
    ];

    /**
     * How many of the doctor's frequent tests are shown first.
     */
    public const OFTEN_LIMIT = 10;

    /**
     * How many recent final prescriptions are read to find the doctor's frequent tests.
     */
    private const HISTORY_LIMIT = 200;

    /**
     * Suggestions for the writer, all from the doctor's own test list: "often" are the ones the doctor ordered most
     * in recent final prescriptions; "others" the rest of the list in name order. A test removed from the list is
     * never suggested, even if it was ordered before.
     *
     * @return array{often: list<string>, others: list<string>}
     */
    public static function suggestionsFor(DoctorProfile $profile): array
    {
        $tests = $profile->tests()->orderBy('name')->pluck('name');
        $byKey = $tests->keyBy(fn (string $test): string => mb_strtolower($test));

        $often = collect(self::frequentFor($profile))
            ->map(fn (string $test): ?string => $byKey->get(mb_strtolower($test)))
            ->filter()
            ->take(self::OFTEN_LIMIT)
            ->values();
        $taken = $often->map(fn (string $test): string => mb_strtolower($test))->flip();

        return [
            'often' => $often->all(),
            'others' => $tests->reject(fn (string $test): bool => $taken->has(mb_strtolower($test)))->values()->all(),
        ];
    }

    /**
     * The common tests for the doctor's current specialties.
     *
     * @return Collection<int, string>
     */
    public static function forProfile(DoctorProfile $profile): Collection
    {
        return self::forSpecialties($profile->specialties()->pluck('name')->filter()->values()->all());
    }

    /**
     * Add the common tests for the doctor's specialties that are not on their list yet (ignoring case). Returns how
     * many were added.
     */
    public static function addTo(DoctorProfile $profile): int
    {
        $existing = $profile->tests()->pluck('name')->map(fn (string $name): string => mb_strtolower($name))->flip();
        $now = now();

        $rows = self::forProfile($profile)
            ->reject(fn (string $name): bool => $existing->has(mb_strtolower($name)))
            ->map(fn (string $name): array => [
                'doctor_profile_id' => $profile->id,
                'name' => $name,
                'is_common' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ])
            ->values();

        if ($rows->isNotEmpty()) {
            DoctorTest::query()->insert($rows->all());
        }

        return $rows->count();
    }

    /**
     * Common tests for the given specialty names, in list order and without repeats. Falls back to the general list
     * when none match.
     *
     * @param  list<string>  $specialtyNames
     * @return Collection<int, string>
     */
    public static function forSpecialties(array $specialtyNames): Collection
    {
        $names = collect($specialtyNames)->map(fn (string $name): string => mb_strtolower($name));

        $tests = collect(self::BY_SPECIALTY)
            ->filter(fn (array $group): bool => $names->contains(fn (string $name): bool => self::specialtyMatches($name, $group[0])))
            ->flatMap(fn (array $group): array => $group[1]);

        return ($tests->isEmpty() ? collect(self::GENERAL) : $tests)
            ->unique(fn (string $test): string => mb_strtolower($test))
            ->values();
    }

    /**
     * The separate test names in an investigations text: one per line or separated by commas.
     *
     * @return list<string>
     */
    public static function split(?string $text): array
    {
        return collect(preg_split('/[\r\n,;]+/', (string) $text) ?: [])
            ->map(fn (string $test): string => trim($test, " \t-•*."))
            ->filter(fn (string $test): bool => $test !== '' && mb_strlen($test) <= 60)
            ->values()
            ->all();
    }

    /**
     * The tests the doctor ordered most in recent final prescriptions, most frequent first. Spelling is taken from
     * the first time a test appears, and case is ignored when counting.
     *
     * @return list<string>
     */
    private static function frequentFor(DoctorProfile $profile): array
    {
        return Prescription::query()
            ->where('doctor_profile_id', $profile->id)
            ->where('status', Prescription::STATUS_FINAL)
            ->whereNotNull('investigations')
            ->latest('finalised_at')
            ->limit(self::HISTORY_LIMIT)
            ->pluck('investigations')
            ->flatMap(fn (?string $text): array => self::split($text))
            ->groupBy(fn (string $test): string => mb_strtolower($test))
            ->sortByDesc(fn (Collection $same): int => $same->count())
            ->map(fn (Collection $same): string => $same->first())
            ->values()
            ->all();
    }

    /**
     * Three-letter keywords ("ent", "ear", "eye") must match a whole word, so "Dental" does not count as ENT.
     *
     * @param  list<string>  $keywords
     */
    public static function specialtyMatches(string $specialtyName, array $keywords): bool
    {
        foreach ($keywords as $keyword) {
            $found = mb_strlen($keyword) <= 3
                ? preg_match('/\b'.preg_quote($keyword, '/').'\b/u', $specialtyName) === 1
                : str_contains($specialtyName, $keyword);

            if ($found) {
                return true;
            }
        }

        return false;
    }
}
