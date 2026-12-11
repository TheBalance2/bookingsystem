<?php

namespace App\Http\Controllers\Concerns;

use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Models\Classroom;
use App\Models\Department;
use App\Models\Driver;
use App\Models\Equipment;
use App\Models\Facility;
use App\Models\Setting;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\ConflictDetectionService;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

trait HandlesBookingPayloads
{
    private const MAX_PRIVATE_FILE_BYTES = 5_242_880; // 5 MB

    /**
     * Validate and decode a Base64 PDF data URL (strict %PDF- magic bytes and <= 5 MB).
     */
    protected function decodePdfDataUrl(mixed $dataUrl, string $errorField = 'letterOfIntentData.dataUrl'): string
    {
        if (! is_string($dataUrl) || trim($dataUrl) === '') {
            throw ValidationException::withMessages([
                $errorField => ['A valid Letter of Intent PDF document is required for External bookings.'],
            ]);
        }

        $trimmed = trim($dataUrl);
        if (preg_match('/^data:application\/pdf;base64,([A-Za-z0-9+\/\r\n=]+)\z/i', $trimmed, $matches) !== 1) {
            throw ValidationException::withMessages([
                $errorField => ['Letter of Intent must be a valid Base64 data:application/pdf;base64, payload.'],
            ]);
        }

        $base64Payload = preg_replace('/\s+/', '', $matches[1]) ?? '';
        if ($base64Payload === '' || strlen($base64Payload) > 7_200_000) {
            throw ValidationException::withMessages([
                $errorField => ['Letter of Intent PDF exceeds the 5 MB limit or is empty.'],
            ]);
        }

        $binary = base64_decode($base64Payload, true);
        if ($binary === false || $binary === '') {
            throw ValidationException::withMessages([
                $errorField => ['Letter of Intent PDF Base64 encoding is invalid.'],
            ]);
        }

        if (strlen($binary) > self::MAX_PRIVATE_FILE_BYTES) {
            throw ValidationException::withMessages([
                $errorField => ['Letter of Intent PDF exceeds the 5 MB maximum file size.'],
            ]);
        }

        if (strlen($binary) < 5 || substr($binary, 0, 5) !== '%PDF-') {
            throw ValidationException::withMessages([
                $errorField => ['The uploaded file is not a valid PDF document (missing %PDF- header signature).'],
            ]);
        }

        return $binary;
    }

    /**
     * Validate and decode a Base64 receipt image data URL (JPEG/PNG/WebP, <= 5 MB, verified image bytes).
     *
     * @return array{binary: string, extension: string}
     */
    protected function decodeReceiptImageDataUrl(mixed $dataUrl, string $errorField = 'dataUrl'): array
    {
        if (! is_string($dataUrl) || trim($dataUrl) === '') {
            throw ValidationException::withMessages([
                $errorField => ['Please upload a payment receipt image (JPEG, PNG, or WebP).'],
            ]);
        }

        $trimmed = trim($dataUrl);
        if (preg_match('/^data:image\/(jpeg|jpg|png|webp);base64,([A-Za-z0-9+\/\r\n=]+)\z/i', $trimmed, $matches) !== 1) {
            throw ValidationException::withMessages([
                $errorField => ['Receipt must be a valid Base64 JPEG, PNG, or WebP data URL.'],
            ]);
        }

        $declaredSubtype = strtolower($matches[1]);
        $base64Payload = preg_replace('/\s+/', '', $matches[2]) ?? '';

        if ($base64Payload === '' || strlen($base64Payload) > 7_200_000) {
            throw ValidationException::withMessages([
                $errorField => ['Receipt image exceeds the maximum 5 MB file size limit.'],
            ]);
        }

        $binary = base64_decode($base64Payload, true);
        if ($binary === false || $binary === '') {
            throw ValidationException::withMessages([
                $errorField => ['Receipt image Base64 data is malformed or empty.'],
            ]);
        }

        if (strlen($binary) > self::MAX_PRIVATE_FILE_BYTES) {
            throw ValidationException::withMessages([
                $errorField => ['Receipt image exceeds the maximum 5 MB file size limit.'],
            ]);
        }

        $imageInfo = @getimagesizefromstring($binary);
        if ($imageInfo === false || empty($imageInfo[0]) || empty($imageInfo[1])) {
            throw ValidationException::withMessages([
                $errorField => ['Decoded receipt file is not a valid image.'],
            ]);
        }

        $detectedExtension = match ($imageInfo[2]) {
            IMAGETYPE_PNG => 'png',
            IMAGETYPE_JPEG => 'jpg',
            IMAGETYPE_WEBP => 'webp',
            default => null,
        };

        $expectedExtension = $declaredSubtype === 'jpeg' ? 'jpg' : $declaredSubtype;
        if ($detectedExtension === null || $detectedExtension !== $expectedExtension) {
            throw ValidationException::withMessages([
                $errorField => ['Receipt image binary signature does not match the declared MIME type.'],
            ]);
        }

        return [
            'binary' => $binary,
            'extension' => $detectedExtension,
        ];
    }

