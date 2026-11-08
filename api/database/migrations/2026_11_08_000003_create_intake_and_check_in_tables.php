<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('check_ins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coach_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->date('due_date');                    // the check-in day, in the client's time zone
            $table->timestamp('due_at');                 // when the request email goes out (UTC)
            $table->string('status', 20)->default('pending'); // App\Enums\CheckInStatus
            $table->decimal('weight_kg', 5, 2)->nullable();
            $table->json('measurements')->nullable();    // {waist_cm, hips_cm, chest_cm, arm_cm, thigh_cm}
            $table->unsignedTinyInteger('adherence')->nullable(); // 1-10
            $table->text('notes')->nullable();           // encrypted
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('coach_reply')->nullable();     // encrypted
            $table->timestamp('reply_sent_at')->nullable();
            $table->timestamps();

            $table->unique(['client_id', 'due_date']);
            $table->index(['coach_id', 'status']);
        });

        Schema::create('client_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coach_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->string('purpose', 20);               // App\Enums\LinkPurpose
            $table->foreignId('check_in_id')->nullable()->constrained()->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();    // sha256 of the token; the token itself is never stored
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();

            $table->index(['client_id', 'purpose']);
        });

        Schema::create('intake_responses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coach_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->text('answers');                     // encrypted JSON: goals, history, preferences
            $table->decimal('weight_kg', 5, 2);
            $table->json('measurements')->nullable();
            $table->json('suggestion');                  // {calories, protein_g, carbs_g, fat_g, inputs}
            $table->string('consent_version', 20);
            $table->timestamp('consented_at');
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coach_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('calories');
            $table->unsignedSmallInteger('protein_g');
            $table->unsignedSmallInteger('carbs_g');
            $table->unsignedSmallInteger('fat_g');
            $table->string('source', 20);                // intake | manual | suggestion (phase 4)
            $table->text('note')->nullable();
            $table->timestamp('approved_at');            // clients only ever see approved targets
            $table->timestamps();

            $table->index(['client_id', 'approved_at']);
        });

        Schema::create('photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coach_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('check_in_id')->constrained()->cascadeOnDelete();
            $table->string('pose', 10);                  // front | side | back
            $table->string('path');                      // private storage path
            $table->unsignedInteger('size_bytes');
            $table->unsignedSmallInteger('width');
            $table->unsignedSmallInteger('height');
            $table->timestamps();

            $table->unique(['check_in_id', 'pose']);
        });

        Schema::create('reminder_log', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coach_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('check_in_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);                  // request | reminder
            $table->unsignedSmallInteger('offset_hours')->default(0);
            $table->timestamp('sent_at');

            // Makes sending idempotent: each email goes out at most once.
            $table->unique(['check_in_id', 'kind', 'offset_hours']);
        });

        Schema::create('deletion_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coach_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->timestamp('dismissed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deletion_requests');
        Schema::dropIfExists('reminder_log');
        Schema::dropIfExists('photos');
        Schema::dropIfExists('targets');
        Schema::dropIfExists('intake_responses');
        Schema::dropIfExists('client_links');
        Schema::dropIfExists('check_ins');
    }
};
