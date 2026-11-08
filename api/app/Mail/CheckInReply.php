<?php

namespace App\Mail;

use App\Models\CheckIn;
use Illuminate\Mail\Mailables\Content;

class CheckInReply extends ClientMail
{
    public function __construct(public CheckIn $checkIn)
    {
        parent::__construct($checkIn->client->coach);
    }

    protected function subjectLine(): string
    {
        return 'Feedback on your check-in';
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.check-in-reply');
    }
}
