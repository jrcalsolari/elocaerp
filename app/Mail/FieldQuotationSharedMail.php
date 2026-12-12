<?php

namespace App\Mail;

use App\Models\CommercialDocument;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class FieldQuotationSharedMail extends Mailable implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    public function __construct(public CommercialDocument $quotation) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Orçamento '.$this->quotation->number,
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.field.quotation-shared',
            with: ['quotation' => $this->quotation],
        );
    }
}
