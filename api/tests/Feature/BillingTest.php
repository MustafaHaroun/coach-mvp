<?php

namespace Tests\Feature;

use App\Enums\CheckInStatus;
use App\Mail\AccountDeleted;
use App\Mail\AccountWillBeDeleted;
use App\Mail\PaymentFailed;
use App\Mail\TrialEnding;
use App\Models\CheckIn;
use App\Models\Client;
use App\Models\Coach;
use App\Models\ScheduledMessage;
use App\Services\Billing\BillingGateway;
use App\Services\Billing\BillingPlan;
use App\Services\Billing\BillingStatus;
use App\Services\CheckInScheduler;
use App\Services\ClientLinks;
use App\Services\ScheduledMessages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeBillingGateway;
use Tests\TestCase;

/** Trial, seat billing, payment problems, read-only mode and data deletion. */
class BillingTest extends TestCase
{
    use RefreshDatabase;

    private FakeBillingGateway $stripe;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake();
        $this->stripe = new FakeBillingGateway;
        $this->app->instance(BillingGateway::class, $this->stripe);
        $this->travelTo(now()->setDate(2026, 11, 11)->setTime(12, 0));
    }

    private function coach(array $attributes = []): Coach
    {
        return Coach::factory()->create(['trial_ends_at' => now()->addDays(14), ...$attributes]);
    }

    /** What Cashier stores after Stripe tells us about a subscription. */
    private function subscribe(Coach $coach, string $status = 'active', ?string $endsAt = null): void
    {
        $coach->forceFill(['stripe_id' => 'cus_'.$coach->id, 'trial_ends_at' => null])->save();
        $coach->subscriptions()->create([
            'type' => 'default', 'stripe_id' => 'sub_'.$coach->id, 'stripe_status' => $status,
            'stripe_price' => 'price_month', 'quantity' => 1, 'ends_at' => $endsAt,
        ]);
    }

    private function billingStatus(Coach $coach): array
    {
        return (new BillingStatus)->of($coach->fresh());
    }

    private function webhook(string $type, Coach $coach, array $object = [])
    {
        return $this->postJson('/stripe/webhook', [
            'id' => 'evt_test', 'type' => $type,
            'data' => ['object' => ['customer' => $coach->stripe_id, ...$object]],
        ]);
    }

    private function runLifecycle(): void
    {
        $this->artisan('billing:run')->assertSuccessful();
    }

    // --- Plan and prices -------------------------------------------------------------

    public function test_the_price_is_a_base_fee_with_15_seats_plus_150_per_extra_seat(): void
    {
        $plan = new BillingPlan;

        $this->assertSame(2900, $plan->quote(0, 'month')['total_cents']);
        $this->assertSame(2900, $plan->quote(15, 'month')['total_cents']);
        $this->assertSame(3050, $plan->quote(16, 'month')['total_cents']);
        $this->assertSame(3650, $plan->quote(20, 'month')['total_cents']);
        $this->assertSame(5, $plan->quote(20, 'month')['extra_seats']);
    }

    public function test_annual_billing_is_ten_months_for_twelve(): void
    {
        $plan = new BillingPlan;

        $this->assertSame(29000, $plan->quote(10, 'year')['total_cents']);
        $this->assertSame(29000 + 5 * 1500, $plan->quote(20, 'year')['total_cents']);
    }

    public function test_prices_come_from_config_not_code(): void
    {
        config(['billing.base_price_cents' => 3900, 'billing.included_seats' => 10, 'billing.extra_seat_cents' => 200]);

        $this->assertSame(3900 + 2 * 200, (new BillingPlan)->quote(12, 'month')['total_cents']);
        $this->assertNotSame((new BillingPlan)->fingerprint('month'), (function () {
            config(['billing.base_price_cents' => 2900]);

            return (new BillingPlan)->fingerprint('month');
        })());
    }

    // --- Trial -------------------------------------------------------------------------

    public function test_signing_up_starts_a_14_day_trial_without_a_card(): void
    {
        $this->postJson('/api/register', [
            'name' => 'New Coach', 'email' => 'new@example.com',
            'password' => 'a-long-password', 'password_confirmation' => 'a-long-password',
        ])->assertCreated();

        $coach = Coach::where('email', 'new@example.com')->sole();
        $this->assertTrue($coach->trial_ends_at->eq(now()->addDays(14)));
        $this->assertSame(BillingStatus::TRIAL, $this->billingStatus($coach)['state']);
    }

    public function test_the_account_pauses_when_the_trial_ends_without_a_card(): void
    {
        $coach = $this->coach();

        $this->travelTo(now()->addDays(14)->addMinute());

        $status = $this->billingStatus($coach);
        $this->assertSame(BillingStatus::READ_ONLY, $status['state']);
        $this->assertSame('trial_ended', $status['reason']);
        $this->assertSame(now()->subMinute()->addDays(30)->toDateString(), substr($status['deletes_at'], 0, 10));
    }

    // --- Subscribing -------------------------------------------------------------------

    public function test_coach_starts_checkout_for_the_chosen_interval_with_their_seat_count(): void
    {
        $coach = $this->coach();
        Client::factory(18)->for($coach)->create();
        Client::factory(2)->for($coach)->archived()->create();

        $this->actingAs($coach)->postJson('/api/billing/checkout', ['interval' => 'year'])
            ->assertOk()->assertJsonPath('data.url', 'https://checkout.stripe.test/session');

        $this->assertSame('year', $this->stripe->checkouts[0]['interval']);
        $this->assertSame(18, $this->stripe->checkouts[0]['quantity']); // archived clients aren't seats
        $this->assertStringEndsWith('/billing?checkout=success', $this->stripe->checkouts[0]['successUrl']);
    }

    public function test_a_coach_with_no_clients_checks_out_with_quantity_one(): void
    {
        $coach = $this->coach();

        $this->actingAs($coach)->postJson('/api/billing/checkout', ['interval' => 'month'])->assertOk();

        $this->assertSame(1, $this->stripe->checkouts[0]['quantity']); // same price as 0: the base fee
    }

    public function test_checkout_is_refused_when_already_subscribed_and_validates_the_interval(): void
    {
        $coach = $this->coach();
        $this->actingAs($coach)->postJson('/api/billing/checkout', ['interval' => 'week'])->assertUnprocessable();

        $this->subscribe($coach);
        $this->actingAs($coach)->postJson('/api/billing/checkout', ['interval' => 'month'])->assertStatus(409);
    }

    public function test_the_billing_page_shows_status_seats_and_both_prices(): void
    {
        $coach = $this->coach();
        Client::factory(17)->for($coach)->create();

        $this->actingAs($coach)->getJson('/api/billing')
            ->assertOk()
            ->assertJsonPath('data.status.state', 'trial')
            ->assertJsonPath('data.seats', 17)
            ->assertJsonPath('data.quotes.month.total_cents', 3200)
            ->assertJsonPath('data.quotes.year.total_cents', 32000)
            ->assertJsonPath('data.subscription', null);
    }

    public function test_the_customer_portal_link_returns_to_the_billing_page(): void
    {
        $coach = $this->coach();

        $this->actingAs($coach)->postJson('/api/billing/portal')
            ->assertOk()->assertJsonPath('data.url', fn ($url) => str_contains($url, urlencode('/billing')));
    }

    // --- Seat sync -----------------------------------------------------------------------

    public function test_the_stripe_quantity_follows_the_number_of_non_archived_clients(): void
    {
        $coach = $this->coach();
        $this->subscribe($coach);

        $clients = Client::factory(3)->for($coach)->create();   // 1, 2, 3
        $clients[0]->archive();                                  // 2
        $clients[0]->unarchive();                                // 3
        $this->actingAs($coach)->deleteJson("/api/clients/{$clients[1]->id}")->assertNoContent(); // 2

        $this->assertSame([1, 2, 3, 2, 3, 2], $this->stripe->quantities);
    }

    public function test_no_stripe_updates_without_a_subscription(): void
    {
        $coach = $this->coach();
        Client::factory(3)->for($coach)->create();

        $this->assertSame([], $this->stripe->quantities);
    }

    // --- Webhooks: payments --------------------------------------------------------------

    public function test_subscription_created_webhook_makes_the_account_active(): void
    {
        $coach = $this->coach(['stripe_id' => 'cus_live1']);

        $this->postJson('/stripe/webhook', ['type' => 'customer.subscription.created', 'data' => ['object' => [
            'id' => 'sub_1', 'customer' => 'cus_live1', 'status' => 'active', 'metadata' => ['type' => 'default'],
            'items' => ['data' => [['id' => 'si_1', 'quantity' => 5, 'price' => ['id' => 'price_month', 'product' => 'prod_1']]]],
        ]]])->assertOk();

        $this->assertSame(BillingStatus::ACTIVE, $this->billingStatus($coach)['state']);
        $this->assertSame(5, $coach->fresh()->subscription('default')->quantity);
    }

    public function test_a_failed_payment_starts_a_7_day_grace_period_then_pauses_the_account(): void
    {
        $coach = $this->coach();
        $this->subscribe($coach);

        $this->webhook('invoice.payment_failed', $coach)->assertOk();
        $this->webhook('invoice.payment_failed', $coach)->assertOk(); // Stripe retries: still one email

        Mail::assertQueued(PaymentFailed::class, 1);
        $this->assertSame(BillingStatus::GRACE, $this->billingStatus($coach)['state']);

        $this->travelTo(now()->addDays(7)->addMinute());
        $this->assertSame(BillingStatus::READ_ONLY, $this->billingStatus($coach)['state']);
        $this->assertSame('payment_failed', $this->billingStatus($coach)['reason']);
    }

    public function test_a_successful_payment_ends_the_grace_period(): void
    {
        $coach = $this->coach();
        $this->subscribe($coach);
        $this->webhook('invoice.payment_failed', $coach);

        $this->webhook('invoice.payment_succeeded', $coach)->assertOk();

        $this->assertNull($coach->fresh()->payment_failed_at);
        $this->assertSame(BillingStatus::ACTIVE, $this->billingStatus($coach)['state']);
    }

    public function test_seats_are_synced_before_each_renewal(): void
    {
        $coach = $this->coach();
        $this->subscribe($coach);
        Client::withoutEvents(fn () => Client::factory(4)->for($coach)->create());

        $this->webhook('invoice.upcoming', $coach)->assertOk();

        $this->assertSame([4], $this->stripe->quantities);
    }

    public function test_a_cancelled_subscription_pauses_the_account_when_it_ends(): void
    {
        $coach = $this->coach();
        $this->subscribe($coach, 'active', endsAt: now()->addDays(3)->toDateTimeString());
        $this->assertSame(BillingStatus::ACTIVE, $this->billingStatus($coach)['state']); // until the period ends

        $this->travelTo(now()->addDays(3)->addMinute());
        $status = $this->billingStatus($coach);
        $this->assertSame(BillingStatus::READ_ONLY, $status['state']);
        $this->assertSame('canceled', $status['reason']);
    }

    // --- Read-only mode ---------------------------------------------------------------------

    private function pausedCoach(): Coach
    {
        $coach = $this->coach(['trial_ends_at' => now()->subDay()]);
        $this->assertSame(BillingStatus::READ_ONLY, $this->billingStatus($coach)['state']);

        return $coach;
    }

    public function test_a_paused_account_can_look_but_not_change_anything(): void
    {
        $coach = $this->pausedCoach();
        $client = Client::factory()->for($coach)->create();

        $this->actingAs($coach)->getJson('/api/clients')->assertOk();
        $this->actingAs($coach)->getJson("/api/clients/{$client->id}")->assertOk();
        $this->actingAs($coach)->postJson('/api/clients', ['name' => 'X', 'email' => 'x@example.com', 'goal' => 'maintain'])
            ->assertForbidden()->assertJsonPath('code', 'account_read_only');
        $this->actingAs($coach)->putJson("/api/clients/{$client->id}", ['name' => 'X', 'email' => 'x@example.com', 'goal' => 'maintain'])
            ->assertForbidden();
        $this->actingAs($coach)->postJson("/api/clients/{$client->id}/check-ins")->assertForbidden();
    }

    public function test_a_paused_account_can_still_pay_log_out_and_delete_clients(): void
    {
        $coach = $this->pausedCoach();
        $client = Client::factory()->for($coach)->create();

        $this->actingAs($coach)->postJson('/api/billing/checkout', ['interval' => 'month'])->assertOk();
        $this->actingAs($coach)->postJson('/api/billing/portal')->assertOk();
        $this->actingAs($coach)->deleteJson("/api/clients/{$client->id}")->assertNoContent(); // privacy requests must work
        $this->actingAs($coach)->postJson('/api/logout')->assertNoContent();
    }

    public function test_client_pages_show_unavailable_but_deletion_requests_still_work(): void
    {
        $coach = $this->pausedCoach();
        $client = Client::factory()->for($coach)->create();
        $url = app(ClientLinks::class)->home($client);
        $token = substr($url, strrpos($url, '/') + 1);

        $this->getJson("/api/public/links/{$token}")
            ->assertOk()->assertJsonPath('data.unavailable', true)->assertJsonMissingPath('data.tasks');
        $this->postJson("/api/public/links/{$token}/nutrition", ['kind' => 'day', 'date' => now()->toDateString(), 'calories' => 2000])
            ->assertStatus(423);
        $this->postJson("/api/public/links/{$token}/deletion-request")->assertCreated();
    }

    public function test_paused_accounts_send_no_check_ins_and_their_scheduled_emails_are_cancelled(): void
    {
        $coach = $this->pausedCoach();
        Client::factory()->for($coach)->create(['status' => 'active', 'check_in_day' => now()->dayOfWeek]);
        $message = ScheduledMessage::forceCreate(['coach_id' => $coach->id, 'subject' => 'S', 'body' => 'B', 'send_at' => now()->subMinute()]);

        app(CheckInScheduler::class)->run(now()->setTime(9, 0)->toImmutable());
        app(ScheduledMessages::class)->sendDue();

        $this->assertSame(0, CheckIn::withoutGlobalScopes()->count());
        $this->assertSame('cancelled', $message->fresh()->status);
    }

    // --- Lifecycle: reminders, warnings, deletion ---------------------------------------------

    public function test_trial_reminders_go_out_3_days_before_and_on_the_last_day_once_each(): void
    {
        $coach = $this->coach(); // trial ends in 14 days

        $this->travel(10)->days();
        $this->runLifecycle();
        Mail::assertNotQueued(TrialEnding::class);

        $this->travelTo(now()->addDays(1)->addMinute()); // 3 days left
        $this->runLifecycle();
        $this->runLifecycle();
        Mail::assertQueued(TrialEnding::class, 1);

        $this->travelTo(now()->addDays(2)->addHour()); // last day
        $this->runLifecycle();
        Mail::assertQueued(TrialEnding::class, 2);
    }

    public function test_no_trial_reminders_once_subscribed(): void
    {
        $coach = $this->coach();
        $this->subscribe($coach, 'trialing');
        $coach->forceFill(['trial_ends_at' => now()->addDays(14)])->save();

        $this->travel(12)->days();
        $this->runLifecycle();

        Mail::assertNotQueued(TrialEnding::class);
    }

    public function test_paused_accounts_get_warnings_then_are_deleted_after_30_days(): void
    {
        $coach = $this->coach(['trial_ends_at' => now()]); // paused from now: deleted in 30 days
        $client = Client::factory()->for($coach)->create();
        $checkIn = CheckIn::factory()->for($client)->create(['status' => CheckInStatus::Submitted]);
        Storage::put("coaches/{$coach->id}/clients/{$client->id}/photos/a.jpg", 'x');
        $other = $this->coach();
        $othersClient = Client::factory()->for($other)->create();

        $start = now();
        $this->travelTo($start->copy()->addDays(23)->addHour());  // under 7 days left
        $this->runLifecycle();
        $this->assertDatabaseHas('coaches', ['id' => $coach->id]);
        Mail::assertQueued(AccountWillBeDeleted::class, 1);

        $this->travelTo($start->copy()->addDays(29)->addHour());  // under 1 day left
        $this->runLifecycle();
        $this->runLifecycle();
        Mail::assertQueued(AccountWillBeDeleted::class, 2);

        $this->travelTo($start->copy()->addDays(30)->addHour());  // past 30 days
        $this->runLifecycle();

        $this->assertDatabaseMissing('coaches', ['id' => $coach->id]);
        $this->assertDatabaseMissing('clients', ['id' => $client->id]);
        $this->assertDatabaseMissing('check_ins', ['id' => $checkIn->id]);
        $this->assertSame([], Storage::allFiles("coaches/{$coach->id}"));
        $this->assertContains($coach->id, $this->stripe->cancelled);
        Mail::assertQueued(AccountDeleted::class, fn ($m) => $m->hasTo($coach->email));

        // Nobody else is touched.
        $this->assertDatabaseHas('coaches', ['id' => $other->id]);
        $this->assertDatabaseHas('clients', ['id' => $othersClient->id]);
    }

    public function test_active_and_grace_accounts_are_never_deleted(): void
    {
        $active = $this->coach();
        $this->subscribe($active);
        $grace = $this->coach();
        $this->subscribe($grace);
        $grace->forceFill(['payment_failed_at' => now()])->save();

        $this->travel(60)->days();
        // Keep the grace coach within grace for this check.
        $grace->forceFill(['payment_failed_at' => now()->subDay()])->save();
        $this->runLifecycle();

        $this->assertDatabaseHas('coaches', ['id' => $active->id]);
        $this->assertDatabaseHas('coaches', ['id' => $grace->id]);
    }

    public function test_paying_again_stops_the_deletion(): void
    {
        $coach = $this->coach(['trial_ends_at' => now()]);
        $this->travel(25)->days();
        $this->subscribe($coach);

        $this->travel(10)->days();
        $this->runLifecycle();

        $this->assertDatabaseHas('coaches', ['id' => $coach->id]);
        $this->assertSame(BillingStatus::ACTIVE, $this->billingStatus($coach)['state']);
    }
}
