<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class InvoiceReminder extends Mailable
{
    public function __construct(public string $number, public string $wording) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Invoice {$this->number}");
    }

    public function content(): Content
    {
        return new Content(text: 'mail.reminder');
    }
}
