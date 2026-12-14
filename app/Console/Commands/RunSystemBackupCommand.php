<?php

namespace App\Console\Commands;

use App\Services\SystemBackupService;
use Illuminate\Console\Command;

class RunSystemBackupCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sic:backup
        {--if-due : Only run when the configured auto-backup schedule is due}
        {--trigger=auto : Backup trigger label (auto or manual)}
        {--actor=system-scheduler : Actor label stored in manifest and audit log}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create a full-system backup archive (optionally only when the auto-backup schedule is due).';

    /**
     * Execute the console command.
     */
    public function handle(SystemBackupService $service): int
    {
        $actor = trim((string) $this->option('actor'));
        if ($actor === '') {
            $actor = 'system-scheduler';
        }

        if ($this->option('if-due')) {
            $result = $service->runIfDue($actor);

            if ($result['reason'] === 'failed') {
                $this->error('Automatic backup failed: ' . ($result['error'] ?? 'Unknown error'));

                return self::FAILURE;
            }

            if ($result['ran'] && is_array($result['backup'])) {
                $this->info(sprintf(
                    'Automatic backup created: %s (%d records, %d pruned).',
                    $result['backup']['filename'],
                    $result['backup']['totalRecords'],
                    count($result['pruned'])
                ));
            } else {
                $this->info(sprintf('Automatic backup skipped (%s).', $result['reason']));
            }

            return self::SUCCESS;
        }

        $trigger = strtolower(trim((string) $this->option('trigger')));
        if (! in_array($trigger, ['auto', 'manual'], true)) {
            $this->error("Invalid --trigger value '{$trigger}'. Allowed values: auto, manual.");

            return self::FAILURE;
        }

        try {
            $backup = $service->createBackup($trigger, $actor);
            $prunedCount = 0;

            if ($trigger === 'auto') {
                $pruned = $service->pruneAutoBackups();
                $prunedCount = count($pruned);
                $service->logAutoBackupActivity($backup, $prunedCount, $actor);
            }

            $this->info(sprintf(
                'System backup created (%s): %s (%d records, %d pruned).',
                $trigger,
                $backup['filename'],
                $backup['totalRecords'],
                $prunedCount
            ));

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('System backup failed: ' . $e->getMessage());

            return self::FAILURE;
        }
    }
}
