<?php

namespace App\Mail;

use App\Models\Coach;
use Carbon\CarbonInterface;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class TrialEnding extends CoachBillingMail
{
    public function __construct(public Coach $coach, public CarbonInterface $endsAt)
    {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your free trial ends '.($this->endsAt->isToday() || $this->endsAt->diffInHours(now(), true) < 24 ? 'today' : 'on '.$this->endsAt->format('j F')));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.billing.trial-ending');
    }
}