    /**
     * Atomically verify conflicts, allocate sequential referenceId, persist booking + pivots,
     * and write optional private Letter of Intent PDF.
     *
     * @param  array<string, mixed>  $validated
     * @return array{booking: ?Booking, conflicts: list<array{booking: Booking, reasons: list<string>}>}
     */
    protected function createBookingTransactionally(
        array $validated,
        ConflictDetectionService $conflictService,
        ?User $requesterUser = null,
        ?User $staffUser = null,
        bool $isSpecial = false,
        ?string $loiBinary = null
    ): array {
        $now = now('Asia/Manila');
        $userType = $validated['userType'];

        $facility = $this->resolveFacilityModel($validated['facilityId'] ?? null, $validated['facility'] ?? null, $conflictService);
        $rawFacilityName = trim((string) ($validated['facility'] ?? ''));
        $facilityName = $rawFacilityName !== '' ? $rawFacilityName : ($facility?->name ?? '');
        if (mb_strtolower($facilityName) === 'vehicle') {
            $facilityName = '';
        }

        $classroom = $this->resolveClassroomModel($validated['classroomId'] ?? null, $validated['classroom'] ?? null);
        $rawClassroomName = trim((string) ($validated['classroom'] ?? ''));
        $classroomName = $rawClassroomName !== '' ? $rawClassroomName : ($classroom?->name ?? '');

        $profile = ($requesterUser && $requesterUser->requesterProfile && $requesterUser->requesterProfile->requester_type === $userType)
            ? $requesterUser->requesterProfile
            : null;

        $departmentId = isset($validated['departmentId']) ? (int) $validated['departmentId'] : null;
        $departmentName = trim((string) ($validated['department'] ?? ''));
        $parentDepartment = trim((string) ($validated['parentDepartment'] ?? ''));
        $collegeSchool = trim((string) ($validated['collegeSchool'] ?? ''));
        $officeHead = trim((string) ($validated['officeHead'] ?? ''));

        $hasExplicitDepartment = $departmentId !== null || $departmentName !== '' || $collegeSchool !== '';

        if ($userType === 'Internal' && $profile && ! $hasExplicitDepartment) {
            if ($profile->department_id !== null) {
                $departmentId = (int) $profile->department_id;
            }
            $departmentName = trim((string) ($profile->department ?? ''));
            if ($parentDepartment === '') {
                $parentDepartment = trim((string) ($profile->parent_department ?? ''));
            }
            $collegeSchool = trim((string) ($profile->college_school ?? ''));
            if ($officeHead === '') {
                $officeHead = trim((string) ($profile->office_head ?? ''));
            }
        }

        $department = $this->resolveDepartmentModel($departmentId, $collegeSchool !== '' ? $collegeSchool : $departmentName);
        if ($department) {
            $departmentId = $department->id;
            if ($departmentName === '') {
                $departmentName = $department->name;
            }
            if ($parentDepartment === '') {
                $parentDepartment = $department->category;
            }
            if ($officeHead === '' && $department->head_name) {
                $officeHead = $department->head_name;
            }
            if ($collegeSchool === '' && $department->category === 'College') {
                $collegeSchool = $department->name;
            }
        }

        $firstName = trim((string) $validated['firstName']);
        $lastName = trim((string) $validated['lastName']);
        $middleInitial = $this->normalizeBookingMiddleInitial($validated['middleInitial'] ?? '');
        $computedName = $this->formatBookingCombinedName($lastName, $firstName, $middleInitial);
        $name = trim((string) ($validated['name'] ?? '')) ?: $computedName;
        $contactPerson = trim((string) ($validated['contactPerson'] ?? '')) ?: $name;

        $employeeId = trim((string) ($validated['employeeId'] ?? ''))
            ?: ($userType === 'Internal' && $profile ? trim((string) ($profile->employee_id ?? '')) : '');

        $agencyType = trim((string) ($validated['agencyType'] ?? ''))
            ?: ($userType === 'External' && $profile ? trim((string) ($profile->agency_type ?? '')) : '');
        $agencyName = trim((string) ($validated['agencyName'] ?? ''))
            ?: ($userType === 'External' && $profile ? trim((string) ($profile->agency_name ?? '')) : '');
        $officeName = trim((string) ($validated['officeName'] ?? ''))
            ?: ($userType === 'External' && $profile ? trim((string) ($profile->office_name ?? '')) : '');
        $organization = trim((string) ($validated['organization'] ?? ''));
        if ($organization === '' && $userType === 'External') {
            $organization = $this->formatBookingExternalOrg($agencyName, $officeName)
                ?: ($profile ? trim((string) ($profile->organization ?? '')) : '');
        }

        $address = trim((string) ($validated['address'] ?? ''));
        $shortAddress = trim((string) ($validated['shortAddress'] ?? ''));
        $addressDetails = $validated['addressDetails'] ?? null;

        if ($userType === 'Internal') {
            if ($address === '') {
                $address = ($profile && trim((string) $profile->address) !== '')
                    ? trim((string) $profile->address)
                    : 'San Isidro College Impalambong Malaybalay City Bukidnon';
            }
            if ($shortAddress === '' && $profile && trim((string) $profile->short_address) !== '') {
                $shortAddress = trim((string) $profile->short_address);
            }
        } elseif ($profile) {
            if ($address === '' && trim((string) $profile->address) !== '') {
                $address = trim((string) $profile->address);
            }
            if ($shortAddress === '' && trim((string) $profile->short_address) !== '') {
                $shortAddress = trim((string) $profile->short_address);
            }
            if ($addressDetails === null && is_array($profile->address_details)) {
                $addressDetails = $profile->address_details;
            }
        }

        $vehiclesPayload = $this->prepareVehiclePivotRows($validated['vehicle'] ?? []);
        $equipmentsPayload = $this->prepareEquipmentPivotRows($validated['equipment'] ?? []);

        $driverId = null;
        $driverName = null;
        $driverPhone = null;
        if ($isSpecial) {
            [$driverId, $driverName, $driverPhone] = $this->resolveDriverAttributes($validated);
        }

        $status = $isSpecial
            ? 'Approved'
            : ($userType === 'External' ? 'Pending Payment' : 'Pending');

        $hasLoi = ! $isSpecial && $userType === 'External' && $loiBinary !== null;
        $loiFileName = null;
        if ($hasLoi) {
            $rawFileName = $validated['letterOfIntentData']['fileName']
                ?? $validated['letterOfIntentFileName']
                ?? 'Letter_of_Intent.pdf';
            $loiFileName = $this->sanitizeUploadFileName($rawFileName, 'Letter_of_Intent.pdf');
        }

        $conflictTarget = [
            'facility' => $facilityName,
            'classroom' => $classroomName,
            'vehicle' => array_column($vehiclesPayload, 'vehicle_name'),
            'startDate' => $validated['startDate'],
            'endDate' => $validated['endDate'],
            'startTime' => $validated['startTime'],
            'endTime' => $validated['endTime'],
            'assignedDriverId' => $driverId,
            'assignedDriverName' => $driverName,
        ];

        $writtenLoiPath = null;

        try {
            $result = DB::transaction(function () use (
                $now,
                $userType,
                $facility,
                $facilityName,
                $classroom,
                $classroomName,
                $departmentId,
                $departmentName,
                $parentDepartment,
                $collegeSchool,
                $officeHead,
                $driverId,
                $driverName,
                $driverPhone,
                $requesterUser,
                $staffUser,
                $isSpecial,
                $firstName,
                $lastName,
                $middleInitial,
                $name,
                $contactPerson,
                $validated,
                $employeeId,
                $agencyType,
                $agencyName,
                $officeName,
                $organization,
                $address,
                $shortAddress,
                $addressDetails,
                $status,
                $hasLoi,
                $loiFileName,
                $loiBinary,
                $vehiclesPayload,
                $equipmentsPayload,
                $conflictService,
                $conflictTarget,
                &$writtenLoiPath
            ): array {
                $setting = $this->lockBookingIdSetting($now);

                $conflicts = $conflictService->findConflicts($conflictTarget, null, ['Approved'], lockForUpdate: true);
                if ($conflicts !== []) {
                    return ['booking' => null, 'conflicts' => $conflicts];
                }

                $cfg = is_array($setting->value) ? $setting->value : [];
                $prefix = strtoupper(trim((string) ($cfg['prefix'] ?? 'SIC'))) ?: 'SIC';
                $year = trim((string) ($cfg['year'] ?? $now->format('Y'))) ?: $now->format('Y');
                $seq = max(1, (int) ($cfg['nextSequence'] ?? 1));

                $referenceId = $this->formatSequentialReferenceId($prefix, $year, $seq);
                while (Booking::where('reference_id', $referenceId)->exists()) {
                    $seq++;
                    $referenceId = $this->formatSequentialReferenceId($prefix, $year, $seq);
                }

                $cfg['prefix'] = $prefix;
                $cfg['year'] = $year;
                $cfg['nextSequence'] = $seq + 1;
                $setting->forceFill([
                    'value' => $cfg,
                    'updated_at' => $now,
                ])->save();

                $createdByAdmin = $isSpecial && $staffUser
                    ? Str::substr($staffUser->full_name ?: $staffUser->email, 0, 200)
                    : null;

                $dateSubmitted = trim((string) ($validated['dateSubmitted'] ?? ''))
                    ?: $now->format('M j, Y');

                $booking = Booking::create([
                    'reference_id' => Str::substr($referenceId, 0, 60),
                    'user_type' => $userType,
                    'facility_id' => $facility?->id,
                    'classroom_id' => $classroom?->id,
                    'department_id' => $departmentId,
                    'assigned_driver_id' => $driverId,
                    'requester_user_id' => $requesterUser?->id,
                    'created_by_user_id' => $staffUser?->id,
                    'first_name' => Str::substr($firstName, 0, 100),
                    'last_name' => Str::substr($lastName, 0, 100),
                    'middle_initial' => Str::substr($middleInitial, 0, 20),
                    'name' => Str::substr($name, 0, 255),
                    'contact_person' => Str::substr($contactPerson, 0, 255),
                    'department' => $departmentName !== '' ? Str::substr($departmentName, 0, 200) : null,
                    'parent_department' => $parentDepartment !== '' ? Str::substr($parentDepartment, 0, 150) : null,
                    'college_school' => $collegeSchool !== '' ? Str::substr($collegeSchool, 0, 200) : null,
                    'office_head' => $officeHead !== '' ? Str::substr($officeHead, 0, 200) : null,
                    'position' => trim((string) ($validated['position'] ?? '')) !== '' ? Str::substr(trim((string) $validated['position']), 0, 150) : null,
                    'employee_id' => $employeeId !== '' ? Str::substr($employeeId, 0, 100) : null,
                    'agency_type' => $agencyType !== '' ? Str::substr($agencyType, 0, 150) : null,
                    'agency_name' => $agencyName !== '' ? Str::substr($agencyName, 0, 200) : null,
                    'office_name' => $officeName !== '' ? Str::substr($officeName, 0, 200) : null,
                    'organization' => $organization !== '' ? Str::substr($organization, 0, 255) : null,
                    'contact_number' => Str::substr(trim((string) $validated['contactNumber']), 0, 30),
                    'email' => Str::substr(strtolower(trim((string) $validated['email'])), 0, 191),
                    'address' => $address !== '' ? $address : null,
                    'short_address' => $shortAddress !== '' ? Str::substr($shortAddress, 0, 500) : null,
                    'address_details' => is_array($addressDetails) ? $addressDetails : null,
                    'facility_name' => $facilityName !== '' ? Str::substr($facilityName, 0, 150) : null,
                    'classroom_name' => $classroomName !== '' ? Str::substr($classroomName, 0, 150) : null,
                    'destination' => trim((string) ($validated['destination'] ?? '')) !== '' ? trim((string) $validated['destination']) : null,
                    'assigned_driver_name' => $driverName !== null ? Str::substr($driverName, 0, 150) : null,
                    'assigned_driver_phone' => $driverPhone !== null ? Str::substr($driverPhone, 0, 30) : null,
                    'start_date' => $validated['startDate'],
                    'end_date' => $validated['endDate'],
                    'start_time' => $validated['startTime'],
                    'end_time' => $validated['endTime'],
                    'num_persons' => max(1, (int) ($validated['numPersons'] ?? 1)),
                    'purpose' => trim((string) $validated['purpose']),
                    'other_equipment' => trim((string) ($validated['otherEquipment'] ?? '')) !== '' ? trim((string) $validated['otherEquipment']) : null,
                    'considerations' => trim((string) ($validated['considerations'] ?? '')) !== '' ? trim((string) $validated['considerations']) : null,
                    'date_submitted' => Str::substr($dateSubmitted, 0, 50),
                    'status' => $status,
                    'archived' => false,
                    'has_letter_of_intent' => $hasLoi,
                    'letter_of_intent_file_name' => $loiFileName !== null ? Str::substr($loiFileName, 0, 255) : null,
                    'has_receipt' => false,
                    'is_special_booking' => $isSpecial,
                    'created_by_admin' => $createdByAdmin,
                ]);

                if ($vehiclesPayload !== []) {
                    $booking->vehicles()->createMany($vehiclesPayload);
                }

                if ($equipmentsPayload !== []) {
                    $booking->equipments()->createMany($equipmentsPayload);
                }

                if ($hasLoi && $loiBinary !== null) {
                    $loiPath = "letters_of_intent/{$booking->id}.pdf";
                    if (! Storage::disk('local')->put($loiPath, $loiBinary)) {
                        throw new \RuntimeException('Failed to store Letter of Intent PDF.');
                    }
                    $writtenLoiPath = $loiPath;
                    $booking->forceFill(['letter_of_intent_path' => $loiPath])->save();
                }

                return [
                    'booking' => $booking->fresh(['vehicles', 'equipments']),
                    'conflicts' => [],
                ];
            });
        } catch (\Throwable $e) {
            if ($writtenLoiPath !== null) {
                Storage::disk('local')->delete($writtenLoiPath);
            }

            throw $e;
        }

        return $result;
    }

