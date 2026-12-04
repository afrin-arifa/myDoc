<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A short patient number (for example "P-10458") printed on prescriptions and shown to staff, so a patient can be
 * recognised across visits. It is stored rather than calculated, so numbers already printed on paper never change.
 * Existing patients get theirs here; new patients get one when their account is saved (see User::booted()).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('patient_number', 16)->nullable()->unique()->after('role');
        });

        DB::table('users')
            ->where('role', 'patient')
            ->whereNull('patient_number')
            ->orderBy('id')
            ->chunkById(500, function ($patients): void {
                foreach ($patients as $patient) {
                    DB::table('users')->where('id', $patient->id)->update(['patient_number' => User::patientNumberFor((int) $patient->id)]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['patient_number']);
            $table->dropColumn('patient_number');
        });
    }
};
