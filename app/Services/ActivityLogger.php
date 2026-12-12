<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Writes the activity log. Every request that changes something is recorded once it succeeded,
 * on the web and in the Android app, with a plain description of what was done.
 */
class ActivityLogger
{
    /** Requests that change nothing worth keeping, or are recorded on their own. */
    private const SKIPPED = ['notifications.read', 'superuser.mobile-app.chunk', 'logout', 'mobile:POST login', 'mobile:POST logout', 'mobile:POST notifications/read'];

    /** Fields never kept in the log. */
    private const SECRET = '/pass|token|secret|signature|photo|selfie|image|file|_method|^_/i';

    /**
     * What each route does. Mobile routes have no name, so they are listed by method and path.
     *
     * @var array<string, array{0:string, 1:string, 2:string}> description, event, module
     */
    private const ROUTES = [
        'project.store' => ['Menambah project', 'create', 'project'],
        'project.rab.update' => ['Menyimpan RAB project', 'update', 'project'],
        'project.settings.store' => ['Menambah Client atau Jenis Project', 'create', 'project'],
        'project.settings.update' => ['Mengubah Client atau Jenis Project', 'update', 'project'],
        'project.update' => ['Mengubah project', 'update', 'project'],
        'project.milestones.store' => ['Menambah milestone project', 'create', 'project'],
        'project.milestones.update' => ['Mengubah jadwal project', 'update', 'project'],
        'project.work-orders.store' => ['Mengunggah SPK project', 'create', 'project'],
        'project.milestones.complete' => ['Memperbarui status milestone project', 'update', 'project'],
        'project.employees.assign' => ['Menugaskan karyawan ke project', 'update', 'project'],
        'project.employees.release' => ['Melepas karyawan dari project', 'update', 'project'],
        'project.assets.assign' => ['Menautkan aset ke project', 'update', 'project'],
        'project.assets.release' => ['Melepas aset dari project', 'update', 'project'],
        'superuser.project-options.update' => ['Mengubah pengaturan pilihan project', 'update', 'system'],
        'superuser.database-backups.settings' => ['Mengubah jadwal backup database', 'update', 'system'],
        'superuser.database-backups.create' => ['Membuat backup database', 'create', 'system'],
        'superuser.demo-data.destroy' => ['Membersihkan data dummy modul', 'delete', 'system'],
        'accounting.accounts.store' => ['Menambah akun Accounting', 'create', 'accounting'],
        'accounting.accounts.group' => ['Mengubah kelompok laporan akun', 'update', 'accounting'],
        'accounting.assets.disposals.post' => ['Posting pelepasan aset', 'create', 'accounting'],
        'accounting.assets.post' => ['Menautkan jurnal Accounting ke Modul Aset', 'create', 'accounting'],
        'accounting.assets.reverse' => ['Membalik jurnal depresiasi Modul Aset', 'create', 'accounting'],
        'accounting.entries.store' => ['Posting transaksi Accounting', 'create', 'accounting'],
        'accounting.journals.store' => ['Posting jurnal umum', 'create', 'accounting'],
        'accounting.documents.store' => ['Membuat draf Accounting', 'create', 'accounting'],
        'accounting.documents.post' => ['Posting dokumen Accounting', 'create', 'accounting'],
        'accounting.documents.settle' => ['Mencatat pelunasan', 'create', 'accounting'],
        'accounting.cash.store' => ['Posting transaksi kas', 'create', 'accounting'],
        'accounting.cash.reconcile' => ['Mencocokkan transaksi bank', 'update', 'accounting'],
        'accounting.budgets.store' => ['Menyimpan anggaran Accounting', 'update', 'accounting'],
        'account.password.update' => ['Mengganti password', 'update', 'account'],
        'account.photo.update' => ['Mengganti foto profil', 'update', 'account'],
        'access.permissions' => ['Mengubah akses per role', 'update', 'access'],
        'access.roles.store' => ['Menambah role', 'create', 'access'],
        'access.roles.update' => ['Mengubah nama role', 'update', 'access'],
        'access.roles.destroy' => ['Menghapus role', 'delete', 'access'],
        'access.accounts.update' => ['Mengubah role akun', 'update', 'access'],

        'superuser.identity.update' => ['Mengubah identitas perusahaan', 'update', 'system'],
        'superuser.appearance.update' => ['Mengubah logo dan warna aplikasi', 'update', 'system'],
        'superuser.logo.destroy' => ['Menghapus logo aplikasi', 'delete', 'system'],
        'superuser.texts.update' => ['Mengubah teks halaman masuk dan pengumuman', 'update', 'system'],
        'superuser.chat-background.update' => ['Mengubah latar chat', 'update', 'system'],
        'superuser.login-background.update' => ['Mengubah latar halaman masuk', 'update', 'system'],
        'superuser.modules.update' => ['Mengubah modul yang aktif', 'update', 'system'],
        'superuser.modules.links.update' => ['Mengubah hubungan antar modul', 'update', 'system'],
        'superuser.attendance-photos.update' => ['Mengubah batas simpan foto absen', 'update', 'system'],
        'superuser.attendance-photos.prune' => ['Menghapus foto absen lama', 'delete', 'system'],
        'superuser.mobile-app.branding.update' => ['Mengubah nama dan logo aplikasi Android', 'update', 'system'],
        'superuser.mobile-app.logo.destroy' => ['Menghapus logo aplikasi Android', 'delete', 'system'],
        'superuser.mobile-app.publish' => ['Menerbitkan aplikasi Android', 'create', 'system'],
        'superuser.mobile-app.announce' => ['Mengirim notifikasi pembaruan aplikasi Android', 'create', 'system'],
        'superuser.mobile-app.destroy' => ['Menghapus berkas aplikasi Android', 'delete', 'system'],
        'superuser.database.rows.destroy' => ['Menghapus baris database', 'delete', 'system'],
        'superuser.database.empty' => ['Mengosongkan tabel database', 'delete', 'system'],
        'superuser.database.cleanup' => ['Membersihkan data lama', 'delete', 'system'],
        'superuser.data-archive.store' => ['Mengarsipkan data lama ke file ZIP', 'delete', 'system'],
        'superuser.data-archive.destroy' => ['Menghapus file arsip data', 'delete', 'system'],

        'hris.recruitment.key' => ['Membuat kunci integrasi Rekrutmen', 'update', 'hris'],
        'hris.recruitment.dismiss' => ['Menandai calon karyawan tidak dilanjutkan', 'update', 'hris'],
        'hris.recruitment.restore' => ['Mengembalikan calon karyawan', 'update', 'hris'],
        'hris.recruitment.destroy' => ['Menghapus calon karyawan', 'delete', 'hris'],
        'hris.me.check-in' => ['Absen masuk', 'action', 'hris'],
        'hris.me.check-out' => ['Absen pulang', 'action', 'hris'],
        'hris.attendance.corrections.settings' => ['Mengubah batas hari koreksi absensi', 'update', 'hris'],
        'hris.me.corrections.store' => ['Mengajukan koreksi absensi', 'create', 'hris'],
        'hris.attendance.update' => ['Mengubah absensi karyawan', 'update', 'hris'],
        'hris.employees.store' => ['Menambah karyawan', 'create', 'hris'],
        'hris.employees.update' => ['Mengubah data karyawan', 'update', 'hris'],
        'hris.employees.destroy' => ['Menghapus karyawan', 'delete', 'hris'],
        'hris.units.store' => ['Menambah unit organisasi', 'create', 'hris'],
        'hris.units.update' => ['Mengubah unit organisasi', 'update', 'hris'],
        'hris.units.destroy' => ['Menghapus unit organisasi', 'delete', 'hris'],
        'hris.employees.account' => ['Mengatur akun login karyawan', 'update', 'hris'],
        'hris.employees.sites' => ['Mengubah lokasi kerja karyawan', 'update', 'hris'],
        'hris.employees.shift' => ['Mengubah jam kerja karyawan', 'update', 'hris'],
        'hris.salary.assign' => ['Menambah komponen gaji karyawan', 'create', 'hris'],
        'hris.salary.unassign' => ['Menghapus komponen gaji karyawan', 'delete', 'hris'],
        'hris.salary.opening' => ['Mengubah saldo awal pajak karyawan', 'update', 'hris'],
        'hris.cash-advances.store' => ['Mengajukan kasbon', 'create', 'hris'],
        'hris.cash-advances.settings.save' => ['Mengubah aturan kasbon', 'update', 'hris'],
        'hris.approvals.store' => ['Mengubah alur persetujuan', 'update', 'hris'],
        'hris.holidays.store' => ['Menambah hari libur', 'create', 'hris'],
        'hris.holidays.destroy' => ['Menghapus hari libur', 'delete', 'hris'],
        'hris.payroll.store' => ['Membuat periode gaji', 'create', 'hris'],
        'hris.payroll.calculate' => ['Menghitung gaji', 'action', 'hris'],
        'hris.payroll.wo-bonuses.store' => ['Menambah bonus WO ke periode gaji', 'create', 'hris'],
        'hris.payroll.wo-bonuses.update' => ['Mengubah bonus WO periode gaji', 'update', 'hris'],
        'hris.payroll.wo-bonuses.destroy' => ['Menghapus bonus WO dari periode gaji', 'delete', 'hris'],
        'hris.payroll.wo-bonuses.teams.destroy' => ['Menghapus catatan Bonus WO tim lama', 'delete', 'hris'],
        'hris.payroll.wo-bonuses.scheme' => ['Menyimpan skema Bonus WO project', 'update', 'hris'],
        'hris.payroll.wo-bonuses.counts' => ['Menyimpan jumlah WO karyawan project', 'update', 'hris'],
        'hris.payroll.wo-bonuses.counts.destroy' => ['Menghapus jumlah WO karyawan project', 'delete', 'hris'],
        'hris.payroll.approve' => ['Menyetujui periode gaji', 'decide', 'hris'],
        'hris.payroll.paid' => ['Menandai gaji sudah dibayar', 'action', 'hris'],
        'hris.payroll.reopen' => ['Membuka ulang periode gaji', 'action', 'hris'],
        'hris.payroll.destroy' => ['Menghapus periode gaji', 'delete', 'hris'],
        'hris.payroll-components.store' => ['Menambah komponen gaji', 'create', 'hris'],
        'hris.payroll-components.update' => ['Mengubah komponen gaji', 'update', 'hris'],
        'hris.payroll-rules.store' => ['Mengubah aturan BPJS & PPh 21', 'update', 'hris'],
        'hris.request-types.store' => ['Menambah jenis izin atau cuti', 'create', 'hris'],
        'hris.request-types.update' => ['Mengubah jenis izin atau cuti', 'update', 'hris'],
        'hris.positions.store' => ['Menambah jabatan', 'create', 'hris'],
        'hris.positions.update' => ['Mengubah jabatan', 'update', 'hris'],
        'hris.positions.destroy' => ['Menghapus jabatan', 'delete', 'hris'],
        'hris.work-sites.destroy' => ['Menghapus lokasi kerja', 'delete', 'hris'],
        'hris.work-shifts.destroy' => ['Menghapus jam kerja', 'delete', 'hris'],
        'hris.request-types.destroy' => ['Menghapus jenis izin atau cuti', 'delete', 'hris'],
        'hris.work-shifts.store' => ['Menambah jam kerja', 'create', 'hris'],
        'hris.work-shifts.assign' => ['Menetapkan jam kerja karyawan', 'update', 'hris'],
        'hris.work-sites.assign-unplaced' => ['Menempatkan karyawan di lokasi kerja', 'update', 'hris'],
        'hris.work-shifts.update' => ['Mengubah jam kerja', 'update', 'hris'],
        'hris.work-sites.store' => ['Menambah lokasi kerja', 'create', 'hris'],
        'hris.work-sites.update' => ['Mengubah lokasi kerja', 'update', 'hris'],
        'hris.work-sites.assign' => ['Mengatur karyawan di lokasi kerja', 'update', 'hris'],

        'asset.mine.store' => ['Meminta aset ke gudang', 'create', 'asset'],
        'asset.mine.cancel' => ['Membatalkan permintaan aset', 'delete', 'asset'],
        'asset.depreciation.store' => ['Menjalankan depresiasi', 'action', 'asset'],
        'asset.depreciation.destroy' => ['Membatalkan depresiasi', 'delete', 'asset'],
        'asset.categories.store' => ['Menambah kategori item', 'create', 'asset'],
        'asset.categories.update' => ['Mengubah kategori item', 'update', 'asset'],
        'asset.items.store' => ['Menambah item aset', 'create', 'asset'],
        'asset.items.update' => ['Mengubah item aset', 'update', 'asset'],
        'asset.branches.store' => ['Menambah aset cabang', 'create', 'asset'],
        'asset.branches.update' => ['Mengubah aset cabang', 'update', 'asset'],

        'mobile:POST password' => ['Mengganti password', 'update', 'account'],
        'mobile:POST attendance/check-in' => ['Absen masuk', 'action', 'hris'],
        'mobile:POST attendance/check-out' => ['Absen pulang', 'action', 'hris'],
        'mobile:POST corrections' => ['Mengajukan koreksi absensi', 'create', 'hris'],
        'mobile:POST leave-requests' => ['Mengajukan cuti', 'create', 'hris'],
        'mobile:POST permit-requests' => ['Mengajukan izin', 'create', 'hris'],
        'mobile:POST overtime-requests' => ['Mengajukan lembur', 'create', 'hris'],
        'mobile:POST cash-advance-requests' => ['Mengajukan kasbon', 'create', 'hris'],
        'mobile:POST asset-requests' => ['Meminta aset ke gudang', 'create', 'asset'],
        'mobile:DELETE requests/{type}/{id}' => ['Membatalkan pengajuan', 'delete', 'hris'],

        'inventory.master.items.store' => ['Menambah barang Inventory', 'create', 'inventory'],
        'inventory.master.items.update' => ['Mengubah barang Inventory', 'update', 'inventory'],
        'inventory.master.categories.store' => ['Menambah kategori Inventory', 'create', 'inventory'],
        'inventory.master.categories.update' => ['Mengubah kategori Inventory', 'update', 'inventory'],
        'inventory.master.uoms.store' => ['Menambah satuan UoM', 'create', 'inventory'],
        'inventory.master.uom-conversions.store' => ['Menambah konversi satuan UoM', 'create', 'inventory'],
        'inventory.master.warehouses.store' => ['Menambah gudang Inventory', 'create', 'inventory'],
        'inventory.master.locations.store' => ['Menambah lokasi rak/bin gudang', 'create', 'inventory'],
        'inventory.master.suppliers.store' => ['Menambah supplier Inventory', 'create', 'inventory'],
        'inventory.transactions.grn.store' => ['Mencatat barang masuk (GRN)', 'create', 'inventory'],
        'inventory.transactions.issue.store' => ['Mencatat barang keluar', 'create', 'inventory'],
        'inventory.transactions.transfer.store' => ['Mencatat transfer antar gudang', 'create', 'inventory'],
        'inventory.transactions.return.store' => ['Mencatat retur barang', 'create', 'inventory'],
        'inventory.transactions.adjustment.store' => ['Mencatat stock adjustment', 'create', 'inventory'],
        'inventory.transactions.opname.store' => ['Membuat draf stock opname', 'create', 'inventory'],
        'inventory.transactions.opname.post' => ['Memposting hasil stock opname', 'action', 'inventory'],
        'inventory.requests.store' => ['Mengajukan Material/Purchase Request', 'create', 'inventory'],
        'inventory.requests.decide' => ['Memutuskan persetujuan permintaan barang', 'decide', 'inventory'],
        'inventory.requests.fulfill' => ['Menyerahkan barang permintaan ke teknisi/project', 'action', 'inventory'],
        'inventory.purchase-orders.store' => ['Membuat Purchase Order', 'create', 'inventory'],
        'inventory.purchase-orders.approve' => ['Menyetujui Purchase Order', 'decide', 'inventory'],
        'inventory.settings.update' => ['Mengubah pengaturan Inventory', 'update', 'inventory'],
        'mobile.inventory.requests.store' => ['Mengajukan permintaan barang dari aplikasi mobile', 'create', 'inventory'],
        'mobile.inventory.requests.approve' => ['Memutuskan persetujuan permintaan barang dari mobile', 'decide', 'inventory'],
    ];