    /**
     * Lock (and lazily initialize) the settings.bookingId row to serialize approval & creation checks.
     */
    protected function lockBookingIdSetting(CarbonInterface $now): Setting
    {
        $setting = Setting::where('key', 'bookingId')->lockForUpdate()->first();
        if (! $setting) {
            Setting::insertOrIgnore([
                'key' => 'bookingId',
                'value' => json_encode([
                    'prefix' => 'SIC',
                    'year' => $now->format('Y'),
                    'nextSequence' => 1,
                ], JSON_THROW_ON_ERROR),
                'updated_at' => $now,
            ]);
            $setting = Setting::where('key', 'bookingId')->lockForUpdate()->firstOrFail();
        }

        return $setting;
    }

    /**
     * Format a 409 conflict response, omitting PII when returning to requester endpoints.
     *
     * @param  list<array{booking: Booking, reasons: list<string>}>  $conflicts
     */
    protected function conflictResponse(array $conflicts, bool $includePii): JsonResponse
    {
        $serialized = array_map(function (array $item) use ($includePii): array {
            /** @var Booking $other */
            $other = $item['booking'];

            if ($includePii) {
                $bookingPayload = (new BookingResource($other))->resolve();
            } else {
                $other->loadMissing('vehicles');
                $startDate = $other->start_date?->format('Y-m-d') ?? '';
                $bookingPayload = [
                    'id' => (string) $other->id,
                    'facility' => $other->facility_name ?? '',
                    'classroom' => $other->classroom_name ?? '',
                    'vehicle' => $other->vehicles->pluck('vehicle_name')->values()->all(),
                    'userType' => $other->user_type,
                    'status' => $other->status,
                    'date' => $startDate,
                    'startDate' => $startDate,
                    'endDate' => $other->end_date?->format('Y-m-d') ?? '',
                    'startTime' => $other->start_time,
                    'endTime' => $other->end_time,
                ];
            }

            return [
                'booking' => $bookingPayload,
                'reasons' => $item['reasons'],
            ];
        }, $conflicts);

        return response()->json([
            'message' => 'This schedule conflicts with an existing approved reservation.',
            'conflicts' => $serialized,
        ], 409);
    }

