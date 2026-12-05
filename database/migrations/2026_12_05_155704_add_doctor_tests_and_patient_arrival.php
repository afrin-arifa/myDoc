<?php

use App\Services\CommonInvestigations;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 *  - doctor_tests: each doctor's own test (investigation) list, offered as tick boxes in the prescription writer and
 *    kept by the doctor and their assistants. Starter tests for the doctor's specialty are marked is_common so they
 *    can be removed all at once. Existing doctors start with their specialty's common tests plus every test they
 *    have already ordered.
 *  - appointments.arrived_at / arrived_by: when the front desk marked the patient as arrived, for today's queue.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('doctor_tests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('doctor_profile_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->boolean('is_common')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['doctor_profile_id', 'name']);
        });

        // SQLite (tests) would rebuild the appointments table to add a foreign key, losing its generated active_slot_id
        // column, so the constraint is added only where the database can alter the table in place.
        Schema::table('appointments', function (Blueprint $table): void {
            $table->timestamp('arrived_at')->nullable()->after('cancellation_reason');
            $arrivedBy = $table->foreignId('arrived_by')->nullable()->after('arrived_at');

            if (DB::getDriverName() !== 'sqlite') {
                $arrivedBy->constrained('users')->nullOnDelete();
            }
        });

        $now = now();
        $specialties = DB::table('doctor_specialty')
            ->join('specialties', 'specialties.id', '=', 'doctor_specialty.specialty_id')
            ->get(['doctor_specialty.doctor_profile_id', 'specialties.name'])
            ->groupBy('doctor_profile_id');
        $ordered = DB::table('prescriptions')
            ->where('status', 'final')
            ->whereNotNull('investigations')
            ->get(['doctor_profile_id', 'investigations'])
            ->groupBy('doctor_profile_id');

        foreach (DB::table('doctor_profiles')->pluck('id') as $profileId) {
            $common = CommonInvestigations::forSpecialties(
                ($specialties[$profileId] ?? collect())->pluck('name')->all()
            )->map(fn (string $name): array => ['name' => $name, 'is_common' => true]);
            $own = ($ordered[$profileId] ?? collect())
                ->flatMap(fn (object $row): array => CommonInvestigations::split($row->investigations))
                ->map(fn (string $name): array => ['name' => $name, 'is_common' => false]);

            $rows = $common->concat($own)
                ->unique(fn (array $test): string => mb_strtolower($test['name']))
                ->map(fn (array $test): array => [
                    'doctor_profile_id' => $profileId,
                    'name' => mb_substr($test['name'], 0, 100),
                    'is_common' => $test['is_common'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ])
                ->values()
                ->all();

            if ($rows !== []) {
                DB::table('doctor_tests')->insert($rows);
            }
        }
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table): void {
            if (DB::getDriverName() !== 'sqlite') {
                $table->dropForeign(['arrived_by']);
            }
            $table->dropColumn(['arrived_by', 'arrived_at']);
        });

        Schema::dropIfExists('doctor_tests');
    }
};
