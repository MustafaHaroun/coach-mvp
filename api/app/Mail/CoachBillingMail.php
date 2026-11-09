<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/** Base for billing emails to the coach (from the product, not on a coach's behalf). */
abstract class CoachBillingMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function billingUrl(): string
    {
        return rtrim(config('app.frontend_url'), '/').'/billing';
    }
}
