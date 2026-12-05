<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // "What did you do today?": short notes, several a day, each tagged
        // with an area of life (work, family, other).
        Schema::create('diary_entries', function (Blueprint $table) {
            $table->id();
            $table->date('date')->index();
            $table->string('area', 20);
            $table->text('body');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('diary_entries');
    }
};
