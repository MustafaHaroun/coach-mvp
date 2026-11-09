<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Laravel Cashier's tables, adapted so the Stripe customer is the coach
 * (Cashier's own migrations assume a `users` table), plus our billing bits.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('coaches', function (Blueprint $table) {
            // Cashier
            $table->string('stripe_id')->nullable()->index();
            $table->string('pm_type')->nullable();
            $table->string('pm_last_four', 4)->nullable();
            $table->timestamp('trial_ends_at')->nullable();   // the 14-day no-card trial
            // Ours: when the latest payment failed (cleared when a payment succeeds).
            $table->timestamp('payment_failed_at')->nullable();
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coach_id');
            $table->string('type');
            $table->string('stripe_id')->unique();
            $table->string('stripe_status');
            $table->string('stripe_price')->nullable();
            $table->integer('quantity')->nullable();
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamps();

            $table->index(['coach_id', 'stripe_status']);
        });

        Schema::create('subscription_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscription_id');
            $table->string('stripe_id')->unique();
            $table->string('stripe_product');
            $table->string('stripe_price');
            $table->string('meter_id')->nullable();
            $table->integer('quantity')->nullable();
            $table->string('meter_event_name')->nullable();
            $table->timestamps();

            $table->index(['subscription_id', 'stripe_price']);
        });

        // Stripe objects we create from config (product, prices, portal configuration).
        Schema::create('stripe_objects', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();          // e.g. price.month
            $table->string('stripe_id');
            $table->string('fingerprint');            // the config it was created from
            $table->timestamps();
        });

        // Billing emails already sent (each at most once per trial / pause).
        Schema::create('billing_notices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coach_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 30);
            $table->string('ref', 40);                // e.g. the trial end date it's about
            $table->timestamp('sent_at');

            $table->unique(['coach_id', 'kind', 'ref']);
        });

        // Existing coaches get their 14 days from when they signed up.
        foreach (DB::table('coaches')->get(['id', 'created_at']) as $coach) {
            DB::table('coaches')->where('id', $coach->id)->update([
                'trial_ends_at' => \Carbon\CarbonImmutable::parse($coach->created_at)->addDays(14),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_notices');
        Schema::dropIfExists('stripe_objects');
        Schema::dropIfExists('subscription_items');
        Schema::dropIfExists('subscriptions');
        Schema::table('coaches', fn (Blueprint $table) => $table->dropColumn([
            'stripe_id', 'pm_type', 'pm_last_four', 'trial_ends_at', 'payment_failed_at',
        ]));
    }
};
