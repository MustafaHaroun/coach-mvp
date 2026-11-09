<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('coaches', function (Blueprint $table) {
            // Suggestions never go below these. Null = not set yet: no suggestions until the coach sets them.
            $table->unsignedSmallInteger('min_calories')->nullable();
            $table->unsignedSmallInteger('min_fat_g')->nullable();
            // Rule switches and amounts; null = defaults (see App\Services\SuggestionRules).
            $table->json('suggestion_rules')->nullable();
        });

        // Calorie/macro changes proposed by a rule, waiting for the coach.
        Schema::create('suggestions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coach_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('check_in_id')->nullable()->constrained()->nullOnDelete();
            $table->string('rule', 30);
            $table->string('status', 20)->default('pending');   // pending | approved | dismissed | superseded
            $table->json('current');                             // the targets it starts from
            $table->json('proposed');                            // calories, protein_g, carbs_g, fat_g
            $table->json('reason');                              // the numbers that triggered it
            $table->boolean('hit_minimum')->default(false);      // stopped at the coach's minimum
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index(['client_id', 'status']);
        });

        Schema::table('targets', function (Blueprint $table) {
            $table->foreignId('suggestion_id')->nullable()->constrained()->nullOnDelete();
        });

        Schema::create('reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coach_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->date('period_from');
            $table->date('period_to');
            $table->text('summary')->nullable();                 // encrypted
            $table->string('status', 20)->default('queued');     // queued | ready | failed
            $table->string('path')->nullable();                  // private storage
            $table->unsignedInteger('size_bytes')->nullable();
            $table->timestamp('shared_at')->nullable();          // visible on the client's page
            $table->timestamps();
        });

        Schema::create('message_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coach_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->text('body');
            $table->timestamps();
        });

        // One-off emails the coach schedules to one or more clients.
        Schema::create('scheduled_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coach_id')->constrained()->cascadeOnDelete();
            $table->string('subject', 150);
            $table->text('body');
            $table->timestamp('send_at');
            $table->string('status', 20)->default('scheduled');  // scheduled | sent | cancelled
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'send_at']);
        });

        Schema::create('scheduled_message_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('scheduled_message_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->timestamp('sent_at')->nullable();

            $table->unique(['scheduled_message_id', 'client_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scheduled_message_recipients');
        Schema::dropIfExists('scheduled_messages');
        Schema::dropIfExists('message_templates');
        Schema::dropIfExists('reports');
        Schema::table('targets', fn (Blueprint $table) => $table->dropConstrainedForeignId('suggestion_id'));
        Schema::dropIfExists('suggestions');
        Schema::table('coaches', fn (Blueprint $table) => $table->dropColumn(['min_calories', 'min_fat_g', 'suggestion_rules']));
    }
};