    /**
     * Resolve assigned driver attributes from optional request fields.
     *
     * @param  array<string, mixed>  $validated
     * @return array{0: ?int, 1: ?string, 2: ?string}
     */
    protected function resolveDriverAttributes(array $validated, ?Booking $existing = null): array
    {
        $hasId = array_key_exists('assignedDriverId', $validated);
        $hasName = array_key_exists('assignedDriverName', $validated);
        $hasPhone = array_key_exists('assignedDriverPhone', $validated);

        $driverId = $hasId
            ? ($validated['assignedDriverId'] !== null ? (int) $validated['assignedDriverId'] : null)
            : $existing?->assigned_driver_id;

        $driverName = $hasName
            ? (($trimmed = trim((string) ($validated['assignedDriverName'] ?? ''))) !== '' ? $trimmed : null)
            : $existing?->assigned_driver_name;

        $driverPhone = $hasPhone
            ? (($trimmed = trim((string) ($validated['assignedDriverPhone'] ?? ''))) !== '' ? $trimmed : null)
            : $existing?->assigned_driver_phone;

        if ($hasId && $driverId !== null) {
            $driver = Driver::find($driverId);
            if ($driver) {
                if (! $hasName || $driverName === null) {
                    $driverName = $driver->name;
                }
                if (! $hasPhone || $driverPhone === null) {
                    $driverPhone = $driver->phone;
                }
            }
        } elseif ($hasId && $driverId === null && ! $hasName) {
            $driverName = null;
            if (! $hasPhone) {
                $driverPhone = null;
            }
        } elseif (! $hasId && $hasName && $driverName !== $existing?->assigned_driver_name) {
            $driverId = null;
        }

        return [$driverId, $driverName, $driverPhone];
    }

