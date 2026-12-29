<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class RetentionNotice extends Mailable
{
    public function __construct(public string $workspaceName, public string $campaign, public string $reference) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: match ($this->campaign) {
            'midtrial' => 'Make the most of your DueRecover trial',
            'trial' => 'Your DueRecover trial is ending',
            'failed' => 'Review your DueRecover payment',
            'winback' => 'Ready to restart DueRecover?',
        });
    }

    public function content(): Content
    {
        return new Content(view: 'retention-notice');
    }
}
