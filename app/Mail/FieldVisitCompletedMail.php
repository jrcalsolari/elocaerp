<?php

namespace App\Mail;

use App\Models\FieldVisit;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class FieldVisitCompletedMail extends Mailable implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public FieldVisit $visit,
        public ?string $ratingUrl,
        public ?string $trackingUrl,
    ) {}

    public function envelope(): Envelope
    {
        $os = $this->visit->serviceOrder?->number ?? 'visita';

        return new Envelope(
            subject: "Atendimento concluído — O.S. {$os}",
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.field.visit-completed',
            with: [
                'visit' => $this->visit,
                'ratingUrl' => $this->ratingUrl,
                'trackingUrl' => $this->trackingUrl,
            ],
        );
    }
}
