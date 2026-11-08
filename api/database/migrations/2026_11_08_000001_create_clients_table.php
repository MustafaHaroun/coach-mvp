<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coach_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('email');
            $table->string('phone', 40)->nullable();
            $table->string('goal', 20);                       // App\Enums\ClientGoal
            $table->date('start_date')->nullable();
            $table->string('status', 20)->default('onboarding'); // App\Enums\ClientStatus
            $table->text('notes')->nullable();                // encrypted at rest (model cast)
            $table->string('timezone')->nullable();           // overrides the coach's timezone when set
            $table->timestamp('archived_at')->nullable();     // archived clients are hidden and are not billed
            $table->timestamps();

            $table->unique(['coach_id', 'email']);
            $table->index(['coach_id', 'archived_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clients');
    }
};
