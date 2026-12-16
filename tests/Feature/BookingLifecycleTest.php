<?php

namespace Tests\Feature;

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
use Carbon\Carbon;
use Database\Seeders\SicDefaultDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BookingLifecycleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SicDefaultDataSeeder::class);
        Cache::flush();
        $this->travelTo(Carbon::create(2026, 12, 10, 10, 0, 0, 'Asia/Manila'));
    }

    private function loginAsInternalRequester(): User
    {
        $user = User::where('email', 'requester.internal@sic.edu.ph')->firstOrFail();
        $this->postJson('/api/requester/login', [
            'email' => $user->email,
            'password' => 'Requester@1234',
        ])->assertOk();

        return $user;
    }

    private function loginAsExternalRequester(): User
    {
        $user = User::where('email', 'requester.external@example.com')->firstOrFail();
        $this->postJson('/api/requester/login', [
            'email' => $user->email,
            'password' => 'Requester@1234',
        ])->assertOk();

        return $user;
    }

    private function loginAsFic(): User
    {
        $user = User::where('email', 'fic@sic.edu.ph')->firstOrFail();
        $this->postJson('/api/auth/login', [
            'email' => $user->email,
            'password' => 'Fic@1234',
        ])->assertOk();

        return $user;
    }

    private function loginAsAdmin(): User
    {
        $user = User::where('email', 'admin@sic.edu.ph')->firstOrFail();
        $this->postJson('/api/auth/login', [
            'email' => $user->email,
            'password' => 'Admin@1234',
        ])->assertOk();

        return $user;
    }

    private function internalBookingPayload(array $overrides = []): array
    {
        return array_merge([
            'userType' => 'Internal',
            'firstName' => 'JUAN',
            'lastName' => 'DELA CRUZ',
            'middleInitial' => 'A',
            'department' => 'School of Information Technology',
            'parentDepartment' => 'College',
            'collegeSchool' => 'School of Information Technology',
            'officeHead' => 'DR. REYES',
            'position' => 'Faculty',
            'employeeId' => 'SIC-EMP-001',
            'contactNumber' => '09170000003',
            'facility' => 'Gymnasium',
            'classroom' => '',
            'vehicle' => [],
            'destination' => '',
            'startDate' => '2026-12-20',
            'endDate' => '2026-12-20',
            'startTime' => '08:00',
            'endTime' => '12:00',
            'numPersons' => '50',
            'purpose' => 'IT Department General Assembly',
            'equipment' => [
                ['item' => 'Projector', 'qty' => 2],
                ['item' => 'Sound System', 'qty' => 1],
            ],
            'otherEquipment' => 'Extension cords',
            'considerations' => 'Air-conditioning needed',
        ], $overrides);
    }

    private function externalBookingPayload(array $overrides = []): array
    {
        $validPdf = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF";

        return array_merge([
            'userType' => 'External',
            'firstName' => 'MARIA',
            'lastName' => 'SANTOS',
            'middleInitial' => '',
            'agencyType' => 'Local Government Unit (LGU)',
            'agencyName' => 'CITY GOVERNMENT OF MALAYBALAY',
            'officeName' => 'CITY YOUTH OFFICE',
            'position' => 'Coordinator',
            'contactNumber' => '09170000004',
            'address' => 'Brgy. Sumpong, Malaybalay City, Bukidnon',
            'shortAddress' => 'Brgy. Sumpong, Malaybalay City',
            'addressDetails' => [
                'region' => 'Region X (Northern Mindanao)',
                'province' => 'Bukidnon',
                'city' => 'Malaybalay City',
                'barangay' => 'Sumpong',
                'street' => 'Poblacion',
            ],
            'facility' => 'Gymnasium',
            'classroom' => '',
            'vehicle' => [],
            'startDate' => '2026-12-22',
            'endDate' => '2026-12-22',
            'startTime' => '09:00',
            'endTime' => '16:00',
            'numPersons' => '120',
            'purpose' => 'Youth Leadership Summit',
            'equipment' => [
                ['item' => 'Chairs', 'qty' => 100],
            ],
            'letterOfIntentData' => [
                'dataUrl' => 'data:application/pdf;base64,' . base64_encode($validPdf),
                'fileName' => 'Youth_Summit_LOI.pdf',
            ],
        ], $overrides);
    }

    private function createImageDataUrl(string $format = 'jpeg'): string
    {
        $image = imagecreatetruecolor(2, 2);
        ob_start();
        if ($format === 'png') {
            imagepng($image);
            $mime = 'image/png';
        } elseif ($format === 'webp') {
            imagewebp($image, null, 90);
            $mime = 'image/webp';
        } else {
            imagejpeg($image, null, 90);
            $mime = 'image/jpeg';
        }
        $binary = (string) ob_get_clean();
        imagedestroy($image);

        return 'data:' . $mime . ';base64,' . base64_encode($binary);
    }

    public function test_guest_is_rejected_from_protected_booking_endpoints_while_public_schedule_is_pii_free(): void
    {
        $internalOwner = User::where('email', 'requester.internal@sic.edu.ph')->firstOrFail();

        $approved = Booking::create([
            'reference_id' => 'SIC-2026-901',
            'requester_user_id' => $internalOwner->id,
            'user_type' => 'Internal',
            'first_name' => 'PRIVATE',
            'last_name' => 'USER',
            'name' => 'USER, PRIVATE',
            'contact_number' => '09179999999',
            'email' => 'secret@sic.edu.ph',
            'address' => 'Secret Home Address',
            'facility_name' => 'Gymnasium',
            'start_date' => '2026-12-20',
            'end_date' => '2026-12-20',
            'start_time' => '08:00',
            'end_time' => '10:00',
            'num_persons' => 25,
            'purpose' => 'Confidential Meeting',
            'status' => 'Approved',
            'archived' => false,
        ]);

        $pending = Booking::create([
            'reference_id' => 'SIC-2026-902',
            'user_type' => 'External',
            'first_name' => 'PENDING',
            'last_name' => 'GUEST',
            'contact_number' => '09178888888',
            'email' => 'pending@example.com',
            'facility_name' => 'Chapel',
            'start_date' => '2026-12-21',
            'end_date' => '2026-12-21',
            'start_time' => '13:00',
            'end_time' => '15:00',
            'num_persons' => 10,
            'purpose' => 'Pending Ceremony',
            'status' => 'Pending Payment',
            'archived' => false,
        ]);

        Booking::create([
            'reference_id' => 'SIC-2026-903',
            'user_type' => 'Internal',
            'first_name' => 'DENIED',
            'last_name' => 'USER',
            'contact_number' => '09177777777',
            'email' => 'denied@sic.edu.ph',
            'facility_name' => 'Chapel',
            'start_date' => '2026-12-22',
            'end_date' => '2026-12-22',
            'start_time' => '08:00',
            'end_time' => '10:00',
            'num_persons' => 5,
            'purpose' => 'Rejected Event',
            'status' => 'Rejected',
            'archived' => false,
        ]);

        $archivedApproved = Booking::create([
            'reference_id' => 'SIC-2025-904',
            'user_type' => 'Internal',
            'first_name' => 'OLD',
            'last_name' => 'USER',
            'contact_number' => '09176666666',
            'email' => 'old@sic.edu.ph',
            'facility_name' => 'Gymnasium',
            'start_date' => '2025-12-20',
            'end_date' => '2025-12-20',
            'start_time' => '08:00',
            'end_time' => '10:00',
            'num_persons' => 5,
            'purpose' => 'Archived Event',
            'status' => 'Approved',
            'archived' => true,
        ]);

        // Guest cannot call requester or staff booking endpoints
        $this->postJson('/api/public/bookings', $this->internalBookingPayload())->assertStatus(401);
        $this->postJson('/api/requester/bookings', $this->internalBookingPayload())->assertStatus(401);
        $this->getJson('/api/requester/bookings')->assertStatus(401);
        $this->postJson('/api/public/bookings/lookup-receipt', [
            'referenceId' => 'SIC-2026-902',
            'email' => 'pending@example.com',
        ])->assertStatus(401);
        $this->postJson("/api/public/bookings/{$pending->id}/receipt", [
            'referenceId' => 'SIC-2026-902',
            'email' => 'pending@example.com',
            'dataUrl' => $this->createImageDataUrl('jpeg'),
        ])->assertStatus(401);

        $this->getJson('/api/bookings')->assertStatus(401);
        $this->postJson('/api/bookings/special', $this->internalBookingPayload())->assertStatus(401);
        $this->patchJson("/api/bookings/{$pending->id}/status", ['status' => 'Approved'])->assertStatus(401);
        $this->getJson("/api/bookings/{$pending->id}/receipt")->assertStatus(401);
        $this->getJson("/api/bookings/{$pending->id}/letter-of-intent")->assertStatus(401);

        // Zero new rows created
        $this->assertDatabaseCount('bookings', 4);

        // Public schedule is 200, excludes Rejected & archived, and contains zero PII
        $scheduleRes = $this->getJson('/api/public/schedule')->assertOk();
        $scheduleBookings = $scheduleRes->json('bookings');
        $this->assertCount(2, $scheduleBookings);

        $ids = collect($scheduleBookings)->pluck('id')->all();
        $this->assertContains((string) $approved->id, $ids);
        $this->assertContains((string) $pending->id, $ids);

        $rawJson = $scheduleRes->getContent();
        $this->assertStringNotContainsString('secret@sic.edu.ph', $rawJson);
        $this->assertStringNotContainsString('Confidential Meeting', $rawJson);
        $this->assertStringNotContainsString('09179999999', $rawJson);
        $this->assertStringNotContainsString('SIC-2026-901', $rawJson);
        $this->assertStringNotContainsString($approved->approvedPdfSignature(), $rawJson);

        foreach ($scheduleBookings as $entry) {
            $this->assertEqualsCanonicalizing([
                'id',
                'facility',
                'classroom',
                'vehicle',
                'userType',
                'status',
                'date',
                'startDate',
                'endDate',
                'startTime',
                'endTime',
            ], array_keys($entry));
        }

        // Approved PDF endpoint denies unauthenticated callers without valid HMAC ?sig= (returns 404 to prevent ID enumeration)
        $this->getJson("/api/public/bookings/{$approved->id}/approved-pdf")->assertStatus(404);
        $this->getJson("/api/public/bookings/{$approved->id}/approved-pdf?sig=bogus-signature")->assertStatus(404);
        $this->getJson("/api/public/bookings/{$approved->id}/approved-pdf?sig[]=array")->assertStatus(404);

        // Valid HMAC ?sig= permits login-free download link access for active Approved bookings only
        $validSig = $approved->approvedPdfSignature();
        $this->getJson("/api/public/bookings/{$approved->id}/approved-pdf?sig=" . urlencode($validSig))
            ->assertOk()
            ->assertJsonPath('booking.id', (string) $approved->id)
            ->assertJsonPath('booking.referenceId', 'SIC-2026-901')
            ->assertJsonPath('booking.approvedPdfSig', $validSig);

        $this->getJson("/api/public/bookings/{$pending->id}/approved-pdf?sig=" . urlencode($pending->approvedPdfSignature()))
            ->assertStatus(404);
        $this->getJson("/api/public/bookings/{$archivedApproved->id}/approved-pdf?sig=" . urlencode($archivedApproved->approvedPdfSignature()))
            ->assertStatus(404);

        // Different authenticated requester without ?sig= gets 404; owning requester gets 200
        $this->loginAsExternalRequester();
        $this->getJson("/api/public/bookings/{$approved->id}/approved-pdf")->assertStatus(404);
        $this->postJson('/api/requester/logout')->assertOk();

        $this->loginAsInternalRequester();
        $this->getJson("/api/public/bookings/{$approved->id}/approved-pdf")
            ->assertOk()
            ->assertJsonPath('booking.id', (string) $approved->id)
            ->assertJsonPath('booking.approvedPdfSig', $validSig);
        $this->postJson('/api/requester/logout')->assertOk();

        // Active staff on web guard can retrieve without ?sig=
        $this->loginAsFic();
        $this->getJson("/api/public/bookings/{$approved->id}/approved-pdf")
            ->assertOk()
            ->assertJsonPath('booking.id', (string) $approved->id)
            ->assertJsonPath('booking.referenceId', 'SIC-2026-901');
    }

    public function test_authenticated_internal_requester_booking_allocates_sequence_binds_account_email_resolves_catalog_and_scopes_my_bookings(): void
    {
        $internal = $this->loginAsInternalRequester();

        $gym = Facility::where('name', 'Gymnasium')->firstOrFail();
        $itDept = Department::where('name', 'School of Information Technology')->firstOrFail();
        $projector = Equipment::where('name', 'Projector')->firstOrFail();
        $sound = Equipment::where('name', 'Sound System')->firstOrFail();
        $van = Vehicle::where('name', 'Toyota Grandia Van')->firstOrFail();

        $res = $this->postJson('/api/public/bookings', $this->internalBookingPayload([
            'email' => 'spoofed.attacker@evil.com',
            'status' => 'Approved',
            'requesterUserId' => 999999,
        ]));

        $res->assertStatus(201)
            ->assertJsonPath('referenceId', 'SIC-2026-001');
        $bookingId = $res->json('id');
        $this->assertIsString($bookingId);

        $booking = Booking::with(['vehicles', 'equipments'])->findOrFail($bookingId);
        $this->assertSame($internal->id, $booking->requester_user_id);
        $this->assertSame('requester.internal@sic.edu.ph', $booking->email);
        $this->assertSame('Pending', $booking->status);
        $this->assertSame($gym->id, $booking->facility_id);
        $this->assertSame($itDept->id, $booking->department_id);
        $this->assertCount(2, $booking->equipments);
        $this->assertSame($projector->id, $booking->equipments->firstWhere('item_name', 'Projector')->equipment_id);
        $this->assertSame(2, $booking->equipments->firstWhere('item_name', 'Projector')->quantity);
        $this->assertSame($sound->id, $booking->equipments->firstWhere('item_name', 'Sound System')->equipment_id);

        $bookingIdSetting = Setting::getValue('bookingId');
        $this->assertSame(2, $bookingIdSetting['nextSequence']);

        // Second submission via /api/requester/bookings with a vehicle resolves booking_vehicles
        $res2 = $this->postJson('/api/requester/bookings', $this->internalBookingPayload([
            'facility' => '',
            'vehicle' => ['Toyota Grandia Van'],
            'destination' => 'Cagayan de Oro',
            'startDate' => '2026-12-23',
            'endDate' => '2026-12-23',
            'equipment' => [],
        ]));

        $res2->assertStatus(201)
            ->assertJsonPath('referenceId', 'SIC-2026-002');
        $booking2 = Booking::with('vehicles')->findOrFail($res2->json('id'));
        $this->assertCount(1, $booking2->vehicles);
        $this->assertSame($van->id, $booking2->vehicles->first()->vehicle_id);
        $this->assertSame('Toyota Grandia Van', $booking2->vehicles->first()->vehicle_name);

        // GET /api/requester/bookings returns only this requester's non-archived bookings newest-first
        $myBookings = $this->getJson('/api/requester/bookings')->assertOk();
        $list = $myBookings->json('bookings');
        $this->assertCount(2, $list);
        $this->assertSame((string) $booking2->id, $list[0]['id']);
        $this->assertSame((string) $booking->id, $list[1]['id']);
        $this->assertSame((string) $internal->id, $list[1]['requesterUserId']);
        $this->assertSame([
            ['item' => 'Projector', 'qty' => 2],
            ['item' => 'Sound System', 'qty' => 1],
        ], $list[1]['equipment']);

        // Different requester sees zero of internal requester's bookings
        $this->postJson('/api/requester/logout')->assertOk();
        $this->loginAsExternalRequester();

        $this->getJson('/api/requester/bookings')
            ->assertOk()
            ->assertExactJson(['bookings' => []]);

        // Requester cannot call staff booking endpoints
        $this->getJson('/api/bookings')->assertStatus(401);
        $this->postJson('/api/bookings/special', $this->internalBookingPayload())->assertStatus(401);
        $this->patchJson("/api/bookings/{$booking->id}/status", ['status' => 'Approved'])->assertStatus(401);
    }

    public function test_conflict_detection_allows_back_to_back_and_catches_facility_classroom_and_driver_overlaps(): void
    {
        /** @var ConflictDetectionService $service */
        $service = app(ConflictDetectionService::class);
        $this->assertSame('sdmc conference room', $service->normalizeFacility('Conference Room'));
        $this->assertSame('sdmc conference room', $service->normalizeFacility('SMDC Conference Room'));
        $this->assertSame('sdmc conference room', $service->normalizeFacility('SDMC Conference Room'));
        $this->assertSame('classroom', $service->normalizeFacility('Class rooms'));

        $this->loginAsInternalRequester();
        $this->loginAsFic();

        // 1. Approve 08:00-12:00 on "Conference Room"
        $conf1 = $this->postJson('/api/public/bookings', $this->internalBookingPayload([
            'facility' => 'Conference Room',
            'startDate' => '2026-12-20',
            'endDate' => '2026-12-20',
            'startTime' => '08:00',
            'endTime' => '12:00',
            'equipment' => [],
        ]))->assertStatus(201);
        $conf1Id = $conf1->json('id');

        $this->patchJson("/api/bookings/{$conf1Id}/status", ['status' => 'Approved'])
            ->assertOk()
            ->assertJsonPath('booking.status', 'Approved');

        // 2. Back-to-back 12:00-15:00 on "SDMC Conference Room" succeeds (half-open interval)
        $conf2 = $this->postJson('/api/public/bookings', $this->internalBookingPayload([
            'facility' => 'SDMC Conference Room',
            'startDate' => '2026-12-20',
            'endDate' => '2026-12-20',
            'startTime' => '12:00',
            'endTime' => '15:00',
            'equipment' => [],
        ]))->assertStatus(201);
        $this->patchJson('/api/bookings/' . $conf2->json('id') . '/status', ['status' => 'Approved'])
            ->assertOk();

        // 3. Overlapping 10:00-13:00 on "SDMC Conference Room" is blocked (409) without advancing sequence
        $seqBeforeConflict = Setting::getValue('bookingId')['nextSequence'];
        $this->postJson('/api/public/bookings', $this->internalBookingPayload([
            'facility' => 'SDMC Conference Room',
            'startDate' => '2026-12-20',
            'endDate' => '2026-12-20',
            'startTime' => '10:00',
            'endTime' => '13:00',
            'equipment' => [],
        ]))->assertStatus(409)
            ->assertJsonStructure(['message', 'conflicts']);

        $this->assertSame($seqBeforeConflict, Setting::getValue('bookingId')['nextSequence']);

        // Special booking overlapping 10:00-13:00 is also blocked with 409
        $this->postJson('/api/bookings/special', $this->internalBookingPayload([
            'email' => 'special@sic.edu.ph',
            'facility' => 'SMDC Conference Room',
            'startDate' => '2026-12-20',
            'endDate' => '2026-12-20',
            'startTime' => '10:00',
            'endTime' => '13:00',
            'equipment' => [],
        ]))->assertStatus(409);

        // 4. Classroom Room 101 allows concurrent Room 102, blocks overlapping room 101
        $room101 = $this->postJson('/api/public/bookings', $this->internalBookingPayload([
            'facility' => 'Classroom',
            'classroom' => 'Room 101',
            'startDate' => '2026-12-21',
            'endDate' => '2026-12-21',
            'startTime' => '09:00',
            'endTime' => '11:00',
            'equipment' => [],
        ]))->assertStatus(201);
        $this->patchJson('/api/bookings/' . $room101->json('id') . '/status', ['status' => 'Approved'])->assertOk();

        $room102 = $this->postJson('/api/public/bookings', $this->internalBookingPayload([
            'facility' => 'Classroom',
            'classroom' => 'Room 102',
            'startDate' => '2026-12-21',
            'endDate' => '2026-12-21',
            'startTime' => '09:30',
            'endTime' => '10:30',
            'equipment' => [],
        ]))->assertStatus(201);
        $this->patchJson('/api/bookings/' . $room102->json('id') . '/status', ['status' => 'Approved'])->assertOk();

        $this->postJson('/api/public/bookings', $this->internalBookingPayload([
            'facility' => 'Classroom',
            'classroom' => 'room 101',
            'startDate' => '2026-12-21',
            'endDate' => '2026-12-21',
            'startTime' => '09:30',
            'endTime' => '10:30',
            'equipment' => [],
        ]))->assertStatus(409);

        // 5. Two vehicle bookings with different vehicles but same assignedDriverId on overlapping times fail (409)
        $driver1 = Driver::where('name', 'Juan Dela Cruz')->firstOrFail();
        $driver2 = Driver::where('name', 'Pedro Penduko')->firstOrFail();

        $veh1 = $this->postJson('/api/public/bookings', $this->internalBookingPayload([
            'facility' => '',
            'vehicle' => ['Toyota Grandia Van'],
            'destination' => 'Valencia',
            'startDate' => '2026-12-22',
            'endDate' => '2026-12-22',
            'startTime' => '13:00',
            'endTime' => '16:00',
            'equipment' => [],
        ]))->assertStatus(201);

        $veh2 = $this->postJson('/api/public/bookings', $this->internalBookingPayload([
            'facility' => '',
            'vehicle' => ['KIA Utility Van'],
            'destination' => 'Bukidnon Capitol',
            'startDate' => '2026-12-22',
            'endDate' => '2026-12-22',
            'startTime' => '14:00',
            'endTime' => '15:30',
            'equipment' => [],
        ]))->assertStatus(201);

        $this->patchJson('/api/bookings/' . $veh1->json('id') . '/status', [
            'status' => 'Approved',
            'assignedDriverId' => (string) $driver1->id,
        ])->assertOk()
            ->assertJsonPath('booking.assignedDriverId', (string) $driver1->id)
            ->assertJsonPath('booking.assignedDriverName', $driver1->name)
            ->assertJsonPath('booking.assignedDriverPhone', $driver1->phone);

        // Approving overlapping booking with same assignedDriverId -> 409
        $this->patchJson('/api/bookings/' . $veh2->json('id') . '/status', [
            'status' => 'Approved',
            'assignedDriverId' => (string) $driver1->id,
        ])->assertStatus(409)
            ->assertJsonStructure(['message', 'conflicts']);

        // Approving same booking with a different driver succeeds
        $this->patchJson('/api/bookings/' . $veh2->json('id') . '/status', [
            'status' => 'Approved',
            'assignedDriverId' => (string) $driver2->id,
        ])->assertOk()
            ->assertJsonPath('booking.status', 'Approved')
            ->assertJsonPath('booking.assignedDriverName', $driver2->name);
    }

    public function test_external_booking_rejects_non_pdf_magic_bytes_without_advancing_sequence(): void
    {
        Storage::fake('local');

        $this->loginAsExternalRequester();
        $initialCount = Booking::count();
        $initialSeq = Setting::getValue('bookingId')['nextSequence'];

        // Missing LOI
        $this->postJson('/api/public/bookings', $this->externalBookingPayload([
            'letterOfIntentData' => null,
        ]))->assertStatus(422);

        // Invalid %PDF- magic bytes
        $this->postJson('/api/public/bookings', $this->externalBookingPayload([
            'letterOfIntentData' => [
                'dataUrl' => 'data:application/pdf;base64,' . base64_encode('HELLO NOT A PDF'),
                'fileName' => 'fake.pdf',
            ],
        ]))->assertStatus(422);

        // Non-PDF MIME prefix
        $this->postJson('/api/public/bookings', $this->externalBookingPayload([
            'letterOfIntentData' => [
                'dataUrl' => $this->createImageDataUrl('png'),
                'fileName' => 'image.png',
            ],
        ]))->assertStatus(422);

        // Corrupt base64
        $this->postJson('/api/public/bookings', $this->externalBookingPayload([
            'letterOfIntentData' => [
                'dataUrl' => 'data:application/pdf;base64,!!!not-base64!!!',
                'fileName' => 'corrupt.pdf',
            ],
        ]))->assertStatus(422);

        // Oversized (> 5 MB)
        $oversizedPdf = '%PDF-1.4' . str_repeat('0', 5 * 1024 * 1024 + 32);
        $this->postJson('/api/public/bookings', $this->externalBookingPayload([
            'letterOfIntentData' => [
                'dataUrl' => 'data:application/pdf;base64,' . base64_encode($oversizedPdf),
                'fileName' => 'huge.pdf',
            ],
        ]))->assertStatus(422);

        $this->assertSame($initialCount, Booking::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame($initialSeq, Setting::getValue('bookingId')['nextSequence']);

        // Valid %PDF-1.4 payload succeeds
        $validRes = $this->postJson('/api/public/bookings', $this->externalBookingPayload())
            ->assertStatus(201);

        $bookingId = $validRes->json('id');
        $booking = Booking::findOrFail($bookingId);
        $this->assertSame('Pending Payment', $booking->status);
        $this->assertTrue($booking->has_letter_of_intent);
        $this->assertSame('Youth_Summit_LOI.pdf', $booking->letter_of_intent_file_name);
        $this->assertSame("letters_of_intent/{$bookingId}.pdf", $booking->letter_of_intent_path);
        Storage::disk('local')->assertExists("letters_of_intent/{$bookingId}.pdf");
        $this->assertSame($initialSeq + 1, Setting::getValue('bookingId')['nextSequence']);

        // Requester cannot read staff-only LOI download endpoint; staff CAN
        $this->getJson("/api/bookings/{$bookingId}/letter-of-intent")->assertStatus(401);

        $this->loginAsFic();
        $loiRes = $this->getJson("/api/bookings/{$bookingId}/letter-of-intent")->assertOk();
        $this->assertStringStartsWith('data:application/pdf;base64,', $loiRes->json('dataUrl'));
        $this->assertSame('Youth_Summit_LOI.pdf', $loiRes->json('fileName'));
        $this->assertNotNull($loiRes->json('uploadedAt'));
    }

    public function test_receipt_upload_requires_owning_requester_matching_reference_and_payable_status(): void
    {
        Storage::fake('local');

        $external = $this->loginAsExternalRequester();
        $createRes = $this->postJson('/api/public/bookings', $this->externalBookingPayload())->assertStatus(201);
        $bookingId = $createRes->json('id');
        $referenceId = $createRes->json('referenceId');

        // Lookup receipt scoped to owning requester + ref + email
        $this->postJson('/api/public/bookings/lookup-receipt', [
            'referenceId' => strtolower($referenceId),
            'email' => strtoupper($external->email),
        ])->assertOk()
            ->assertJsonPath('booking.id', $bookingId)
            ->assertJsonPath('booking.referenceId', $referenceId)
            ->assertJsonPath('booking.status', 'Pending Payment');

        $this->postJson('/api/public/bookings/lookup-receipt', [
            'referenceId' => $referenceId,
            'email' => 'wrong@example.com',
        ])->assertOk()
            ->assertExactJson(['booking' => null]);

        // Different signed-in requester gets null on lookup and 403 on upload
        $this->postJson('/api/requester/logout')->assertOk();
        $this->loginAsInternalRequester();

        $this->postJson('/api/public/bookings/lookup-receipt', [
            'referenceId' => $referenceId,
            'email' => $external->email,
        ])->assertOk()
            ->assertExactJson(['booking' => null]);

        $jpegDataUrl = $this->createImageDataUrl('jpeg');

        $this->postJson("/api/public/bookings/{$bookingId}/receipt", [
            'referenceId' => $referenceId,
            'email' => $external->email,
            'dataUrl' => $jpegDataUrl,
        ])->assertStatus(403);

        // Owning requester with mismatched referenceId or email receives 403
        $this->postJson('/api/requester/logout')->assertOk();
        $this->loginAsExternalRequester();

        $this->postJson("/api/public/bookings/{$bookingId}/receipt", [
            'referenceId' => 'SIC-2026-999',
            'email' => $external->email,
            'dataUrl' => $jpegDataUrl,
        ])->assertStatus(403);

        $this->postJson("/api/public/bookings/{$bookingId}/receipt", [
            'referenceId' => $referenceId,
            'email' => 'other@example.com',
            'dataUrl' => $jpegDataUrl,
        ])->assertStatus(403);

        // Invalid receipt binary rejected with 422
        $this->postJson("/api/public/bookings/{$bookingId}/receipt", [
            'referenceId' => $referenceId,
            'email' => $external->email,
            'dataUrl' => 'data:image/jpeg;base64,' . base64_encode('NOT_A_JPEG'),
        ])->assertStatus(422);

        // Valid JPEG from owning requester transitions status to Payment Under Review
        $this->postJson("/api/public/bookings/{$bookingId}/receipt", [
            'referenceId' => strtolower($referenceId),
            'email' => strtoupper($external->email),
            'dataUrl' => $jpegDataUrl,
        ])->assertOk()
            ->assertExactJson([
                'ok' => true,
                'status' => 'Payment Under Review',
            ]);

        $booking = Booking::findOrFail($bookingId);
        $this->assertSame('Payment Under Review', $booking->status);
        $this->assertTrue($booking->has_receipt);
        $this->assertNotNull($booking->receipt_uploaded_at);
        $this->assertSame("receipts/{$bookingId}.jpg", $booking->receipt_path);
        Storage::disk('local')->assertExists("receipts/{$bookingId}.jpg");

        // Staff can view private receipt
        $this->loginAsFic();
        $receiptRes = $this->getJson("/api/bookings/{$bookingId}/receipt")->assertOk();
        $this->assertStringStartsWith('data:image/jpeg;base64,', $receiptRes->json('dataUrl'));
        $this->assertNotNull($receiptRes->json('uploadedAt'));

        // Re-uploading when Payment Under Review / Approved / Rejected fails with 422
        foreach (['Payment Under Review', 'Approved', 'Rejected'] as $blockedStatus) {
            $booking->forceFill(['status' => $blockedStatus])->save();
            $this->postJson("/api/public/bookings/{$bookingId}/receipt", [
                'referenceId' => $referenceId,
                'email' => $external->email,
                'dataUrl' => $jpegDataUrl,
            ])->assertStatus(422);
        }
    }

    public function test_booking_policy_rules_are_enforced_independently_and_internal_email_is_always_enforced(): void
    {
        $this->loginAsInternalRequester();

        // 1. Strict defaults (working hours ON, 3-day notice ON, backdate OFF)
        // Outside working hours (07:59 Asia/Manila) -> 422
        $this->travelTo(Carbon::create(2026, 12, 10, 7, 59, 0, 'Asia/Manila'));
        $this->postJson('/api/public/bookings', $this->internalBookingPayload([
            'startDate' => '2026-12-20',
            'endDate' => '2026-12-20',
        ]))->assertStatus(422)
            ->assertJsonValidationErrors(['startTime']);

        // Outside working hours (17:00 Asia/Manila) -> 422
        $this->travelTo(Carbon::create(2026, 12, 10, 17, 0, 0, 'Asia/Manila'));
        $this->postJson('/api/public/bookings', $this->internalBookingPayload([
            'startDate' => '2026-12-20',
            'endDate' => '2026-12-20',
        ]))->assertStatus(422)
            ->assertJsonValidationErrors(['startTime']);

        // Inside working hours (10:00 Asia/Manila)
        $this->travelTo(Carbon::create(2026, 12, 10, 10, 0, 0, 'Asia/Manila'));

        // Past date -> 422
        $this->postJson('/api/public/bookings', $this->internalBookingPayload([
            'startDate' => '2026-12-09',
            'endDate' => '2026-12-09',
        ]))->assertStatus(422)
            ->assertJsonValidationErrors(['startDate']);

        // < 3 days advance notice -> 422
        $this->postJson('/api/public/bookings', $this->internalBookingPayload([
            'startDate' => '2026-12-12',
            'endDate' => '2026-12-12',
        ]))->assertStatus(422)
            ->assertJsonValidationErrors(['startDate']);

        // Invalid date/time ordering -> 422
        $this->postJson('/api/public/bookings', $this->internalBookingPayload([
            'startDate' => '2026-12-15',
            'endDate' => '2026-12-14',
        ]))->assertStatus(422)
            ->assertJsonValidationErrors(['endDate']);

        $this->postJson('/api/public/bookings', $this->internalBookingPayload([
            'startDate' => '2026-12-15',
            'endDate' => '2026-12-15',
            'startTime' => '14:00',
            'endTime' => '14:00',
        ]))->assertStatus(422)
            ->assertJsonValidationErrors(['endTime']);

        // Exactly +3 days (2026-12-13) succeeds for @sic.edu.ph Internal requester
        $this->postJson('/api/public/bookings', $this->internalBookingPayload([
            'startDate' => '2026-12-13',
            'endDate' => '2026-12-13',
        ]))->assertStatus(201);

        // 2. Working hours OFF only -> 24/7 booking works, but past & <3-day dates remain blocked
        Setting::putValue('system', [
            'enforceWorkingHours' => false,
            'enforceAdvanceNotice' => true,
            'allowBackdateBooking' => false,
        ]);
        $this->travelTo(Carbon::create(2026, 12, 10, 22, 0, 0, 'Asia/Manila'));

        $this->postJson('/api/public/bookings', $this->internalBookingPayload([
            'startDate' => '2026-12-14',
            'endDate' => '2026-12-14',
        ]))->assertStatus(201);

        $this->postJson('/api/public/bookings', $this->internalBookingPayload([
            'startDate' => '2026-12-09',
            'endDate' => '2026-12-09',
        ]))->assertStatus(422)
            ->assertJsonValidationErrors(['startDate']);

        $this->postJson('/api/public/bookings', $this->internalBookingPayload([
            'startDate' => '2026-12-12',
            'endDate' => '2026-12-12',
        ]))->assertStatus(422)
            ->assertJsonValidationErrors(['startDate']);

        // 3. 3-day notice OFF only -> today & tomorrow work during office hours, past & off-hours remain blocked
        Setting::putValue('system', [
            'enforceWorkingHours' => true,
            'enforceAdvanceNotice' => false,
            'allowBackdateBooking' => false,
        ]);
        $this->travelTo(Carbon::create(2026, 12, 10, 10, 0, 0, 'Asia/Manila'));

        $this->postJson('/api/public/bookings', $this->internalBookingPayload([
            'startDate' => '2026-12-10',
            'endDate' => '2026-12-10',
        ]))->assertStatus(201);

        $this->postJson('/api/public/bookings', $this->internalBookingPayload([
            'startDate' => '2026-12-11',
            'endDate' => '2026-12-11',
        ]))->assertStatus(201);

        $this->postJson('/api/public/bookings', $this->internalBookingPayload([
            'startDate' => '2026-12-09',
            'endDate' => '2026-12-09',
        ]))->assertStatus(422)
            ->assertJsonValidationErrors(['startDate']);

        $this->travelTo(Carbon::create(2026, 12, 10, 18, 0, 0, 'Asia/Manila'));
        $this->postJson('/api/public/bookings', $this->internalBookingPayload([
            'startDate' => '2026-12-10',
            'endDate' => '2026-12-10',
            'startTime' => '13:00',
            'endTime' => '15:00',
        ]))->assertStatus(422)
            ->assertJsonValidationErrors(['startTime']);

        // 4. Backdate ON + 3-day notice ON -> past dates allowed, upcoming <3 days still blocked
        Setting::putValue('system', [
            'enforceWorkingHours' => true,
            'enforceAdvanceNotice' => true,
            'allowBackdateBooking' => true,
        ]);
        $this->travelTo(Carbon::create(2026, 12, 10, 10, 0, 0, 'Asia/Manila'));

        $this->postJson('/api/public/bookings', $this->internalBookingPayload([
            'startDate' => '2026-12-08',
            'endDate' => '2026-12-08',
        ]))->assertStatus(201);

        $this->postJson('/api/public/bookings', $this->internalBookingPayload([
            'startDate' => '2026-12-12',
            'endDate' => '2026-12-12',
        ]))->assertStatus(422)
            ->assertJsonValidationErrors(['startDate']);

        // 5. All three relaxed -> off-hours past booking succeeds, but Internal email domain is STILL enforced
        Setting::putValue('system', [
            'enforceWorkingHours' => false,
            'enforceAdvanceNotice' => false,
            'allowBackdateBooking' => true,
        ]);
        $this->travelTo(Carbon::create(2026, 12, 10, 22, 0, 0, 'Asia/Manila'));

        $this->postJson('/api/public/bookings', $this->internalBookingPayload([
            'startDate' => '2026-12-07',
            'endDate' => '2026-12-07',
        ]))->assertStatus(201);

        $nonSicInternal = User::create([
            'first_name' => 'OUTSIDE',
            'last_name' => 'FACULTY',
            'full_name' => 'FACULTY, OUTSIDE',
            'position' => 'Faculty',
            'contact_number' => '09170000099',
            'email' => 'faculty@example.org',
            'email_verified_at' => now(),
            'password' => \Illuminate\Support\Facades\Hash::make('Requester@1234'),
            'role' => 'requester',
            'status' => 'Active',
        ]);
        \App\Models\RequesterProfile::create([
            'user_id' => $nonSicInternal->id,
            'requester_type' => 'Internal',
            'department' => 'College',
        ]);
        $this->postJson('/api/requester/logout')->assertOk();
        $this->postJson('/api/requester/login', [
            'email' => 'faculty@example.org',
            'password' => 'Requester@1234',
        ])->assertOk();
        $this->postJson('/api/public/bookings', $this->internalBookingPayload([
            'startDate' => '2026-12-15',
            'endDate' => '2026-12-15',
        ]))->assertStatus(422)
            ->assertJsonValidationErrors(['email']);

        // 6. Special booking bypasses all three scheduling rules even under strict defaults
        Setting::putValue('system', Setting::DEFAULT_BOOKING_POLICY);
        $this->travelTo(Carbon::create(2026, 12, 10, 22, 0, 0, 'Asia/Manila'));
        $admin = $this->loginAsAdmin();

        $specialRes = $this->postJson('/api/bookings/special', $this->internalBookingPayload([
            'email' => 'dean@sic.edu.ph',
            'startDate' => '2026-12-05',
            'endDate' => '2026-12-05',
            'startTime' => '18:00',
            'endTime' => '20:00',
        ]))->assertStatus(201)
            ->assertJsonPath('booking.status', 'Approved')
            ->assertJsonPath('booking.isSpecialBooking', true)
            ->assertJsonPath('booking.createdByAdmin', $admin->full_name);

        $this->assertNotEmpty($specialRes->json('referenceId'));
    }

    public function test_staff_booking_list_rejection_with_denial_reason_and_array_payload_validation(): void
    {
        $this->loginAsInternalRequester();
        $created = $this->postJson('/api/public/bookings', $this->internalBookingPayload())->assertStatus(201);
        $bookingId = $created->json('id');

        // Array inputs on booking create and status update return 422 instead of 500
        $this->postJson('/api/public/bookings', [
            'firstName' => ['BAD'],
            'lastName' => ['BAD'],
            'contactNumber' => ['0917'],
            'facility' => ['Gym'],
        ])->assertStatus(422);

        $this->loginAsFic();

        $this->patchJson("/api/bookings/{$bookingId}/status", [
            'status' => ['Approved'],
            'denialReason' => ['array'],
        ])->assertStatus(422);

        $this->travelTo(Carbon::create(2026, 12, 11, 15, 0, 0, 'Asia/Manila'));

        $rejectRes = $this->patchJson("/api/bookings/{$bookingId}/status", [
            'status' => 'Rejected',
            'denialReason' => 'Schedule conflicts with school foundation day.',
            'pdfFormToken' => 'sample-token-123',
        ])->assertOk()
            ->assertJsonPath('booking.status', 'Rejected')
            ->assertJsonPath('booking.denialReason', 'Schedule conflicts with school foundation day.');

        $this->assertNotNull($rejectRes->json('booking.deniedAt'));

        $listRes = $this->getJson('/api/bookings')->assertOk();
        $this->assertCount(1, $listRes->json('bookings'));
        $this->assertSame($bookingId, $listRes->json('bookings.0.id'));

        // Verify full 60-key BookingResource camelCase contract
        $this->assertEqualsCanonicalizing([
            'id', 'legacyDocId', 'approvedPdfSig', 'referenceId', 'requesterUserId', 'userType',
            'firstName', 'lastName', 'middleInitial', 'name', 'contactPerson',
            'department', 'parentDepartment', 'collegeSchool', 'officeHead', 'position', 'employeeId',
            'agencyType', 'agencyName', 'officeName', 'organization', 'agency',
            'contactNumber', 'email', 'address', 'shortAddress', 'addressDetails',
            'facility', 'classroom', 'vehicle', 'destination',
            'assignedDriverId', 'assignedDriverName', 'assignedDriverPhone',
            'date', 'startDate', 'endDate', 'startTime', 'endTime',
            'numPersons', 'purpose', 'equipment', 'otherEquipment', 'considerations', 'dateSubmitted',
            'status', 'denialReason', 'deniedAt',
            'archived', 'archivedAt', 'archivedBy', 'archiveYear',
            'hasLetterOfIntent', 'letterOfIntentFileName',
            'hasReceipt', 'receiptUploadedAt',
            'isSpecialBooking', 'createdByAdmin',
            'createdAt', 'updatedAt',
        ], array_keys($listRes->json('bookings.0')));
    }

    public function test_overnight_multiday_conflict_detection_and_pii_free_requester_409_and_receipt_throttling(): void
    {
        $this->loginAsInternalRequester();
        $this->loginAsFic();

        // Approve an overnight booking: Dec 20 22:00 -> Dec 21 06:00
        $overnight = $this->postJson('/api/public/bookings', $this->internalBookingPayload([
            'facility' => 'Chapel',
            'startDate' => '2026-12-20',
            'endDate' => '2026-12-21',
            'startTime' => '22:00',
            'endTime' => '06:00',
            'purpose' => 'Confidential Overnight Vigil',
            'equipment' => [],
        ]))->assertStatus(201);
        $this->patchJson('/api/bookings/' . $overnight->json('id') . '/status', ['status' => 'Approved'])->assertOk();

        // Back-to-back Dec 21 06:00 -> 08:00 succeeds
        $this->postJson('/api/public/bookings', $this->internalBookingPayload([
            'facility' => 'Chapel',
            'startDate' => '2026-12-21',
            'endDate' => '2026-12-21',
            'startTime' => '06:00',
            'endTime' => '08:00',
            'equipment' => [],
        ]))->assertStatus(201);

        // Different requester hitting Dec 21 05:00 -> 07:00 gets 409 with zero PII
        $this->postJson('/api/requester/logout')->assertOk();
        $external = $this->loginAsExternalRequester();

        $conflictRes = $this->postJson('/api/public/bookings', $this->externalBookingPayload([
            'facility' => 'Chapel',
            'startDate' => '2026-12-21',
            'endDate' => '2026-12-21',
            'startTime' => '05:00',
            'endTime' => '07:00',
        ]))->assertStatus(409);

        $rawConflictJson = $conflictRes->getContent();
        $this->assertStringNotContainsString('requester.internal@sic.edu.ph', $rawConflictJson);
        $this->assertStringNotContainsString('Confidential Overnight Vigil', $rawConflictJson);
        $this->assertStringNotContainsString('09170000003', $rawConflictJson);
        $this->assertStringNotContainsString($overnight->json('referenceId'), $rawConflictJson);

        // Throttle check: lookup-receipt (15/min) and receipt upload (10/min)
        Storage::fake('local');
        $extCreated = $this->postJson('/api/public/bookings', $this->externalBookingPayload([
            'facility' => 'Gymnasium',
            'startDate' => '2026-12-28',
            'endDate' => '2026-12-28',
        ]))->assertStatus(201);

        for ($i = 1; $i <= 15; $i++) {
            $this->postJson('/api/public/bookings/lookup-receipt', [
                'referenceId' => $extCreated->json('referenceId'),
                'email' => $external->email,
            ])->assertOk();
        }
        $this->postJson('/api/public/bookings/lookup-receipt', [
            'referenceId' => $extCreated->json('referenceId'),
            'email' => $external->email,
        ])->assertStatus(429);

        for ($i = 1; $i <= 10; $i++) {
            $this->postJson('/api/public/bookings/' . $extCreated->json('id') . '/receipt', [
                'referenceId' => 'WRONG-REF',
                'email' => $external->email,
                'dataUrl' => $this->createImageDataUrl('jpeg'),
            ])->assertStatus(403);
        }
        $this->postJson('/api/public/bookings/' . $extCreated->json('id') . '/receipt', [
            'referenceId' => 'WRONG-REF',
            'email' => $external->email,
            'dataUrl' => $this->createImageDataUrl('jpeg'),
        ])->assertStatus(429);
    }

    public function test_explicit_booking_department_overrides_requester_profile_and_approval_locks_settings_before_booking(): void
    {
        $itDept = Department::where('name', 'School of Information Technology')->firstOrFail();
        $itDept->forceFill(['head_name' => 'DEAN IT'])->save();

        $nursingDept = Department::where('name', 'School of Nursing')->firstOrFail();
        $nursingDept->forceFill(['head_name' => 'DEAN NURSING'])->save();

        $internal = $this->loginAsInternalRequester();
        $internal->requesterProfile()->update([
            'department_id' => $itDept->id,
            'department' => $itDept->name,
            'parent_department' => 'College',
            'college_school' => $itDept->name,
            'office_head' => 'DEAN IT',
        ]);

        // 1. Explicit different catalog department & collegeSchool (without departmentId or officeHead)
        $res1 = $this->postJson('/api/public/bookings', $this->internalBookingPayload([
            'department' => 'School of Nursing',
            'parentDepartment' => 'College',
            'collegeSchool' => 'School of Nursing',
            'officeHead' => '',
        ]))->assertStatus(201);

        $booking1 = Booking::findOrFail($res1->json('id'));
        $this->assertSame($nursingDept->id, $booking1->department_id);
        $this->assertSame('School of Nursing', $booking1->department);
        $this->assertSame('School of Nursing', $booking1->college_school);
        $this->assertSame('DEAN NURSING', $booking1->office_head);

        // 2. Explicit department string only (omitting collegeSchool, parentDepartment, officeHead)
        $res2 = $this->postJson('/api/public/bookings', $this->internalBookingPayload([
            'startDate' => '2026-12-24',
            'endDate' => '2026-12-24',
            'department' => 'School of Nursing',
            'parentDepartment' => '',
            'collegeSchool' => '',
            'officeHead' => '',
        ]))->assertStatus(201);

        $booking2 = Booking::findOrFail($res2->json('id'));
        $this->assertSame($nursingDept->id, $booking2->department_id);
        $this->assertSame('School of Nursing', $booking2->college_school);
        $this->assertSame('DEAN NURSING', $booking2->office_head);

        // 3. Explicit non-catalog custom department does NOT leak profile's department_id or office_head
        $res3 = $this->postJson('/api/public/bookings', $this->internalBookingPayload([
            'startDate' => '2026-12-25',
            'endDate' => '2026-12-25',
            'department' => 'Campus Ministry',
            'parentDepartment' => '',
            'collegeSchool' => '',
            'officeHead' => '',
        ]))->assertStatus(201);

        $booking3 = Booking::findOrFail($res3->json('id'));
        $this->assertNull($booking3->department_id);
        $this->assertSame('Campus Ministry', $booking3->department);
        $this->assertNull($booking3->parent_department);
        $this->assertNull($booking3->college_school);
        $this->assertNull($booking3->office_head);

        // 4. Omitting both department and collegeSchool falls back cleanly to profile defaults
        $res4 = $this->postJson('/api/public/bookings', $this->internalBookingPayload([
            'startDate' => '2026-12-26',
            'endDate' => '2026-12-26',
            'department' => '',
            'parentDepartment' => '',
            'collegeSchool' => '',
            'officeHead' => '',
        ]))->assertStatus(201);

        $booking4 = Booking::findOrFail($res4->json('id'));
        $this->assertSame($itDept->id, $booking4->department_id);
        $this->assertSame($itDept->name, $booking4->department);
        $this->assertSame('DEAN IT', $booking4->office_head);

        // 5. Approval acquires bookingId settings lock before locking the target booking row
        $this->loginAsFic();
        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->patchJson("/api/bookings/{$booking1->id}/status", ['status' => 'Approved'])
            ->assertOk()
            ->assertJsonPath('booking.status', 'Approved');

        $queries = array_map(fn (array $entry): string => strtolower($entry['query']), DB::getQueryLog());
        DB::disableQueryLog();

        $settingsLockIndex = null;
        $bookingLockIndex = null;
        foreach ($queries as $idx => $sql) {
            if ($settingsLockIndex === null && str_contains($sql, 'from "settings"') && str_contains($sql, '"key" = ?')) {
                $settingsLockIndex = $idx;
            }
            if ($settingsLockIndex !== null && $bookingLockIndex === null && str_contains($sql, 'from "bookings"') && str_contains($sql, '"id" = ?')) {
                $bookingLockIndex = $idx;
            }
        }

        $this->assertNotNull($settingsLockIndex, 'Expected settings(bookingId) lock query during approval.');
        $this->assertNotNull($bookingLockIndex, 'Expected target booking lock query after settings lock.');
        $this->assertLessThan($bookingLockIndex, $settingsLockIndex);
    }

    public function test_requesters_are_strictly_locked_to_their_account_type_while_staff_special_bookings_allow_both(): void
    {
        // 1. Internal requester CANNOT submit External booking
        $this->loginAsInternalRequester();
        $this->postJson('/api/public/bookings', $this->externalBookingPayload([
            'startDate' => '2026-12-27',
            'endDate' => '2026-12-27',
        ]))->assertStatus(422)
            ->assertJsonValidationErrors(['userType']);

        // Internal requester CAN still submit Internal booking
        $intRes = $this->postJson('/api/public/bookings', $this->internalBookingPayload([
            'startDate' => '2026-12-27',
            'endDate' => '2026-12-27',
        ]))->assertStatus(201);
        $this->assertSame('Internal', Booking::findOrFail($intRes->json('id'))->user_type);

        // 2. External requester CANNOT submit Internal booking
        $this->postJson('/api/requester/logout')->assertOk();
        $this->loginAsExternalRequester();
        $this->postJson('/api/public/bookings', $this->internalBookingPayload([
            'startDate' => '2026-12-28',
            'endDate' => '2026-12-28',
        ]))->assertStatus(422)
            ->assertJsonValidationErrors(['userType']);

        // External requester CAN still submit External booking
        $extRes = $this->postJson('/api/public/bookings', $this->externalBookingPayload([
            'startDate' => '2026-12-28',
            'endDate' => '2026-12-28',
        ]))->assertStatus(201);
        $this->assertSame('External', Booking::findOrFail($extRes->json('id'))->user_type);

        // 3. Staff (+ Special Booking) remains allowed to create BOTH Internal and External bookings
        $this->loginAsAdmin();
        $this->postJson('/api/bookings/special', $this->internalBookingPayload([
            'email' => 'special.int@sic.edu.ph',
            'startDate' => '2026-12-29',
            'endDate' => '2026-12-29',
        ]))->assertStatus(201)
            ->assertJsonPath('booking.userType', 'Internal');

        $this->postJson('/api/bookings/special', $this->externalBookingPayload([
            'email' => 'special.ext@example.com',
            'startDate' => '2026-12-30',
            'endDate' => '2026-12-30',
        ]))->assertStatus(201)
            ->assertJsonPath('booking.userType', 'External');

        // 4. External requester cannot bypass frontend to reserve Vehicles or internal-only facilities
        $internalOnlyFac = Facility::create([
            'name' => 'Faculty Lounge',
            'capacity' => '20',
            'visibility' => 'internal',
            'status' => 'Active',
        ]);
        $externalOnlyFac = Facility::create([
            'name' => 'Visitor Pavilion',
            'capacity' => '60',
            'visibility' => 'external',
            'status' => 'Active',
        ]);

        $this->loginAsExternalRequester();
        $this->postJson('/api/public/bookings', $this->externalBookingPayload([
            'facility' => 'Vehicle',
            'vehicle' => ['Toyota Grandia Van'],
            'destination' => 'Cagayan de Oro',
            'startDate' => '2026-12-31',
            'endDate' => '2026-12-31',
        ]))->assertStatus(422)
            ->assertJsonValidationErrors(['facility']);

        $this->postJson('/api/public/bookings', $this->externalBookingPayload([
            'facilityId' => $internalOnlyFac->id,
            'facility' => $internalOnlyFac->name,
            'startDate' => '2026-12-31',
            'endDate' => '2026-12-31',
        ]))->assertStatus(422)
            ->assertJsonValidationErrors(['facility']);

        // Internal requester cannot bypass frontend to reserve external-only facilities
        $this->postJson('/api/requester/logout')->assertOk();
        $this->loginAsInternalRequester();
        $this->postJson('/api/public/bookings', $this->internalBookingPayload([
            'facilityId' => $externalOnlyFac->id,
            'facility' => $externalOnlyFac->name,
            'startDate' => '2026-12-31',
            'endDate' => '2026-12-31',
        ]))->assertStatus(422)
            ->assertJsonValidationErrors(['facility']);

        // 5. Missing requesterProfile fails closed with 422 instead of accepting arbitrary userType
        $orphanRequester = User::create([
            'first_name' => 'ORPHAN',
            'last_name' => 'ACCOUNT',
            'full_name' => 'ACCOUNT, ORPHAN',
            'position' => 'Requester',
            'contact_number' => '09170000088',
            'email' => 'orphan.requester@sic.edu.ph',
            'email_verified_at' => now(),
            'password' => \Illuminate\Support\Facades\Hash::make('Requester@1234'),
            'role' => 'requester',
            'status' => 'Active',
        ]);
        $this->postJson('/api/requester/logout')->assertOk();
        $this->postJson('/api/requester/login', [
            'email' => $orphanRequester->email,
            'password' => 'Requester@1234',
        ])->assertOk();
        $this->postJson('/api/public/bookings', $this->externalBookingPayload([
            'startDate' => '2026-12-31',
            'endDate' => '2026-12-31',
        ]))->assertStatus(422)
            ->assertJsonValidationErrors(['userType']);
    }
}
