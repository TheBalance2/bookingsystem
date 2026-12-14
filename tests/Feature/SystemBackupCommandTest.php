<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Setting;
use App\Services\SystemBackupService;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

class SystemBackupCommandTest extends TestCase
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

    public function test_sic_backup_if_due_creates_auto_backup_logs_activity_and_skips_second_run_same_day(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 14, 10, 30, 0, 'Asia/Manila'));

        /** @var SystemBackupService $service */
        $service = app(SystemBackupService::class);

        $this->artisan('sic:backup', ['--if-due' => true])
            ->assertExitCode(0);

        $backups = $service->listBackups();
        $this->assertCount(1, $backups);
        $this->assertSame('auto', $backups[0]['trigger']);
        $this->assertSame('system-scheduler', $backups[0]['createdBy']);

        $settings = $service->getSettings();
        $this->assertSame('ok', $settings['lastAutoStatus']);
        $this->assertNull($settings['lastAutoError']);
        $this->assertNotNull($settings['lastAutoRunAt']);
        $this->assertSame('auto', $settings['lastBackupTrigger']);
        $this->assertSame($backups[0]['filename'], $settings['lastBackupFile']);

        $log = ActivityLog::where('action', 'SYSTEM_BACKUP_AUTO')->first();
        $this->assertNotNull($log);
        $this->assertNull($log->actor_user_id);
        $this->assertSame('system', $log->actor_uid);
        $this->assertSame('system-scheduler', $log->actor_email);
        $this->assertSame('Automatic Backup Scheduler', $log->actor_name);
        $this->assertSame('system', $log->actor_role);
        $this->assertSame('Data', $log->category);
        $this->assertSame($backups[0]['filename'], $log->target_id);
        $this->assertSame($backups[0]['filename'], $log->target_label);
        $this->assertSame('2026-12', $log->month_key);
        $this->assertSame('auto', $log->details['trigger'] ?? null);
        $this->assertSame($backups[0]['totalRecords'], $log->details['totalRecords'] ?? null);
        $this->assertSame($backups[0]['files'], $log->details['files'] ?? null);
        $this->assertSame($backups[0]['sizeBytes'], $log->details['sizeBytes'] ?? null);
        $this->assertSame(0, $log->details['prunedCount'] ?? null);

        $this->artisan('sic:backup', ['--if-due' => true])
            ->assertExitCode(0);

        $this->assertCount(1, $service->listBackups());
        $this->assertSame(1, ActivityLog::where('action', 'SYSTEM_BACKUP_AUTO')->count());
    }

    public function test_auto_backup_cooldown_after_failure_and_manual_run_does_not_suppress_schedule(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 14, 10, 0, 0, 'Asia/Manila'));

        /** @var SystemBackupService $service */
        $service = app(SystemBackupService::class);
        $service->updateSettings([
            'enabled' => true,
            'frequency' => 'daily',
            'runHour' => 2,
        ]);

        $this->artisan('sic:backup', ['--trigger' => 'manual'])
            ->assertExitCode(0);

        $afterManual = $service->getSettings();
        $this->assertNull($afterManual['lastAutoRunAt']);
        $this->assertSame('manual', $afterManual['lastBackupTrigger']);
        $this->assertTrue($service->isAutoBackupDue()['due']);

        Setting::putValue('backup', array_merge($afterManual, [
            'lastAutoAttemptAt' => now('Asia/Manila')->subMinutes(15)->toIso8601String(),
            'lastAutoStatus' => 'failed',
            'lastAutoError' => 'Disk full',
        ]));

        $cooldownResult = $service->runIfDue();
        $this->assertFalse($cooldownResult['ran']);
        $this->assertSame('cooldown', $cooldownResult['reason']);
        $this->assertNull($cooldownResult['backup']);
        $this->assertSame([], $cooldownResult['pruned']);
        $this->assertNull($cooldownResult['error']);

        $current = $service->getSettings();
        Setting::putValue('backup', array_merge($current, [
            'lastAutoAttemptAt' => now('Asia/Manila')->subMinutes(65)->toIso8601String(),
        ]));

        $retryResult = $service->runIfDue();
        $this->assertTrue($retryResult['ran']);
        $this->assertSame('completed', $retryResult['reason']);
        $this->assertNotNull($retryResult['backup']);
        $this->assertNull($retryResult['error']);

        $afterRetry = $service->getSettings();
        $this->assertSame('ok', $afterRetry['lastAutoStatus']);
        $this->assertNull($afterRetry['lastAutoError']);
        $this->assertNotNull($afterRetry['lastAutoRunAt']);
    }

    public function test_console_schedule_registers_hourly_sic_backup_command(): void
    {
        /** @var Schedule $schedule */
        $schedule = app(Schedule::class);
        $matching = collect($schedule->events())->first(function ($event): bool {
            return is_string($event->command) && str_contains($event->command, 'sic:backup --if-due');
        });

        $this->assertNotNull($matching, 'Expected sic:backup --if-due to be registered on the console schedule.');
        $this->assertSame('0 * * * *', $matching->expression);
        $this->assertTrue($matching->withoutOverlapping);
    }

    public function test_sic_backup_rejects_invalid_trigger_and_direct_auto_trigger_prunes_and_logs(): void
    {
        $this->artisan('sic:backup', ['--trigger' => 'bogus'])
            ->assertExitCode(1);

        /** @var SystemBackupService $service */
        $service = app(SystemBackupService::class);
        $service->updateSettings([
            'enabled' => true,
            'frequency' => 'daily',
            'runHour' => 2,
            'retentionCount' => 1,
        ]);

        Carbon::setTestNow(Carbon::create(2026, 12, 14, 8, 0, 0, 'Asia/Manila'));
        $first = $service->createBackup('auto', 'system-scheduler');

        Carbon::setTestNow(Carbon::create(2026, 12, 14, 9, 0, 0, 'Asia/Manila'));
        $this->artisan('sic:backup', ['--trigger' => 'auto', '--actor' => 'cron-runner'])
            ->assertExitCode(0);

        $backups = $service->listBackups();
        $this->assertCount(1, $backups);
        $this->assertNotSame($first['filename'], $backups[0]['filename']);

        $log = ActivityLog::where('action', 'SYSTEM_BACKUP_AUTO')->first();
        $this->assertNotNull($log);
        $this->assertSame('cron-runner', $log->actor_email);
        $this->assertSame(1, $log->details['prunedCount'] ?? null);
    }

    public function test_run_if_due_respects_lock_and_preserves_last_auto_run_at_on_failure(): void
    {
        /** @var SystemBackupService $service */
        $service = app(SystemBackupService::class);

        $lock = Cache::lock(SystemBackupService::LOCK_KEY, 60);
        $this->assertTrue($lock->get());

        try {
            $lockedResult = $service->runIfDue();
            $this->assertSame([
                'ran' => false,
                'reason' => 'locked',
                'backup' => null,
                'pruned' => [],
                'error' => null,
            ], $lockedResult);
        } finally {
            $lock->release();
        }

        Carbon::setTestNow(Carbon::create(2026, 12, 14, 2, 5, 0, 'Asia/Manila'));
        $previousAutoRunAt = Carbon::create(2026, 12, 13, 2, 0, 0, 'Asia/Manila')->toIso8601String();
        $previousBackupFile = 'SIC_System_Backup_auto_2026-12-13_020000.zip';

        Setting::putValue('backup', array_merge($service->getSettings(), [
            'enabled' => true,
            'frequency' => 'daily',
            'runHour' => 2,
            'lastAutoRunAt' => $previousAutoRunAt,
            'lastAutoStatus' => 'ok',
            'lastBackupAt' => $previousAutoRunAt,
            'lastBackupTrigger' => 'auto',
            'lastBackupFile' => $previousBackupFile,
        ]));

        $partial = Mockery::mock(SystemBackupService::class)->makePartial();
        $partial->shouldReceive('createBackup')
            ->once()
            ->with('auto', 'system-scheduler', null, false)
            ->andThrow(new \RuntimeException('Simulated storage write failure'));

        $failedResult = $partial->runIfDue('system-scheduler');

        $this->assertFalse($failedResult['ran']);
        $this->assertSame('failed', $failedResult['reason']);
        $this->assertNull($failedResult['backup']);
        $this->assertSame([], $failedResult['pruned']);
        $this->assertSame('Simulated storage write failure', $failedResult['error']);

        $afterFailure = $service->getSettings();
        $this->assertSame($previousAutoRunAt, $afterFailure['lastAutoRunAt']);
        $this->assertSame($previousAutoRunAt, $afterFailure['lastBackupAt']);
        $this->assertSame('auto', $afterFailure['lastBackupTrigger']);
        $this->assertSame($previousBackupFile, $afterFailure['lastBackupFile']);
        $this->assertSame('failed', $afterFailure['lastAutoStatus']);
        $this->assertSame('Simulated storage write failure', $afterFailure['lastAutoError']);
        $this->assertNotNull($afterFailure['lastAutoAttemptAt']);

        $commandMock = Mockery::mock(SystemBackupService::class);
        $commandMock->shouldReceive('runIfDue')
            ->once()
            ->with('system-scheduler')
            ->andReturn($failedResult);
        $this->app->instance(SystemBackupService::class, $commandMock);

        $this->artisan('sic:backup', ['--if-due' => true])
            ->assertExitCode(1);
    }
}
