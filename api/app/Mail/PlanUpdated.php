<?php

namespace App\Mail;

use App\Models\Client;
use Illuminate\Mail\Mailables\Content;

/** "Your plan has been updated": the numbers are on the client's page, not in the email. */
class PlanUpdated extends ClientMail
{
    public function __construct(public Client $client, public string $url)
    {
        parent::__construct($client->coach);
    }

    protected function subjectLine(): string
    {
        return 'Your plan has been updated';
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.plan-updated');
    }
}
