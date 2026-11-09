<?php

namespace App\Mail;

use App\Models\Coach;
use Carbon\CarbonInterface;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class AccountWillBeDeleted extends CoachBillingMail
{
    public function __construct(public Coach $coach, public CarbonInterface $deletesAt)
    {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your account and data will be deleted on '.$this->deletesAt->format('j F'));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.billing.account-will-be-deleted');
    }
}
