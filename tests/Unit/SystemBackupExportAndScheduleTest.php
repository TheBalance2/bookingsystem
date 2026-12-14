<?php

namespace Tests\Unit;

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
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;
use ZipArchive;

class SystemBackupExportAndScheduleTest extends TestCase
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

    public function test_create_backup_exports_all_14_tables_and_uploaded_files_while_excluding_backups_dir(): void
    {
        $admin = User::create([
            'email' => 'admin@sic.edu.ph',
            'password' => Hash::make('Admin@1234'),
            'last_name' => 'ADMINISTRATOR',
            'first_name' => 'SYSTEM',
            'middle_initial' => 'N/A',
            'full_name' => 'ADMINISTRATOR, SYSTEM',
            'contact_number' => '09170000001',
            'position' => 'System Administrator',
            'role' => 'admin',
            'status' => 'Active',
            'email_verified_at' => now(),
        ]);

        $requester = User::create([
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
            'email_verified_at' => now(),
            'created_by_user_id' => $admin->id,
        ]);

        $department = Department::create([
            'category' => 'College',
            'name' => 'College of Engineering',
            'head_name' => 'Dr. Santos',
            'status' => 'Active',
            'sort_order' => 0,
        ]);

        RequesterProfile::create([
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
            'thumbnail_path' => 'facilities/gym.jpg',
            'sort_order' => 0,
        ]);

        FacilityImage::create([
            'facility_id' => $facility->id,
            'image_path' => 'facilities/gym.jpg',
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
            'letter_of_intent_file_name' => 'loi.pdf',
            'letter_of_intent_path' => 'letters_of_intent/loi.pdf',
            'has_receipt' => true,
            'receipt_path' => 'receipts/rcpt.png',
        ]);

        BookingVehicle::create([
            'booking_id' => $booking->id,
            'vehicle_id' => $vehicle->id,
            'vehicle_name' => $vehicle->name,
        ]);

        BookingEquipment::create([
            'booking_id' => $booking->id,
            'equipment_id' => $equipment->id,
            'item_name' => $equipment->name,
            'quantity' => 2,
        ]);

        Setting::putValue('bookingId', [
            'prefix' => 'SIC',
            'year' => '2026',
            'nextSequence' => 2,
        ], $admin->id);

        ActivityLog::create([
            'actor_user_id' => $admin->id,
            'actor_uid' => (string) $admin->id,
            'actor_email' => $admin->email,
            'actor_name' => $admin->full_name,
            'actor_role' => $admin->role,
            'action' => 'BOOKING_APPROVE',
            'category' => 'Bookings',
            'target_id' => $booking->reference_id,
            'target_label' => $booking->purpose,
            'details' => ['status' => 'Approved'],
            'month_key' => '2026-12',
            'created_at' => now('Asia/Manila'),
        ]);

        Storage::disk('public')->put('facilities/gym.jpg', 'gym-image-binary');
        Storage::disk('public')->put('facilities/.DS_Store', 'ignored-dotfile');
        Storage::disk('local')->put('receipts/rcpt.png', 'receipt-image-binary');
        Storage::disk('local')->put('letters_of_intent/loi.pdf', 'loi-pdf-binary');
        Storage::disk('local')->put('backups/SIC_System_Backup_manual_2026-12-01_020000.zip', 'existing-dummy-backup');

        Carbon::setTestNow(Carbon::create(2026, 12, 14, 9, 30, 15, 'Asia/Manila'));

        $service = app(SystemBackupService::class);
        $meta = $service->createBackup('manual', 'admin@sic.edu.ph', $admin->id);

        $this->assertMatchesRegularExpression(SystemBackupService::FILENAME_REGEX, $meta['filename']);
        $this->assertSame('manual', $meta['trigger']);
        $this->assertSame('admin@sic.edu.ph', $meta['createdBy']);
        $this->assertGreaterThan(0, $meta['sizeBytes']);
        $this->assertSame(15, $meta['totalRecords']);

        $relativeZipPath = SystemBackupService::BACKUP_DIR . '/' . $meta['filename'];
        Storage::disk('local')->assertExists($relativeZipPath);

        $zipPath = Storage::disk('local')->path($relativeZipPath);
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($zipPath) === true);

        $entryNames = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entryNames[] = $zip->getNameIndex($i);
        }

        $this->assertContains('manifest.json', $entryNames);
        $this->assertContains('database.json', $entryNames);
        $this->assertContains('files/public/facilities/gym.jpg', $entryNames);
        $this->assertContains('files/private/receipts/rcpt.png', $entryNames);
        $this->assertContains('files/private/letters_of_intent/loi.pdf', $entryNames);
        $this->assertNotContains('files/public/facilities/.DS_Store', $entryNames);

        foreach ($entryNames as $entryName) {
            $this->assertStringNotContainsString('backups/', $entryName);
        }

        $manifestJson = $zip->getFromName('manifest.json');
        $databaseJson = $zip->getFromName('database.json');
        $this->assertIsString($manifestJson);
        $this->assertIsString($databaseJson);

        $manifest = json_decode($manifestJson, true, 512, JSON_THROW_ON_ERROR);
        $database = json_decode($databaseJson, true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame(SystemBackupService::FORMAT, $manifest['format']);
        $this->assertSame(SystemBackupService::SCHEMA_VERSION, $manifest['schemaVersion']);
        $this->assertSame('manual', $manifest['trigger']);
        $this->assertSame('admin@sic.edu.ph', $manifest['createdBy']);
        $this->assertSame(1, $manifest['files']['publicCount']);
        $this->assertSame(2, $manifest['files']['privateCount']);

        $this->assertSame(hash('sha256', $databaseJson), $manifest['checksums']['database.json']);
        $this->assertSame(
            hash('sha256', 'gym-image-binary'),
            $manifest['checksums']['files/public/facilities/gym.jpg']
        );
        $this->assertSame(
            hash('sha256', 'receipt-image-binary'),
            $manifest['checksums']['files/private/receipts/rcpt.png']
        );
        $this->assertSame(
            hash('sha256', 'loi-pdf-binary'),
            $manifest['checksums']['files/private/letters_of_intent/loi.pdf']
        );

        $this->assertSame(SystemBackupService::FORMAT, $database['format']);
        $this->assertSame(SystemBackupService::SCHEMA_VERSION, $database['schemaVersion']);
        $this->assertSame(SystemBackupService::CORE_TABLES, array_keys($database['tables']));
        $this->assertCount(2, $database['tables']['users']);
        $this->assertTrue(Hash::check('Admin@1234', $database['tables']['users'][0]['password']));
        $this->assertCount(1, $database['tables']['bookings']);
        $this->assertCount(1, $database['tables']['booking_vehicles']);
        $this->assertCount(1, $database['tables']['booking_equipments']);
        $this->assertCount(1, $database['tables']['requester_profiles']);
        $this->assertCount(1, $database['tables']['activity_logs']);

        $zip->close();

        $settings = $service->getSettings();
        $this->assertSame($meta['filename'], $settings['lastBackupFile']);
        $this->assertSame('manual', $settings['lastBackupTrigger']);
        $this->assertNotNull($settings['lastBackupAt']);
        $this->assertNull($settings['lastAutoRunAt']);
        $this->assertNull($settings['lastAutoAttemptAt']);
        $this->assertNull($settings['lastAutoStatus']);
    }

    public function test_schedule_due_check_handles_daily_weekly_disabled_and_failure_cooldown(): void
    {
        $service = app(SystemBackupService::class);

        $morning = Carbon::create(2026, 12, 14, 8, 0, 0, 'Asia/Manila');
        $dueDefault = $service->isAutoBackupDue($morning);
        $this->assertTrue($dueDefault['due']);
        $this->assertSame('due', $dueDefault['reason']);
        $this->assertSame('2026-12-14T02:00:00+08:00', $dueDefault['slot']);

        Setting::putValue('backup', array_merge($service->getSettings(), [
            'lastAutoRunAt' => '2026-12-14T02:05:00+08:00',
        ]));

        $lateNight = Carbon::create(2026, 12, 14, 23, 0, 0, 'Asia/Manila');
        $notDueToday = $service->isAutoBackupDue($lateNight);
        $this->assertFalse($notDueToday['due']);
        $this->assertSame('not_due', $notDueToday['reason']);

        $nextDayTwoAm = Carbon::create(2026, 12, 15, 2, 0, 0, 'Asia/Manila');
        $dueNextDay = $service->isAutoBackupDue($nextDayTwoAm);
        $this->assertTrue($dueNextDay['due']);
        $this->assertSame('due', $dueNextDay['reason']);

        $service->updateSettings([
            'frequency' => 'weekly',
            'runHour' => 2,
        ]);
        Setting::putValue('backup', array_merge($service->getSettings(), [
            'lastAutoRunAt' => '2026-12-06T02:05:00+08:00',
        ]));

        $mondayTenAm = Carbon::create(2026, 12, 14, 10, 0, 0, 'Asia/Manila');
        $weeklyDue = $service->isAutoBackupDue($mondayTenAm);
        $this->assertTrue($weeklyDue['due']);
        $this->assertSame('2026-12-13T02:00:00+08:00', $weeklyDue['slot']);
        $this->assertSame('2026-12-20T02:00:00+08:00', $service->getNextScheduledAt($mondayTenAm));

        Setting::putValue('backup', array_merge($service->getSettings(), [
            'lastAutoRunAt' => '2026-12-13T02:05:00+08:00',
        ]));
        $weeklyNotDue = $service->isAutoBackupDue($mondayTenAm);
        $this->assertFalse($weeklyNotDue['due']);
        $this->assertSame('not_due', $weeklyNotDue['reason']);

        $service->updateSettings(['enabled' => false]);
        $disabled = $service->isAutoBackupDue($mondayTenAm);
        $this->assertFalse($disabled['due']);
        $this->assertSame('disabled', $disabled['reason']);
        $this->assertNull($disabled['slot']);
        $this->assertNull($service->getNextScheduledAt($mondayTenAm));

        $service->updateSettings(['enabled' => true, 'frequency' => 'daily', 'runHour' => 2]);
        Setting::putValue('backup', array_merge($service->getSettings(), [
            'lastAutoRunAt' => null,
            'lastAutoStatus' => 'failed',
            'lastAutoAttemptAt' => $mondayTenAm->copy()->subMinutes(30)->toIso8601String(),
            'lastAutoError' => 'Simulated failure',
        ]));

        $inCooldown = $service->isAutoBackupDue($mondayTenAm);
        $this->assertFalse($inCooldown['due']);
        $this->assertSame('cooldown', $inCooldown['reason']);

        Setting::putValue('backup', array_merge($service->getSettings(), [
            'lastAutoAttemptAt' => $mondayTenAm->copy()->subMinutes(61)->toIso8601String(),
        ]));
        $afterCooldown = $service->isAutoBackupDue($mondayTenAm);
        $this->assertTrue($afterCooldown['due']);
        $this->assertSame('due', $afterCooldown['reason']);
    }

    public function test_prune_auto_backups_deletes_oldest_auto_only_and_preserves_manual_and_pre_restore(): void
    {
        $service = app(SystemBackupService::class);
        $baseTime = Carbon::create(2026, 12, 10, 2, 0, 0, 'Asia/Manila');

        $autoNames = [];
        for ($i = 0; $i < 4; $i++) {
            Carbon::setTestNow($baseTime->copy()->addDays($i));
            $autoNames[] = $service->createBackup('auto')['filename'];
        }

        $manualNames = [];
        for ($i = 0; $i < 2; $i++) {
            Carbon::setTestNow($baseTime->copy()->addDays($i)->addHours(1));
            $manualNames[] = $service->createBackup('manual', 'admin@sic.edu.ph')['filename'];
        }

        $preRestoreNames = [];
        for ($i = 0; $i < 2; $i++) {
            Carbon::setTestNow($baseTime->copy()->addDays($i)->addHours(2));
            $preRestoreNames[] = $service->createBackup('pre-restore', 'admin@sic.edu.ph')['filename'];
        }

        $deleted = $service->pruneAutoBackups(2);

        $this->assertCount(2, $deleted);
        $this->assertContains($autoNames[0], $deleted);
        $this->assertContains($autoNames[1], $deleted);

        Storage::disk('local')->assertMissing(SystemBackupService::BACKUP_DIR . '/' . $autoNames[0]);
        Storage::disk('local')->assertMissing(SystemBackupService::BACKUP_DIR . '/' . $autoNames[1]);
        Storage::disk('local')->assertExists(SystemBackupService::BACKUP_DIR . '/' . $autoNames[2]);
        Storage::disk('local')->assertExists(SystemBackupService::BACKUP_DIR . '/' . $autoNames[3]);

        foreach (array_merge($manualNames, $preRestoreNames) as $preserved) {
            Storage::disk('local')->assertExists(SystemBackupService::BACKUP_DIR . '/' . $preserved);
        }

        $listed = $service->listBackups();
        $this->assertCount(6, $listed);
        $this->assertSame([
            $autoNames[3],
            $autoNames[2],
            $preRestoreNames[1],
            $manualNames[1],
            $preRestoreNames[0],
            $manualNames[0],
        ], array_column($listed, 'filename'));
    }

    public function test_settings_validation_same_second_collisions_unreadable_zip_listing_and_delete(): void
    {
        $service = app(SystemBackupService::class);

        $updated = $service->updateSettings([
            'enabled' => true,
            'frequency' => 'weekly',
            'runHour' => 4,
            'retentionCount' => 21,
        ]);
        $this->assertSame('weekly', $updated['frequency']);
        $this->assertSame(4, $updated['runHour']);
        $this->assertSame(21, $updated['retentionCount']);

        foreach ([
            ['frequency' => 'hourly'],
            ['runHour' => 24],
            ['runHour' => true],
            ['retentionCount' => 0],
            ['retentionCount' => 91],
        ] as $invalidInput) {
            try {
                $service->updateSettings($invalidInput);
                $this->fail('Expected ValidationException for invalid settings input.');
            } catch (ValidationException $e) {
                $this->assertNotEmpty($e->errors());
            }
        }

        Carbon::setTestNow(Carbon::create(2026, 12, 14, 15, 0, 0, 'Asia/Manila'));
        $first = $service->createBackup('auto');
        $second = $service->createBackup('auto');
        $this->assertNotSame($first['filename'], $second['filename']);
        $this->assertMatchesRegularExpression(SystemBackupService::FILENAME_REGEX, $second['filename']);
        $this->assertStringEndsWith('_01.zip', $second['filename']);

        $settings = $service->getSettings();
        $this->assertSame('ok', $settings['lastAutoStatus']);
        $this->assertNull($settings['lastAutoError']);
        $this->assertNotNull($settings['lastAutoRunAt']);
        $this->assertSame($second['filename'], $settings['lastBackupFile']);

        $lock = Cache::lock(SystemBackupService::LOCK_KEY, 60);
        $this->assertTrue($lock->get());
        try {
            $reentrant = $service->createBackup('pre-restore', 'admin@sic.edu.ph', null, false);
            $this->assertMatchesRegularExpression(SystemBackupService::FILENAME_REGEX, $reentrant['filename']);
            $this->assertSame('pre-restore', $reentrant['trigger']);

            try {
                $service->createBackup('manual', 'admin@sic.edu.ph', null, true);
                $this->fail('Expected RuntimeException when backup lock is already held.');
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('in progress', $e->getMessage());
            }
        } finally {
            $lock->release();
        }

        $corruptFilename = 'SIC_System_Backup_manual_2026-12-01_010000.zip';
        Storage::disk('local')->put(SystemBackupService::BACKUP_DIR . '/' . $corruptFilename, 'not-a-zip');

        $listed = $service->listBackups();
        $this->assertCount(4, $listed);
        $this->assertSame($second['filename'], $listed[0]['filename']);
        $this->assertSame($corruptFilename, $listed[3]['filename']);
        $this->assertSame('manual', $listed[3]['trigger']);

        $this->assertFalse($service->isValidFilename('../evil.zip'));
        $this->assertFalse($service->isValidFilename("SIC_System_Backup_auto_2026-12-14_020000.zip\n"));
        $this->assertTrue($service->isValidFilename($first['filename']));
        $this->assertFileExists($service->resolveBackupPath($first['filename']));

        $service->deleteBackup($first['filename']);
        Storage::disk('local')->assertMissing(SystemBackupService::BACKUP_DIR . '/' . $first['filename']);

        $limit = $service->effectiveUploadLimitBytes();
        $this->assertGreaterThan(0, $limit);
        $this->assertLessThanOrEqual(SystemBackupService::MAX_UPLOAD_BYTES, $limit);

        $this->expectException(\InvalidArgumentException::class);
        $service->resolveBackupPath('../evil.zip');
    }

    public function test_delete_backup_throws_for_missing_file_and_when_storage_delete_fails(): void
    {
        $service = app(SystemBackupService::class);

        try {
            $service->deleteBackup('SIC_System_Backup_manual_2026-12-14_000000.zip');
            $this->fail('Expected InvalidArgumentException for missing backup file.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('not found', $e->getMessage());
        }

        $filename = 'SIC_System_Backup_manual_2026-12-14_150000.zip';
        $relativePath = SystemBackupService::BACKUP_DIR . '/' . $filename;
        $mockDisk = \Mockery::mock(\Illuminate\Contracts\Filesystem\Filesystem::class);
        $mockDisk->shouldReceive('exists')->once()->with($relativePath)->andReturn(true);
        $mockDisk->shouldReceive('path')->once()->with($relativePath)->andReturn('/tmp/' . $filename);
        $mockDisk->shouldReceive('delete')->once()->with($relativePath)->andReturn(false);

        Storage::shouldReceive('disk')->with('local')->andReturn($mockDisk);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage("Failed to delete backup archive: {$filename}");
        $service->deleteBackup($filename);
    }
}
