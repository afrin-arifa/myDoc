<?php

namespace App\Services;

use App\Models\DoctorProfile;
use App\Models\Prescription;
use Illuminate\Support\Collection;

/**
 * Test (investigation) suggestions for the prescription writer, shown as tick boxes under "Investigations": the tests
 * the doctor orders most often, then common tests for the doctor's specialties. Ticking a box only adds the test name
 * to the free-text investigations field, so the doctor can still type anything.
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
     * How many of the doctor's own frequent tests are suggested.
     */
    public const OFTEN_LIMIT = 10;

    /**
     * How many recent final prescriptions are read to find the doctor's frequent tests.
     */
    private const HISTORY_LIMIT = 200;

    /**
     * Suggestions for the writer. "often" are the doctor's own most frequent tests; "common" the specialty list
     * without those, so no test is shown twice.
     *
     * @return array{often: list<string>, common: list<string>, specialty: ?string}
     */
    public static function suggestionsFor(DoctorProfile $profile): array
    {
        $profile->loadMissing('specialties:id,name');
        $specialtyNames = $profile->specialties->pluck('name')->filter()->values();

        $often = self::frequentFor($profile);
        $taken = collect($often)->map(fn (string $test): string => mb_strtolower($test))->flip();

        $common = self::forSpecialties($specialtyNames->all())
            ->reject(fn (string $test): bool => $taken->has(mb_strtolower($test)))
            ->values()
            ->all();

        return [
            'often' => $often,
            'common' => $common,
            'specialty' => $specialtyNames->isEmpty() ? null : $specialtyNames->implode(', '),
        ];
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
            ->filter(fn (array $group): bool => $names->contains(fn (string $name): bool => self::matches($name, $group[0])))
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
            ->take(self::OFTEN_LIMIT)
            ->map(fn (Collection $same): string => $same->first())
            ->values()
            ->all();
    }

    /**
     * Three-letter keywords ("ent", "ear", "eye") must match a whole word, so "Dental" does not count as ENT.
     *
     * @param  list<string>  $keywords
     */
    private static function matches(string $specialtyName, array $keywords): bool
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
