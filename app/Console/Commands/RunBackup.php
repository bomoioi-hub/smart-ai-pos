<?php

namespace App\Console\Commands;

use App\Services\BackupService;
use Illuminate\Console\Command;

class RunBackup extends Command
{
    protected $signature = 'backup:run {--type=scheduled}';

    protected $description = 'Membuat backup database (dipakai jadwal otomatis)';

    public function handle(BackupService $service): int
    {
        $b = $service->create($this->option('type') === 'manual' ? 'manual' : 'scheduled');
        $this->info("Backup dibuat: {$b->path}");

        return self::SUCCESS;
    }
}
