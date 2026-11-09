<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            // When the coach last asked for the intake form. It is on the client's
            // to-do list until an intake is submitted after this time.
            $table->timestamp('intake_requested_at')->nullable();

            // One-time email code for "new device" checks (only the hash is stored).
            $table->string('device_code_hash')->nullable();
            $table->timestamp('device_code_expires_at')->nullable();
            $table->unsignedTinyInteger('device_code_attempts')->default(0);
        });

        Schema::table('coaches', function (Blueprint $table) {
            // Ask clients for an email code the first time they open their page on a new device.
            $table->boolean('require_device_code')->default(false);
        });

        // Devices a client has confirmed with an email code. The token is kept on the
        // device; only its hash is stored here.
        Schema::create('client_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coach_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });

        // Clients who were already sent an intake link still have the intake to do.
        DB::table('clients')
            ->whereNull('intake_requested_at')
            ->whereExists(fn ($q) => $q->from('client_links')
                ->whereColumn('client_links.client_id', 'clients.id')
                ->where('purpose', 'intake'))
            ->update(['intake_requested_at' => DB::raw(
                "(select min(created_at) from client_links where client_links.client_id = clients.id and purpose = 'intake')"
            )]);
    }

    public function down(): void
    {
        Schema::dropIfExists('client_devices');
        Schema::table('coaches', fn (Blueprint $table) => $table->dropColumn('require_device_code'));
        Schema::table('clients', fn (Blueprint $table) => $table->dropColumn([
            'intake_requested_at', 'device_code_hash', 'device_code_expires_at', 'device_code_attempts',
        ]));
    }
};
