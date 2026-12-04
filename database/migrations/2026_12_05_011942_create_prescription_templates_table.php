<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A doctor's saved prescription sets (for example "Viral fever"): diagnosis, investigations, advice, next visit and
 * medicine lines, applied to a new prescription with one click. Private to the doctor who saved them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prescription_templates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('doctor_profile_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->json('content');
            $table->timestamps();

            $table->unique(['doctor_profile_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prescription_templates');
    }
};