    private function resolveFacilityModel(?int $facilityId, ?string $facilityName, ConflictDetectionService $conflictService): ?Facility
    {
        if ($facilityId !== null) {
            return Facility::find($facilityId);
        }

        $clean = trim((string) $facilityName);
        if ($clean === '' || mb_strtolower($clean) === 'vehicle') {
            return null;
        }

        $exact = Facility::whereRaw('LOWER(name) = ?', [mb_strtolower($clean)])->first();
        if ($exact) {
            return $exact;
        }

        $normalizedTarget = $conflictService->normalizeFacility($clean);

        return Facility::query()->get()->first(
            fn (Facility $f): bool => $conflictService->normalizeFacility($f->name) === $normalizedTarget
        );
    }

    private function resolveClassroomModel(?int $classroomId, ?string $classroomName): ?Classroom
    {
        if ($classroomId !== null) {
            return Classroom::find($classroomId);
        }

        $clean = trim((string) $classroomName);
        if ($clean === '') {
            return null;
        }

        return Classroom::whereRaw('LOWER(name) = ?', [mb_strtolower($clean)])->first();
    }

    private function resolveDepartmentModel(?int $departmentId, string $departmentName): ?Department
    {
        if ($departmentId !== null) {
            return Department::find($departmentId);
        }

        $clean = trim($departmentName);
        if ($clean === '') {
            return null;
        }

        return Department::whereRaw('LOWER(name) = ?', [mb_strtolower($clean)])->first();
    }

