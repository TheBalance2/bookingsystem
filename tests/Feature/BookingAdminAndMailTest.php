<?php

namespace Tests\Feature;

use App\Mail\ReservationNotificationMail;
use App\Models\Booking;
use App\Models\Equipment;
use App\Models\Setting;
use App\Models\User;
use App\Models\Vehicle;
use Carbon\Carbon;
use Database\Seeders\SicDefaultDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BookingAdminAndMailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SicDefaultDataSeeder::class);
        Cache::flush();
    }

    private function loginAsAdmin(): User
    {
        $admin = User::where('email', 'admin@sic.edu.ph')->firstOrFail();
        $this->postJson('/api/auth/login', [
            'email' => $admin->email,
            'password' => 'Admin@1234',
        ])->assertOk();

        return $admin;
    }

    private function loginAsFic(): User
    {
        $fic = User::where('email', 'fic@sic.edu.ph')->firstOrFail();
        $this->postJson('/api/auth/login', [
            'email' => $fic->email,
            'password' => 'Fic@1234',
        ])->assertOk();

        return $fic;
    }

    private function loginAsInternalRequester(): User
    {
        $requester = User::where('email', 'requester.internal@sic.edu.ph')->firstOrFail();
        $this->postJson('/api/requester/login', [
            'email' => $requester->email,
            'password' => 'Requester@1234',
        ])->assertOk();

        return $requester;
    }

    private function loginAsExternalRequester(): User
    {
        $requester = User::where('email', 'requester.external@example.com')->firstOrFail();
        $this->postJson('/api/requester/login', [
            'email' => $requester->email,
            'password' => 'Requester@1234',
        ])->assertOk();

        return $requester;
    }

    private function createBookingRecord(array $overrides = []): Booking
    {
        static $counter = 1;
        $num = $counter++;

        return Booking::create(array_merge([
            'reference_id' => sprintf('SIC-2026-%03d', 500 + $num),
            'user_type' => 'Internal',
            'first_name' => 'JUAN',
            'last_name' => 'DELA CRUZ',
            'middle_initial' => 'A',
            'name' => 'DELA CRUZ, JUAN A.',
            'contact_number' => '09170000003',
            'email' => 'juan@sic.edu.ph',
            'facility_name' => 'Gymnasium',
            'start_date' => '2026-12-20',
            'end_date' => '2026-12-20',
            'start_time' => '08:00',
            'end_time' => '12:00',
            'num_persons' => 30,
            'purpose' => 'Test Event',
            'status' => 'Pending',
            'archived' => false,
        ], $overrides));
    }

    private function makeValidPdfBytes(string $body = 'Hello SIC'): string
    {
        return "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n% {$body}\n%%EOF";
    }

    public function test_single_archive_permanent_delete_yearly_archive_restore_and_bulk_delete_lifecycle(): void
    {
        Storage::fake('local');
        $this->travelTo(Carbon::create(2026, 12, 12, 10, 0, 0, 'Asia/Manila'));

        $approved = $this->createBookingRecord([
            'reference_id' => 'SIC-2026-801',
            'status' => 'Approved',
            'start_date' => '2026-12-20',
            'end_date' => '2026-12-20',
        ]);
        $pending = $this->createBookingRecord([
            'reference_id' => 'SIC-2026-802',
            'status' => 'Pending',
            'start_date' => '2026-12-21',
            'end_date' => '2026-12-21',
        ]);
        $rejected = $this->createBookingRecord([
            'reference_id' => 'SIC-2026-803',
            'user_type' => 'External',
            'status' => 'Rejected',
            'start_date' => '2025-11-15',
            'end_date' => '2025-11-15',
            'has_receipt' => true,
            'receipt_path' => 'receipts/rejected-803.jpg',
            'has_letter_of_intent' => true,
            'letter_of_intent_path' => 'letters_of_intent/rejected-803.pdf',
        ]);
        Storage::disk('local')->put('receipts/rejected-803.jpg', 'fake-jpg');
        Storage::disk('local')->put('letters_of_intent/rejected-803.pdf', $this->makeValidPdfBytes());

        $pastApproved = $this->createBookingRecord([
            'reference_id' => 'SIC-2025-804',
            'status' => 'Approved',
            'start_date' => '2025-06-10',
            'end_date' => '2025-06-10',
        ]);
        $pastPending = $this->createBookingRecord([
            'reference_id' => 'SIC-2025-805',
            'status' => 'Pending',
            'start_date' => '2025-08-22',
            'end_date' => '2025-08-22',
        ]);

        // Unauthenticated and requester and FIC cannot access admin booking data-management routes
        $this->postJson("/api/bookings/{$rejected->id}/archive")->assertStatus(401);
        $this->deleteJson("/api/bookings/{$rejected->id}")->assertStatus(401);
        $this->postJson('/api/bookings/archive-year', ['year' => 2025])->assertStatus(401);
        $this->postJson('/api/bookings/restore-archived', ['ids' => [$rejected->id]])->assertStatus(401);
        $this->postJson('/api/bookings/bulk-delete', ['ids' => [$rejected->id]])->assertStatus(401);

        $this->loginAsInternalRequester();
        $this->postJson("/api/bookings/{$rejected->id}/archive")->assertStatus(401);

        $this->loginAsFic();
        $this->postJson("/api/bookings/{$rejected->id}/archive")->assertStatus(403);
        $this->deleteJson("/api/bookings/{$rejected->id}")->assertStatus(403);
        $this->postJson('/api/bookings/archive-year', ['year' => 2025])->assertStatus(403);
        $this->postJson('/api/bookings/restore-archived', ['ids' => [$rejected->id]])->assertStatus(403);
        $this->postJson('/api/bookings/bulk-delete', ['ids' => [$rejected->id]])->assertStatus(403);

        // True Admin performs lifecycle checks
        $this->loginAsAdmin();

        // Single archive rejects Approved / Pending (422)
        $this->postJson("/api/bookings/{$approved->id}/archive")->assertStatus(422);
        $this->postJson("/api/bookings/{$pending->id}/archive")->assertStatus(422);

        // Permanent delete rejects unarchived Rejected (422)
        $this->deleteJson("/api/bookings/{$rejected->id}")->assertStatus(422);
        $this->assertDatabaseHas('bookings', ['id' => $rejected->id]);

        // Single archive succeeds for Rejected
        $this->postJson("/api/bookings/{$rejected->id}/archive")
            ->assertOk()
            ->assertExactJson([
                'archived' => true,
                'archiveYear' => 2025,
            ]);

        $rejected->refresh();
        $this->assertTrue($rejected->archived);
        $this->assertSame(2025, $rejected->archive_year);
        $this->assertNotNull($rejected->archived_at);

        // Permanent delete succeeds for archived Rejected and removes private files
        $this->deleteJson("/api/bookings/{$rejected->id}")
            ->assertOk()
            ->assertExactJson(['ok' => true]);

        $this->assertDatabaseMissing('bookings', ['id' => $rejected->id]);
        Storage::disk('local')->assertMissing('receipts/rejected-803.jpg');
        Storage::disk('local')->assertMissing('letters_of_intent/rejected-803.pdf');

        // archive-year rejects current/future/boolean/invalid years (422)
        $this->postJson('/api/bookings/archive-year', ['year' => 2026])->assertStatus(422);
        $this->postJson('/api/bookings/archive-year', ['year' => 2027])->assertStatus(422);
        $this->postJson('/api/bookings/archive-year', ['year' => true])->assertStatus(422);

        // archive-year archives past-year bookings (2025) without touching 2026 bookings
        $this->postJson('/api/bookings/archive-year', ['year' => 2025])
            ->assertOk()
            ->assertExactJson(['archivedCount' => 2]);

        $pastApproved->refresh();
        $pastPending->refresh();
        $approved->refresh();
        $this->assertTrue($pastApproved->archived);
        $this->assertSame(2025, $pastApproved->archive_year);
        $this->assertTrue($pastPending->archived);
        $this->assertSame(2025, $pastPending->archive_year);
        $this->assertFalse($approved->archived);

        // Archived bookings are excluded from public schedule
        $scheduleIds = collect($this->getJson('/api/public/schedule')->assertOk()->json('bookings'))
            ->pluck('id')
            ->all();
        $this->assertContains((string) $approved->id, $scheduleIds);
        $this->assertNotContains((string) $pastApproved->id, $scheduleIds);

        // restore-archived restores archived bookings (and ignores non-archived IDs)
        $this->postJson('/api/bookings/restore-archived', [
            'ids' => [$pastApproved->id, $pastPending->id, $approved->id],
        ])->assertOk()
            ->assertExactJson(['restoredCount' => 2]);

        $pastApproved->refresh();
        $pastPending->refresh();
        $this->assertFalse($pastApproved->archived);
        $this->assertNull($pastApproved->archived_at);
        $this->assertNull($pastApproved->archive_year);
        $this->assertFalse($pastPending->archived);

        // bulk-delete removes specified rows and their private files
        $keepBooking = $this->createBookingRecord([
            'reference_id' => 'SIC-2026-899',
            'has_receipt' => true,
            'receipt_path' => 'receipts/keep-899.jpg',
        ]);
        Storage::disk('local')->put('receipts/keep-899.jpg', 'keep-img');

        $pastApproved->forceFill([
            'has_receipt' => true,
            'receipt_path' => 'receipts/bulk-804.jpg',
            'has_letter_of_intent' => true,
            'letter_of_intent_path' => 'letters_of_intent/bulk-804.pdf',
        ])->save();
        Storage::disk('local')->put('receipts/bulk-804.jpg', 'bulk-img');
        Storage::disk('local')->put('letters_of_intent/bulk-804.pdf', $this->makeValidPdfBytes());

        $this->postJson('/api/bookings/bulk-delete', [
            'ids' => [$pastApproved->id, $pastPending->id],
        ])->assertOk()
            ->assertExactJson(['deletedCount' => 2]);

        $this->assertDatabaseMissing('bookings', ['id' => $pastApproved->id]);
        $this->assertDatabaseMissing('bookings', ['id' => $pastPending->id]);
        Storage::disk('local')->assertMissing('receipts/bulk-804.jpg');
        Storage::disk('local')->assertMissing('letters_of_intent/bulk-804.pdf');

        // Unrelated booking and its file remain intact
        $this->assertDatabaseHas('bookings', ['id' => $keepBooking->id]);
        Storage::disk('local')->assertExists('receipts/keep-899.jpg');
    }

    public function test_purge_expired_denied_stamps_legacy_rows_and_deletes_rows_older_than_30_days(): void
    {
        Storage::fake('local');
        $now = Carbon::create(2026, 12, 12, 14, 0, 0, 'Asia/Manila');
        $this->travelTo($now);

        // 1. Legacy Rejected row missing denied_at -> stamped, NOT deleted
        $legacyDenied = $this->createBookingRecord([
            'reference_id' => 'SIC-2026-701',
            'status' => 'Rejected',
            'denied_at' => null,
        ]);

        // 2. Rejected row denied 29 days ago -> NOT deleted
        $recentDenied = $this->createBookingRecord([
            'reference_id' => 'SIC-2026-702',
            'status' => 'Rejected',
            'denied_at' => $now->copy()->subDays(29),
        ]);

        // 3. Rejected row denied 31 days ago with private files -> PURGED + files deleted
        $expiredDenied = $this->createBookingRecord([
            'reference_id' => 'SIC-2026-703',
            'user_type' => 'External',
            'status' => 'Rejected',
            'denied_at' => $now->copy()->subDays(31),
            'has_receipt' => true,
            'receipt_path' => 'receipts/expired-703.jpg',
            'has_letter_of_intent' => true,
            'letter_of_intent_path' => 'letters_of_intent/expired-703.pdf',
        ]);
        Storage::disk('local')->put('receipts/expired-703.jpg', 'old-receipt');
        Storage::disk('local')->put('letters_of_intent/expired-703.pdf', $this->makeValidPdfBytes());

        // 4. Approved row -> untouched
        $approved = $this->createBookingRecord([
            'reference_id' => 'SIC-2026-704',
            'status' => 'Approved',
            'denied_at' => null,
        ]);

        // Unauthenticated fails 401; active FIC staff is authorized (staff.active)
        $this->postJson('/api/bookings/purge-expired-denied')->assertStatus(401);

        $this->loginAsFic();
        $res = $this->postJson('/api/bookings/purge-expired-denied')->assertOk();

        $res->assertJsonPath('purgedCount', 1)
            ->assertJsonPath('purgedRefs', ['SIC-2026-703'])
            ->assertJsonPath('stampedCount', 1);

        $this->assertDatabaseMissing('bookings', ['id' => $expiredDenied->id]);
        Storage::disk('local')->assertMissing('receipts/expired-703.jpg');
        Storage::disk('local')->assertMissing('letters_of_intent/expired-703.pdf');

        $legacyDenied->refresh();
        $this->assertNotNull($legacyDenied->denied_at);
        $this->assertDatabaseHas('bookings', ['id' => $recentDenied->id]);
        $this->assertDatabaseHas('bookings', ['id' => $approved->id]);
    }

    public function test_json_backup_restore_handles_firestore_timestamps_pivots_duplicates_and_whitelist(): void
    {
        Setting::putValue('bookingId', [
            'prefix' => 'SIC',
            'year' => '2026',
            'nextSequence' => 42,
        ]);

        $this->loginAsAdmin();

        $payload = [
            'items' => [
                [
                    '_docId' => 'fs_abc123',
                    'referenceId' => 'SIC-2025-111',
                    'userType' => 'Internal',
                    'firstName' => 'ELENA',
                    'lastName' => 'REYES',
                    'middleInitial' => 'M',
                    'name' => 'REYES, ELENA M.',
                    'department' => 'School of Information Technology',
                    'contactNumber' => '09171112233',
                    'email' => 'elena.reyes@sic.edu.ph',
                    'facility' => 'Gymnasium',
                    'vehicle' => ['Toyota Grandia Van'],
                    'equipment' => [
                        ['item' => 'Projector', 'qty' => 2],
                    ],
                    'date' => '2025-11-20',
                    'startDate' => '2025-11-20',
                    'endDate' => '2025-11-20',
                    'startTime' => '09:00',
                    'endTime' => '11:00',
                    'numPersons' => 40,
                    'purpose' => 'Backup Restore Test Event',
                    'status' => 'Approved',
                    'createdAt' => ['seconds' => 1765000000, 'nanoseconds' => 0],
                    'maliciousField' => 'drop',
                    'requesterUserId' => 999,
                    'letterOfIntentPath' => '../../etc/passwd',
                    'receiptPath' => '../../secret.jpg',
                ],
                [
                    '_docId' => 'fs_def456',
                    'referenceId' => 'SIC-2025-112',
                    'userType' => 'External',
                    'firstName' => 'CARLOS',
                    'lastName' => 'MENDOZA',
                    'contactNumber' => '09174445566',
                    'email' => 'carlos@example.com',
                    'facility' => 'Removed Legacy Hall',
                    'equipment' => [
                        ['item' => 'Legacy Sound Rig', 'qty' => 3],
                    ],
                    'startDate' => '2025-10-05',
                    'endDate' => '2025-10-05',
                    'startTime' => '13:00',
                    'endTime' => '16:00',
                    'numPersons' => 15,
                    'purpose' => 'Legacy ISO Timestamp Booking',
                    'status' => 'Rejected',
                    'deniedAt' => ['_seconds' => 1760000000, '_nanoseconds' => 0],
                    '_createdAtIso' => '2025-10-01T08:30:00Z',
                ],
            ],
        ];

        $this->postJson('/api/bookings/restore-backup', $payload)
            ->assertOk()
            ->assertExactJson([
                'restoredCount' => 2,
                'skippedCount' => 0,
            ]);

        $van = Vehicle::where('name', 'Toyota Grandia Van')->firstOrFail();
        $projector = Equipment::where('name', 'Projector')->firstOrFail();

        $restored1 = Booking::with(['vehicles', 'equipments'])
            ->where('legacy_doc_id', 'fs_abc123')
            ->firstOrFail();

        $this->assertSame('SIC-2025-111', $restored1->reference_id);
        $this->assertSame('09171112233', $restored1->contact_number);
        $this->assertSame(1765000000, $restored1->created_at?->getTimestamp());
        $this->assertNull($restored1->requester_user_id);
        $this->assertNull($restored1->letter_of_intent_path);
        $this->assertNull($restored1->receipt_path);

        $this->assertCount(1, $restored1->vehicles);
        $this->assertSame($van->id, $restored1->vehicles->first()->vehicle_id);
        $this->assertSame('Toyota Grandia Van', $restored1->vehicles->first()->vehicle_name);

        $this->assertCount(1, $restored1->equipments);
        $this->assertSame($projector->id, $restored1->equipments->first()->equipment_id);
        $this->assertSame('Projector', $restored1->equipments->first()->item_name);
        $this->assertSame(2, $restored1->equipments->first()->quantity);

        $restored2 = Booking::with('equipments')
            ->where('legacy_doc_id', 'fs_def456')
            ->firstOrFail();
        $this->assertSame('09174445566', $restored2->contact_number);
        $this->assertNull($restored2->facility_id);
        $this->assertSame('Removed Legacy Hall', $restored2->facility_name);
        $this->assertSame(1760000000, $restored2->denied_at?->getTimestamp());
        $this->assertCount(1, $restored2->equipments);
        $this->assertNull($restored2->equipments->first()->equipment_id);
        $this->assertSame('Legacy Sound Rig', $restored2->equipments->first()->item_name);
        $this->assertSame(3, $restored2->equipments->first()->quantity);

        // Duplicate second import skips existing legacy_doc_id and reference_id
        $this->postJson('/api/bookings/restore-backup', [
            'items' => [
                $payload['items'][0],
                [
                    '_docId' => 'fs_brand_new_id',
                    'referenceId' => 'SIC-2025-112',
                    'userType' => 'External',
                    'firstName' => 'DUP',
                    'lastName' => 'REF',
                    'contactNumber' => '09170000000',
                    'email' => 'dup@example.com',
                    'startDate' => '2025-10-05',
                    'endDate' => '2025-10-05',
                    'startTime' => '13:00',
                    'endTime' => '16:00',
                    'purpose' => 'Duplicate Ref',
                ],
            ],
        ])->assertOk()
            ->assertExactJson([
                'restoredCount' => 0,
                'skippedCount' => 2,
            ]);

        // settings.bookingId.nextSequence must remain completely untouched
        $this->assertSame(42, Setting::getValue('bookingId')['nextSequence']);

        // Impossible calendar dates safely fall back to valid dates instead of passing through raw
        $this->postJson('/api/bookings/restore-backup', [
            'items' => [
                [
                    '_docId' => 'fs_bad_date',
                    'referenceId' => 'SIC-2025-113',
                    'userType' => 'Internal',
                    'firstName' => 'ANA',
                    'lastName' => 'CRUZ',
                    'contactNumber' => '09175556677',
                    'email' => 'ana@sic.edu.ph',
                    'startDate' => '2025-02-31',
                    'endDate' => '2025-99-99',
                    'startTime' => '09:00',
                    'endTime' => '11:00',
                    'purpose' => 'Invalid Calendar Date Fallback',
                    '_createdAtIso' => '2025-02-15T10:00:00Z',
                ],
            ],
        ])->assertOk()
            ->assertExactJson([
                'restoredCount' => 1,
                'skippedCount' => 0,
            ]);

        $restoredBadDate = Booking::where('legacy_doc_id', 'fs_bad_date')->firstOrFail();
        $this->assertSame('2025-02-15', $restoredBadDate->start_date?->format('Y-m-d'));
        $this->assertSame('2025-02-15', $restoredBadDate->end_date?->format('Y-m-d'));
        $this->assertSame('09175556677', $restoredBadDate->contact_number);
    }

    public function test_native_mysql_json_backup_restores_without_id_collision_and_deduplicates_reference_case_insensitively(): void
    {
        $existing1 = $this->createBookingRecord([
            'reference_id' => 'SIC-2026-601',
            'status' => 'Approved',
        ]);
        $existing2 = $this->createBookingRecord([
            'reference_id' => 'SIC-2026-602',
            'status' => 'Pending',
        ]);
        $this->assertSame(1, $existing1->id);
        $this->assertSame(2, $existing2->id);

        $this->loginAsAdmin();

        // Native BookingResource exposes legacyDocId = null and approvedPdfSig
        $list = $this->getJson('/api/bookings')->assertOk()->json('bookings');
        $this->assertNull($list[0]['legacyDocId']);
        $this->assertNotEmpty($list[0]['approvedPdfSig']);

        $payload = [
            'items' => [
                // 1. Native export without _docId -> restores cleanly alongside existing id=1,2
                [
                    'referenceId' => 'SIC-2025-701',
                    'userType' => 'Internal',
                    'firstName' => 'MARIO',
                    'lastName' => 'LOPEZ',
                    'contactNumber' => '09171110001',
                    'email' => 'mario@sic.edu.ph',
                    'facility' => 'Gymnasium',
                    'startDate' => '2025-11-10',
                    'endDate' => '2025-11-10',
                    'startTime' => '08:00',
                    'endTime' => '10:00',
                    'purpose' => 'Native Export Without _docId',
                    'status' => 'Approved',
                ],
                // 2. Legacy pre-fix native export carrying numeric _docId="1" -> ignored, no id=1 collision
                [
                    '_docId' => '1',
                    'referenceId' => 'SIC-2025-702',
                    'userType' => 'Internal',
                    'firstName' => 'LUISA',
                    'lastName' => 'RAMOS',
                    'contactNumber' => '09171110002',
                    'email' => 'luisa@sic.edu.ph',
                    'facility' => 'Chapel',
                    'startDate' => '2025-11-11',
                    'endDate' => '2025-11-11',
                    'startTime' => '10:00',
                    'endTime' => '12:00',
                    'purpose' => 'Legacy Numeric _docId Ignored',
                    'status' => 'Pending',
                ],
                // 3. Raw BookingResource item with numeric id="2" -> ignored, no collision
                [
                    'id' => '2',
                    'referenceId' => 'SIC-2025-703',
                    'userType' => 'External',
                    'firstName' => 'ROSA',
                    'lastName' => 'GOMEZ',
                    'contactNumber' => '09171110003',
                    'email' => 'rosa@example.com',
                    'facility' => 'Field/Oval',
                    'startDate' => '2025-11-12',
                    'endDate' => '2025-11-12',
                    'startTime' => '13:00',
                    'endTime' => '15:00',
                    'purpose' => 'Numeric id Ignored',
                    'status' => 'Approved',
                ],
                // 4. Case-insensitive referenceId match against existing SIC-2026-601 -> skipped
                [
                    'referenceId' => 'sic-2026-601',
                    'userType' => 'Internal',
                    'firstName' => 'DUP',
                    'lastName' => 'CASE',
                    'contactNumber' => '09171110004',
                    'email' => 'dup@sic.edu.ph',
                    'facility' => 'Gymnasium',
                    'startDate' => '2026-12-20',
                    'endDate' => '2026-12-20',
                    'startTime' => '08:00',
                    'endTime' => '12:00',
                    'purpose' => 'Duplicate Ref Different Case',
                    'status' => 'Approved',
                ],
            ],
        ];

        $this->postJson('/api/bookings/restore-backup', $payload)
            ->assertOk()
            ->assertExactJson([
                'restoredCount' => 3,
                'skippedCount' => 1,
            ]);

        foreach (['SIC-2025-701', 'SIC-2025-702', 'SIC-2025-703'] as $ref) {
            $restored = Booking::where('reference_id', $ref)->firstOrFail();
            $this->assertNull($restored->legacy_doc_id);
        }

        // Re-importing the exact same native backup skips all 4 by case-insensitive referenceId
        $this->postJson('/api/bookings/restore-backup', $payload)
            ->assertOk()
            ->assertExactJson([
                'restoredCount' => 0,
                'skippedCount' => 4,
            ]);
    }

    public function test_rate_limiter_enforces_email_and_ip_limits_across_aliases_and_mints_tokens(): void
    {
        $this->travelTo(Carbon::create(2026, 12, 12, 9, 0, 0, 'Asia/Manila'));

        // Unauthenticated guests and staff-only callers receive 401
        $this->postJson('/api/rate-limit', ['email' => 'victim@sic.edu.ph'])->assertStatus(401);
        $this->postJson('/api/rate-limit.php', ['email' => 'victim@sic.edu.ph'])->assertStatus(401);

        $this->loginAsFic();
        $this->postJson('/api/rate-limit', ['email' => 'victim@sic.edu.ph'])->assertStatus(401);
        $this->postJson('/api/auth/logout')->assertOk();

        // Authenticated requester: 3 requests succeed and bind strictly to authenticated requester email
        $internal = $this->loginAsInternalRequester();
        for ($i = 1; $i <= 3; $i++) {
            $endpoint = $i % 2 === 1 ? '/api/rate-limit' : '/api/rate-limit.php';
            // Even when body attempts to spoof another email, server keys strictly to $requester->email
            $res = $this->postJson($endpoint, ['email' => 'victim@sic.edu.ph'])->assertOk();
            $res->assertJsonPath('ok', true);
            $token = $res->json('emailToken');
            $this->assertIsString($token);
            $this->assertNotEmpty($token);

            $cached = Cache::get(\App\Http\Controllers\RateLimitController::tokenCacheKey($token));
            $this->assertSame('requester.internal@sic.edu.ph', $cached['email'] ?? null);
            $this->assertSame((int) $internal->id, $cached['requester_id'] ?? null);
        }

        // 4th request for same requester within 5 minutes is blocked with reason: 'email'
        $blockedEmail = $this->postJson('/api/rate-limit', ['email' => 'requester.internal@sic.edu.ph'])
            ->assertStatus(429)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('blocked', true)
            ->assertJsonPath('reason', 'email');
        $this->assertGreaterThan(0, $blockedEmail->json('retryAfterSeconds'));

        // Different requester from same IP gets 2 slots (bringing IP hits to 5), then 6th hits IP cap
        $this->postJson('/api/requester/logout')->assertOk();
        $this->loginAsExternalRequester();

        $this->postJson('/api/rate-limit')->assertOk();
        $this->postJson('/api/rate-limit.php')->assertOk();

        $this->postJson('/api/rate-limit')
            ->assertStatus(429)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('blocked', true)
            ->assertJsonPath('reason', 'ip');

        // After 5+ minutes, limits reset
        $this->travel(301)->seconds();
        $this->postJson('/api/rate-limit')
            ->assertOk()
            ->assertJsonPath('ok', true);
    }

    public function test_send_email_enforces_guard_isolation_single_use_tokens_pdf_attachments_and_replay_suppression(): void
    {
        Mail::fake();
        $this->travelTo(Carbon::create(2026, 12, 12, 10, 0, 0, 'Asia/Manila'));

        $basePayload = [
            'to_email' => 'requester.internal@sic.edu.ph',
            'to_name' => 'Juan Dela Cruz',
            'facility' => 'Gymnasium',
            'vehicle' => '—',
            'destination' => '—',
            'driver_name' => '—',
            'driver_phone' => '—',
            'date' => '2026-12-20',
            'start_time' => '8:00 AM',
            'end_time' => '12:00 PM',
            'purpose' => 'IT General Assembly',
            'status' => 'Booking Submitted',
            'reference_id' => 'SIC-2026-001',
            'message' => 'Your reservation request has been submitted.',
            'contact_email' => 'rgantalao@sic.edu.ph',
        ];

        // 1. Unauthenticated guest gets 403 (even with a token string and before decoding PDF)
        $this->postJson('/api/send-email', $basePayload)->assertStatus(403);
        $this->postJson('/api/send-email.php', array_merge($basePayload, [
            'email_token' => 'bogus-token',
            'pdf_base64' => 'NOT_A_PDF',
        ]))->assertStatus(403);
        Mail::assertNothingSent();

        // 2. Logged-in requester WITHOUT email_token -> 403
        $internal = $this->loginAsInternalRequester();
        $this->postJson('/api/send-email', $basePayload)->assertStatus(403);
        Mail::assertNothingSent();

        // 3. Token minted for External requester cannot be used by Internal requester (and is consumed)
        $this->postJson('/api/requester/logout')->assertOk();
        $this->loginAsExternalRequester();
        $externalToken = $this->postJson('/api/rate-limit')
            ->assertOk()
            ->json('emailToken');

        $this->postJson('/api/requester/logout')->assertOk();
        $this->loginAsInternalRequester();

        $this->postJson('/api/send-email', array_merge($basePayload, [
            'email_token' => $externalToken,
        ]))->assertStatus(403);
        Mail::assertNothingSent();

        // 4. Token bound to Internal requester rejects mismatched to_email BEFORE decoding pdf_base64 (403, not 422)
        $mismatchEmailToken = $this->postJson('/api/rate-limit')
            ->assertOk()
            ->json('emailToken');

        $this->postJson('/api/send-email', array_merge($basePayload, [
            'to_email' => 'victim@example.com',
            'email_token' => $mismatchEmailToken,
            'pdf_base64' => 'data:application/pdf;base64,' . base64_encode('NOT_A_PDF'),
        ]))->assertStatus(403);
        Mail::assertNothingSent();

        // 5. Valid email_token works ONCE for matching requester email, then replay fails 403
        $validToken = $this->postJson('/api/rate-limit')
            ->assertOk()
            ->json('emailToken');

        $this->postJson('/api/send-email.php', array_merge($basePayload, [
            'email_token' => $validToken,
        ]))->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('provider', 'laravel-mail');

        Mail::assertSent(ReservationNotificationMail::class, 1);

        // Replaying the same single-use email_token fails 403
        $this->postJson('/api/send-email', array_merge($basePayload, [
            'email_token' => $validToken,
        ]))->assertStatus(403);
        Mail::assertSentCount(1);

        // 6. Expired email_token (> 10 minutes) fails 403
        $expiringToken = $this->postJson('/api/rate-limit')
            ->assertOk()
            ->json('emailToken');
        $this->travel(11)->minutes();

        $this->postJson('/api/send-email', array_merge($basePayload, [
            'reference_id' => 'SIC-2026-002',
            'email_token' => $expiringToken,
        ]))->assertStatus(403);
        Mail::assertSentCount(1);

        // 7. Deactivated requester mid-session fails 403 and revokes stale requester session
        $freshTokenForRevoked = $this->postJson('/api/rate-limit')
            ->assertOk()
            ->json('emailToken');
        $internal->forceFill(['status' => 'Inactive'])->save();
        $this->postJson('/api/send-email', array_merge($basePayload, [
            'reference_id' => 'SIC-2026-002-REV',
            'email_token' => $freshTokenForRevoked,
        ]))->assertStatus(403);
        $this->assertGuest('requester');
        $internal->forceFill(['status' => 'Active'])->save();
        Mail::assertSentCount(1);

        // 8. Active staff on web guard sends WITHOUT email_token, attaches valid %PDF-,
        // strips header injection CR/LF, escapes HTML in Blade, and suppresses 60s identical replay
        $fic = $this->loginAsFic();

        // Reject invalid pdf_base64 magic bytes or oversized PDF (> 2.5 MB)
        $this->postJson('/api/send-email', array_merge($basePayload, [
            'status' => 'Approved',
            'reference_id' => 'SIC-2026-003',
            'pdf_base64' => 'data:application/pdf;base64,' . base64_encode('NOT_A_PDF'),
        ]))->assertStatus(422);

        $oversizedPdf = '%PDF-1.4' . str_repeat('A', 2_621_441);
        $this->postJson('/api/send-email', array_merge($basePayload, [
            'status' => 'Approved',
            'reference_id' => 'SIC-2026-003',
            'pdf_base64' => 'data:application/pdf;base64,' . base64_encode($oversizedPdf),
        ]))->assertStatus(422);

        // Header injection CR/LF in to_email is rejected cleanly (422)
        $this->postJson('/api/send-email', array_merge($basePayload, [
            'to_email' => "requester@sic.edu.ph\r\nBcc: evil@attacker.test",
            'status' => 'Approved',
            'reference_id' => 'SIC-2026-003',
        ]))->assertStatus(422);

        $validPdfBase64 = 'data:application/pdf;base64,' . base64_encode($this->makeValidPdfBytes('Official Form'));

        $staffPayload = [
            'to_email' => 'requester@sic.edu.ph',
            'to_name' => "Juan\r\nSubject: Hijacked",
            'facility' => "Gymnasium\r\nX-Evil: 1",
            'vehicle' => '—',
            'destination' => '—',
            'driver_name' => '—',
            'driver_phone' => '—',
            'date' => '2026-12-20',
            'start_time' => '8:00 AM',
            'end_time' => '12:00 PM',
            'purpose' => '<script>alert("xss")</script>',
            'status' => 'Approved',
            'reference_id' => "SIC-2026-003\nBcc: evil@attacker.test",
            'message' => 'Your reservation request has been APPROVED.',
            'contact_email' => 'rgantalao@sic.edu.ph',
            'pdf_download_url' => 'https://sicreservations.com/booking?form=3',
            'pdf_base64' => $validPdfBase64,
            'pdf_filename' => "SIC-Request-Form.pdf\r\nEvil: header",
        ];

        $this->postJson('/api/send-email', $staffPayload)
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('provider', 'laravel-mail');

        Mail::assertSentCount(2);
        Mail::assertSent(ReservationNotificationMail::class, function (ReservationNotificationMail $mail): bool {
            $envelope = $mail->envelope();
            $attachments = $mail->attachments();
            $html = $mail->render();

            return ! str_contains($envelope->subject, "\r")
                && ! str_contains($envelope->subject, "\n")
                && str_contains($envelope->subject, 'Approved')
                && str_contains($envelope->subject, 'Gymnasium')
                && count($attachments) === 1
                && str_contains($html, '&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;')
                && ! str_contains($html, '<script>alert');
        });

        // Identical replay within 60 seconds is suppressed (does NOT send a 3rd email)
        $this->postJson('/api/send-email', $staffPayload)
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('provider', 'laravel-mail');
        Mail::assertSentCount(2);

        // After 61 seconds, identical notification can be sent again
        $this->travel(61)->seconds();
        $this->postJson('/api/send-email', $staffPayload)->assertOk();
        Mail::assertSentCount(3);

        // Deactivated staff user cannot send without email_token (even if requester is logged in)
        $this->loginAsInternalRequester();
        $fic->forceFill(['status' => 'Inactive'])->save();
        $this->postJson('/api/send-email', array_merge($basePayload, [
            'reference_id' => 'SIC-2026-004',
        ]))->assertStatus(403);
        Mail::assertSentCount(3);
    }

    public function test_admin_and_mail_endpoints_handle_malformed_inputs_vehicle_denial_templates_and_jspdf_data_uri(): void
    {
        Mail::fake();
        $this->loginAsAdmin();

        // Malformed / array inputs return 422 instead of 500
        $this->postJson('/api/bookings/archive-year', ['year' => ['2025']])->assertStatus(422);
        $this->postJson('/api/bookings/restore-archived', ['ids' => 'not-an-array'])->assertStatus(422);
        $this->postJson('/api/bookings/restore-archived', ['ids' => [true]])->assertStatus(422);
        $this->postJson('/api/bookings/bulk-delete', ['ids' => [['nested']]])->assertStatus(422);
        $this->postJson('/api/bookings/restore-backup', ['items' => 'bad'])->assertStatus(422);
        $this->postJson('/api/bookings/restore-backup', ['items' => ['not-an-object']])->assertStatus(422);

        $this->postJson('/api/send-email', [
            'to_email' => 'requester@sic.edu.ph',
            'reference_id' => ['array-ref'],
            'facility' => ['array-fac'],
        ])->assertStatus(422);

        $this->postJson('/api/send-email', [
            'to_email' => 'requester@sic.edu.ph',
            'reference_id' => 'SIC-2026-010',
            'pdf_download_url' => 'javascript:alert(1)',
        ])->assertStatus(422);

        // jsPDF data URI format + Vehicle Request + Rejected denial_reason renders safely
        $jspdfDataUri = 'data:application/pdf;filename=generated.pdf;base64,' . base64_encode($this->makeValidPdfBytes('Vehicle Denial'));

        $this->postJson('/api/send-email', [
            'to_email' => 'driver.requester@sic.edu.ph',
            'to_name' => 'Maria Santos',
            'facility' => 'Vehicle Request',
            'vehicle' => 'Toyota Grandia Van',
            'destination' => 'Cagayan de Oro',
            'driver_name' => 'Juan Dela Cruz',
            'driver_phone' => '09171234567',
            'date' => '2026-12-22',
            'start_time' => '8:00 AM',
            'end_time' => '5:00 PM',
            'purpose' => 'Official Academic Trip',
            'status' => 'Rejected',
            'reference_id' => 'SIC-2026-011',
            'message' => 'Your reservation request has been DENIED.',
            'denial_reason' => '<b>All vans scheduled for maintenance</b>',
            'pdf_base64' => $jspdfDataUri,
            'pdf_filename' => 'SIC-Vehicle-Denial.pdf',
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('attached', true);

        Mail::assertSent(ReservationNotificationMail::class, function (ReservationNotificationMail $mail): bool {
            $html = $mail->render();
            $subject = $mail->envelope()->subject;

            return str_contains($subject, 'Reservation Update (Denied): Vehicle Request (Toyota Grandia Van) [SIC-2026-011]')
                && str_contains($html, 'Vehicle Request')
                && str_contains($html, 'Toyota Grandia Van')
                && str_contains($html, 'Cagayan de Oro')
                && str_contains($html, 'Juan Dela Cruz (09171234567)')
                && str_contains($html, '&lt;b&gt;All vans scheduled for maintenance&lt;/b&gt;')
                && count($mail->attachments()) === 1;
        });
    }
}
