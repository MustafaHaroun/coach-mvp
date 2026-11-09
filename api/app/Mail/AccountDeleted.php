<?php

namespace App\Mail;

use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Sent after deletion, so it only carries the name (the account no longer exists). */
class AccountDeleted extends CoachBillingMail
{
    public function __construct(public string $name) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your account has been deleted');
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.billing.account-deleted');
    }
}