    private const ASSET_TRANSACTIONS = ['in' => 'aset masuk', 'out' => 'aset keluar', 'assignment' => 'serah terima aset', 'adjustment' => 'penyesuaian aset', 'lost' => 'aset hilang'];

    private const FEATURES = ['leave' => 'Mengajukan cuti untuk karyawan', 'permit' => 'Mengajukan izin untuk karyawan', 'overtime' => 'Mengajukan lembur untuk karyawan', 'organization' => 'Menambah unit organisasi'];

    /** Record a request that went through. Never stops the request when writing fails. */
    public function request(Request $request, Response $response): void
    {
        $user = $request->user();
        if (! $user instanceof User || in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true) || $response->getStatusCode() >= 400 || $request->is('livewire/*', 'livewire-*/*')) {
            return;
        }
        $mobile = $request->is('api/*');
        $key = $this->key($request, $mobile);
        if (in_array($key, self::SKIPPED, true) || ($request->hasSession() && in_array('errors', $request->session()->get('_flash.new', []), true))) {
            return;
        }
        [$description, $event, $module] = $this->describe($request, $key);

        $this->write([
            'user_id' => $user->id, 'actor' => $user->name, 'event' => $event, 'module' => $module, 'description' => $description,
            'subject' => $this->subject($request), 'result' => $this->result($request, $response), 'channel' => $mobile ? 'app' : 'web',
            'method' => $request->method(), 'route' => $request->route()?->getName() ?? $request->route()?->uri(), 'properties' => $this->input($request) ?: null,
        ], $request);
    }

    /** Logging in, logging out and failed attempts, on the web and in the app. */
    public function account(string $event, ?User $user, Request $request, ?string $typed = null, ?string $note = null): void
    {
        $mobile = $request->is('api/*');
        $this->write([
            'user_id' => $user?->id, 'actor' => $user?->name ?? $typed, 'event' => $event, 'module' => 'account',
            'description' => match ($event) {
                'login' => $mobile ? 'Masuk lewat aplikasi Android' : 'Masuk ke web',
                'logout' => $mobile ? 'Keluar dari aplikasi Android' : 'Keluar dari web',
                default => 'Gagal masuk',
            },
            'subject' => $typed && ! $user ? 'Username '.$typed : null, 'result' => $note, 'channel' => $mobile ? 'app' : 'web',
            'method' => $request->method(), 'route' => $request->route()?->getName() ?? $request->route()?->uri(),
            'properties' => $mobile && $request->filled('device_name') ? ['perangkat' => Str::limit((string) $request->input('device_name'), 80)] : null,
        ], $request);
    }

    /** @param array<string, mixed> $attributes */
    private function write(array $attributes, Request $request): void
    {
        try {
            ActivityLog::create($attributes + [
                'url' => Str::limit($request->fullUrl(), 490, ''), 'ip_address' => $request->ip(),
                'user_agent' => Str::limit((string) $request->userAgent(), 250, ''), 'created_at' => now(),
            ]);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    private function key(Request $request, bool $mobile): string
    {
        if ($mobile) {
            return 'mobile:'.$request->method().' '.Str::after((string) $request->route()?->uri(), 'api/mobile/');
        }

        return (string) $request->route()?->getName();
    }

    /** @return array{0:string, 1:string, 2:string} */
    private function describe(Request $request, string $key): array
    {
        $decision = fn (string $what, string $module) => [($request->input('action') === 'rejected' ? 'Menolak ' : 'Menyetujui ').$what, 'decide', $module];

        return match (true) {
            isset(self::ROUTES[$key]) => self::ROUTES[$key],
            $key === 'hris.approvals.decide', $key === 'mobile:POST approvals/{id}/action' => $decision('pengajuan', 'hris'),
            $key === 'hris.attendance.corrections.decide', $key === 'mobile:POST corrections/{correction}/action' => $decision('koreksi absensi', 'hris'),
            $key === 'asset.transactions.store' => ['Mencatat '.(self::ASSET_TRANSACTIONS[$request->route('type')] ?? 'transaksi aset'), 'create', 'asset'],
            $key === 'hris.feature.store' => [self::FEATURES[$request->route('slug')] ?? 'Menambah data', 'create', 'hris'],
            default => [match ($request->method()) {
                'DELETE' => 'Menghapus data', 'PUT', 'PATCH' => 'Mengubah data', default => 'Mengirim data',
            }.' di /'.ltrim($request->path(), '/'), match ($request->method()) {
                'DELETE' => 'delete', 'PUT', 'PATCH' => 'update', default => 'action',
            }, match (true) {
                $request->is('asset/*') => 'asset', $request->is('inventory/*', 'api/mobile/inventory*') => 'inventory', $request->is('hris/*', 'api/*') => 'hris', $request->is('settings/*') => 'access', default => 'system',
            }],
        };
    }

    /** The record the request was about, by name: the employee, the role, the asset item. */
    private function subject(Request $request): ?string
    {
        foreach ($request->route()?->parameters() ?? [] as $value) {
            if (! $value instanceof Model) {
                continue;
            }
            $columns = $value->getAttributes();
            foreach (['full_name', 'name', 'title', 'asset_tag', 'number', 'request_number', 'code'] as $field) {
                if (filled($columns[$field] ?? null)) {
                    return Str::limit((string) $columns[$field], 250);
                }
            }
            if (method_exists($value, 'title')) {
                return Str::limit((string) $value->title(), 250);
            }
        }
        if ($request->routeIs('hris.positions.store', 'project.store', 'project.settings.*') && $request->filled('name')) {
            return Str::limit((string) $request->input('name'), 250);
        }
        if ($request->routeIs('hris.employees.store', 'access.roles.store') && $request->filled($request->routeIs('access.*') ? 'name' : 'full_name')) {
            return Str::limit((string) $request->input($request->routeIs('access.*') ? 'name' : 'full_name'), 250);
        }

        return null;
    }

    /** The message the person saw after it was done. */
    private function result(Request $request, Response $response): ?string
    {
        if ($response instanceof JsonResponse) {
            $message = data_get($response->getData(true), 'message');
        } elseif ($request->hasSession() && in_array('status', $request->session()->get('_flash.new', []), true)) {
            $message = $request->session()->get('status');
        }

        return is_string($message ?? null) ? Str::limit($message, 490) : null;
    }

    /**
     * What was filled in, without passwords, photos, signatures and files.
     *
     * @return array<string, mixed>
     */
    private function input(Request $request): array
    {
        $kept = [];
        foreach (Arr::dot($request->except(['_token', '_method'])) as $field => $value) {
            if (count($kept) >= 40 || preg_match(self::SECRET, (string) $field) || $value instanceof UploadedFile) {
                continue;
            }
            if (is_string($value) && strlen($value) > 300) {
                $value = Str::startsWith($value, 'data:') ? '[berkas]' : Str::limit($value, 300);
            }
            if (is_scalar($value) || $value === null) {
                $kept[(string) $field] = $value;
            }
        }

        return $kept;
    }
}
