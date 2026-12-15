<?php

namespace App\Console\Commands;

use App\Services\BackupTaskService;
use Illuminate\Console\Command;

class ExecuteBackupTaskCommand extends Command
{
    protected $signature = 'sipege:backup-execute {taskId : ID tugas cadangkan/pulihkan latar belakang}';

    protected $description = 'Eksekusi tugas pencadangan atau pemulihan data di latar belakang dengan pelacakan progres.';

    public function handle(BackupTaskService $taskService): int
    {
        $taskId = (string) $this->argument('taskId');
        $taskService->executeTask($taskId);
        return self::SUCCESS;
    }
}
