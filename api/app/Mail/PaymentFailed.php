<?php

namespace App\Mail;

use App\Models\Coach;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class PaymentFailed extends CoachBillingMail
{
    public function __construct(public Coach $coach)
    {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your payment didn\'t go through');
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.billing.payment-failed', with: [
            'graceDays' => config('billing.grace_days'),
        ]);
    }
}
