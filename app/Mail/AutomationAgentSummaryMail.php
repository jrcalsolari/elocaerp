<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AutomationAgentSummaryMail extends Mailable implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public string $mailTitle,
        public string $mailBody,
        public ?string $actionUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->mailTitle,
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.automation.agent-summary',
            with: [
                'mailTitle' => $this->mailTitle,
                'mailBody' => $this->mailBody,
                'actionUrl' => $this->actionUrl,
            ],
        );
    }
}
