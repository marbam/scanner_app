<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Highlights were one per date; now a day can have several, added
        // as they happen (from Your Day or the Add highlight page).
        Schema::table('day_highlights', function (Blueprint $table) {
            $table->dropUnique(['date']);
            $table->index('date');
        });
    }

    public function down(): void
    {
        // Rolling back keeps only the first highlight of each day, since the
        // unique index can't go back on while a date has more than one.
        $keep = DB::table('day_highlights')->selectRaw('min(id)')->groupBy('date');
        DB::table('day_highlights')->whereNotIn('id', $keep)->delete();

        Schema::table('day_highlights', function (Blueprint $table) {
            $table->dropIndex(['date']);
            $table->unique('date');
        });
    }
};
