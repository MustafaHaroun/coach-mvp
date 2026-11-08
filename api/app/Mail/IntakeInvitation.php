<?php

namespace App\Mail;

use App\Models\Client;
use Illuminate\Mail\Mailables\Content;

class IntakeInvitation extends ClientMail
{
    public function __construct(public Client $client, public string $url)
    {
        parent::__construct($client->coach);
    }

    protected function subjectLine(): string
    {
        return 'Welcome! Please fill in your intake form';
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.intake-invitation');
    }
}
