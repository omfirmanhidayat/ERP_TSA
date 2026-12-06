<?php

use App\Services\DemoDataCleaner;
use App\Services\EmployeeAccounts;
use App\Services\EmployeeImporter;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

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
