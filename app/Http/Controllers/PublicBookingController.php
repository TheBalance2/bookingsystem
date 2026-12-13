<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesBookingPayloads;
use App\Http\Middleware\EnsureActiveRequester;
use App\Http\Middleware\EnsureActiveStaff;
use App\Http\Requests\StoreBookingRequest;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Services\ConflictDetectionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class PublicBookingController extends Controller
{
    use HandlesBookingPayloads;

    /**
     * Return PII-free non-archived, non-rejected schedule items for the public calendar and conflict checks.
     */
    public function schedule(): JsonResponse
    {
        $bookings = Booking::query()
            ->with('vehicles')
            ->where('archived', false)
            ->where('status', '!=', 'Rejected')
            ->orderBy('start_date')
            ->orderBy('start_time')
            ->orderBy('id')
            ->get()
            ->map(function (Booking $booking): array {
                $startDate = $booking->start_date?->format('Y-m-d') ?? '';

                return [
                    'id' => (string) $booking->id,
                    'facility' => $booking->facility_name ?? '',
                    'classroom' => $booking->classroom_name ?? '',
                    'vehicle' => $booking->vehicles->pluck('vehicle_name')->values()->all(),
                    'userType' => $booking->user_type,
                    'status' => $booking->status,
                    'date' => $startDate,
                    'startDate' => $startDate,
                    'endDate' => $booking->end_date?->format('Y-m-d') ?? '',
                    'startTime' => $booking->start_time,
                    'endTime' => $booking->end_time,
                ];
            })
            ->values()
            ->all();

        return response()->json([
            'bookings' => $bookings,
        ]);
    }

    /**
     * Create a reservation owned by the currently authenticated requester account.
     */
    public function store(StoreBookingRequest $request, ConflictDetectionService $conflictService): JsonResponse
    {
        $requester = Auth::guard('requester')->user();

        $result = $this->createBookingTransactionally(
            validated: $request->validated(),
            conflictService: $conflictService,
            requesterUser: $requester,
            staffUser: null,
            isSpecial: false,
            loiBinary: $request->decodedLoiBinary()
        );

        if ($result['conflicts'] !== []) {
            return $this->conflictResponse($result['conflicts'], includePii: false);
        }

        /** @var Booking $booking */
        $booking = $result['booking'];

        return response()->json([
            'referenceId' => $booking->reference_id,
            'id' => (string) $booking->id,
        ], 201);
    }

    /**
     * List non-archived reservations belonging strictly to the authenticated requester, newest first.
     */
    public function requesterBookings(): JsonResponse
    {
        $requester = Auth::guard('requester')->user();

        $bookings = Booking::query()
            ->with(['vehicles', 'equipments'])
            ->where('requester_user_id', $requester->id)
            ->where('archived', false)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'bookings' => BookingResource::collection($bookings)->resolve(),
        ]);
    }

    /**
     * Look up a booking owned by the authenticated requester matching referenceId and email for receipt upload.
     */
    public function lookupReceipt(Request $request): JsonResponse
    {
        $requester = Auth::guard('requester')->user();

        $raw = $this->extractAliasedInputs($request, [
            'referenceId' => ['referenceId', 'reference_id'],
            'email' => ['email'],
        ]);

        if (array_key_exists('referenceId', $raw)) {
            $raw['referenceId'] = $this->trimIfString($raw['referenceId']);
        }
        if (array_key_exists('email', $raw)) {
            $raw['email'] = $this->trimIfString($raw['email']);
        }

        $validated = Validator::make($raw, [
            'referenceId' => ['required', 'string', 'max:60'],
            'email' => ['required', 'string', 'email', 'max:191'],
        ])->validate();

        $ref = strtoupper($validated['referenceId']);
        $email = strtolower($validated['email']);

        $booking = Booking::query()
            ->where('requester_user_id', $requester->id)
            ->where('archived', false)
            ->whereRaw('UPPER(reference_id) = ?', [$ref])
            ->whereRaw('LOWER(email) = ?', [$email])
            ->orderByDesc('id')
            ->first();

        if (! $booking) {
            return response()->json(['booking' => null]);
        }

        return response()->json([
            'booking' => [
                'id' => (string) $booking->id,
                'referenceId' => $booking->reference_id,
                'status' => $booking->status,
            ],
        ]);
    }

    /**
     * Upload a payment receipt image for an External Pending Payment booking owned by the requester.
     */
    public function uploadReceipt(Request $request, Booking $booking): JsonResponse
    {
        $requester = Auth::guard('requester')->user();

        if ($booking->requester_user_id === null || (int) $booking->requester_user_id !== (int) $requester->id) {
            return response()->json([
                'message' => 'You are not authorized to upload a receipt for this booking.',
            ], 403);
        }

        $raw = $this->extractAliasedInputs($request, [
            'referenceId' => ['referenceId', 'reference_id'],
            'email' => ['email'],
            'dataUrl' => ['dataUrl', 'receiptDataUrl', 'imageData', 'receipt', 'base64DataUrl', 'data_url'],
        ]);

        foreach (['referenceId', 'email', 'dataUrl'] as $field) {
            if (array_key_exists($field, $raw)) {
                $raw[$field] = $this->trimIfString($raw[$field]);
            }
        }

        $validated = Validator::make($raw, [
            'referenceId' => ['required', 'string', 'max:60'],
            'email' => ['required', 'string', 'email', 'max:191'],
            'dataUrl' => ['required', 'string'],
        ])->validate();

        $reqRef = strtoupper($validated['referenceId']);
        $reqEmail = strtolower($validated['email']);

        if ($reqRef !== strtoupper($booking->reference_id) || $reqEmail !== strtolower($booking->email)) {
            return response()->json([
                'message' => 'Reference ID or email does not match this booking.',
            ], 403);
        }

        $writtenPath = null;
        $oldPath = null;

        try {
            $response = DB::transaction(function () use (
                $booking,
                $requester,
                $reqRef,
                $reqEmail,
                $validated,
                &$writtenPath,
                &$oldPath
            ): JsonResponse {
                $locked = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();

                if ($locked->requester_user_id === null || (int) $locked->requester_user_id !== (int) $requester->id) {
                    return response()->json([
                        'message' => 'You are not authorized to upload a receipt for this booking.',
                    ], 403);
                }

                if ($reqRef !== strtoupper($locked->reference_id) || $reqEmail !== strtolower($locked->email)) {
                    return response()->json([
                        'message' => 'Reference ID or email does not match this booking.',
                    ], 403);
                }

                if ($locked->archived || $locked->status !== 'Pending Payment') {
                    return response()->json([
                        'message' => 'Receipts can only be uploaded for active bookings with Pending Payment status.',
                        'errors' => [
                            'status' => ['Receipts can only be uploaded for active bookings with Pending Payment status.'],
                        ],
                    ], 422);
                }

                $decoded = $this->decodeReceiptImageDataUrl($validated['dataUrl'], 'dataUrl');
                $receiptPath = "receipts/{$locked->id}.{$decoded['extension']}";

                if (! Storage::disk('local')->put($receiptPath, $decoded['binary'])) {
                    throw new \RuntimeException('Failed to store receipt image.');
                }

                $writtenPath = $receiptPath;
                $oldPath = $locked->receipt_path;

                $locked->forceFill([
                    'has_receipt' => true,
                    'receipt_path' => $receiptPath,
                    'receipt_uploaded_at' => now('Asia/Manila'),
                    'status' => 'Payment Under Review',
                ])->save();

                return response()->json([
                    'ok' => true,
                    'status' => 'Payment Under Review',
                ]);
            });
        } catch (\Throwable $e) {
            if ($writtenPath !== null && $writtenPath !== $oldPath) {
                Storage::disk('local')->delete($writtenPath);
            }

            throw $e;
        }

        if ($response->getStatusCode() === 200 && $oldPath && $writtenPath && $oldPath !== $writtenPath) {
            Storage::disk('local')->delete($oldPath);
        }

        return $response;
    }

    /**
     * Return booking payload for the approved-form download page (?form={id}&sig={sig}).
     */
    public function approvedPdf(Request $request, Booking $booking): JsonResponse
    {
        if ($booking->archived || $booking->status !== 'Approved') {
            abort(404);
        }

        $sig = $request->query('sig');
        $authorized = is_string($sig) && $booking->hasValidApprovedPdfSignature($sig);

        if (! $authorized) {
            $staff = Auth::guard('web')->user();
            $freshStaff = ($staff && $staff->exists) ? $staff->fresh() : null;
            if ($freshStaff !== null && $freshStaff->isStaff() && $freshStaff->isActive()) {
                $authorized = true;
            } elseif (EnsureActiveStaff::hasSessionUserMarker($request)) {
                EnsureActiveStaff::revokeSession($request, $freshStaff !== null);
            }
        }

        if (! $authorized) {
            $requester = Auth::guard('requester')->user();
            $freshRequester = ($requester && $requester->exists) ? $requester->fresh() : null;
            if (
                $freshRequester !== null
                && $freshRequester->isRequester()
                && $freshRequester->isActive()
                && $booking->requester_user_id !== null
                && (int) $booking->requester_user_id === (int) $freshRequester->id
            ) {
                $authorized = true;
            } elseif (
                ($requester !== null || EnsureActiveRequester::hasSessionUserMarker($request))
                && ($freshRequester === null || ! $freshRequester->isRequester() || ! $freshRequester->isActive())
            ) {
                EnsureActiveRequester::revokeSession($request, $freshRequester !== null);
            }
        }

        if (! $authorized) {
            abort(404);
        }

        $booking->load(['vehicles', 'equipments']);

        return response()->json([
            'booking' => new BookingResource($booking),
        ]);
    }
}
