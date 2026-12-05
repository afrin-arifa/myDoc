<?php

namespace App\Services;

use App\Models\DoctorProfile;
use App\Models\Prescription;
use Illuminate\Support\Collection;

/**
 * Tick-box suggestions for the chief complaints and advice fields of the prescription writer (and complaints on the
 * assistant's visit preparation): the lines the doctor writes most often in final prescriptions first, then common
 * lines for their specialty. Ticking a box only adds the line to the free-text field, so nothing is stored here and
 * the doctor can still type anything.
 *
 * Complaints are learned without their duration ("Fever for 3 days" counts as "Fever"), so the doctor ticks the
 * complaint and types how long. Specialties are matched by keyword like CommonInvestigations. The lists are a
 * convenience for writing, not clinical guidance.
 */
class CommonPhrases
{
    public const KIND_COMPLAINTS = 'complaints';

    public const KIND_ADVICE = 'advice';

    /**
     * @var list<string>
     */
    public const KINDS = [self::KIND_COMPLAINTS, self::KIND_ADVICE];

    /**
     * Complaints most patients come with, for general practice and when no specialty matches.
     *
     * @var list<string>
     */
    public const GENERAL_COMPLAINTS = [
        'Fever', 'Cough', 'Cold and runny nose', 'Sore throat', 'Headache', 'Body ache', 'Abdominal pain', 'Vomiting',
        'Loose motion', 'Burning urination', 'Chest pain', 'Shortness of breath', 'Dizziness', 'Weakness',
        'Loss of appetite', 'Back pain',
    ];

    /**
     * Advice most doctors give, for general practice and when no specialty matches.
     *
     * @var list<string>
     */
    public const GENERAL_ADVICE = [
        'Drink plenty of fluids', 'Take rest', 'Avoid oily and spicy food', 'Take medicines after meals',
        'Complete the full course of antibiotics', 'Sponge with lukewarm water if the fever is high',
        'Come back at once if symptoms get worse', 'Bring your test reports on the next visit',
        'Walk for 30 minutes every day', 'Stop smoking',
    ];

    /**
     * Keywords (lower case, matched inside the specialty name) => that specialty's common complaints and advice.
     *
     * @var list<array{0: list<string>, 1: list<string>, 2: list<string>}>
     */
    public const BY_SPECIALTY = [
        [['cardio', 'heart'],
            ['Chest pain', 'Palpitation', 'Shortness of breath on exertion', 'Swelling of legs', 'Dizziness', 'High blood pressure'],
            ['Low salt diet', 'Avoid fatty food', 'Check blood pressure regularly', 'Walk for 30 minutes every day', 'Stop smoking', 'Come at once if chest pain lasts more than 15 minutes']],
        [['gyn', 'obst', 'women', 'maternity'],
            ['Missed period', 'Irregular periods', 'Lower abdominal pain', 'White discharge', 'Nausea and vomiting', 'Heavy bleeding during periods'],
            ['Take iron and folic acid daily', 'Eat green vegetables and fruits', 'Count baby movements daily', 'Come at once if there is bleeding or water breaks', 'Avoid lifting heavy things', 'Keep regular antenatal check-ups']],
        [['pediatr', 'paediatr', 'child', 'neonat'],
            ['Fever', 'Cough', 'Loose motion', 'Vomiting', 'Not feeding well', 'Crying more than usual', 'Rash'],
            ['Continue breastfeeding', 'Give oral saline after each loose motion', 'Sponge with lukewarm water if the fever is high', 'Keep the child warm', 'Come at once if the child is drowsy or breathes fast', 'Keep vaccination up to date']],
        [['ortho', 'bone', 'joint', 'rheumat'],
            ['Knee pain', 'Back pain', 'Neck pain', 'Joint swelling', 'Morning stiffness', 'Pain after fall or injury'],
            ['Avoid lifting heavy weights', 'Use a hard bed', 'Do the exercises shown', 'Hot compress twice daily', 'Avoid sitting cross-legged', 'Keep the limb raised']],
        [['derma', 'skin', 'venereo'],
            ['Itching', 'Rash', 'Pimples', 'Hair fall', 'Dandruff', 'White patches on skin'],
            ['Keep the skin dry and clean', 'Do not share towels or clothes', 'Wash clothes in hot water and dry in the sun', 'Avoid soap on the affected area', 'Use sunscreen', 'Do not scratch']],
        [['ent', 'otolaryng', 'ear', 'nose', 'throat'],
            ['Ear pain', 'Ear discharge', 'Blocked nose', 'Sore throat', 'Hearing loss', 'Nose bleeding'],
            ['Keep water out of the ear', 'Do not use cotton buds', 'Steam inhalation twice daily', 'Gargle with warm salt water', 'Avoid cold drinks']],
        [['gastro', 'liver', 'hepat'],
            ['Abdominal pain', 'Heartburn', 'Bloating', 'Constipation', 'Loose motion', 'Yellow eyes'],
            ['Eat small meals often', 'Do not lie down right after meals', 'Avoid tea, coffee and spicy food', 'Eat more fibre and vegetables', 'Drink plenty of water', 'Avoid smoking and alcohol']],
        [['endocrin', 'diabet', 'hormone', 'thyroid'],
            ['Excessive thirst', 'Frequent urination', 'Weight loss', 'Weight gain', 'Tiredness', 'Numbness of feet'],
            ['Avoid sugar and sweets', 'Check blood sugar regularly', 'Walk for 30 minutes every day', 'Take the thyroid tablet on an empty stomach', 'Check your feet daily', 'Eat meals on time']],
        [['chest', 'pulmo', 'respir', 'lung', 'asthma'],
            ['Cough', 'Shortness of breath', 'Wheezing', 'Cough with sputum', 'Chest tightness', 'Night sweats'],
            ['Use the inhaler as shown', 'Avoid dust and smoke', 'Stop smoking', 'Rinse your mouth after the inhaler', 'Breathing exercises daily']],
        // Last, so a "Chest Medicine" doctor sees the chest lines first.
        [['general', 'family', 'internal', 'medicine'], self::GENERAL_COMPLAINTS, self::GENERAL_ADVICE],
    ];