    /**
     * @param  array<int, string>  $vehicles
     * @return list<array{vehicle_id: ?int, vehicle_name: string}>
     */
    private function prepareVehiclePivotRows(array $vehicles): array
    {
        $rows = [];
        $seen = [];

        foreach ($vehicles as $rawName) {
            $name = trim((string) $rawName);
            if ($name === '') {
                continue;
            }
            $lower = mb_strtolower($name);
            if (isset($seen[$lower])) {
                continue;
            }
            $seen[$lower] = true;

            $vehicle = Vehicle::whereRaw('LOWER(name) = ?', [$lower])->first();
            $rows[] = [
                'vehicle_id' => $vehicle?->id,
                'vehicle_name' => Str::substr($name, 0, 150),
            ];
        }

        return $rows;
    }

    /**
     * @param  array<int, array<string, mixed>>  $equipments
     * @return list<array{equipment_id: ?int, item_name: string, quantity: int}>
     */
    private function prepareEquipmentPivotRows(array $equipments): array
    {
        $rows = [];

        foreach ($equipments as $entry) {
            $itemName = trim((string) ($entry['item'] ?? ''));
            if ($itemName === '') {
                continue;
            }

            $qty = max(1, (int) ($entry['qty'] ?? 1));
            $eq = Equipment::whereRaw('LOWER(name) = ?', [mb_strtolower($itemName)])->first();

            $rows[] = [
                'equipment_id' => $eq?->id,
                'item_name' => Str::substr($itemName, 0, 150),
                'quantity' => $qty,
            ];
        }

        return $rows;
    }

