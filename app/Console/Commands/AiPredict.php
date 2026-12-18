<?php

namespace App\Console\Commands;

use App\Services\AiClient;
use Illuminate\Console\Command;

/** Dipanggil jadwal malam: memperbarui prediksi memakai model terlatih terakhir. */
class AiPredict extends Command
{
    protected $signature = 'ai:predict {--type=predict : predict|train|retrain|compare} {--quiet-fail : Jangan gagal bila layanan AI mati}';

    protected $description = 'Menjalankan job AI (default: generate prediction)';

    public function handle(AiClient $ai): int
    {
        if (! $ai->health()['online']) {
            $this->warn('Layanan AI tidak aktif, job dilewati.');

            return $this->option('quiet-fail') ? self::SUCCESS : self::FAILURE;
        }
        try {
            $job = $ai->start($this->option('type'), null);
            $this->info("Job AI {$job->type} dimulai: {$job->job_uuid}");
        } catch (\Throwable $e) {
            $this->warn($e->getMessage());

            return $this->option('quiet-fail') ? self::SUCCESS : self::FAILURE;
        }

        return self::SUCCESS;
    }
}
