<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class SiteContactMail extends Mailable implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    /**
     * @param  array{name: string, email: string, phone?: string|null, company?: string|null, segment?: string|null, message?: string|null}  $lead
     */
    public function __construct(public array $lead) {}

    public function envelope(): Envelope
    {
        $company = $this->lead['company'] ?? null;

        return new Envelope(
            replyTo: [new Address($this->lead['email'], $this->lead['name'])],
            subject: 'Novo contato pelo site — '.($company ?: $this->lead['name']),
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.site.contact',
            with: [
                'lead' => $this->lead,
                'segmentLabel' => config('site.segments.'.($this->lead['segment'] ?? ''), null),
            ],
        );
    }
}
