<?php

namespace App\Mail;

use App\Models\Coach;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Base for emails sent to a client on behalf of their coach.
 *
 * - Queued, and the queued payload is encrypted (it can contain a link token).
 * - Sent from our address with the coach's business name; replies go to the coach.
 */
abstract class ClientMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Coach $coach)
    {
        $this->afterCommit();
    }

    abstract protected function subjectLine(): string;

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address(config('mail.from.address'), $this->coach->displayName()),
            replyTo: [new Address($this->coach->email, $this->coach->displayName())],
            subject: $this->subjectLine(),
        );
    }
}
