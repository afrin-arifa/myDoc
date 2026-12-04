<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Each doctor's prescription pad: the letterhead printed at the top of their prescriptions (English block on the
 * left, Bangla block on the right, optional logo, signature and footer note), the paper size, and whether myDoc
 * prints the whole letterhead or only the body onto the doctor's own pre-printed pad (with margins in millimetres).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prescription_pads', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('doctor_profile_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('print_mode', 16)->default('letterhead');
            $table->string('paper_size', 8)->default('a4');
            $table->text('header_left')->nullable();
            $table->text('header_right')->nullable();
            $table->string('footer_note', 200)->nullable();
            $table->string('logo_path')->nullable();
            $table->string('signature_path')->nullable();
            $table->unsignedTinyInteger('margin_top_mm')->default(45);
            $table->unsignedTinyInteger('margin_bottom_mm')->default(25);
            $table->unsignedTinyInteger('margin_left_mm')->default(15);
            $table->unsignedTinyInteger('margin_right_mm')->default(15);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prescription_pads');
    }
};
