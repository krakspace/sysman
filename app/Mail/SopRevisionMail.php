<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class SopRevisionMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $title,
        public int $revision,
        public string $actionLabel,
    ) {}

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'SIMSOP · Pemberitahuan revisi '.$this->revision,
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            text: 'emails.sop-revision',
        );
    }
}
