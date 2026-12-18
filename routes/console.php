<?php

use Illuminate\Support\Facades\Schedule;

/*
 | Jadwal otomatis. Di Windows jalankan "installation/jalankan-scheduler.bat"
 | (menjalankan `php artisan schedule:work`) selama komputer server menyala.
 */
try {
    $schedule = setting('backup_schedule', 'daily');
    [$h, $m] = array_map('intval', explode(':', setting('backup_time', '21:00')));
    if ($schedule === 'daily') {
        Schedule::command('backup:run --type=scheduled')->dailyAt(sprintf('%02d:%02d', $h, $m))->withoutOverlapping();
    } elseif ($schedule === 'twice_daily') {
        Schedule::command('backup:run --type=scheduled')->twiceDailyAt($h, ($h + 12) % 24, $m)->withoutOverlapping();
    }
    // Prediksi AI diperbarui tiap malam bila layanan AI menyala.
    Schedule::command('ai:predict --quiet-fail')->dailyAt('23:30')->withoutOverlapping();
} catch (\Throwable $e) {
    // Database belum siap (mis. saat instalasi awal) — jadwal dilewati.
}