    /**
     * How many of the doctor's own frequent lines are shown first.
     */
    public const OFTEN_LIMIT = 10;

    /**
     * How many common lines are shown after the doctor's own.
     */
    public const COMMON_LIMIT = 16;

    /**
     * A line counts as the doctor's own once it is written this many times.
     */
    public const MIN_TIMES = 2;

    /**
     * Longer lines are one-off notes, not phrases worth a tick box.
     */
    public const MAX_LENGTH = 80;

    /**
     * How many recent final prescriptions are read to find the doctor's frequent lines.
     */
    private const HISTORY_LIMIT = 200;

    /**
     * Suggestions for a field: "often" are the doctor's own frequent lines, "common" their specialty's common lines
     * that are not already among them.
     *
     * @return array{often: list<string>, common: list<string>}
     */
    public static function suggestionsFor(DoctorProfile $profile, string $kind): array
    {
        $often = collect(self::frequentFor($profile, $kind))->take(self::OFTEN_LIMIT)->values();
        $taken = $often->map(fn (string $line): string => mb_strtolower($line))->flip();

        return [
            'often' => $often->all(),
            'common' => self::forSpecialties($profile->specialties()->pluck('name')->filter()->values()->all(), $kind)
                ->reject(fn (string $line): bool => $taken->has(mb_strtolower($line)))
                ->take(self::COMMON_LIMIT)
                ->values()
                ->all(),
        ];
    }

    /**
     * Common lines for the given specialty names, specialty lines first, then the general ones, without repeats.
     *
     * @param  list<string>  $specialtyNames
     * @return Collection<int, string>
     */
    public static function forSpecialties(array $specialtyNames, string $kind): Collection
    {
        $names = collect($specialtyNames)->map(fn (string $name): string => mb_strtolower($name));
        $column = $kind === self::KIND_ADVICE ? 2 : 1;

        return collect(self::BY_SPECIALTY)
            ->filter(fn (array $group): bool => $names->contains(fn (string $name): bool => CommonInvestigations::specialtyMatches($name, $group[0])))
            ->flatMap(fn (array $group): array => $group[$column])
            ->concat($kind === self::KIND_ADVICE ? self::GENERAL_ADVICE : self::GENERAL_COMPLAINTS)
            ->unique(fn (string $line): string => mb_strtolower($line))
            ->values();
    }

    /**
     * The separate phrases in a field: one per line, and complaints may also be separated by commas. Complaints lose
     * their duration so the same complaint is counted together.
     *
     * @return list<string>
     */
    public static function split(?string $text, string $kind): array
    {
        $separators = $kind === self::KIND_COMPLAINTS ? '/[\r\n,;]+/' : '/[\r\n]+/';

        return collect(preg_split($separators, (string) $text) ?: [])
            ->map(fn (string $line): string => trim((string) preg_replace('/^\s*(\d+[.)]|[-•*])\s*/u', '', $line), " \t."))
            ->map(fn (string $line): string => $kind === self::KIND_COMPLAINTS
                ? trim((string) preg_replace('/\s+(for|since|x)\s+(\d+|a|an|one|two|three|few|last)\b.*$/iu', '', $line))
                : $line)
            ->filter(fn (string $line): bool => $line !== '' && mb_strlen($line) <= self::MAX_LENGTH)
            ->values()
            ->all();
    }

    /**
     * The lines the doctor wrote at least MIN_TIMES in recent final prescriptions, most frequent first. Spelling is
     * taken from the most recent use, and case is ignored when counting.
     *
     * @return list<string>
     */
    private static function frequentFor(DoctorProfile $profile, string $kind): array
    {
        return Prescription::query()
            ->where('doctor_profile_id', $profile->id)
            ->where('status', Prescription::STATUS_FINAL)
            ->whereNotNull($kind)
            ->latest('finalised_at')
            ->limit(self::HISTORY_LIMIT)
            ->pluck($kind)
            ->flatMap(fn (?string $text): array => collect(self::split($text, $kind))->unique(fn (string $line): string => mb_strtolower($line))->all())
            ->groupBy(fn (string $line): string => mb_strtolower($line))
            ->filter(fn (Collection $same): bool => $same->count() >= self::MIN_TIMES)
            ->sortByDesc(fn (Collection $same): int => $same->count())
            ->map(fn (Collection $same): string => ucfirst($same->first()))
            ->values()
            ->all();
    }
}
