<?php

namespace App\Http\Controllers;

use App\Http\Middleware\EnsureActiveRequester;
use App\Http\Middleware\EnsureActiveStaff;
use App\Mail\ReservationNotificationMail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class EmailController extends Controller
{
    private const MAX_PDF_ATTACHMENT_BYTES = 2_621_440; // 2.5 MB

    private const REPLAY_WINDOW_SECONDS = 60;

    /**
     * Send a reservation notification email via Laravel Mail with guard isolation,
     * single-use guest email tokens, PDF header validation, and 60s replay suppression.
     */
    public function send(Request $request): JsonResponse
    {
        $staff = Auth::guard('web')->user();
        $freshStaff = ($staff && $staff->exists) ? $staff->fresh() : null;
        $isActiveStaff = $freshStaff !== null && $freshStaff->isStaff() && $freshStaff->isActive();

        if (! $isActiveStaff && EnsureActiveStaff::hasSessionUserMarker($request)) {
            EnsureActiveStaff::revokeSession($request, $freshStaff !== null);
        }

        $freshRequester = null;
        if (! $isActiveStaff) {
            $requester = Auth::guard('requester')->user();
            $freshRequester = ($requester && $requester->exists) ? $requester->fresh() : null;
            $isActiveRequester = $freshRequester !== null
                && $freshRequester->isRequester()
                && $freshRequester->isActive();

            if (! $isActiveRequester) {
                if ($requester !== null || EnsureActiveRequester::hasSessionUserMarker($request)) {
                    EnsureActiveRequester::revokeSession($request, $freshRequester !== null);
                }

                return response()->json([
                    'ok' => false,
                    'blocked' => true,
                    'error' => 'Authenticated active requester or staff session is required.',
                    'message' => 'Authenticated active requester or staff session is required.',
                ], 403);
            }

            $rawToken = $request->input('email_token');
            if ($rawToken === null || (is_string($rawToken) && trim($rawToken) === '')) {
                return response()->json([
                    'ok' => false,
                    'blocked' => true,
                    'error' => 'Missing or invalid single-use submission email token.',
                    'message' => 'Missing or invalid single-use submission email token.',
                ], 403);
            }
        }

        $input = $this->extractSanitizedInput($request);

        $validated = Validator::make($input, [
            'to_email' => ['required', 'string', 'email', 'max:191'],
            'to_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'facility' => ['sometimes', 'nullable', 'string', 'max:255'],
            'vehicle' => ['sometimes', 'nullable', 'string', 'max:500'],
            'destination' => ['sometimes', 'nullable', 'string', 'max:500'],
            'driver_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'driver_phone' => ['sometimes', 'nullable', 'string', 'max:100'],
            'date' => ['sometimes', 'nullable', 'string', 'max:255'],
            'start_time' => ['sometimes', 'nullable', 'string', 'max:100'],
            'end_time' => ['sometimes', 'nullable', 'string', 'max:100'],
            'purpose' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'status' => ['sometimes', 'nullable', 'string', 'max:100'],
            'reference_id' => ['required', 'string', 'max:60', Rule::notIn(['—'])],
            'email_token' => ['sometimes', 'nullable', 'string', 'max:255'],
            'message' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'denial_reason' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'contact_email' => ['sometimes', 'nullable', 'string', 'max:191'],
            'pdf_download_url' => ['sometimes', 'nullable', 'string', 'url:http,https', 'max:2000'],
            'pdf_base64' => ['sometimes', 'nullable', 'string'],
            'pdf_filename' => ['sometimes', 'nullable', 'string', 'max:255'],
        ])->validate();

        $toEmail = $validated['to_email'];

        if (! $isActiveStaff) {
            $requesterEmail = strtolower(trim((string) $freshRequester->email));
            $emailToken = trim((string) ($validated['email_token'] ?? ''));
            $tokenData = $emailToken !== ''
                ? Cache::pull(RateLimitController::tokenCacheKey($emailToken))
                : null;

            $tokenEmail = is_array($tokenData) ? strtolower(trim((string) ($tokenData['email'] ?? ''))) : '';
            $tokenRequesterId = is_array($tokenData) ? ($tokenData['requester_id'] ?? null) : null;

            if (
                $tokenEmail === ''
                || $requesterEmail === ''
                || ! is_int($tokenRequesterId)
                || $tokenRequesterId !== (int) $freshRequester->id
                || ! hash_equals($tokenEmail, $requesterEmail)
                || ! hash_equals($tokenEmail, $toEmail)
                || ! hash_equals($requesterEmail, $toEmail)
            ) {
                return response()->json([
                    'ok' => false,
                    'blocked' => true,
                    'error' => 'Submission email token is invalid, expired, or does not match recipient.',
                    'message' => 'Submission email token is invalid, expired, or does not match recipient.',
                ], 403);
            }
        }

        $pdfBinary = $this->decodeOptionalPdfAttachment($validated['pdf_base64'] ?? null);

        $status = $this->cleanHeaderString((string) ($validated['status'] ?? 'Notification')) ?: 'Notification';
        $referenceId = $this->cleanHeaderString((string) $validated['reference_id']);
        $messageText = trim((string) ($validated['message'] ?? ''));
        $toName = $this->cleanHeaderString((string) ($validated['to_name'] ?? 'Requester')) ?: 'Requester';

        $replayKey = 'mail_replay:' . hash('sha256', implode('|', [
            $toEmail,
            strtolower($status),
            strtoupper($referenceId),
            hash('sha256', $messageText),
            $pdfBinary !== null ? hash('sha256', $pdfBinary) : 'no-pdf',
        ]));

        if (! Cache::add($replayKey, true, now()->addSeconds(self::REPLAY_WINDOW_SECONDS))) {
            return response()->json([
                'ok' => true,
                'provider' => 'laravel-mail',
                'attached' => $pdfBinary !== null,
                'suppressed' => true,
            ]);
        }

        $mailPayload = [
            'to_email' => $toEmail,
            'to_name' => $toName,
            'facility' => $validated['facility'] ?? '—',
            'vehicle' => $validated['vehicle'] ?? '—',
            'destination' => $validated['destination'] ?? '—',
            'driver_name' => $validated['driver_name'] ?? '—',
            'driver_phone' => $validated['driver_phone'] ?? '—',
            'date' => $validated['date'] ?? '—',
            'start_time' => $validated['start_time'] ?? '—',
            'end_time' => $validated['end_time'] ?? '—',
            'purpose' => $validated['purpose'] ?? '—',
            'status' => $status,
            'reference_id' => $referenceId,
            'message' => $messageText,
            'denial_reason' => $validated['denial_reason'] ?? '',
            'contact_email' => $validated['contact_email'] ?? '',
            'pdf_download_url' => $validated['pdf_download_url'] ?? '',
            'pdf_filename' => $validated['pdf_filename'] ?? 'SIC-Request-Form.pdf',
        ];

        try {
            Mail::to(new Address($toEmail, $toName))
                ->send(new ReservationNotificationMail($mailPayload, $pdfBinary));
        } catch (\Throwable $e) {
            Cache::forget($replayKey);
            throw $e;
        }

        return response()->json([
            'ok' => true,
            'provider' => 'laravel-mail',
            'attached' => $pdfBinary !== null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function extractSanitizedInput(Request $request): array
    {
        $headerLineFields = [
            'to_name',
            'facility',
            'vehicle',
            'destination',
            'driver_name',
            'driver_phone',
            'date',
            'start_time',
            'end_time',
            'status',
            'reference_id',
            'pdf_filename',
        ];

        $textFields = [
            'purpose',
            'email_token',
            'message',
            'denial_reason',
            'contact_email',
            'pdf_base64',
        ];

        $input = [];

        if ($request->exists('to_email')) {
            $rawToEmail = $request->input('to_email');
            $input['to_email'] = is_string($rawToEmail) ? strtolower(trim($rawToEmail)) : $rawToEmail;
        }

        foreach ($headerLineFields as $field) {
            if ($request->exists($field)) {
                $val = $request->input($field);
                $input[$field] = is_string($val) ? $this->cleanHeaderString($val) : $val;
            }
        }

        foreach ($textFields as $field) {
            if ($request->exists($field)) {
                $input[$field] = $this->trimIfString($request->input($field));
            }
        }

        if ($request->exists('pdf_download_url')) {
            $input['pdf_download_url'] = $this->trimIfString($request->input('pdf_download_url'));
        } elseif ($request->exists('download_link')) {
            $input['pdf_download_url'] = $this->trimIfString($request->input('download_link'));
        } elseif ($request->exists('pdf_url')) {
            $input['pdf_download_url'] = $this->trimIfString($request->input('pdf_url'));
        }

        return $input;
    }

    private function cleanHeaderString(string $value): string
    {
        return trim(str_replace(["\r", "\n", "\0"], '', $value));
    }

    private function decodeOptionalPdfAttachment(?string $raw): ?string
    {
        if ($raw === null || trim($raw) === '') {
            return null;
        }

        $trimmed = trim($raw);
        $base64Payload = $trimmed;

        if (str_contains($trimmed, 'base64,')) {
            [$prefix, $after] = explode('base64,', $trimmed, 2);
            if (! str_starts_with(strtolower($prefix), 'data:application/pdf')) {
                throw ValidationException::withMessages([
                    'pdf_base64' => ['PDF attachment data URI must declare application/pdf MIME type.'],
                ]);
            }
            $base64Payload = $after;
        }

        $base64Payload = preg_replace('/\s+/', '', $base64Payload) ?? '';
        if ($base64Payload === '' || strlen($base64Payload) > 3_600_000) {
            throw ValidationException::withMessages([
                'pdf_base64' => ['PDF attachment exceeds the 2.5 MB limit or is empty.'],
            ]);
        }

        $binary = base64_decode($base64Payload, true);
        if ($binary === false || $binary === '') {
            throw ValidationException::withMessages([
                'pdf_base64' => ['PDF attachment Base64 payload is invalid.'],
            ]);
        }

        if (strlen($binary) > self::MAX_PDF_ATTACHMENT_BYTES) {
            throw ValidationException::withMessages([
                'pdf_base64' => ['PDF attachment exceeds the 2.5 MB maximum decoded size.'],
            ]);
        }

        if (strlen($binary) < 5 || substr($binary, 0, 5) !== '%PDF-') {
            throw ValidationException::withMessages([
                'pdf_base64' => ['Attached file is not a valid PDF document (missing %PDF- signature).'],
            ]);
        }

        return $binary;
    }
}
