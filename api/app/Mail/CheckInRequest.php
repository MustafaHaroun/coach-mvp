<?php

namespace App\Mail;

use App\Models\CheckIn;
use Illuminate\Mail\Mailables\Content;

class CheckInRequest extends ClientMail
{
    public function __construct(public CheckIn $checkIn, public string $url, public bool $isReminder = false)
    {
        parent::__construct($checkIn->client->coach);
    }

    protected function subjectLine(): string
    {
        return $this->isReminder
            ? 'Reminder: your weekly check-in is waiting'
            : 'Time for your weekly check-in';
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.check-in-request');
    }
}
