<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Prescriptions written by a doctor for an appointment, and their medicine lines.
 *
 * A prescription starts as a draft and is then finalised, after which it never changes: a correction is a new
 * version (revision_of_id) that replaces it when finalised (superseded_at). Two generated unique columns make the
 * database refuse a second open draft, or a second current final prescription, for the same appointment.
 *
 * When finalised, the doctor's prescription pad is copied into `pad` (and its images copied to their own files), so
 * later changes to the pad never alter a prescription already given to a patient.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prescriptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('appointment_id')->constrained()->restrictOnDelete();
            $table->foreignId('doctor_profile_id')->constrained()->restrictOnDelete();
            $table->foreignId('patient_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('doctor_location_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 16)->default('draft');
            $table->string('number', 24)->nullable()->unique();
            $table->unsignedSmallInteger('version')->default(1);
            $table->foreignId('revision_of_id')->nullable()->constrained('prescriptions')->restrictOnDelete();
            $table->timestamp('superseded_at')->nullable();
            $table->string('patient_age', 20)->nullable();
            $table->string('patient_sex', 10)->nullable();
            $table->json('vitals')->nullable();
            $table->text('complaints')->nullable();
            $table->text('examination')->nullable();
            $table->text('diagnosis')->nullable();
            $table->text('investigations')->nullable();
            $table->text('advice')->nullable();
            $table->string('next_visit', 100)->nullable();
            $table->json('pad')->nullable();
            $table->timestamp('finalised_at')->nullable();
            $table->timestamps();

            $table->unsignedBigInteger('open_draft_appointment_id')
                ->nullable()
                ->virtualAs("CASE WHEN status = 'draft' THEN appointment_id END");
            $table->unsignedBigInteger('current_final_appointment_id')
                ->nullable()
                ->virtualAs("CASE WHEN status = 'final' AND superseded_at IS NULL THEN appointment_id END");
            $table->unique('open_draft_appointment_id');
            $table->unique('current_final_appointment_id');
            $table->index(['patient_id', 'status', 'finalised_at']);
            $table->index(['doctor_profile_id', 'status', 'finalised_at']);
        });

        Schema::create('prescription_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('prescription_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('medicine', 150);
            $table->string('dose', 30)->nullable();
            $table->string('timing', 20)->nullable();
            $table->unsignedSmallInteger('duration_value')->nullable();
            $table->string('duration_unit', 10)->nullable();
            $table->string('instructions', 150)->nullable();
            $table->timestamps();

            $table->index(['prescription_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prescription_items');
        Schema::dropIfExists('prescriptions');
    }
};
