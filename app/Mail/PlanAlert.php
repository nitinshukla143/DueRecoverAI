<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class PlanAlert extends Mailable
{
    public function __construct(public string $wording, public bool $summary = false) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->summary ? 'Your daily finance summary' : 'Your cash plan needs review');
    }

    public function content(): Content
    {
        return new Content(text: 'mail.reminder');
    }
}
