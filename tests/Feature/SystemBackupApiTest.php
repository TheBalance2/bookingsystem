<?php

namespace Tests\Feature;

use App\Exceptions\SystemRestoreFailedException;
use App\Models\ActivityLog;
use App\Models\Department;
use App\Models\Setting;
use App\Models\User;
use App\Services\SystemBackupService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\TestCase;

class SystemBackupApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        Cache::forget(SystemBackupService::RESTORE_FLAG_KEY);
    }

    protected function tearDown(): void
    {
        Cache::forget(SystemBackupService::RESTORE_FLAG_KEY);
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function createStaffUser(string $email, string $password, string $role = 'admin'): User
    {
        RateLimiter::clear('auth-login:' . sha1(strtolower(trim($email)) . '|127.0.0.1'));

        return User::factory()->create([
            'email' => $email,
            'password' => Hash::make($password),
            'role' => $role,
            'status' => 'Active',
            'email_verified_at' => now(),
        ]);
    }

    private function loginStaff(string $email, string $password): void
    {
        $this->postJson('/api/auth/login', [
            'email' => $email,
            'password' => $password,
        ])->assertOk();
    }

    public function test_authorization_matrix_enforces_true_admin_on_management_routes_and_keeps_public_settings_closed(): void
    {
        $admin = $this->createStaffUser('admin@sic.edu.ph', 'Admin@1234', 'admin');
        $fic = $this->createStaffUser('fic@sic.edu.ph', 'Fic@1234', 'facility_incharge');
        $requester = User::factory()->create([
            'email' => 'requester@sic.edu.ph',
            'password' => Hash::make('Req@1234'),
            'role' => 'requester',
            'status' => 'Active',
            'email_verified_at' => now(),
        ]);
        RateLimiter::clear('requester-login:' . sha1(strtolower($requester->email) . '|127.0.0.1'));

        // Public settings endpoint must never expose backup settings
        $this->getJson('/api/settings/backup')->assertStatus(404);

        // Unauthenticated requests are rejected with 401
        $this->getJson('/api/system-backups')->assertStatus(401);
        $this->postJson('/api/system-backups/auto-check')->assertStatus(401);

        // Authenticated requester on requester guard cannot access staff or admin backup endpoints
        $this->postJson('/api/requester/login', [
            'email' => $requester->email,
            'password' => 'Req@1234',
        ])->assertOk();

        $this->getJson('/api/system-backups')->assertStatus(401);
        $this->postJson('/api/system-backups/auto-check')->assertStatus(401);
        $this->postJson('/api/requester/logout')->assertOk();

        // Facility-In-Charge on web guard gets minimal auto-check payload and 403 on all admin routes
        $this->loginStaff($fic->email, 'Fic@1234');

        $autoCheckRes = $this->postJson('/api/system-backups/auto-check');
        $autoCheckRes->assertOk();
        $payload = $autoCheckRes->json();
        $this->assertIsArray($payload);
        $this->assertSame(['ran', 'reason'], array_keys($payload));
        $this->assertIsBool($payload['ran']);
        $this->assertIsString($payload['reason']);
        $this->assertArrayNotHasKey('backup', $payload);
        $this->assertArrayNotHasKey('filename', $payload);
        $this->assertArrayNotHasKey('config', $payload);

        $sampleFilename = 'SIC_System_Backup_manual_2026-12-14_020000.zip';
        $this->getJson('/api/system-backups')->assertStatus(403);
        $this->putJson('/api/system-backups/settings', [
            'enabled' => false,
            'frequency' => 'daily',
            'runHour' => 2,
            'retentionCount' => 14,
        ])->assertStatus(403);
        $this->postJson('/api/system-backups/run')->assertStatus(403);
        $this->getJson("/api/system-backups/{$sampleFilename}/download")->assertStatus(403);
        $this->postJson('/api/system-backups/inspect', ['filename' => $sampleFilename])->assertStatus(403);
        $this->postJson('/api/system-backups/restore', [
            'filename' => $sampleFilename,
            'password' => 'Fic@1234',
            'confirmation' => 'RESTORE SYSTEM',
        ])->assertStatus(403);
        $this->deleteJson("/api/system-backups/{$sampleFilename}", [
            'password' => 'Fic@1234',
        ])->assertStatus(403);

        $this->assertNotNull($admin->id);
    }

    public function test_admin_can_configure_schedule_run_list_download_inspect_and_delete_backups(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 14, 9, 0, 0, 'Asia/Manila'));

        $admin = $this->createStaffUser('admin@sic.edu.ph', 'Admin@1234', 'admin');
        $this->loginStaff($admin->email, 'Admin@1234');

        // 1. Update schedule settings + verify audit log + validation
        $this->putJson('/api/system-backups/settings', [
            'enabled' => true,
            'frequency' => 'weekly',
            'runHour' => 3,
            'retentionCount' => 10,
        ])->assertOk()
            ->assertJsonPath('config.enabled', true)
            ->assertJsonPath('config.frequency', 'weekly')
            ->assertJsonPath('config.runHour', 3)
            ->assertJsonPath('config.retentionCount', 10)
            ->assertJsonPath('nextScheduledAt', fn ($value) => is_string($value) && $value !== '');

        $settingsLog = ActivityLog::where('action', 'SYSTEM_BACKUP_SETTINGS_UPDATE')->first();
        $this->assertNotNull($settingsLog);
        $this->assertSame('Data', $settingsLog->category);
        $this->assertSame($admin->id, $settingsLog->actor_user_id);

        $this->putJson('/api/system-backups/settings', [
            'runHour' => 25,
            'frequency' => 'hourly',
        ])->assertStatus(422);

        // 2. Lock contention on manual run returns 409
        $lock = Cache::lock(SystemBackupService::LOCK_KEY, 60);
        $this->assertTrue($lock->get());
        try {
            $this->postJson('/api/system-backups/run')->assertStatus(409);
        } finally {
            $lock->release();
        }

        // 3. Manual run creates archive and logs SYSTEM_BACKUP_CREATE
        $runRes = $this->postJson('/api/system-backups/run');
        $runRes->assertStatus(201)
            ->assertJsonPath('backup.trigger', 'manual')
            ->assertJsonPath('backup.createdBy', $admin->email);

        $filename = $runRes->json('backup.filename');
        $this->assertIsString($filename);
        $this->assertMatchesRegularExpression(SystemBackupService::FILENAME_REGEX, $filename);
        Storage::disk('local')->assertExists(SystemBackupService::BACKUP_DIR . '/' . $filename);

        $createLog = ActivityLog::where('action', 'SYSTEM_BACKUP_CREATE')->first();
        $this->assertNotNull($createLog);
        $this->assertSame('Data', $createLog->category);
        $this->assertSame($filename, $createLog->target_id);

        // 4. List backups & stats & serverLimits
        $listRes = $this->getJson('/api/system-backups');
        $listRes->assertOk()
            ->assertJsonPath('stats.totalCount', 1)
            ->assertJsonPath('stats.manualCount', 1)
            ->assertJsonPath('stats.autoCount', 0)
            ->assertJsonPath('stats.preRestoreCount', 0)
            ->assertJsonPath('backups.0.filename', $filename);

        $this->assertGreaterThan(0, (int) $listRes->json('stats.totalBytes'));
        $this->assertGreaterThan(0, (int) $listRes->json('serverLimits.maxUploadBytes'));

        // 5. Download valid zip & reject traversal / invalid filenames with 404
        $downloadRes = $this->get('/api/system-backups/' . $filename . '/download');
        $downloadRes->assertOk();
        $this->assertInstanceOf(BinaryFileResponse::class, $downloadRes->baseResponse);
        $this->assertStringContainsString('application/zip', (string) $downloadRes->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment', (string) $downloadRes->headers->get('Content-Disposition'));
        $this->assertStringContainsString($filename, (string) $downloadRes->headers->get('Content-Disposition'));
        $this->assertSame('nosniff', $downloadRes->headers->get('X-Content-Type-Options'));

        ob_start();
        $downloadRes->sendContent();
        $downloadedBytes = (string) ob_get_clean();
        $this->assertStringStartsWith('PK', $downloadedBytes);

        $downloadLog = ActivityLog::where('action', 'SYSTEM_BACKUP_DOWNLOAD')->first();
        $this->assertNotNull($downloadLog);
        $this->assertSame('Data', $downloadLog->category);
        $this->assertSame($filename, $downloadLog->target_id);

        $this->getJson('/api/system-backups/..%2F.env/download')->assertStatus(404);
        $this->getJson('/api/system-backups/not-valid.zip/download')->assertStatus(404);
        $this->getJson('/api/system-backups/SIC_System_Backup_manual_2026-12-14_000000.zip/download')->assertStatus(404);

        // 6. Inspect saved filename, uploaded valid .zip, missing inputs, and bogus non-zip upload
        $this->postJson('/api/system-backups/inspect', [])->assertStatus(422);
        $this->postJson('/api/system-backups/inspect', ['filename' => 'not-valid.zip'])->assertStatus(404);

        $this->postJson('/api/system-backups/inspect', ['filename' => $filename])
            ->assertOk()
            ->assertJsonPath('preview.filename', $filename)
            ->assertJsonStructure([
                'preview' => ['filename', 'manifest', 'tables', 'files', 'totalRecords', 'sizeBytes'],
            ]);

        $tempZipCopy = sys_get_temp_dir() . '/inspect_upload_' . bin2hex(random_bytes(4)) . '.zip';
        copy(Storage::disk('local')->path(SystemBackupService::BACKUP_DIR . '/' . $filename), $tempZipCopy);
        try {
            $uploadedZip = new UploadedFile($tempZipCopy, $filename, 'application/zip', null, true);
            $this->post('/api/system-backups/inspect', ['backup' => $uploadedZip], ['Accept' => 'application/json'])
                ->assertOk()
                ->assertJsonPath('preview.filename', $filename)
                ->assertJsonStructure([
                    'preview' => ['filename', 'manifest', 'tables', 'files', 'totalRecords', 'sizeBytes'],
                ]);
        } finally {
            @unlink($tempZipCopy);
        }

        $bogusTxt = UploadedFile::fake()->create('bogus.txt', 10, 'text/plain');
        $this->post('/api/system-backups/inspect', ['backup' => $bogusTxt], ['Accept' => 'application/json'])
            ->assertStatus(422);

        $bogusZip = UploadedFile::fake()->createWithContent('corrupt.zip', 'not-a-valid-zip');
        $this->post('/api/system-backups/inspect', ['backup' => $bogusZip], ['Accept' => 'application/json'])
            ->assertStatus(422);

        // 7. Delete requires valid password and logs SYSTEM_BACKUP_DELETE
        $this->deleteJson('/api/system-backups/' . $filename, ['password' => 'WrongPass'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['password']);
        Storage::disk('local')->assertExists(SystemBackupService::BACKUP_DIR . '/' . $filename);

        $this->deleteJson('/api/system-backups/not-valid.zip', ['password' => 'Admin@1234'])
            ->assertStatus(404);

        $this->deleteJson('/api/system-backups/' . $filename, ['password' => 'Admin@1234'])
            ->assertOk()
            ->assertExactJson([
                'deleted' => true,
                'filename' => $filename,
            ]);
        Storage::disk('local')->assertMissing(SystemBackupService::BACKUP_DIR . '/' . $filename);

        $deleteLog = ActivityLog::where('action', 'SYSTEM_BACKUP_DELETE')->first();
        $this->assertNotNull($deleteLog);
        $this->assertSame('Data', $deleteLog->category);
        $this->assertSame($filename, $deleteLog->target_id);
    }

    public function test_restore_gate_returns_503_during_active_restore_and_pre_restore_snapshot_is_preserved(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 14, 10, 0, 0, 'Asia/Manila'));

        $admin = $this->createStaffUser('admin@sic.edu.ph', 'Admin@1234', 'admin');
        $this->loginStaff($admin->email, 'Admin@1234');

        // Active restore cache flag blocks traffic with 503
        Cache::put(SystemBackupService::RESTORE_FLAG_KEY, true, 60);

        $this->postJson('/api/public/bookings', [])
            ->assertStatus(503)
            ->assertJsonPath('code', 'system-restore-in-progress');

        $this->getJson('/api/system-backups')
            ->assertStatus(503)
            ->assertJsonPath('code', 'system-restore-in-progress');

        $this->get('/admin')->assertStatus(503);

        Cache::forget(SystemBackupService::RESTORE_FLAG_KEY);
        $this->getJson('/api/system-backups')->assertOk();

        // Create clean backup, then mutate DB
        $runRes = $this->postJson('/api/system-backups/run')->assertStatus(201);
        $filename = $runRes->json('backup.filename');

        $mutatedDept = Department::create([
            'category' => 'College',
            'name' => 'Temporary Department To Be Rolled Back',
            'status' => 'Active',
            'sort_order' => 0,
        ]);

        // Wrong password and wrong confirmation phrase return 422 without restoring
        $this->postJson('/api/system-backups/restore', [
            'filename' => $filename,
            'password' => 'WrongPass1',
            'confirmation' => 'RESTORE SYSTEM',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['password']);

        $this->postJson('/api/system-backups/restore', [
            'filename' => $filename,
            'password' => 'Admin@1234',
            'confirmation' => 'RESTORE',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['confirmation']);

        // Lock contention during restore returns 409
        $lock = Cache::lock(SystemBackupService::LOCK_KEY, 60);
        $this->assertTrue($lock->get());
        try {
            $this->postJson('/api/system-backups/restore', [
                'filename' => $filename,
                'password' => 'Admin@1234',
                'confirmation' => 'RESTORE SYSTEM',
            ])->assertStatus(409);
        } finally {
            $lock->release();
        }

        // Bogus uploaded .zip returns 422 without creating any pre-restore snapshot
        $bogusRestoreZip = UploadedFile::fake()->createWithContent('bad-restore.zip', 'not-a-zip');
        $this->post('/api/system-backups/restore', [
            'backup' => $bogusRestoreZip,
            'password' => 'Admin@1234',
            'confirmation' => 'RESTORE SYSTEM',
        ], ['Accept' => 'application/json'])->assertStatus(422);

        $this->assertSame(
            [],
            array_values(array_filter(
                Storage::disk('local')->files(SystemBackupService::BACKUP_DIR),
                static fn (string $p): bool => str_contains($p, '_pre-restore_')
            ))
        );

        // Mutated department still exists before valid restore
        $this->assertNotNull(Department::find($mutatedDept->id));

        // Valid restore via saved filename succeeds, creates pre-restore snapshot, restores DB, and clears restore flag
        Carbon::setTestNow(Carbon::create(2026, 12, 14, 10, 5, 0, 'Asia/Manila'));
        $restoreRes = $this->postJson('/api/system-backups/restore', [
            'filename' => $filename,
            'password' => 'Admin@1234',
            'confirmation' => 'RESTORE SYSTEM',
        ]);

        $restoreRes->assertOk()
            ->assertJsonPath('currentAdminPreserved', true)
            ->assertJsonStructure([
                'preRestoreFile',
                'restoredTables',
                'restoredFiles' => ['publicCount', 'privateCount'],
                'totalRecords',
                'currentAdminPreserved',
            ]);

        $preRestoreFile = $restoreRes->json('preRestoreFile');
        $this->assertIsString($preRestoreFile);
        $this->assertStringContainsString('_pre-restore_', $preRestoreFile);
        Storage::disk('local')->assertExists(SystemBackupService::BACKUP_DIR . '/' . $preRestoreFile);

        $this->assertNull(Department::find($mutatedDept->id));
        $this->assertFalse(Cache::has(SystemBackupService::RESTORE_FLAG_KEY));

        // Valid restore via uploaded .zip also succeeds
        Carbon::setTestNow(Carbon::create(2026, 12, 14, 10, 10, 0, 'Asia/Manila'));
        $tempRestoreCopy = sys_get_temp_dir() . '/restore_upload_' . bin2hex(random_bytes(4)) . '.zip';
        copy(Storage::disk('local')->path(SystemBackupService::BACKUP_DIR . '/' . $filename), $tempRestoreCopy);
        try {
            $uploadedRestoreZip = new UploadedFile($tempRestoreCopy, $filename, 'application/zip', null, true);
            $this->post('/api/system-backups/restore', [
                'backup' => $uploadedRestoreZip,
                'password' => 'Admin@1234',
                'confirmation' => 'RESTORE SYSTEM',
            ], ['Accept' => 'application/json'])
                ->assertOk()
                ->assertJsonPath('currentAdminPreserved', true);
        } finally {
            @unlink($tempRestoreCopy);
        }
        $this->assertFalse(Cache::has(SystemBackupService::RESTORE_FLAG_KEY));
    }

    public function test_restore_invalidates_other_sessions_revokes_non_preserved_admin_and_keeps_backup_settings(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 14, 11, 0, 0, 'Asia/Manila'));

        $admin1 = $this->createStaffUser('admin1@sic.edu.ph', 'Admin1@1234', 'admin');

        /** @var SystemBackupService $service */
        $service = app(SystemBackupService::class);
        $backupMeta = $service->createBackup('manual', $admin1->email, $admin1->id);

        $admin2 = $this->createStaffUser('admin2@sic.edu.ph', 'Admin2@1234', 'admin');
        $service->updateSettings(['retentionCount' => 25], $admin2->id);

        // Use real database sessions across requests
        config(['session.driver' => 'database']);

        $this->loginStaff($admin2->email, 'Admin2@1234');
        $admin2SessionId = DB::table('sessions')->where('user_id', $admin2->id)->value('id');
        $this->assertIsString($admin2SessionId);
        $this->assertNotSame('', $admin2SessionId);

        // Insert a dummy active session for another user
        DB::table('sessions')->insert([
            'id' => 'dummy-other-user-session',
            'user_id' => $admin1->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
            'payload' => base64_encode(serialize([])),
            'last_activity' => time(),
        ]);

        Carbon::setTestNow(Carbon::create(2026, 12, 14, 11, 5, 0, 'Asia/Manila'));

        $restoreRes = $this->withCredentials()
            ->withCookie((string) config('session.cookie'), $admin2SessionId)
            ->postJson('/api/system-backups/restore', [
                'filename' => $backupMeta['filename'],
                'password' => 'Admin2@1234',
                'confirmation' => 'RESTORE SYSTEM',
            ]);

        $restoreRes->assertOk()
            ->assertJsonPath('currentAdminPreserved', false);

        // Other session row and Admin 2's revoked session row are gone
        $this->assertFalse(DB::table('sessions')->where('id', 'dummy-other-user-session')->exists());
        $this->assertFalse(DB::table('sessions')->where('id', $admin2SessionId)->exists());

        // Admin 2 is immediately unauthenticated on subsequent requests
        $this->app['auth']->forgetGuards();
        $this->assertGuest('web');

        $this->getJson('/api/auth/me')
            ->assertOk()
            ->assertExactJson(['user' => null]);

        $this->getJson('/api/system-backups')
            ->assertStatus(401);

        // Server's live settings.backup was preserved across restore
        $this->assertSame(25, $service->getSettings()['retentionCount']);
    }

    public function test_restore_returns_500_json_with_pre_restore_file_when_restore_fails_in_production_mode(): void
    {
        config(['app.debug' => false]);
        Carbon::setTestNow(Carbon::create(2026, 12, 14, 12, 0, 0, 'Asia/Manila'));

        $admin = $this->createStaffUser('admin@sic.edu.ph', 'Admin@1234', 'admin');
        $this->loginStaff($admin->email, 'Admin@1234');

        $runRes = $this->postJson('/api/system-backups/run')->assertStatus(201);
        $filename = (string) $runRes->json('backup.filename');
        $preRestoreFile = 'SIC_System_Backup_pre-restore_2026-12-14_120000.zip';

        $this->partialMock(SystemBackupService::class, static function ($mock) use ($preRestoreFile): void {
            $mock->shouldReceive('restoreFromArchive')
                ->once()
                ->andThrow(new SystemRestoreFailedException('Simulated swap failure', $preRestoreFile));
        });

        $this->postJson('/api/system-backups/restore', [
            'filename' => $filename,
            'password' => 'Admin@1234',
            'confirmation' => 'RESTORE SYSTEM',
        ])->assertStatus(500)
            ->assertExactJson([
                'message' => 'System restore failed. Your previous data was left intact and a safety backup was saved.',
                'preRestoreFile' => $preRestoreFile,
            ]);
    }

    public function test_delete_returns_500_and_skips_audit_log_when_storage_delete_fails(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 14, 12, 30, 0, 'Asia/Manila'));

        $admin = $this->createStaffUser('admin@sic.edu.ph', 'Admin@1234', 'admin');
        $this->loginStaff($admin->email, 'Admin@1234');

        $runRes = $this->postJson('/api/system-backups/run')->assertStatus(201);
        $filename = (string) $runRes->json('backup.filename');

        $this->partialMock(SystemBackupService::class, static function ($mock) use ($filename): void {
            $mock->shouldReceive('deleteBackup')
                ->once()
                ->with($filename)
                ->andThrow(new \RuntimeException("Failed to delete backup archive: {$filename}"));
        });

        $this->deleteJson('/api/system-backups/' . $filename, ['password' => 'Admin@1234'])
            ->assertStatus(500)
            ->assertJsonStructure(['message']);

        $this->assertSame(0, ActivityLog::where('action', 'SYSTEM_BACKUP_DELETE')->count());
        Storage::disk('local')->assertExists(SystemBackupService::BACKUP_DIR . '/' . $filename);
    }
}
