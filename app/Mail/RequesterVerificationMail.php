<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class RequesterVerificationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $recipientName,
        public readonly string $recipientEmail,
        public readonly string $verificationUrl,
        public readonly int $expiresInMinutes = 60,
        public readonly string $contactEmail = 'rgantalao@sic.edu.ph',
    ) {}

    public function envelope(): Envelope
    {
        $replyTo = filter_var($this->cleanHeader($this->contactEmail), FILTER_VALIDATE_EMAIL)
            ? $this->cleanHeader($this->contactEmail)
            : 'rgantalao@sic.edu.ph';

        return new Envelope(
            subject: 'Verify Your Email — San Isidro College Reservation System',
            replyTo: [new Address($replyTo)],
        );
    }

    public function content(): Content
    {
        $replyTo = filter_var($this->cleanHeader($this->contactEmail), FILTER_VALIDATE_EMAIL)
            ? $this->cleanHeader($this->contactEmail)
            : 'rgantalao@sic.edu.ph';

        return new Content(
            view: 'emails.requester-verification',
            with: [
                'recipientName' => $this->cleanHeader($this->recipientName) ?: 'Requester',
                'recipientEmail' => $this->cleanHeader($this->recipientEmail),
                'verificationUrl' => $this->verificationUrl,
                'expiresInMinutes' => $this->expiresInMinutes,
                'contactEmail' => $replyTo,
            ],
        );
    }

    private function cleanHeader(string $value): string
    {
        return trim((string) preg_replace('/[\r\n\0]+/', ' ', $value));
    }
}
