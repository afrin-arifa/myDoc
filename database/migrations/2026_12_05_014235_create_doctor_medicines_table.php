<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Each doctor's own medicine list, shared with their assistants: the names offered in the prescription writer's
 * medicine dropdown, with an optional usual dose, timing and duration filled in when the medicine is picked.
 *
 * Every doctor's list starts with the medicines they have already prescribed or saved in templates.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('doctor_medicines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('doctor_profile_id')->constrained()->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('default_dose', 30)->nullable();
            $table->string('default_timing', 20)->nullable();
            $table->unsignedSmallInteger('default_duration_value')->nullable();
            $table->string('default_duration_unit', 10)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['doctor_profile_id', 'name']);
        });

        $names = DB::table('prescription_items')
            ->join('prescriptions', 'prescriptions.id', '=', 'prescription_items.prescription_id')
            ->select('prescriptions.doctor_profile_id', 'prescription_items.medicine as name')
            ->distinct()
            ->get()
            ->map(fn (object $row): array => ['doctor' => (int) $row->doctor_profile_id, 'name' => (string) $row->name]);

        foreach (DB::table('prescription_templates')->get(['doctor_profile_id', 'content']) as $template) {
            foreach (json_decode((string) $template->content, true)['items'] ?? [] as $item) {
                $names->push(['doctor' => (int) $template->doctor_profile_id, 'name' => (string) ($item['medicine'] ?? '')]);
            }
        }

        $now = now();
        $names
            ->map(fn (array $row): array => [...$row, 'name' => trim((string) preg_replace('/\s+/u', ' ', $row['name']))])
            ->filter(fn (array $row): bool => $row['name'] !== '')
            ->unique(fn (array $row): string => $row['doctor'].'|'.mb_strtolower($row['name']))
            ->each(fn (array $row) => DB::table('doctor_medicines')->insert([
                'doctor_profile_id' => $row['doctor'],
                'name' => mb_substr($row['name'], 0, 150),
                'created_at' => $now,
                'updated_at' => $now,
            ]));
    }

    public function down(): void
    {
        Schema::dropIfExists('doctor_medicines');
    }
};
