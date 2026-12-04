<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Payments of an appointment's consultation fee: taken at the clinic counter (cash, bKash, Nagad, card, bank) and
 * recorded by staff, or paid online through the payment gateway by the patient.
 *
 * The amount always comes from the fee stored on the appointment. A generated unique column lets an appointment
 * have only one payment that counts as paid at a time; a refunded payment no longer counts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('appointment_id')->constrained()->restrictOnDelete();
            $table->foreignId('doctor_profile_id')->constrained()->restrictOnDelete();
            $table->foreignId('patient_id')->constrained('users')->restrictOnDelete();
            $table->decimal('amount', 10, 2);
            $table->char('currency', 3)->default('BDT');
            $table->string('method', 16);
            $table->string('status', 16)->default('pending');
            $table->string('reference', 100)->nullable();
            $table->string('note', 255)->nullable();
            $table->string('gateway', 20)->nullable();
            $table->string('transaction_id', 40)->nullable()->unique();
            $table->string('gateway_validation_id', 100)->nullable();
            $table->string('gateway_card_type', 50)->nullable();
            $table->string('gateway_message', 255)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->foreignId('refunded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('refund_reason', 255)->nullable();
            $table->timestamps();

            $table->unsignedBigInteger('paid_appointment_id')
                ->nullable()
                ->virtualAs("CASE WHEN status = 'paid' THEN appointment_id END");
            $table->unique('paid_appointment_id');
            $table->index(['doctor_profile_id', 'status', 'paid_at']);
            $table->index(['patient_id', 'created_at']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
