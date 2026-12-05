<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Faster visits:
 *  - users: the patient's allergies and long-term conditions, shown on every prescription the doctor writes and kept
 *    up to date by the doctor or their assistant;
 *  - prescriptions: a copy of those at the time of writing (printed, never changed after finalising), who prepared
 *    the visit (an assistant entering age, sex, vitals and complaints before the doctor sees the patient), and the
 *    date of the next visit so a follow-up can be booked in one click.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->text('allergies')->nullable()->after('address');
            $table->text('chronic_conditions')->nullable()->after('allergies');
        });

        Schema::table('prescriptions', function (Blueprint $table): void {
            $table->text('allergies')->nullable()->after('vitals');
            $table->text('chronic_conditions')->nullable()->after('allergies');
            $table->date('next_visit_on')->nullable()->after('next_visit');
            $table->foreignId('prepared_by')->nullable()->after('author_id')->constrained('users')->nullOnDelete();
            $table->timestamp('prepared_at')->nullable()->after('prepared_by');
        });
    }

    public function down(): void
    {
        Schema::table('prescriptions', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('prepared_by');
            $table->dropColumn(['allergies', 'chronic_conditions', 'next_visit_on', 'prepared_at']);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['allergies', 'chronic_conditions']);
        });
    }
};
