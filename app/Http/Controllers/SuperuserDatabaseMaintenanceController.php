<?php

namespace App\Http\Controllers;

use App\Services\DatabaseBackups;
use App\Services\ModuleDemoCleanup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SuperuserDatabaseMaintenanceController extends Controller
{
    public function backups(DatabaseBackups $backups): View
    {
        return view('superuser.database.backups', [
            'options' => $backups->options(),
            'files' => $backups->files(),
            'heartbeat' => Cache::get('erp-backup-scheduler-heartbeat'),
        ]);
    }

    public function saveBackupSettings(Request $request, DatabaseBackups $backups): RedirectResponse
    {
        $data = $request->validate([
            'frequency' => ['required', Rule::in(array_keys(DatabaseBackups::FREQUENCIES))],
            'time' => ['required', 'date_format:H:i'],
            'weekday' => ['required', 'integer', 'between:1,7'],
            'month_day' => ['required', 'integer', 'between:1,28'],
        ]);
        $backups->save(array_replace($data, ['weekday' => (int) $data['weekday'], 'month_day' => (int) $data['month_day']]));

        return back()->with('status', 'Jadwal backup database disimpan.');
    }

    public function createBackup(DatabaseBackups $backups): RedirectResponse
    {
        try {
            $file = $backups->create();
        } catch (RuntimeException $error) {
            throw ValidationException::withMessages(['backup' => $error->getMessage()]);
        }

        return back()->with('status', 'Backup database tersimpan: '.$file.'.');
    }

    public function downloadBackup(string $file): StreamedResponse
    {
        $disk = Storage::disk('local');
        $path = DatabaseBackups::DIRECTORY.'/'.$file;
        abort_unless(preg_match('/^'.DatabaseBackups::NAME_PATTERN.'$/D', $file) && $disk->exists($path), 404);

        return $disk->download($path, $file, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function demo(ModuleDemoCleanup $cleanup): View
    {
        return view('superuser.database.demo', ['previews' => $cleanup->previews()]);
    }

    public function deleteDemo(Request $request, ModuleDemoCleanup $cleanup, string $module): RedirectResponse
    {
        $request->validate(['confirmation' => ['required', 'string', Rule::in([$module])]], [
            'confirmation.in' => 'Ketik kode modul yang tercantum untuk mengonfirmasi penghapusan.',
        ]);
        $removed = $cleanup->clear($module);

        return back()->with('status', $removed > 0
            ? number_format($removed, 0, ',', '.').' data dummy '.ModuleDemoCleanup::MODULES[$module].' dihapus.'
            : 'Tidak ada data dummy '.ModuleDemoCleanup::MODULES[$module].' yang dapat dihapus.');
    }
}
