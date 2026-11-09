<?php

namespace App\Services;

use App\Mail\CoachMessage;
use App\Services\Billing\BillingStatus;
use App\Models\Client;
use App\Models\Coach;
use App\Models\ScheduledMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Sends scheduled emails whose time has come (run every minute).
 * Each recipient is marked as sent before the email is queued, so running
 * twice never sends twice. Archived clients are skipped.
 */
class ScheduledMessages
{
    public function __construct(private ClientLinks $links, private BillingStatus $billing) {}

    public function sendDue(): int
    {
        $sent = 0;

        ScheduledMessage::withoutGlobalScopes()
            ->where('status', 'scheduled')
            ->where('send_at', '<=', now())
            ->get()
            ->each(function (ScheduledMessage $message) use (&$sent) {
                // Paused account: don't send, and don't send it late either once they're back.
                $coach = Coach::find($message->coach_id);
                if (! $coach || $this->billing->isReadOnly($coach)) {
                    $message->forceFill(['status' => 'cancelled'])->save();

                    return;
                }

                $recipients = DB::table('scheduled_message_recipients')
                    ->where('scheduled_message_id', $message->id)
                    ->whereNull('sent_at')
                    ->pluck('client_id');

                foreach ($recipients as $clientId) {
                    // Claim this recipient first (idempotent).
                    $claimed = DB::table('scheduled_message_recipients')
                        ->where('scheduled_message_id', $message->id)
                        ->where('client_id', $clientId)
                        ->whereNull('sent_at')
                        ->update(['sent_at' => now()]);
                    if (! $claimed) {
                        continue;
                    }

                    $client = Client::withoutGlobalScopes()->with('coach')->find($clientId);
                    if (! $client || $client->isArchived()) {
                        continue;
                    }

                    Mail::to($client->email)->queue(new CoachMessage(
                        $client,
                        $message->subject,
                        self::fill($message->body, $client),
                        $this->links->home($client),
                    ));
                    $sent++;
                }

                $message->forceFill(['status' => 'sent', 'sent_at' => now()])->save();
            });

        return $sent;
    }

    /** Fills in {first_name} and {coach_name}. */
    public static function fill(string $text, Client $client): string
    {
        return strtr($text, [
            '{first_name}' => $client->firstName(),
            '{coach_name}' => $client->coach->displayName(),
        ]);
    }
}
