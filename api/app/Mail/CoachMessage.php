<?php

namespace App\Mail;

use App\Models\Client;
use Illuminate\Mail\Mailables\Content;

/** A message the coach wrote (a scheduled nudge), with a link to the client's page. */
class CoachMessage extends ClientMail
{
    public function __construct(public Client $client, public string $subjectText, public string $body, public string $url)
    {
        parent::__construct($client->coach);
    }

    protected function subjectLine(): string
    {
        return $this->subjectText;
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.coach-message');
    }
}
