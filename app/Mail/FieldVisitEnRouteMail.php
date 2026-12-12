<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class FieldVisitEnRouteMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public string $customerName,
        public string $serviceOrderNumber,
        public string $trackingUrl,
        public bool $onSite,
        public ?string $addressLabel,
    ) {}

    public function envelope(): Envelope
    {
        $subject = $this->onSite
            ? "Técnico no local — O.S. {$this->serviceOrderNumber}"
            : "Técnico a caminho — O.S. {$this->serviceOrderNumber}";

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.field.visit-en-route',
        );
    }
}
