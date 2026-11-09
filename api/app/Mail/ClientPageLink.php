<?php

namespace App\Mail;

use App\Models\Client;
use Illuminate\Mail\Mailables\Content;

/** "Here is your coaching page" (sent when the coach clicks "Email page link"). */
class ClientPageLink extends ClientMail
{
    public function __construct(public Client $client, public string $url)
    {
        parent::__construct($client->coach);
    }

    protected function subjectLine(): string
    {
        return 'Your coaching page';
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.client-page-link');
    }
}
