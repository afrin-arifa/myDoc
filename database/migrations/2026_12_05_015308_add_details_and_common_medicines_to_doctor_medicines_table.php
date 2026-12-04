<?php

use App\Services\CommonMedicines;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Medicines get their parts: form (tablet, capsule, syrup…), name, strength, company and generic name. The printed
 * name ("Tab. Napa 500 mg") is kept in `label`, unique per doctor. Entries from the starter list are marked
 * is_common so a doctor can remove them all at once.
 *
 * Existing entries keep their text as the name and label. Every existing doctor gets the common medicines.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('doctor_medicines', function (Blueprint $table): void {
            $table->string('form', 20)->nullable()->after('doctor_profile_id');
            $table->string('strength', 50)->nullable()->after('name');
            $table->string('generic_name', 150)->nullable()->after('strength');
            $table->string('company', 100)->nullable()->after('generic_name');
            $table->string('label', 220)->nullable()->after('company');
            $table->boolean('is_common')->default(false)->after('default_duration_unit');
        });

        DB::table('doctor_medicines')->update(['label' => DB::raw('name')]);

        Schema::table('doctor_medicines', function (Blueprint $table): void {
            // The new index comes first: MySQL keeps one on doctor_profile_id for the foreign key at all times.
            $table->unique(['doctor_profile_id', 'label']);
            $table->dropUnique(['doctor_profile_id', 'name']);
        });

        DB::table('doctor_profiles')->orderBy('id')->pluck('id')->each(fn (int $profileId) => CommonMedicines::addTo($profileId));
    }

    public function down(): void
    {
        DB::table('doctor_medicines')->where('is_common', true)->delete();

        Schema::table('doctor_medicines', function (Blueprint $table): void {
            $table->unique(['doctor_profile_id', 'name']);
            $table->dropUnique(['doctor_profile_id', 'label']);
            $table->dropColumn(['form', 'strength', 'generic_name', 'company', 'label', 'is_common']);
        });
    }
};
