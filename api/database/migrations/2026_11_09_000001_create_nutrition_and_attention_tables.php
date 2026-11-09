<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Calories and macros the client types in from their own tracking app.
        Schema::create('nutrition_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coach_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10);                    // day | week (a weekly average)
            $table->date('date');                          // the day, or the Monday of the week
            $table->unsignedSmallInteger('calories');
            $table->unsignedSmallInteger('protein_g')->nullable();
            $table->unsignedSmallInteger('carbs_g')->nullable();
            $table->unsignedSmallInteger('fat_g')->nullable();
            $table->timestamps();

            $table->unique(['client_id', 'kind', 'date']);
        });

        // "Mark as handled" on the needs-attention list: hides that flag until newer data arrives.
        Schema::create('attention_dismissals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coach_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->string('reason', 20);                  // missed_check_in | weight_stalled | low_adherence
            $table->timestamp('dismissed_at');
            $table->timestamps();

            $table->unique(['client_id', 'reason']);
        });

        Schema::table('coaches', function (Blueprint $table) {
            // Needs-attention thresholds; null = defaults (see App\Services\AttentionList).
            $table->json('attention_settings')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('coaches', fn (Blueprint $table) => $table->dropColumn('attention_settings'));
        Schema::dropIfExists('attention_dismissals');
        Schema::dropIfExists('nutrition_entries');
    }
};
