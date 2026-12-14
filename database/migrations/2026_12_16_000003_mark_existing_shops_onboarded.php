<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Shops that exist today are set up already: only new shops get the set-up wizard. */
    public function up(): void
    {
        DB::table('shops')->whereNull('onboarded_at')->update(['onboarded_at' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        // Nothing to undo: the column goes with the previous migration.
    }
};
