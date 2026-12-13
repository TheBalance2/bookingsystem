<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesBookingPayloads;
use App\Http\Requests\StoreBookingRequest;
use App\Http\Requests\UpdateBookingStatusRequest;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Models\Driver;
use App\Services\ConflictDetectionService;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class BookingController extends Controller
{
    use HandlesBookingPayloads;

    /**
     * Exact whitelist mirrored from frontend BookingModel.ALLOWED_RESTORE_FIELDS.
     *
     * @var array<string, true>
     */
    private const ALLOWED_RESTORE_FIELDS = [
        'referenceId' => true,
        'userType' => true,
        'firstName' => true,
        'lastName' => true,
        'middleInitial' => true,
        'name' => true,
        'contactPerson' => true,
        'department' => true,
        'parentDepartment' => true,
        'collegeSchool' => true,
        'officeHead' => true,
        'position' => true,
        'contactNumber' => true,
        'employeeId' => true,
        'address' => true,
        'shortAddress' => true,
        'addressDetails' => true,
        'agencyType' => true,
        'agencyName' => true,
        'officeName' => true,
        'organization' => true,
        'agency' => true,
        'email' => true,
        'facility' => true,
        'classroom' => true,
        'vehicle' => true,
        'destination' => true,
        'assignedDriverId' => true,
        'assignedDriverName' => true,
        'assignedDriverPhone' => true,
        'date' => true,
        'startDate' => true,
        'endDate' => true,
        'startTime' => true,
        'endTime' => true,
        'numPersons' => true,
        'purpose' => true,
        'equipment' => true,
        'otherEquipment' => true,
        'considerations' => true,
        'dateSubmitted' => true,
        'status' => true,
        'denialReason' => true,
        'deniedAt' => true,
        'archived' => true,
        'archivedAt' => true,
        'archivedBy' => true,
        'archiveYear' => true,
        'hasReceipt' => true,
        'receiptUploadedAt' => true,
        'hasLetterOfIntent' => true,
        'letterOfIntentFileName' => true,
        'isSpecialBooking' => true,
        'createdByAdmin' => true,
        'lookupKey' => true,
        'createdAt' => true,
    ];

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

    /**
     * Move a single Rejected booking to the archive (step 1 before permanent deletion).
     */
    public function archive(Booking $booking): JsonResponse
    {
        $now = now('Asia/Manila');
        $actor = $this->resolveStaffActorLabel();

        $result = DB::transaction(function () use ($booking, $now, $actor): array {
            $locked = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'Rejected') {
                return ['rejected' => true, 'archiveYear' => null];
            }

            $archiveYear = $locked->start_date
                ? (int) $locked->start_date->format('Y')
                : (int) $now->format('Y');

            if ($locked->archived) {
                return [
                    'rejected' => false,
                    'archiveYear' => $locked->archive_year !== null ? (int) $locked->archive_year : $archiveYear,
                ];
            }

            $locked->forceFill([
                'archived' => true,
                'archived_at' => $now,
                'archived_by' => $actor,
                'archive_year' => $archiveYear,
            ])->save();

            return [
                'rejected' => false,
                'archiveYear' => $archiveYear,
            ];
        });

        if ($result['rejected']) {
            return response()->json([
                'message' => 'Only Denied reservations can be archived individually. Use Yearly Archive for Approved or Pending records.',
                'errors' => [
                    'status' => ['Only Denied reservations can be archived individually. Use Yearly Archive for Approved or Pending records.'],
                ],
            ], 422);
        }

        return response()->json([
            'archived' => true,
            'archiveYear' => $result['archiveYear'],
        ]);
    }

    /**
     * Archive all non-archived bookings whose start_date falls within a past calendar year.
     */
    public function archiveYear(Request $request): JsonResponse
    {
        $now = now('Asia/Manila');
        $currentYear = (int) $now->format('Y');

        $validated = Validator::make(
            ['year' => $this->rejectBooleanForInteger($request->input('year'))],
            ['year' => ['required', 'integer', 'min:1900', 'lt:' . $currentYear]],
            ['year.lt' => "Only past years (before {$currentYear}) can be archived."]
        )->validate();

        $year = (int) $validated['year'];
        $actor = $this->resolveStaffActorLabel();
        $startOfYear = sprintf('%04d-01-01', $year);
        $endOfYear = sprintf('%04d-12-31', $year);

        $archivedCount = DB::transaction(function () use ($startOfYear, $endOfYear, $year, $now, $actor): int {
            return Booking::query()
                ->where('archived', false)
                ->whereDate('start_date', '>=', $startOfYear)
                ->whereDate('start_date', '<=', $endOfYear)
                ->update([
                    'archived' => true,
                    'archived_at' => $now,
                    'archived_by' => $actor,
                    'archive_year' => $year,
                    'updated_at' => $now,
                ]);
        });

        return response()->json([
            'archivedCount' => (int) $archivedCount,
        ]);
    }

    /**
     * Restore archived bookings by ID back to active reservations.
     */
    public function restoreArchived(Request $request): JsonResponse
    {
        $ids = $this->validateBookingIdList($request);
        if ($ids === []) {
            return response()->json(['restoredCount' => 0]);
        }

        $now = now('Asia/Manila');

        $restoredCount = DB::transaction(function () use ($ids, $now): int {
            return Booking::query()
                ->whereIn('id', $ids)
                ->where('archived', true)
                ->update([
                    'archived' => false,
                    'archived_at' => null,
                    'archived_by' => null,
                    'archive_year' => null,
                    'updated_at' => $now,
                ]);
        });

        return response()->json([
            'restoredCount' => (int) $restoredCount,
        ]);
    }

    /**
     * Stamp legacy Rejected rows lacking denied_at and purge Rejected bookings older than 30 days.
     */
    public function purgeExpiredDenied(): JsonResponse
    {
        $now = now('Asia/Manila');
        $cutoff = $now->copy()->subDays(30);
        $filesToDelete = [];

        $result = DB::transaction(function () use ($now, $cutoff, &$filesToDelete): array {
            $stampedCount = Booking::query()
                ->where('status', 'Rejected')
                ->whereNull('denied_at')
                ->update([
                    'denied_at' => $now,
                    'updated_at' => $now,
                ]);

            $expired = Booking::query()
                ->where('status', 'Rejected')
                ->whereNotNull('denied_at')
                ->where('denied_at', '<=', $cutoff)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id', 'reference_id', 'receipt_path', 'letter_of_intent_path']);

            if ($expired->isEmpty()) {
                return [
                    'purgedCount' => 0,
                    'purgedRefs' => [],
                    'stampedCount' => (int) $stampedCount,
                ];
            }

            $purgedRefs = [];
            $expiredIds = [];
            foreach ($expired as $row) {
                $expiredIds[] = $row->id;
                $purgedRefs[] = $row->reference_id ?: (string) $row->id;
                array_push($filesToDelete, ...$this->collectBookingPrivatePaths($row));
            }

            $purgedCount = Booking::query()->whereIn('id', $expiredIds)->delete();

            return [
                'purgedCount' => (int) $purgedCount,
                'purgedRefs' => $purgedRefs,
                'stampedCount' => (int) $stampedCount,
            ];
        });

        $this->deletePrivateBookingFiles($filesToDelete);

        return response()->json($result);
    }

    /**
     * Permanently delete an archived Rejected booking and its private receipt/LOI files.
     */
    public function destroy(Booking $booking): JsonResponse
    {
        $filesToDelete = [];

        $errorMessage = DB::transaction(function () use ($booking, &$filesToDelete): ?string {
            $locked = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'Rejected') {
                return 'Only Denied reservations can be permanently deleted. Use Yearly Archive for other bookings.';
            }

            if (! $locked->archived) {
                return 'Only archived Denied reservations can be permanently deleted. Move this booking to Archive first.';
            }

            $filesToDelete = $this->collectBookingPrivatePaths($locked);
            $locked->delete();

            return null;
        });

        if ($errorMessage !== null) {
            return response()->json([
                'message' => $errorMessage,
                'errors' => ['booking' => [$errorMessage]],
            ], 422);
        }

        $this->deletePrivateBookingFiles($filesToDelete);

        return response()->json(['ok' => true]);
    }

    /**
     * Mass delete bookings by ID along with their private receipt/LOI files.
     */
    public function bulkDelete(Request $request): JsonResponse
    {
        $ids = $this->validateBookingIdList($request);
        if ($ids === []) {
            return response()->json(['deletedCount' => 0]);
        }

        $filesToDelete = [];

        $deletedCount = DB::transaction(function () use ($ids, &$filesToDelete): int {
            $bookings = Booking::query()
                ->whereIn('id', $ids)
                ->lockForUpdate()
                ->get(['id', 'receipt_path', 'letter_of_intent_path']);

            if ($bookings->isEmpty()) {
                return 0;
            }

            foreach ($bookings as $row) {
                array_push($filesToDelete, ...$this->collectBookingPrivatePaths($row));
            }

            return Booking::query()
                ->whereIn('id', $bookings->pluck('id')->all())
                ->delete();
        });

        $this->deletePrivateBookingFiles($filesToDelete);

        return response()->json([
            'deletedCount' => (int) $deletedCount,
        ]);
    }

    /**
     * Restore bookings from an exported JSON backup without modifying settings.bookingId.
     */
    public function restoreBackup(Request $request, ConflictDetectionService $conflictService): JsonResponse
    {
        $rawItems = $request->exists('items')
            ? $request->input('items')
            : ($request->exists('bookings') ? $request->input('bookings') : null);

        $validated = Validator::make(
            ['items' => $rawItems],
            [
                'items' => ['present', 'array', 'max:2000'],
                'items.*' => ['required', 'array'],
            ]
        )->validate();

        $items = $validated['items'];
        if ($items === []) {
            return response()->json([
                'restoredCount' => 0,
                'skippedCount' => 0,
            ]);
        }

        $now = now('Asia/Manila');

        $result = DB::transaction(function () use ($items, $now, $conflictService): array {
            $existingLegacyIds = [];
            $existingUpperRefs = [];

            Booking::query()
                ->select(['legacy_doc_id', 'reference_id'])
                ->get()
                ->each(function (Booking $row) use (&$existingLegacyIds, &$existingUpperRefs): void {
                    if (is_string($row->legacy_doc_id) && $row->legacy_doc_id !== '') {
                        $existingLegacyIds[$row->legacy_doc_id] = true;
                    }
                    if (is_string($row->reference_id) && $row->reference_id !== '') {
                        $existingUpperRefs[strtoupper(trim($row->reference_id))] = true;
                    }
                });

            $restoredCount = 0;
            $skippedCount = 0;

            foreach ($items as $raw) {
                if (! is_array($raw)) {
                    continue;
                }

                if ($this->restoreSingleBackupItem($raw, $now, $conflictService, $existingLegacyIds, $existingUpperRefs)) {
                    $restoredCount++;
                } else {
                    $skippedCount++;
                }
            }

            return [
                'restoredCount' => $restoredCount,
                'skippedCount' => $skippedCount,
            ];
        });

        return response()->json($result);
    }

    /**
     * Restore a single whitelisted backup entry, returning false when skipped as a duplicate.
     *
     * @param  array<string, mixed>  $raw
     * @param  array<string, true>  $existingLegacyIds
     * @param  array<string, true>  $existingUpperRefs
     */
    private function restoreSingleBackupItem(
        array $raw,
        CarbonInterface $now,
        ConflictDetectionService $conflictService,
        array &$existingLegacyIds,
        array &$existingUpperRefs
    ): bool {
        $rawLegacyId = $this->extractSafeString(
            $raw['_docId'] ?? ($raw['legacyDocId'] ?? ($raw['id'] ?? null)),
            100
        );
        // Ignore pure numeric IDs from legacy MySQL exports so destination auto-increment rows never collide.
        $legacyDocId = ($rawLegacyId !== '' && preg_match('/^\d+\z/', $rawLegacyId) !== 1)
            ? $rawLegacyId
            : '';
        $clean = [];
        foreach ($raw as $key => $value) {
            if (is_string($key) && isset(self::ALLOWED_RESTORE_FIELDS[$key])) {
                $clean[$key] = $value;
            }
        }

        $refId = $this->extractSafeString($clean['referenceId'] ?? null, 60);
        $upperRef = $refId !== '' ? strtoupper($refId) : '';

        if (
            ($legacyDocId !== '' && isset($existingLegacyIds[$legacyDocId]))
            || ($upperRef !== '' && isset($existingUpperRefs[$upperRef]))
        ) {
            return false;
        }

        if ($refId === '') {
            $seed = $legacyDocId !== '' ? $legacyDocId : Str::upper(Str::random(10));
            $candidate = 'LEGACY-' . Str::substr($seed, 0, 50);
            $suffix = 1;
            while (isset($existingUpperRefs[strtoupper($candidate)])) {
                $candidate = 'LEGACY-' . Str::substr($seed, 0, 44) . '-' . $suffix++;
            }
            $refId = $candidate;
            $upperRef = strtoupper($refId);
        }

        $createdAt = $this->parseRestoreTimestamp($raw['_createdAtIso'] ?? null)
            ?? $this->parseRestoreTimestamp($clean['createdAt'] ?? null)
            ?? $now;
        $receiptUploadedAt = $this->parseRestoreTimestamp($raw['_receiptUploadedAtIso'] ?? null)
            ?? $this->parseRestoreTimestamp($clean['receiptUploadedAt'] ?? null);
        $deniedAt = $this->parseRestoreTimestamp($clean['deniedAt'] ?? null);
        $archivedAt = $this->parseRestoreTimestamp($clean['archivedAt'] ?? null);

        $userTypeRaw = $this->extractSafeString($clean['userType'] ?? null, 20);
        $userType = $userTypeRaw === 'External' ? 'External' : 'Internal';

        $statusRaw = $this->extractSafeString($clean['status'] ?? null, 40);
        if (strcasecmp($statusRaw, 'Denied') === 0) {
            $statusRaw = 'Rejected';
        }
        $status = in_array($statusRaw, ['Pending', 'Pending Payment', 'Payment Under Review', 'Approved', 'Rejected'], true)
            ? $statusRaw
            : 'Pending';

        $firstName = $this->extractSafeString($clean['firstName'] ?? null, 100);
        $lastName = $this->extractSafeString($clean['lastName'] ?? null, 100);
        $middleInitial = $this->normalizeBookingMiddleInitial($this->extractSafeString($clean['middleInitial'] ?? null, 20));
        $name = $this->extractSafeString($clean['name'] ?? null, 255)
            ?: $this->formatBookingCombinedName($lastName, $firstName, $middleInitial);
        $contactPerson = $this->extractSafeString($clean['contactPerson'] ?? null, 255) ?: $name;

        $departmentName = $this->extractSafeString($clean['department'] ?? null, 200);
        $parentDepartment = $this->extractSafeString($clean['parentDepartment'] ?? null, 150);
        $collegeSchool = $this->extractSafeString($clean['collegeSchool'] ?? null, 200);
        $officeHead = $this->extractSafeString($clean['officeHead'] ?? null, 200);

        $department = $this->resolveDepartmentModel(
            null,
            $collegeSchool !== '' ? $collegeSchool : $departmentName
        );

        $agencyName = $this->extractSafeString($clean['agencyName'] ?? ($clean['agency'] ?? null), 200);
        $officeName = $this->extractSafeString($clean['officeName'] ?? null, 200);
        $organization = $this->extractSafeString($clean['organization'] ?? null, 255);
        if ($organization === '' && $userType === 'External') {
            $organization = Str::substr($this->formatBookingExternalOrg($agencyName, $officeName), 0, 255);
        }

        $facilityName = $this->extractSafeString($clean['facility'] ?? null, 150);
        if (mb_strtolower($facilityName) === 'vehicle') {
            $facilityName = '';
        }
        $facility = $facilityName !== ''
            ? $this->resolveFacilityModel(null, $facilityName, $conflictService)
            : null;

        $classroomName = $this->extractSafeString($clean['classroom'] ?? null, 150);
        $classroom = $classroomName !== ''
            ? $this->resolveClassroomModel(null, $classroomName)
            : null;

        $driverName = $this->extractSafeString($clean['assignedDriverName'] ?? null, 150);
        $driverPhone = $this->extractSafeString($clean['assignedDriverPhone'] ?? null, 30);
        $driverId = $this->resolveRestoreDriverId($clean['assignedDriverId'] ?? null, $driverName !== '' ? $driverName : null);

        $startDate = $this->parseRestoreDate($clean['startDate'] ?? null)
            ?? $this->parseRestoreDate($clean['date'] ?? null)
            ?? $createdAt->format('Y-m-d');
        $endDate = $this->parseRestoreDate($clean['endDate'] ?? null) ?? $startDate;
        if ($endDate < $startDate) {
            $endDate = $startDate;
        }

        $startTime = $this->parseRestoreTime($clean['startTime'] ?? null) ?? '08:00';
        $endTime = $this->parseRestoreTime($clean['endTime'] ?? null) ?? '17:00';

        $rawNumPersons = $clean['numPersons'] ?? 1;
        $numPersons = is_numeric($rawNumPersons) ? max(1, (int) $rawNumPersons) : 1;

        $rawArchiveYear = $clean['archiveYear'] ?? null;
        $archiveYear = (is_numeric($rawArchiveYear) && (int) $rawArchiveYear >= 1900 && (int) $rawArchiveYear <= 9999)
            ? (int) $rawArchiveYear
            : null;

        $archived = filter_var($clean['archived'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $hasReceipt = filter_var($clean['hasReceipt'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $hasLoi = filter_var($clean['hasLetterOfIntent'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $isSpecial = filter_var($clean['isSpecialBooking'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $booking = new Booking();
        $booking->forceFill([
            'legacy_doc_id' => $legacyDocId !== '' ? $legacyDocId : null,
            'reference_id' => $refId,
            'user_type' => $userType,
            'facility_id' => $facility?->id,
            'classroom_id' => $classroom?->id,
            'department_id' => $department?->id,
            'assigned_driver_id' => $driverId,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'middle_initial' => Str::substr($middleInitial, 0, 20),
            'name' => $name !== '' ? $name : null,
            'contact_person' => $contactPerson !== '' ? $contactPerson : null,
            'department' => $departmentName !== '' ? $departmentName : null,
            'parent_department' => $parentDepartment !== '' ? $parentDepartment : null,
            'college_school' => $collegeSchool !== '' ? $collegeSchool : null,
            'office_head' => $officeHead !== '' ? $officeHead : null,
            'position' => ($pos = $this->extractSafeString($clean['position'] ?? null, 150)) !== '' ? $pos : null,
            'employee_id' => ($emp = $this->extractSafeString($clean['employeeId'] ?? null, 100)) !== '' ? $emp : null,
            'agency_type' => ($at = $this->extractSafeString($clean['agencyType'] ?? null, 150)) !== '' ? $at : null,
            'agency_name' => $agencyName !== '' ? $agencyName : null,
            'office_name' => $officeName !== '' ? $officeName : null,
            'organization' => $organization !== '' ? $organization : null,
            'contact_number' => $this->extractSafeString($clean['contactNumber'] ?? null, 30),
            'email' => strtolower($this->extractSafeString($clean['email'] ?? null, 191)),
            'address' => is_string($clean['address'] ?? null) && trim($clean['address']) !== '' ? trim($clean['address']) : null,
            'short_address' => ($sa = $this->extractSafeString($clean['shortAddress'] ?? null, 500)) !== '' ? $sa : null,
            'address_details' => is_array($clean['addressDetails'] ?? null) ? $clean['addressDetails'] : null,
            'facility_name' => $facilityName !== '' ? $facilityName : null,
            'classroom_name' => $classroomName !== '' ? $classroomName : null,
            'destination' => is_string($clean['destination'] ?? null) && trim($clean['destination']) !== '' ? trim($clean['destination']) : null,
            'assigned_driver_name' => $driverName !== '' ? $driverName : null,
            'assigned_driver_phone' => $driverPhone !== '' ? $driverPhone : null,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'start_time' => $startTime,
            'end_time' => $endTime,
            'num_persons' => $numPersons,
            'purpose' => is_string($clean['purpose'] ?? null) ? trim($clean['purpose']) : '',
            'other_equipment' => is_string($clean['otherEquipment'] ?? null) && trim($clean['otherEquipment']) !== '' ? trim($clean['otherEquipment']) : null,
            'considerations' => is_string($clean['considerations'] ?? null) && trim($clean['considerations']) !== '' ? trim($clean['considerations']) : null,
            'date_submitted' => ($ds = $this->extractSafeString($clean['dateSubmitted'] ?? null, 50)) !== '' ? $ds : $createdAt->format('M j, Y'),
            'status' => $status,
            'denial_reason' => is_string($clean['denialReason'] ?? null) && trim($clean['denialReason']) !== '' ? trim($clean['denialReason']) : null,
            'denied_at' => $deniedAt,
            'archived' => $archived,
            'archived_at' => $archivedAt,
            'archived_by' => ($ab = $this->extractSafeString($clean['archivedBy'] ?? null, 200)) !== '' ? $ab : null,
            'archive_year' => $archiveYear,
            'has_letter_of_intent' => $hasLoi,
            'letter_of_intent_file_name' => ($loiFn = $this->extractSafeString($clean['letterOfIntentFileName'] ?? null, 255)) !== '' ? $loiFn : null,
            'has_receipt' => $hasReceipt,
            'receipt_uploaded_at' => $receiptUploadedAt,
            'is_special_booking' => $isSpecial,
            'created_by_admin' => ($cba = $this->extractSafeString($clean['createdByAdmin'] ?? null, 200)) !== '' ? $cba : null,
            'created_at' => $createdAt,
            'updated_at' => $now,
        ])->save();

        $vehiclesPayload = $this->prepareVehiclePivotRows(
            $this->normalizeRestoreVehicles($clean['vehicle'] ?? [])
        );
        if ($vehiclesPayload !== []) {
            $booking->vehicles()->createMany($vehiclesPayload);
        }

        $equipmentsPayload = $this->prepareEquipmentPivotRows(
            $this->normalizeRestoreEquipments($clean['equipment'] ?? [])
        );
        if ($equipmentsPayload !== []) {
            $booking->equipments()->createMany($equipmentsPayload);
        }

        if ($legacyDocId !== '') {
            $existingLegacyIds[$legacyDocId] = true;
        }
        $existingUpperRefs[$upperRef] = true;

        return true;
    }

    private function resolveStaffActorLabel(): string
    {
        $staff = Auth::guard('web')->user();

        return Str::substr(trim((string) ($staff?->email ?: $staff?->full_name ?: 'admin')), 0, 200);
    }

    /**
     * @return list<int>
     */
    private function validateBookingIdList(Request $request): array
    {
        $rawIds = $request->exists('ids') ? $request->input('ids') : null;
        if (is_array($rawIds)) {
            $rawIds = array_map(
                fn (mixed $item): mixed => $this->rejectBooleanForInteger($item),
                $rawIds
            );
        }

        $validated = Validator::make(
            ['ids' => $rawIds],
            [
                'ids' => ['present', 'array'],
                'ids.*' => ['required', 'integer', 'min:1'],
            ]
        )->validate();

        return array_values(array_unique(array_map('intval', $validated['ids'])));
    }

    /**
     * @return list<string>
     */
    private function collectBookingPrivatePaths(Booking $booking): array
    {
        $paths = [];
        foreach ([$booking->receipt_path, $booking->letter_of_intent_path] as $path) {
            if (is_string($path) && $path !== '') {
                $paths[] = $path;
            }
        }

        return $paths;
    }

    /**
     * @param  list<string>  $paths
     */
    private function deletePrivateBookingFiles(array $paths): void
    {
        foreach (array_unique($paths) as $path) {
            if (
                $path === ''
                || str_contains($path, '..')
                || (! str_starts_with($path, 'receipts/') && ! str_starts_with($path, 'letters_of_intent/'))
            ) {
                continue;
            }

            Storage::disk('local')->delete($path);
        }
    }

    private function extractSafeString(mixed $value, int $maxLength): string
    {
        if (is_int($value) || is_float($value)) {
            return Str::substr((string) $value, 0, $maxLength);
        }
        if (! is_string($value)) {
            return '';
        }

        return Str::substr(trim($value), 0, $maxLength);
    }

    private function parseRestoreTimestamp(mixed $value): ?CarbonInterface
    {
        if ($value === null || $value === '' || is_bool($value)) {
            return null;
        }

        if (is_array($value)) {
            $seconds = $value['seconds'] ?? $value['_seconds'] ?? null;
            if (is_numeric($seconds)) {
                return Carbon::createFromTimestamp((int) $seconds, 'Asia/Manila');
            }

            return null;
        }

        if (is_int($value) || is_float($value) || (is_string($value) && is_numeric(trim($value)))) {
            $num = (float) $value;
            $seconds = abs($num) > 9_999_999_999 ? (int) floor($num / 1000) : (int) $num;

            return Carbon::createFromTimestamp($seconds, 'Asia/Manila');
        }

        if (is_string($value)) {
            $trimmed = trim($value);
            if ($trimmed === '') {
                return null;
            }
            try {
                return Carbon::parse($trimmed)->setTimezone('Asia/Manila');
            } catch (\Throwable) {
                return null;
            }
        }

        return null;
    }

    private function parseRestoreDate(mixed $value): ?string
    {
        if (is_string($value)) {
            $trimmed = trim($value);
            if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $trimmed, $matches) === 1) {
                $year = (int) $matches[1];
                $month = (int) $matches[2];
                $day = (int) $matches[3];

                return checkdate($month, $day, $year)
                    ? sprintf('%04d-%02d-%02d', $year, $month, $day)
                    : null;
            }
        }

        $parsed = $this->parseRestoreTimestamp($value);

        return $parsed?->format('Y-m-d');
    }

    private function parseRestoreTime(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);
        if (preg_match('/^([01]?\d|2[0-3]):([0-5]\d)(?::[0-5]\d)?\z/', $trimmed, $matches) === 1) {
            return str_pad($matches[1], 2, '0', STR_PAD_LEFT) . ':' . $matches[2];
        }

        if (preg_match('/^(1[0-2]|0?[1-9]):([0-5]\d)\s*(AM|PM)\z/i', $trimmed, $matches) === 1) {
            $hour = (int) $matches[1];
            $isPm = strtoupper($matches[3]) === 'PM';
            if ($hour === 12) {
                $hour = $isPm ? 12 : 0;
            } elseif ($isPm) {
                $hour += 12;
            }

            return str_pad((string) $hour, 2, '0', STR_PAD_LEFT) . ':' . $matches[2];
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function normalizeRestoreVehicles(mixed $rawVehicles): array
    {
        if (is_string($rawVehicles)) {
            $trimmed = trim($rawVehicles);
            if ($trimmed === '' || $trimmed === '—' || strcasecmp($trimmed, 'None') === 0) {
                return [];
            }

            return array_values(array_filter(
                array_map('trim', explode(',', $trimmed)),
                fn (string $v): bool => $v !== '' && $v !== '—' && strcasecmp($v, 'None') !== 0
            ));
        }

        if (! is_array($rawVehicles)) {
            return [];
        }

        $result = [];
        foreach ($rawVehicles as $entry) {
            if (is_string($entry)) {
                $clean = trim($entry);
                if ($clean !== '' && $clean !== '—' && strcasecmp($clean, 'None') !== 0) {
                    $result[] = $clean;
                }
            } elseif (is_array($entry) && is_string($entry['vehicle_name'] ?? null)) {
                $clean = trim($entry['vehicle_name']);
                if ($clean !== '') {
                    $result[] = $clean;
                }
            }
        }

        return $result;
    }

    /**
     * @return list<array{item: string, qty: int}>
     */
    private function normalizeRestoreEquipments(mixed $rawEquipments): array
    {
        if (! is_array($rawEquipments)) {
            return [];
        }

        $result = [];
        foreach ($rawEquipments as $entry) {
            if (is_string($entry)) {
                $item = trim($entry);
                if ($item !== '') {
                    $result[] = ['item' => $item, 'qty' => 1];
                }
            } elseif (is_array($entry)) {
                $item = trim((string) ($entry['item'] ?? $entry['item_name'] ?? ''));
                if ($item === '') {
                    continue;
                }
                $rawQty = $entry['qty'] ?? $entry['quantity'] ?? 1;
                $qty = is_numeric($rawQty) ? max(1, (int) $rawQty) : 1;
                $result[] = ['item' => $item, 'qty' => $qty];
            }
        }

        return $result;
    }

    private function resolveRestoreDriverId(mixed $rawDriverId, ?string $driverName): ?int
    {
        if ((is_int($rawDriverId) || (is_string($rawDriverId) && ctype_digit(trim($rawDriverId)))) && (int) $rawDriverId > 0) {
            $id = (int) $rawDriverId;
            if (Driver::whereKey($id)->exists()) {
                return $id;
            }
        }

        if ($driverName !== null && $driverName !== '') {
            return Driver::whereRaw('LOWER(name) = ?', [mb_strtolower($driverName)])->first()?->id;
        }

        return null;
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
