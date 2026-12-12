<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ReservationNotificationMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public readonly array $payload,
        public readonly ?string $pdfBinary = null,
    ) {}

    public function envelope(): Envelope
    {
        $details = $this->normalizedDetails();

        return new Envelope(
            subject: $this->cleanHeader($details['subject']),
            replyTo: [
                new Address($this->cleanHeader($details['contactEmail'])),
            ],
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.reservation-notification',
            with: $this->normalizedDetails(),
        );
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        if ($this->pdfBinary === null || $this->pdfBinary === '') {
            return [];
        }

        $details = $this->normalizedDetails();

        return [
            Attachment::fromData(
                fn (): string => $this->pdfBinary,
                $this->cleanHeader($details['pdfFilename'])
            )->withMime('application/pdf'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizedDetails(): array
    {
        $toName = $this->cleanHeader((string) ($this->payload['to_name'] ?? 'Requester'));
        if ($toName === '') {
            $toName = 'Requester';
        }

        $status = $this->cleanHeader((string) ($this->payload['status'] ?? 'Notification'));
        if ($status === '') {
            $status = 'Notification';
        }

        $referenceId = $this->cleanHeader((string) ($this->payload['reference_id'] ?? ''));
        $facility = $this->cleanHeader((string) ($this->payload['facility'] ?? '—')) ?: '—';
        $vehicle = $this->cleanHeader((string) ($this->payload['vehicle'] ?? '—')) ?: '—';
        $destination = $this->cleanHeader((string) ($this->payload['destination'] ?? '—')) ?: '—';
        $driverName = $this->cleanHeader((string) ($this->payload['driver_name'] ?? '—')) ?: '—';
        $driverPhone = $this->cleanHeader((string) ($this->payload['driver_phone'] ?? '—')) ?: '—';
        $date = $this->cleanHeader((string) ($this->payload['date'] ?? '—')) ?: '—';
        $startTime = $this->cleanHeader((string) ($this->payload['start_time'] ?? '—')) ?: '—';
        $endTime = $this->cleanHeader((string) ($this->payload['end_time'] ?? '—')) ?: '—';
        $purpose = trim((string) ($this->payload['purpose'] ?? '—')) ?: '—';
        $messageText = trim((string) ($this->payload['message'] ?? ''));
        $denialReason = trim((string) ($this->payload['denial_reason'] ?? ''));

        $rawContact = $this->cleanHeader((string) ($this->payload['contact_email'] ?? ''));
        $contactEmail = filter_var($rawContact, FILTER_VALIDATE_EMAIL) ? $rawContact : 'rgantalao@sic.edu.ph';

        $pdfUrl = trim((string) ($this->payload['pdf_download_url'] ?? ''));
        if ($pdfUrl !== '' && ! preg_match('#^https?://#i', $pdfUrl)) {
            $pdfUrl = '';
        }

        $pdfFilename = $this->sanitizeAttachmentFilename((string) ($this->payload['pdf_filename'] ?? 'SIC-Request-Form.pdf'));

        $isVehicleReq = ($vehicle !== '' && $vehicle !== '—' && strtolower($vehicle) !== 'none');
        $subjectTarget = $isVehicleReq ? "Vehicle Request ({$vehicle})" : $facility;

        $isApproved = $status === 'Approved';
        $isDenied = ($status === 'Rejected' || $status === 'Denied');

        if ($isApproved) {
            $subject = "Reservation Update (Approved): {$subjectTarget} [{$referenceId}]";
            $badgeBg = '#166534';
            $badgeLabel = 'APPROVED';
        } elseif ($isDenied) {
            $subject = "Reservation Update (Denied): {$subjectTarget} [{$referenceId}]";
            $badgeBg = '#991b1b';
            $badgeLabel = 'DENIED';
        } else {
            $subject = "Reservation Submitted: {$subjectTarget} [{$referenceId}]";
            $badgeBg = '#1e40af';
            $badgeLabel = 'BOOKING SUBMITTED';
        }

        $cleanHtmlMessage = $messageText;
        if ($pdfUrl !== '') {
            $cleanHtmlMessage = preg_replace(
                '/\s*Click the link below to open and download your Official Request Form \(PDF\):\s*' . preg_quote($pdfUrl, '/') . '/i',
                '',
                $cleanHtmlMessage
            ) ?? $cleanHtmlMessage;
        }
        if ($denialReason !== '') {
            $cleanHtmlMessage = preg_replace(
                '/\s*Reason for Denial:\s*' . preg_quote($denialReason, '/') . '/i',
                '',
                $cleanHtmlMessage
            ) ?? $cleanHtmlMessage;
        }
        $cleanHtmlMessage = preg_replace(
            '/\s*For questions or clarifications regarding your reservation, please contact the Facility-In-Charge at\s+[^\s]+\.?/i',
            '',
            $cleanHtmlMessage
        ) ?? $cleanHtmlMessage;
        $cleanHtmlMessage = trim($cleanHtmlMessage);

        $messageLines = $cleanHtmlMessage !== ''
            ? explode("\n", str_replace(["\r\n", "\r"], "\n", $cleanHtmlMessage))
            : [];
        $denialReasonLines = ($isDenied && $denialReason !== '')
            ? explode("\n", str_replace(["\r\n", "\r"], "\n", $denialReason))
            : [];

        $timeRange = ($startTime !== '—' && $endTime !== '—') ? "{$startTime} to {$endTime}" : $startTime;
        $driverDisplay = $driverName . (($driverPhone !== '' && $driverPhone !== '—') ? " ({$driverPhone})" : '');

        return [
            'subject' => $this->cleanHeader($subject),
            'badgeBg' => $badgeBg,
            'badgeLabel' => $badgeLabel,
            'toName' => $toName,
            'referenceId' => $referenceId,
            'isVehicleReq' => $isVehicleReq,
            'facility' => $facility,
            'vehicle' => $vehicle,
            'destination' => $destination,
            'driverName' => $driverName,
            'driverDisplay' => $driverDisplay,
            'date' => $date,
            'timeRange' => $timeRange,
            'purpose' => $purpose,
            'messageLines' => $messageLines,
            'showDenialReason' => $isDenied && $denialReasonLines !== [],
            'denialReasonLines' => $denialReasonLines,
            'pdfUrl' => $pdfUrl,
            'hasAttachment' => ($this->pdfBinary !== null && $this->pdfBinary !== ''),
            'pdfFilename' => $pdfFilename,
            'contactEmail' => $contactEmail,
        ];
    }

    private function cleanHeader(string $value): string
    {
        return trim(str_replace(["\r", "\n", "\0"], '', $value));
    }

    private function sanitizeAttachmentFilename(string $filename): string
    {
        $cleaned = $this->cleanHeader($filename);
        $cleaned = basename(str_replace('\\', '/', $cleaned));
        $cleaned = preg_replace('/[\x00-\x1F\x7F]/', '', $cleaned) ?? '';

        return $cleaned !== '' ? $cleaned : 'SIC-Request-Form.pdf';
    }
}