    private function formatSequentialReferenceId(string $prefix, string $year, int $seq): string
    {
        return $prefix . '-' . $year . '-' . str_pad((string) max(1, $seq), 3, '0', STR_PAD_LEFT);
    }

    private function normalizeBookingMiddleInitial(?string $value): string
    {
        $cleaned = strtoupper(rtrim(trim((string) $value), '.'));

        if ($cleaned === '' || preg_match('/^(N\/?A|N\.A\.?|NONE|-|\.)\z/i', $cleaned) === 1) {
            return 'N/A';
        }

        return $cleaned;
    }

    private function formatBookingCombinedName(string $lastName, string $firstName, string $middleInitial): string
    {
        $last = trim($lastName);
        $first = trim($firstName);
        $mi = $this->normalizeBookingMiddleInitial($middleInitial);

        $miDisplay = $mi === 'N/A' ? '' : ($mi . '.');
        $firstAndMi = trim(implode(' ', array_filter([$first, $miDisplay], fn (string $part): bool => $part !== '')));

        if ($last !== '' && $firstAndMi !== '') {
            return "{$last}, {$firstAndMi}";
        }

        return $last !== '' ? $last : $firstAndMi;
    }

    private function formatBookingExternalOrg(string $agencyName, string $officeName): string
    {
        $parts = array_values(array_filter(
            [trim($agencyName), trim($officeName)],
            fn (string $part): bool => $part !== '' && preg_match('/^(N\/?A|N\.A\.?|NONE|-|\.)\z/i', $part) !== 1
        ));

        return implode(' - ', $parts);
    }

    private function sanitizeUploadFileName(mixed $rawName, string $fallback): string
    {
        $name = is_string($rawName) ? trim(basename(str_replace('\\', '/', $rawName))) : '';
        $name = preg_replace('/[\x00-\x1F\x7F]/', '', $name) ?? '';

        return $name !== '' ? Str::substr($name, 0, 255) : $fallback;
    }
}
