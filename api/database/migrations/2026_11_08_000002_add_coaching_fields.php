<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('coaches', function (Blueprint $table) {
            // Hours after a check-in is due to send reminders, e.g. [24, 72].
            $table->json('reminder_offsets_hours')->nullable();
            // Overrides for the starting-targets formula (see App\Services\NutritionFormula).
            $table->json('formula_settings')->nullable();
        });

        Schema::table('clients', function (Blueprint $table) {
            $table->unsignedTinyInteger('check_in_day')->nullable(); // 0 = Sunday ... 6 = Saturday
            $table->string('sex', 10)->nullable();                   // male | female | other
            $table->date('birth_date')->nullable();
            $table->decimal('height_cm', 5, 1)->nullable();
            $table->string('activity_level', 20)->nullable();        // App\Enums\ActivityLevel
            $table->timestamp('consented_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->dropColumn(['check_in_day', 'sex', 'birth_date', 'height_cm', 'activity_level', 'consented_at']);
        });
        Schema::table('coaches', function (Blueprint $table) {
            $table->dropColumn(['reminder_offsets_hours', 'formula_settings']);
        });
    }
};
