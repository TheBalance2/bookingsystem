<?php

namespace Tests\Unit;

use App\Exceptions\InvalidBackupArchiveException;
use App\Exceptions\SystemRestoreFailedException;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\BookingEquipment;
use App\Models\BookingVehicle;
use App\Models\Classroom;
use App\Models\Department;
use App\Models\Driver;
use App\Models\Equipment;
use App\Models\Facility;
use App\Models\FacilityImage;
use App\Models\RequesterProfile;
use App\Models\Setting;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\SystemBackupService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class SystemBackupRestoreTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_restore_recovers_all_14_tables_and_uploaded_files_creates_pre_restore_and_preserves_backup_settings(): void
    {
        $admin = $this->createUser([
            'email' => 'admin@sic.edu.ph',
            'password' => Hash::make('Admin@1234'),
            'last_name' => 'ADMINISTRATOR',
            'first_name' => 'SYSTEM',
            'full_name' => 'ADMINISTRATOR, SYSTEM',
            'position' => 'System Administrator',
            'role' => 'admin',
            'status' => 'Active',
        ]);

        $requester = $this->createUser([
            'email' => 'requester@sic.edu.ph',
            'password' => Hash::make('Requester@1234'),
            'last_name' => 'DELA CRUZ',
            'first_name' => 'JUAN',
            'middle_initial' => 'M',
            'full_name' => 'DELA CRUZ, JUAN M',
            'contact_number' => '09170000003',
            'position' => 'Faculty',
            'role' => 'requester',
            'status' => 'Active',
            'created_by_user_id' => $admin->id,
        ]);

        $department = Department::create([
            'category' => 'College',
            'name' => 'College of Engineering',
            'head_name' => 'Dr. Santos',
            'status' => 'Active',
            'sort_order' => 0,
        ]);

        $requesterProfile = RequesterProfile::create([
            'user_id' => $requester->id,
            'requester_type' => 'Internal',
            'department_id' => $department->id,
            'department' => $department->name,
            'employee_id' => 'EMP-1001',
        ]);

        $facility = Facility::create([
            'name' => 'Gymnasium',
            'description' => 'Main indoor court',
            'capacity' => '500 seats',
            'status' => 'Active',
            'visibility' => 'both',
            'amenities' => ['Sound System', 'Bleachers'],
            'thumbnail_path' => 'facilities/orig.jpg',
            'sort_order' => 0,
        ]);

        $facilityImage = FacilityImage::create([
            'facility_id' => $facility->id,
            'image_path' => 'facilities/orig.jpg',
            'sort_order' => 0,
        ]);

        $classroom = Classroom::create([
            'name' => 'Room 101',
            'capacity' => '40 seats',
            'status' => 'Active',
            'sort_order' => 0,
        ]);

        $vehicle = Vehicle::create([
            'name' => 'Coaster Bus',
            'description' => '28-seater bus',
            'capacity' => '28 seats',
            'status' => 'Active',
            'sort_order' => 0,
        ]);

        $driver = Driver::create([
            'name' => 'Pedro Driver',
            'phone' => '09180001111',
            'status' => 'Active',
            'sort_order' => 0,
        ]);

        $equipment = Equipment::create([
            'name' => 'Wireless Microphone',
            'visibility' => 'both',
            'max_qty' => 4,
            'status' => 'Active',
            'sort_order' => 0,
        ]);

        $booking = Booking::create([
            'reference_id' => 'SIC-2026-0001',
            'user_type' => 'Internal',
            'facility_id' => $facility->id,
            'classroom_id' => $classroom->id,
            'department_id' => $department->id,
            'assigned_driver_id' => $driver->id,
            'requester_user_id' => $requester->id,
            'created_by_user_id' => $admin->id,
            'first_name' => 'JUAN',
            'last_name' => 'DELA CRUZ',
            'middle_initial' => 'M',
            'name' => 'DELA CRUZ, JUAN M',
            'department' => $department->name,
            'contact_number' => '09170000003',
            'email' => 'requester@sic.edu.ph',
            'facility_name' => $facility->name,
            'classroom_name' => $classroom->name,
            'assigned_driver_name' => $driver->name,
            'assigned_driver_phone' => $driver->phone,
            'start_date' => '2026-12-20',
            'end_date' => '2026-12-20',
            'start_time' => '08:00',
            'end_time' => '12:00',
            'num_persons' => 50,
            'purpose' => 'Department Assembly',
            'status' => 'Approved',
            'has_letter_of_intent' => true,
            'letter_of_intent_file_name' => 'orig.pdf',
            'letter_of_intent_path' => 'letters_of_intent/orig.pdf',
            'has_receipt' => true,
            'receipt_path' => 'receipts/orig.png',
        ]);

        $bookingVehicle = BookingVehicle::create([
            'booking_id' => $booking->id,
            'vehicle_id' => $vehicle->id,
            'vehicle_name' => $vehicle->name,
        ]);

        $bookingEquipment = BookingEquipment::create([
            'booking_id' => $booking->id,
            'equipment_id' => $equipment->id,
            'item_name' => $equipment->name,
            'quantity' => 2,
        ]);

        Setting::putValue('signatories', [
            'facilitiesInCharge' => 'Engr. Original',
            'comptroller' => 'CPA Original',
            'generalAdminCoordinator' => 'Coord Original',
            'vpAdminFinance' => 'VP Original',
            'ficContactEmail' => 'orig@sic.edu.ph',
        ], $admin->id);

        $initialLog = ActivityLog::create([
            'actor_user_id' => $admin->id,
            'actor_uid' => (string) $admin->id,
            'actor_email' => $admin->email,
            'actor_name' => $admin->full_name,
            'actor_role' => $admin->role,
            'action' => 'BOOKING_APPROVE',
            'category' => 'Booking',
            'target_id' => $booking->reference_id,
            'target_label' => $booking->purpose,
            'details' => ['status' => 'Approved'],
            'month_key' => '2026-12',
            'created_at' => Carbon::create(2026, 12, 14, 8, 0, 0, 'Asia/Manila'),
        ]);

        Storage::disk('public')->put('facilities/orig.jpg', 'orig-facility-bytes');
        Storage::disk('local')->put('receipts/orig.png', 'orig-receipt-bytes');
        Storage::disk('local')->put('letters_of_intent/orig.pdf', 'orig-loi-bytes');

        Carbon::setTestNow(Carbon::create(2026, 12, 14, 9, 0, 0, 'Asia/Manila'));
        $service = app(SystemBackupService::class);
        $backupMeta = $service->createBackup('manual', $admin->email, $admin->id);
        $zipPath = $service->resolveBackupPath($backupMeta['filename']);

        // Mutate live state heavily after backup
        $bookingEquipment->delete();
        $bookingVehicle->delete();
        $booking->delete();
        $requesterProfile->delete();
        $requester->delete();
        $facilityImage->delete();
        $facility->delete();
        $vehicle->delete();

        $rogueUser = $this->createUser([
            'email' => 'rogue@sic.edu.ph',
            'password' => Hash::make('Rogue@1234'),
            'last_name' => 'ROGUE',
            'first_name' => 'USER',
            'full_name' => 'ROGUE, USER',
            'position' => 'Intruder',
            'role' => 'facility_incharge',
            'status' => 'Active',
        ]);

        Storage::disk('public')->delete('facilities/orig.jpg');
        Storage::disk('local')->delete('receipts/orig.png');
        Storage::disk('public')->put('facilities/rogue.jpg', 'rogue-facility-bytes');

        Setting::putValue('signatories', [
            'facilitiesInCharge' => 'Mutated FIC',
            'comptroller' => 'Mutated CPA',
            'generalAdminCoordinator' => 'Mutated Coord',
            'vpAdminFinance' => 'Mutated VP',
            'ficContactEmail' => 'mutated@sic.edu.ph',
        ], $admin->id);

        $service->updateSettings([
            'retentionCount' => 21,
            'frequency' => 'weekly',
        ], $admin->id);

        Carbon::setTestNow(Carbon::create(2026, 12, 14, 10, 15, 0, 'Asia/Manila'));

        $preview = $service->inspectArchive($zipPath, false);
        $this->assertSame(SystemBackupService::FORMAT, $preview['manifest']['format'] ?? null);
        $this->assertSame(SystemBackupService::CORE_TABLES, array_keys($preview['tables']));
        $this->assertSame(15, $preview['totalRecords']);
        $this->assertSame(1, $preview['files']['publicCount']);
        $this->assertSame(2, $preview['files']['privateCount']);
        $this->assertSame(
            strlen('orig-facility-bytes') + strlen('orig-receipt-bytes') + strlen('orig-loi-bytes'),
            $preview['files']['totalBytes']
        );
        $this->assertGreaterThan(0, $preview['sizeBytes']);

        $result = $service->restoreFromArchive($zipPath, $admin, basename($zipPath), false);

        // Pre-restore snapshot created and captures mutated pre-restore state
        $this->assertMatchesRegularExpression(SystemBackupService::FILENAME_REGEX, $result['preRestoreFile']);
        $this->assertStringContainsString('_pre-restore_', $result['preRestoreFile']);
        $preRestorePath = $service->resolveBackupPath($result['preRestoreFile']);
        $preRestoreZip = new ZipArchive();
        $this->assertTrue($preRestoreZip->open($preRestorePath) === true);
        $preRestoreDb = json_decode((string) $preRestoreZip->getFromName('database.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(['admin@sic.edu.ph', 'rogue@sic.edu.ph'], collect($preRestoreDb['tables']['users'])->pluck('email')->sort()->values()->all());
        $this->assertCount(0, $preRestoreDb['tables']['bookings']);
        $this->assertCount(0, $preRestoreDb['tables']['facilities']);
        $this->assertIsString($preRestoreZip->getFromName('files/public/facilities/rogue.jpg'));
        $this->assertFalse($preRestoreZip->getFromName('files/public/facilities/orig.jpg'));
        $preRestoreZip->close();

        // All original 14-table records restored with exact IDs, FKs, hashed passwords, and signatories; rogue gone
        $this->assertNull(User::where('email', 'rogue@sic.edu.ph')->first());
        $restoredAdmin = User::find($admin->id);
        $restoredRequester = User::find($requester->id);
        $this->assertNotNull($restoredAdmin);
        $this->assertNotNull($restoredRequester);
        $this->assertTrue(Hash::check('Admin@1234', $restoredAdmin->password));
        $this->assertTrue(Hash::check('Requester@1234', $restoredRequester->password));

        $this->assertSame($department->id, RequesterProfile::find($requesterProfile->id)?->department_id);
        $restoredFacility = Facility::find($facility->id);
        $this->assertNotNull($restoredFacility);
        $this->assertSame(['Sound System', 'Bleachers'], $restoredFacility->amenities);
        $this->assertSame($facility->id, FacilityImage::find($facilityImage->id)?->facility_id);
        $this->assertNotNull(Classroom::find($classroom->id));
        $this->assertNotNull(Vehicle::find($vehicle->id));
        $this->assertNotNull(Driver::find($driver->id));
        $this->assertNotNull(Equipment::find($equipment->id));

        $restoredBooking = Booking::find($booking->id);
        $this->assertNotNull($restoredBooking);
        $this->assertSame('SIC-2026-0001', $restoredBooking->reference_id);
        $this->assertSame($requester->id, $restoredBooking->requester_user_id);
        $this->assertSame($vehicle->id, BookingVehicle::find($bookingVehicle->id)?->vehicle_id);
        $this->assertSame($equipment->id, BookingEquipment::find($bookingEquipment->id)?->equipment_id);
        $this->assertSame('Engr. Original', Setting::getValue('signatories')['facilitiesInCharge'] ?? null);

        // Uploaded files restored with original bytes; rogue file removed
        Storage::disk('public')->assertExists('facilities/orig.jpg');
        Storage::disk('public')->assertMissing('facilities/rogue.jpg');
        Storage::disk('local')->assertExists('receipts/orig.png');
        Storage::disk('local')->assertExists('letters_of_intent/orig.pdf');
        $this->assertSame('orig-facility-bytes', Storage::disk('public')->get('facilities/orig.jpg'));
        $this->assertSame('orig-receipt-bytes', Storage::disk('local')->get('receipts/orig.png'));
        $this->assertSame('orig-loi-bytes', Storage::disk('local')->get('letters_of_intent/orig.pdf'));

        // Live server settings.backup preserved across restore
        $liveBackupSettings = $service->getSettings();
        $this->assertSame(21, $liveBackupSettings['retentionCount']);
        $this->assertSame('weekly', $liveBackupSettings['frequency']);

        // Activity log includes both original log and newly appended SYSTEM_BACKUP_RESTORE
        $this->assertNotNull(ActivityLog::find($initialLog->id));
        $restoreLog = ActivityLog::where('action', 'SYSTEM_BACKUP_RESTORE')->first();
        $this->assertNotNull($restoreLog);
        $this->assertSame($admin->id, $restoreLog->actor_user_id);
        $this->assertSame($admin->email, $restoreLog->actor_email);

        // Admin preservation & restore flag cleanup & original archive still preserved in backups/
        $this->assertTrue($result['currentAdminPreserved']);
        $this->assertFalse(Cache::has(SystemBackupService::RESTORE_FLAG_KEY));
        $this->assertSame(['publicCount' => 1, 'privateCount' => 2], $result['restoredFiles']);
        $this->assertSame(15, $result['totalRecords']);
        Storage::disk('local')->assertExists(SystemBackupService::BACKUP_DIR . '/' . $backupMeta['filename']);
        Storage::disk('local')->assertExists(SystemBackupService::BACKUP_DIR . '/' . $result['preRestoreFile']);
    }

    public function test_inspect_and_restore_reject_path_traversal_disallowed_paths_and_bad_checksums(): void
    {
        $admin = $this->createUser([
            'email' => 'admin@sic.edu.ph',
            'password' => Hash::make('Admin@1234'),
            'role' => 'admin',
            'status' => 'Active',
        ]);
        $department = Department::create([
            'category' => 'College',
            'name' => 'College of Arts',
            'status' => 'Active',
            'sort_order' => 0,
        ]);

        $service = app(SystemBackupService::class);
        $baseTables = $this->snapshotLiveTables();

        // (a) Path traversal entry
        $traversalZip = $this->buildArchiveFile(
            'traversal.zip',
            $baseTables,
            ['files/public/facilities/../../evil.php' => '<?php phpinfo();']
        );

        // (b) Disallowed path under files/private/backups/
        $disallowedZip = $this->buildArchiveFile(
            'disallowed.zip',
            $baseTables,
            ['files/private/backups/sneaky.zip' => 'sneaky-bytes']
        );

        // (c) Tampered database.json after manifest checksum calculation
        $tamperedZip = $this->buildArchiveFile(
            'tampered.zip',
            $baseTables,
            ['files/public/facilities/ok.jpg' => 'good-bytes'],
            static function (ZipArchive $zip, array $manifest, string $databaseJson): void {
                $zip->addFromString('manifest.json', json_encode($manifest, JSON_THROW_ON_ERROR));
                // Flip 1 byte in database.json without updating manifest checksum
                $tamperedDb = substr($databaseJson, 0, -1) . ' ';
                $zip->addFromString('database.json', $tamperedDb);
                $zip->addFromString('files/public/facilities/ok.jpg', 'good-bytes');
            }
        );

        foreach ([$traversalZip, $disallowedZip, $tamperedZip] as $badZipPath) {
            try {
                $service->inspectArchive($badZipPath, true);
                $this->fail("Expected InvalidBackupArchiveException for inspectArchive({$badZipPath})");
            } catch (InvalidBackupArchiveException) {
                // Expected
            }

            try {
                $service->restoreFromArchive($badZipPath, $admin, basename($badZipPath), true);
                $this->fail("Expected InvalidBackupArchiveException for restoreFromArchive({$badZipPath})");
            } catch (InvalidBackupArchiveException) {
                // Expected
            }
        }

        // Live database untouched and zero pre-restore snapshots created
        $this->assertSame(1, User::count());
        $this->assertSame($department->id, Department::first()?->id);
        $this->assertSame([], $service->listBackups());
        $this->assertFalse(Cache::has(SystemBackupService::RESTORE_FLAG_KEY));
    }

    public function test_restore_rejects_archive_without_active_admin_or_missing_tables(): void
    {
        $service = app(SystemBackupService::class);
        $baseTables = $this->emptyCoreTables();

        // (a) Inactive admin + active requester only (zero active admins)
        $noActiveAdminTables = $baseTables;
        $noActiveAdminTables['users'] = [
            [
                'id' => 1,
                'email' => 'inactive-admin@sic.edu.ph',
                'password' => Hash::make('Admin@1234'),
                'last_name' => 'ADMIN',
                'first_name' => 'INACTIVE',
                'middle_initial' => 'N/A',
                'full_name' => 'ADMIN, INACTIVE',
                'contact_number' => '09170000001',
                'position' => 'Admin',
                'role' => 'admin',
                'status' => 'Inactive',
            ],
            [
                'id' => 2,
                'email' => 'requester@sic.edu.ph',
                'password' => Hash::make('Req@1234'),
                'last_name' => 'REQ',
                'first_name' => 'ACTIVE',
                'middle_initial' => 'N/A',
                'full_name' => 'REQ, ACTIVE',
                'contact_number' => '09170000002',
                'position' => 'Faculty',
                'role' => 'requester',
                'status' => 'Active',
            ],
        ];
        $noActiveAdminZip = $this->buildArchiveFile('no-active-admin.zip', $noActiveAdminTables);

        // (b) Missing 'vehicles' table key
        $missingVehiclesTables = $baseTables;
        $missingVehiclesTables['users'] = [
            [
                'id' => 1,
                'email' => 'admin@sic.edu.ph',
                'password' => Hash::make('Admin@1234'),
                'last_name' => 'ADMIN',
                'first_name' => 'ACTIVE',
                'middle_initial' => 'N/A',
                'full_name' => 'ADMIN, ACTIVE',
                'contact_number' => '09170000001',
                'position' => 'Admin',
                'role' => 'admin',
                'status' => 'Active',
            ],
        ];
        unset($missingVehiclesTables['vehicles']);
        $missingTableZip = $this->buildArchiveFile('missing-vehicles.zip', $missingVehiclesTables);

        foreach ([$noActiveAdminZip, $missingTableZip] as $invalidZipPath) {
            try {
                $service->inspectArchive($invalidZipPath, true);
                $this->fail("Expected InvalidBackupArchiveException for {$invalidZipPath}");
            } catch (InvalidBackupArchiveException) {
                // Expected
            }
        }
    }

    public function test_restore_sets_current_admin_preserved_false_when_id_or_email_differs(): void
    {
        $adminA = $this->createUser([
            'email' => 'admin-a@sic.edu.ph',
            'password' => Hash::make('AdminA@1234'),
            'role' => 'admin',
            'status' => 'Active',
        ]);
        $this->assertSame(1, $adminA->id);

        $service = app(SystemBackupService::class);
        $backupMeta = $service->createBackup('manual', $adminA->email, $adminA->id);
        $zipPath = $service->resolveBackupPath($backupMeta['filename']);

        $adminB = $this->createUser([
            'email' => 'admin-b@sic.edu.ph',
            'password' => Hash::make('AdminB@1234'),
            'role' => 'admin',
            'status' => 'Active',
        ]);
        $this->assertSame(2, $adminB->id);

        // Update backup settings as Admin B so settings.backup.updated_by_user_id = 2 (absent from Admin A's backup)
        $service->updateSettings(['retentionCount' => 30], $adminB->id);

        // Also test database session pruning when session driver is database
        config(['session.driver' => 'database']);
        if (Schema::hasTable('sessions')) {
            DB::table('sessions')->insert([
                [
                    'id' => 'current-sess-id',
                    'user_id' => $adminB->id,
                    'ip_address' => '127.0.0.1',
                    'user_agent' => 'PHPUnit',
                    'payload' => 'a',
                    'last_activity' => time(),
                ],
                [
                    'id' => 'other-sess-id',
                    'user_id' => $adminA->id,
                    'ip_address' => '127.0.0.1',
                    'user_agent' => 'PHPUnit',
                    'payload' => 'b',
                    'last_activity' => time(),
                ],
            ]);
        }

        $result = $service->restoreFromArchive($zipPath, $adminB, $backupMeta['filename'], false, 'current-sess-id');

        $this->assertFalse($result['currentAdminPreserved']);
        $this->assertSame(30, $service->getSettings()['retentionCount']);

        // Updated_by_user_id on preserved settings.backup was nullified cleanly because user 2 wasn't restored
        $backupSettingRow = DB::table('settings')->where('key', 'backup')->first();
        $this->assertNotNull($backupSettingRow);
        $this->assertNull($backupSettingRow->updated_by_user_id);

        // Activity log actor_user_id is null because Admin B (id=2) does not exist in restored users
        $restoreLog = ActivityLog::where('action', 'SYSTEM_BACKUP_RESTORE')->first();
        $this->assertNotNull($restoreLog);
        $this->assertNull($restoreLog->actor_user_id);
        $this->assertSame('admin-b@sic.edu.ph', $restoreLog->actor_email);

        // Other DB sessions were pruned while current-sess-id remained for caller middleware/controller
        if (Schema::hasTable('sessions')) {
            $this->assertFalse(DB::table('sessions')->where('id', 'other-sess-id')->exists());
            $this->assertTrue(DB::table('sessions')->where('id', 'current-sess-id')->exists());
        }

        // Also verify same user ID with different email evaluates currentAdminPreserved === false
        $sameIdDifferentEmailActor = new User();
        $sameIdDifferentEmailActor->id = 1;
        $sameIdDifferentEmailActor->email = 'different-email@sic.edu.ph';
        $sameIdDifferentEmailActor->full_name = 'DIFFERENT, ADMIN';
        $sameIdDifferentEmailActor->role = 'admin';
        $sameIdDifferentEmailActor->status = 'Active';

        $resultEmailMismatch = $service->restoreFromArchive($zipPath, $sameIdDifferentEmailActor, $backupMeta['filename'], false);
        $this->assertFalse($resultEmailMismatch['currentAdminPreserved']);
    }

    public function test_inspect_rejects_dotfiles_backslashes_missing_checksum_entries_and_oversized_archives(): void
    {
        $service = app(SystemBackupService::class);
        $baseTables = $this->emptyCoreTables();
        $baseTables['users'] = [
            [
                'id' => 1,
                'email' => 'admin@sic.edu.ph',
                'password' => Hash::make('Admin@1234'),
                'last_name' => 'ADMIN',
                'first_name' => 'SYSTEM',
                'middle_initial' => 'N/A',
                'full_name' => 'ADMIN, SYSTEM',
                'contact_number' => '09170000001',
                'position' => 'Admin',
                'role' => 'admin',
                'status' => 'Active',
            ],
        ];

        // Dotfile inside allowlisted directory
        $dotfileZip = $this->buildArchiveFile(
            'dotfile.zip',
            $baseTables,
            ['files/public/facilities/.htaccess' => 'Options -Indexes']
        );

        // Backslash path separator
        $backslashZip = $this->buildArchiveFile(
            'backslash.zip',
            $baseTables,
            ['files\\public\\facilities\\photo.jpg' => 'bytes']
        );

        // Manifest checksum lists a file that does not exist in archive
        $missingFileZip = $this->buildArchiveFile(
            'missing-listed-file.zip',
            $baseTables,
            [],
            static function (ZipArchive $zip, array $manifest, string $databaseJson): void {
                $manifest['checksums']['files/public/facilities/ghost.jpg'] = hash('sha256', 'ghost');
                $zip->addFromString('manifest.json', json_encode($manifest, JSON_THROW_ON_ERROR));
                $zip->addFromString('database.json', $databaseJson);
            }
        );

        // Oversized uncompressed zip-bomb guard (> MAX_UPLOAD_UNCOMPRESSED_BYTES)
        $zeroPayloadPath = Storage::disk('local')->path('test-archives/zero-bomb.bin');
        $zeroHandle = fopen($zeroPayloadPath, 'wb');
        $this->assertIsResource($zeroHandle);
        $oneMbZeros = str_repeat("\0", 1048576);
        for ($mb = 0; $mb < 201; $mb++) {
            fwrite($zeroHandle, $oneMbZeros);
        }
        fclose($zeroHandle);

        $bombZipPath = $this->buildArchiveFile(
            'zip-bomb.zip',
            $baseTables,
            [],
            function (ZipArchive $zip, array $manifest, string $databaseJson) use ($zeroPayloadPath): void {
                $manifest['checksums']['files/public/facilities/bomb.jpg'] = hash_file('sha256', $zeroPayloadPath);
                $zip->addFromString('manifest.json', json_encode($manifest, JSON_THROW_ON_ERROR));
                $zip->addFromString('database.json', $databaseJson);
                $zip->addFile($zeroPayloadPath, 'files/public/facilities/bomb.jpg');
            }
        );

        foreach ([$dotfileZip, $backslashZip, $missingFileZip, $bombZipPath] as $badPath) {
            try {
                $service->inspectArchive($badPath, true);
                $this->fail("Expected InvalidBackupArchiveException for {$badPath}");
            } catch (InvalidBackupArchiveException) {
                // Expected
            }
        }
    }

    public function test_inspect_rejects_unix_symbolic_link_entries(): void
    {
        $service = app(SystemBackupService::class);
        $baseTables = $this->emptyCoreTables();
        $baseTables['users'] = [
            [
                'id' => 1,
                'email' => 'admin@sic.edu.ph',
                'password' => Hash::make('Admin@1234'),
                'last_name' => 'ADMIN',
                'first_name' => 'SYSTEM',
                'middle_initial' => 'N/A',
                'full_name' => 'ADMIN, SYSTEM',
                'contact_number' => '09170000001',
                'position' => 'Admin',
                'role' => 'admin',
                'status' => 'Active',
            ],
        ];

        $symlinkZipPath = $this->buildArchiveFile(
            'unix-symlink.zip',
            $baseTables,
            [],
            static function (ZipArchive $zip, array $manifest, string $databaseJson): void {
                $target = '/etc/passwd';
                $entryName = 'files/public/facilities/passwd.jpg';
                $manifest['checksums'][$entryName] = hash('sha256', $target);
                $zip->addFromString('manifest.json', json_encode($manifest, JSON_THROW_ON_ERROR));
                $zip->addFromString('database.json', $databaseJson);
                $zip->addFromString($entryName, $target);
                $zip->setExternalAttributesName($entryName, ZipArchive::OPSYS_UNIX, 0120777 << 16);
            }
        );

        $this->expectException(InvalidBackupArchiveException::class);
        $this->expectExceptionMessage('Symbolic links');
        $service->inspectArchive($symlinkZipPath, true);
    }

    public function test_inspect_and_restore_reject_newline_entries_case_colliding_duplicates_and_oversized_manifest(): void
    {
        $admin = $this->createUser([
            'email' => 'admin@sic.edu.ph',
            'password' => Hash::make('Admin@1234'),
            'role' => 'admin',
            'status' => 'Active',
        ]);

        $service = app(SystemBackupService::class);
        $baseTables = $this->snapshotLiveTables();

        // (a) Trailing newline and carriage return in archive entry names
        $newlineZip = $this->buildArchiveFile(
            'trailing-newline.zip',
            $baseTables,
            ["files/public/facilities/photo.jpg\n" => 'img-bytes']
        );
        $carriageReturnZip = $this->buildArchiveFile(
            'trailing-cr.zip',
            $baseTables,
            ["files/public/facilities/photo.jpg\r" => 'img-bytes']
        );

        // (b) Case-colliding duplicate entries
        $caseDuplicateZip = $this->buildArchiveFile(
            'case-duplicate.zip',
            $baseTables,
            [
                'files/public/facilities/Gym.jpg' => 'upper-bytes',
                'files/public/facilities/gym.jpg' => 'lower-bytes',
            ]
        );

        // (c) Oversized manifest.json (> MAX_MANIFEST_BYTES = 16 MB)
        $oversizedManifestZip = $this->buildArchiveFile(
            'oversized-manifest.zip',
            $baseTables,
            [],
            static function (ZipArchive $zip, array $manifest, string $databaseJson): void {
                $manifestJson = json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                $paddingLen = (SystemBackupService::MAX_MANIFEST_BYTES + 1024) - strlen($manifestJson);
                $zip->addFromString('manifest.json', $manifestJson . str_repeat(' ', max(1, $paddingLen)));
                $zip->addFromString('database.json', $databaseJson);
            }
        );

        foreach ([$newlineZip, $carriageReturnZip, $caseDuplicateZip, $oversizedManifestZip] as $badZipPath) {
            try {
                $service->inspectArchive($badZipPath, true);
                $this->fail("Expected InvalidBackupArchiveException for inspectArchive({$badZipPath})");
            } catch (InvalidBackupArchiveException) {
                // Expected
            }

            try {
                $service->restoreFromArchive($badZipPath, $admin, basename($badZipPath), true);
                $this->fail("Expected InvalidBackupArchiveException for restoreFromArchive({$badZipPath})");
            } catch (InvalidBackupArchiveException) {
                // Expected
            }
        }

        $this->assertSame([], $service->listBackups());
        $this->assertFalse(Cache::has(SystemBackupService::RESTORE_FLAG_KEY));
    }

    public function test_restore_rolls_back_database_and_live_files_when_file_swap_fails(): void
    {
        $admin = $this->createUser([
            'email' => 'admin@sic.edu.ph',
            'password' => Hash::make('Admin@1234'),
            'role' => 'admin',
            'status' => 'Active',
        ]);

        Department::create([
            'category' => 'College',
            'name' => 'Original Dept',
            'status' => 'Active',
            'sort_order' => 0,
        ]);

        Storage::disk('public')->put('facilities/orig.jpg', 'orig-facility-bytes');

        Carbon::setTestNow(Carbon::create(2026, 12, 14, 9, 0, 0, 'Asia/Manila'));
        $service = app(SystemBackupService::class);
        $backupMeta = $service->createBackup('manual', $admin->email, $admin->id);
        $zipPath = $service->resolveBackupPath($backupMeta['filename']);

        // Mutate live DB and live files after snapshot
        $mutatedDept = Department::create([
            'category' => 'College',
            'name' => 'Post Backup Mutated Dept',
            'status' => 'Active',
            'sort_order' => 1,
        ]);

        Storage::disk('public')->delete('facilities/orig.jpg');
        Storage::disk('public')->put('facilities/live.jpg', 'live-facility-bytes');

        // Create a directory at the restore target filename so @copy() fails during swapStagedFiles()
        Storage::disk('public')->makeDirectory('facilities/orig.jpg');

        Carbon::setTestNow(Carbon::create(2026, 12, 14, 10, 30, 0, 'Asia/Manila'));

        try {
            $caught = null;
            try {
                $service->restoreFromArchive($zipPath, $admin, basename($zipPath), false);
                $this->fail('Expected SystemRestoreFailedException when file swap fails.');
            } catch (SystemRestoreFailedException $e) {
                $caught = $e;
            }

            $this->assertNotNull($caught);
            $this->assertNotNull($caught->preRestoreFile);
            $this->assertMatchesRegularExpression(SystemBackupService::FILENAME_REGEX, $caught->preRestoreFile);
            $this->assertStringContainsString('_pre-restore_', $caught->preRestoreFile);
            Storage::disk('local')->assertExists(SystemBackupService::BACKUP_DIR . '/' . $caught->preRestoreFile);

            // DB transaction rolled back atomically: post-backup department is still present
            $this->assertNotNull(Department::find($mutatedDept->id));
            $this->assertSame('Post Backup Mutated Dept', Department::find($mutatedDept->id)?->name);

            // Live files rolled back cleanly: live.jpg remains intact with original content
            Storage::disk('public')->assertExists('facilities/live.jpg');
            $this->assertSame('live-facility-bytes', Storage::disk('public')->get('facilities/live.jpg'));

            // No bogus restore audit log was committed and restore lock/flag were released
            $this->assertSame(0, ActivityLog::where('action', 'SYSTEM_BACKUP_RESTORE')->count());
            $this->assertFalse(Cache::has(SystemBackupService::RESTORE_FLAG_KEY));
            $this->assertSame([], Storage::disk('local')->directories(SystemBackupService::BACKUP_DIR));
        } finally {
            Storage::disk('public')->deleteDirectory('facilities/orig.jpg');
        }
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createUser(array $overrides = []): User
    {
        return User::create(array_merge([
            'email' => 'user' . uniqid() . '@sic.edu.ph',
            'password' => Hash::make('Secret@1234'),
            'last_name' => 'USER',
            'first_name' => 'TEST',
            'middle_initial' => 'N/A',
            'full_name' => 'USER, TEST',
            'contact_number' => '09170000001',
            'position' => 'Staff',
            'role' => 'admin',
            'status' => 'Active',
            'email_verified_at' => now(),
        ], $overrides));
    }

    /**
     * @return array<string, list<array<string, mixed>>>
     */
    private function emptyCoreTables(): array
    {
        $tables = [];
        foreach (SystemBackupService::CORE_TABLES as $table) {
            $tables[$table] = [];
        }

        return $tables;
    }

    /**
     * @return array<string, list<array<string, mixed>>>
     */
    private function snapshotLiveTables(): array
    {
        $tables = [];
        foreach (SystemBackupService::CORE_TABLES as $table) {
            $orderColumn = $table === 'settings' ? 'key' : 'id';
            $tables[$table] = DB::table($table)
                ->orderBy($orderColumn)
                ->get()
                ->map(static fn (object $row): array => (array) $row)
                ->all();
        }

        return $tables;
    }

    /**
     * @param  array<string, list<array<string, mixed>>>  $tables
     * @param  array<string, string>  $files
     * @param  ?callable(ZipArchive, array<string, mixed>, string): void  $customWriter
     */
    private function buildArchiveFile(
        string $filename,
        array $tables,
        array $files = [],
        ?callable $customWriter = null
    ): string {
        $dir = Storage::disk('local')->path('test-archives');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $zipPath = $dir . '/' . $filename;
        $databaseJson = json_encode([
            'format' => SystemBackupService::FORMAT,
            'schemaVersion' => SystemBackupService::SCHEMA_VERSION,
            'tables' => $tables,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        $checksums = [
            'database.json' => hash('sha256', $databaseJson),
        ];
        foreach ($files as $entryName => $contents) {
            $checksums[$entryName] = hash('sha256', $contents);
        }

        $tableCounts = [];
        foreach ($tables as $name => $rows) {
            $tableCounts[$name] = count($rows);
        }

        $manifest = [
            'format' => SystemBackupService::FORMAT,
            'schemaVersion' => SystemBackupService::SCHEMA_VERSION,
            'appName' => 'SIC Digital Reservation System',
            'trigger' => 'manual',
            'createdAt' => Carbon::now('Asia/Manila')->toIso8601String(),
            'createdBy' => 'test@sic.edu.ph',
            'databaseDriver' => DB::connection()->getDriverName(),
            'tables' => $tableCounts,
            'files' => [
                'publicCount' => 0,
                'privateCount' => 0,
                'totalBytes' => 0,
            ],
            'checksums' => $checksums,
        ];

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);

        if ($customWriter !== null) {
            $customWriter($zip, $manifest, $databaseJson);
        } else {
            $zip->addFromString('manifest.json', json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
            $zip->addFromString('database.json', $databaseJson);
            foreach ($files as $entryName => $contents) {
                $zip->addFromString($entryName, $contents);
            }
        }

        $this->assertTrue($zip->close());

        return $zipPath;
    }
}
