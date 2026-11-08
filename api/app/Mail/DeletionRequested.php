<?php

namespace App\Mail;

use App\Models\Client;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Tells the coach that a client asked for their data to be deleted. */
class DeletionRequested extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Client $client)
    {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'A client asked for their data to be deleted');
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.deletion-requested', with: [
            'url' => rtrim(config('app.frontend_url'), '/').'/clients/'.$this->client->id,
        ]);
    }
}
