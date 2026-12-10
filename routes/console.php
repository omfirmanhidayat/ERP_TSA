<?php

use App\Services\AttendanceCheckInReminders;
use App\Services\AttendancePhotoCleaner;
use App\Services\DatabaseBackups;
use App\Services\DemoDataCleaner;
use App\Services\EmployeeAccounts;
use App\Services\EmployeeImporter;
use App\Services\ModuleRegistry;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('hris:import-employees {file : File Excel "Daftar Karyawan" dari sistem lama}', function (EmployeeImporter $importer) {
    $result = $importer->import((string) $this->argument('file'));
    $this->info("{$result['created']} karyawan ditambahkan, {$result['updated']} diperbarui.");
    if ($result['positions'] !== []) {
        $this->line('Jabatan baru: '.implode(', ', $result['positions']));
    }
    if ($result['units'] !== []) {
        $this->line('Unit baru: '.implode(', ', $result['units']));
    }
    foreach ($result['notes'] as $note) {
        $this->warn($note);
    }
})->purpose('Tambah atau perbarui karyawan dari file Excel daftar karyawan');

Artisan::command('hris:nip-accounts {--reset-existing : Setel juga akun yang sudah ada ke username dan kata sandi NIP}', function (EmployeeAccounts $accounts) {
    $result = $accounts->syncAll((bool) $this->option('reset-existing'));
    $this->info("{$result['created']} akun dibuat, {$result['reset']} akun disetel ke NIP.");
    if ($result['skipped'] !== []) {
        $this->warn('Dilewati (username sudah dipakai akun lain): '.implode(', ', $result['skipped']));
    }
})->purpose('Buat akun login karyawan dengan username dan kata sandi = NIP (akun uji UJI-/TSA-TEST tidak diubah)');

Artisan::command('demo:clear {--with-admin : Hapus juga akun admin.demo}', function (DemoDataCleaner $cleaner) {
    if (! app()->environment(['local', 'testing'])) {
        $this->error('Hanya untuk lingkungan lokal.');

        return 1;
    }
    $result = $cleaner->clear(! $this->option('with-admin'));
    $this->info("{$result['employees']} karyawan demo dan {$result['accounts']} akun demo dihapus.");

    return 0;
})->purpose('Hapus karyawan dan akun buatan DemoSeeder beserta datanya');

Artisan::command('hris:prune-attendance-photos {--days= : Hapus foto absen yang lebih tua dari jumlah hari ini (bawaan: pilihan di portal superuser)}', function (AttendancePhotoCleaner $cleaner) {
    $days = $this->option('days') !== null ? (int) $this->option('days') : $cleaner->days();
    if (! $days || $days < 1) {
        $this->info('Penghapusan foto absen otomatis tidak diaktifkan di portal superuser.');

        return 0;
    }
    $result = $cleaner->prune($days);
    $this->info("{$result['photos']} foto absen dari {$result['records']} catatan kehadiran lebih dari {$days} hari dihapus (".round($result['bytes'] / 1048576, 1).' MB).');

    return 0;
})->purpose('Hapus foto absen masuk dan pulang yang lebih tua dari batas di portal superuser');

Schedule::command('hris:prune-attendance-photos')->dailyAt('01:30')->withoutOverlapping();

Artisan::command('hris:notify-missing-checkins', function (AttendanceCheckInReminders $reminders, ModuleRegistry $modules) {
    if ($modules->isActive('hris')) {
        $count = $reminders->sendDue(CarbonImmutable::now());
        if ($count) {
            $this->info("Pengingat absen dikirim untuk {$count} karyawan.");
        }
    }
})->purpose('Ingatkan atasan langsung jika bawahan belum absen setelah batas jam masuk');

Schedule::command('hris:notify-missing-checkins')->everyMinute()->withoutOverlapping();

Artisan::command('database:backup {--now : Buat backup sekarang}', function (DatabaseBackups $backups) {
    try {
        $file = $this->option('now') ? $backups->create() : $backups->automate();
    } catch (RuntimeException $error) {
        $this->error($error->getMessage());

        return 1;
    }

    if ($file) {
        $this->info('Backup tersimpan: '.$file);
    }

    return 0;
})->purpose('Buat backup database menurut jadwal Portal Superuser');

Schedule::command('database:backup')->everyMinute()->withoutOverlapping(10);
