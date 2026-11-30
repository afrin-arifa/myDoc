<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Until now every weekly window generated 10-minute slots whatever its slot_duration_minutes column held. The column
 * now decides the visit length, so existing windows are set to the 10 minutes they actually used; nothing a doctor or
 * patient sees changes. Only that column is written: updated_at, other columns, slots and bookings are untouched.
 * down() is a no-op, since the old values never had any effect.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('doctor_availabilities')
            ->where(fn ($query) => $query->where('slot_duration_minutes', '!=', 10)->orWhereNull('slot_duration_minutes'))
            ->update(['slot_duration_minutes' => 10]);
    }

    public function down(): void
    {
        //
    }
};
