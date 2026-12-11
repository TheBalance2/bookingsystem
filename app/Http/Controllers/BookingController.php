<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesBookingPayloads;
use App\Http\Requests\StoreBookingRequest;
use App\Http\Requests\UpdateBookingStatusRequest;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Services\ConflictDetectionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class BookingController extends Controller
{
    use HandlesBookingPayloads;

    /**
     * List all bookings (including archived) newest-first for the staff dashboard.
     */
    public function index(): JsonResponse
    {
        $bookings = Booking::query()
            ->with(['vehicles', 'equipments'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'bookings' => BookingResource::collection($bookings)->resolve(),
        ]);
    }

    /**
     * Create an auto-approved Special Booking on behalf of staff (bypasses working hours & 3-day notice).
     */
    public function storeSpecial(StoreBookingRequest $request, ConflictDetectionService $conflictService): JsonResponse
    {
        $staff = Auth::guard('web')->user();

        $result = $this->createBookingTransactionally(
            validated: $request->validated(),
            conflictService: $conflictService,
            requesterUser: null,
            staffUser: $staff,
            isSpecial: true,
            loiBinary: null
        );

        if ($result['conflicts'] !== []) {
            return $this->conflictResponse($result['conflicts'], includePii: true);
        }

        /** @var Booking $booking */
        $booking = $result['booking'];

        return response()->json([
            'booking' => new BookingResource($booking),
            'referenceId' => $booking->reference_id,
        ], 201);
    }

    /**
     * Approve, reject, or update status + driver assignment + pdfFormToken for a booking.
     */
    public function updateStatus(
        UpdateBookingStatusRequest $request,
        Booking $booking,
        ConflictDetectionService $conflictService
    ): JsonResponse {
        $validated = $request->validated();

        $result = DB::transaction(function () use ($booking, $validated, $conflictService): array {
            if ($validated['status'] === 'Approved') {
                $this->lockBookingIdSetting(now('Asia/Manila'));
            }

            $locked = Booking::with(['vehicles', 'equipments'])
                ->whereKey($booking->id)
                ->lockForUpdate()
                ->firstOrFail();

            [$driverId, $driverName, $driverPhone] = $this->resolveDriverAttributes($validated, $locked);

            if ($validated['status'] === 'Approved') {
                $target = [
                    'facility' => $locked->facility_name ?? '',
                    'classroom' => $locked->classroom_name ?? '',
                    'vehicle' => $locked->vehicles->pluck('vehicle_name')->values()->all(),
                    'startDate' => $locked->start_date?->format('Y-m-d') ?? '',
                    'endDate' => $locked->end_date?->format('Y-m-d') ?? '',
                    'startTime' => $locked->start_time,
                    'endTime' => $locked->end_time,
                    'assignedDriverId' => $driverId,
                    'assignedDriverName' => $driverName,
                ];

                $conflicts = $conflictService->findConflicts(
                    $target,
                    excludeBookingId: $locked->id,
                    statuses: ['Approved'],
                    lockForUpdate: true
                );

                if ($conflicts !== []) {
                    return ['booking' => null, 'conflicts' => $conflicts];
                }
            }

            $attributes = [
                'status' => $validated['status'],
                'assigned_driver_id' => $driverId,
                'assigned_driver_name' => $driverName !== null ? Str::substr($driverName, 0, 150) : null,
                'assigned_driver_phone' => $driverPhone !== null ? Str::substr($driverPhone, 0, 30) : null,
            ];

            if (array_key_exists('pdfFormToken', $validated)) {
                $attributes['pdf_form_token'] = $validated['pdfFormToken'];
            }

            if ($validated['status'] === 'Rejected') {
                $attributes['denied_at'] = now('Asia/Manila');
                if (array_key_exists('denialReason', $validated)) {
                    $attributes['denial_reason'] = $validated['denialReason'];
                }
            } else {
                $attributes['denied_at'] = null;
                $attributes['denial_reason'] = array_key_exists('denialReason', $validated)
                    ? $validated['denialReason']
                    : null;
            }

            $locked->forceFill($attributes)->save();

            return [
                'booking' => $locked->fresh(['vehicles', 'equipments']),
                'conflicts' => [],
            ];
        });

        if ($result['conflicts'] !== []) {
            return $this->conflictResponse($result['conflicts'], includePii: true);
        }

        return response()->json([
            'booking' => new BookingResource($result['booking']),
        ]);
    }

    /**
     * Stream the private payment receipt image as a Base64 data URL for active staff.
     */
    public function receipt(Booking $booking): JsonResponse
    {
        $path = (string) ($booking->receipt_path ?? '');
        if (
            ! $booking->has_receipt
            || $path === ''
            || str_contains($path, '..')
            || ! str_starts_with($path, 'receipts/')
            || ! Storage::disk('local')->exists($path)
        ) {
            return response()->json([
                'message' => 'Receipt not found for this booking.',
            ], 404);
        }

        $binary = Storage::disk('local')->get($path);
        $mimeType = $this->resolveImageMimeType($path, $binary);

        return response()->json([
            'dataUrl' => 'data:' . $mimeType . ';base64,' . base64_encode($binary),
            'uploadedAt' => $booking->receipt_uploaded_at?->toIso8601String(),
        ]);
    }

    /**
     * Stream the private Letter of Intent PDF as a Base64 data URL for active staff.
     */
    public function letterOfIntent(Booking $booking): JsonResponse
    {
        $path = (string) ($booking->letter_of_intent_path ?? '');
        if (
            ! $booking->has_letter_of_intent
            || $path === ''
            || str_contains($path, '..')
            || ! str_starts_with($path, 'letters_of_intent/')
            || ! Storage::disk('local')->exists($path)
        ) {
            return response()->json([
                'message' => 'Letter of Intent not found for this booking.',
            ], 404);
        }

        $binary = Storage::disk('local')->get($path);

        return response()->json([
            'dataUrl' => 'data:application/pdf;base64,' . base64_encode($binary),
            'fileName' => $booking->letter_of_intent_file_name ?: 'Letter_of_Intent.pdf',
            'uploadedAt' => $booking->created_at?->toIso8601String(),
        ]);
    }

    private function resolveImageMimeType(string $path, string $binary): string
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if ($ext === 'png') {
            return 'image/png';
        }
        if ($ext === 'webp') {
            return 'image/webp';
        }
        if ($ext === 'jpg' || $ext === 'jpeg') {
            return 'image/jpeg';
        }

        $info = @getimagesizefromstring($binary);

        return match ($info[2] ?? null) {
            IMAGETYPE_PNG => 'image/png',
            IMAGETYPE_WEBP => 'image/webp',
            default => 'image/jpeg',
        };
    }
}
