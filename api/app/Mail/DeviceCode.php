<?php

namespace App\Mail;

use App\Models\Client;
use Illuminate\Mail\Mailables\Content;

class DeviceCode extends ClientMail
{
    public function __construct(public Client $client, public string $code)
    {
        parent::__construct($client->coach);
    }

    protected function subjectLine(): string
    {
        return "Your code: {$this->code}";
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.device-code');
    }
}
