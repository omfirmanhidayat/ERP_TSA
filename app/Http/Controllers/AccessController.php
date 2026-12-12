<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AccountingAccess;
use App\Services\AssetAccess;
use App\Services\InventoryAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Which menus and actions each role gets, and who holds which role.
 *
 * Open to the Super Admin and to roles the Super Admin has given "Atur role & akses" (CEO, CFO,
 * CTO and the like). Only the Super Admin can hand that power out, or the Super Admin role itself.
 */
class AccessController extends Controller
{
    public const SUPER = 'Super Admin';

    public const MANAGE = 'access.manage';

    /** Roles that keep the app working; they can be renamed only by editing the code. */
    public const BUILT_IN = ['Super Admin', 'HR Admin', 'Finance', 'Warehouse', 'Atasan', 'Karyawan', 'Scanner Gudang'];

    private const MODULES = [
        'hris' => 'HRIS', 'asset' => 'Aset', 'inventory' => 'Inventory', 'accounting' => 'Accounting', 'project' => 'Project',
        'report' => 'Laporan', 'chat' => 'Chat', 'approval' => 'Persetujuan', 'access' => 'Sistem',
    ];

    /**
     * Every permission, grouped as the menus are, with what it opens.
     *
     * @var array<string, array<string, array{0:string, 1:string}>>
     */
    public const CATALOG = [
        'HRIS: karyawan' => [
            'hris.employee.view' => ['Lihat semua karyawan', 'Menu Overview dan Karyawan'],
            'hris.employee.manage' => ['Tambah dan ubah karyawan', 'Data karyawan, gaji pokok, akun login'],
            'hris.employee.delete' => ['Hapus karyawan', 'Menghapus karyawan dari daftar beserta akun login dan role-nya; riwayat absensi dan gaji tetap tersimpan'],
            'hris.team.view' => ['Lihat tim sendiri', 'Menu Tim saya; koreksi dan absensi bawahan'],
        ],
        'HRIS: kehadiran' => [
            'hris.attendance.view' => ['Lihat absensi semua karyawan', 'Menu Harian dan Rekap bulanan'],
            'hris.attendance.manage' => ['Ubah absensi dan putuskan koreksi', 'Menu Koreksi untuk semua karyawan'],
            'hris.scheduling.view' => ['Lihat jadwal kerja', 'Jadwal dan shift karyawan'],
        ],
        'HRIS: pengajuan' => [
            'hris.leave.view_team' => ['Lihat cuti tim', 'Menu Cuti untuk diri sendiri dan bawahan'],
            'hris.leave.view' => ['Lihat semua cuti', 'Menu Cuti seluruh karyawan'],
            'hris.permit.view_team' => ['Lihat izin tim', 'Menu Izin untuk diri sendiri dan bawahan'],
            'hris.permit.view' => ['Lihat semua izin', 'Menu Izin seluruh karyawan'],
            'hris.overtime.view_team' => ['Lihat lembur tim', 'Menu Lembur untuk diri sendiri dan bawahan'],
            'hris.overtime.view' => ['Lihat semua lembur', 'Menu Lembur seluruh karyawan'],
            'hris.cash_advance.view_team' => ['Lihat kasbon tim', 'Daftar, cetakan, dan ekspor kasbon diri sendiri dan bawahan'],
            'hris.cash_advance.view' => ['Lihat semua kasbon', 'Daftar, cetakan, dan ekspor kasbon seluruh karyawan'],
        ],
        'HRIS: penggajian dan pengaturan' => [
            'hris.payroll.view' => ['Penggajian', 'Menu Periode gaji dan slip gaji karyawan'],
            'hris.master_data.view' => ['Lihat unit organisasi', 'Menu Unit organisasi'],
            'hris.settings.manage' => ['Pengaturan HRIS', 'Jabatan & unit, jam kerja, jenis izin, alur persetujuan, komponen gaji, BPJS & PPh 21'],
            'hris.work_sites.manage' => ['Lokasi kerja', 'Menu Lokasi kerja: tambah dan ubah lokasi, centang atau lepas karyawan yang bertugas di sana'],
        ],
        'Project' => [
            'project.view' => ['Lihat Project', 'Daftar, milestone, dan pilihan project pada modul terkait. Rincian sumber mengikuti izin tiap modul.'],
            'project.manage' => ['Kelola Project', 'Kelola project, jadwal, Client, dan Jenis Project. Unggah SPK dengan izin lihat SPK.'],
            'project.documents.view' => ['Lihat Kontrak & SPK Project', 'Baca kontrak, addendum, termin, dan SPK, serta unduh berkasnya.'],
            'project.field.manage' => ['Catat Lapangan Project', 'Catat progres harian, Work Order, dan kendala lapangan pada project yang bisa dilihat.'],
        ],
        'Nominal uang' => [
            'project.amounts.view' => ['Lihat nominal Project', 'Nilai kontrak, termin, RAB, pagu, biaya, dana, subkon, dan profitabilitas project. Tanpa izin ini nominal tampil sebagai Rp •••, dan tab Keuangan serta RAB disembunyikan.'],
            'inventory.amounts.view' => ['Lihat nominal Inventory', 'Harga barang, nilai stok, valuasi, nilai PO, dan biaya pemakaian. Tanpa izin ini nominal tampil sebagai Rp •••.'],
            'asset.amounts.view' => ['Lihat nominal Aset', 'Harga perolehan, penyusutan, dan nilai buku, termasuk di unduhan Excel. Tanpa izin ini nominal tampil sebagai Rp •••.'],
        ],
        'Accounting: overview & laporan' => AccountingAccess::OVERVIEW,
        'Accounting: buku besar' => AccountingAccess::LEDGER,
        'Accounting: utang, piutang & invoicing' => AccountingAccess::DOCUMENTS,
        'Accounting: kas, bank & petty cash' => AccountingAccess::CASH,
        'Accounting: pencatatan laporan & aset' => AccountingAccess::ADJUSTMENTS,
        'Accounting: anggaran' => AccountingAccess::BUDGET,
        'Accounting: akses penuh' => AccountingAccess::FULL,
        'Aset: overview dan inventaris' => AssetAccess::REGISTER,
        'Aset: akses karyawan' => AssetAccess::OWN,
        'Aset: permintaan dan persetujuan' => AssetAccess::REQUESTS,
        'Aset: lihat transaksi' => AssetAccess::TRANSACTION_READ,
        'Aset: catat transaksi' => AssetAccess::TRANSACTION_WRITE,
        'Aset: depresiasi' => AssetAccess::DEPRECIATION,
        'Aset: master data' => AssetAccess::MASTER,
        'Inventory: master data' => InventoryAccess::MASTER,
        'Inventory: transaksi stok' => InventoryAccess::TRANSACTIONS,
        'Inventory: permintaan & pembelian' => InventoryAccess::REQUESTS,
        'Inventory: scanner barcode' => InventoryAccess::SCANNER,
        'Inventory: laporan & pengaturan' => InventoryAccess::REPORTS_SETTINGS,
        'Inventory: akses penuh' => InventoryAccess::FULL,
        'Laporan' => [
            'report.organization.view' => ['Laporan organisasi', 'Rank jabatan, struktur per jabatan, struktur per karyawan'],
            'report.attendance.view' => ['Laporan kehadiran', 'Rekap kehadiran, foto karyawan dan foto absensi'],
            'report.requests.view' => ['Laporan cuti, izin, lembur', 'Semua pengajuan cuti, izin, dan lembur'],
            'report.payroll.view' => ['Laporan kasbon & payroll', 'Kasbon, periode gaji, dan rincian payroll'],
        ],
        'Chat' => [
            'chat.broadcast' => ['Kirim broadcast', 'Membuat daftar broadcast dan mengirim satu pesan ke banyak karyawan sekaligus'],
        ],
        'Persetujuan' => [
            'approval.override' => ['Setujui langsung semua pengajuan', 'Muncul di Persetujuan; satu keputusan menutup semua lapis yang tersisa'],
        ],
        'Sistem' => [
            self::MANAGE => ['Atur role & akses', 'Halaman ini. Hanya Super Admin yang bisa memberikannya'],
        ],
    ];

    public function index(Request $request): View
    {
        $user = $request->user();
        $search = trim((string) $request->query('q'));
        $requestedModule = $request->query('module');
        $module = is_string($requestedModule) && isset(self::MODULES[$requestedModule]) ? $requestedModule : array_key_first(self::MODULES);

        return view('access.index', [
            'tab' => $request->query('tab') === 'accounts' ? 'accounts' : 'roles',
            'roles' => Role::with('permissions')->withCount('users')->orderBy('id')->get(),
            'isSuper' => $user->hasRole(self::SUPER),
            'assignable' => self::assignableRoles($user),
            'search' => $search,
            'module' => $module,
            'moduleTabs' => self::MODULES,
            'catalog' => $this->catalog($module),
            'accounts' => User::with(['roles', 'employee'])->orderBy('name')
                ->when($search !== '', fn ($query) => $query->where(fn ($inner) => $inner->where('name', 'like', "%{$search}%")->orWhere('username', 'like', "%{$search}%")))
                ->when($request->query('role'), fn ($query, string $role) => $role === '-' ? $query->doesntHave('roles') : $query->role($role))
                ->paginate(25)->withQueryString(),
        ]);
    }

    /** Save permissions in the selected module while preserving grants in the other modules. */
    public function savePermissions(Request $request): RedirectResponse
    {
        $module = $request->validate(['module' => ['sometimes', 'required', Rule::in(array_keys(self::MODULES))]])['module'] ?? null;
        $known = collect($this->catalog($module))->flatMap(fn (array $group) => array_keys($group))->all();
        $data = $request->validate(['permissions' => ['array'], 'permissions.*' => ['array'], 'permissions.*.*' => [Rule::in($known)]]);
        $isSuper = $request->user()->hasRole(self::SUPER);

        DB::transaction(function () use ($data, $isSuper, $known): void {
            foreach (Role::with('permissions')->where('name', '!=', self::SUPER)->orderBy('id')->lockForUpdate()->get() as $role) {
                if (! $isSuper && $role->permissions->contains('name', self::MANAGE)) {
                    continue;
                }
                $chosen = collect($data['permissions'][$role->id] ?? []);
                if (! $isSuper) {
                    $chosen = $chosen->reject(fn (string $name): bool => $name === self::MANAGE);
                }
                $retained = $role->permissions->pluck('name')->diff($known);
                $role->syncPermissions($retained->merge($chosen)->unique()->values()->all());
            }
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $module
            ? redirect()->route('access.index', ['module' => $module])->with('status', 'Akses '.self::MODULES[$module].' disimpan.')
            : back()->with('status', 'Akses role disimpan.');
    }

    private function catalog(?string $module): array
    {
        return $module === null ? self::CATALOG : array_filter(array_map(
            fn (array $permissions) => array_filter($permissions, fn (string $key) => str_starts_with($key, $module.'.'), ARRAY_FILTER_USE_KEY),
            self::CATALOG,
        ));
    }

    public function storeRole(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:60', 'unique:roles,name']], ['name.unique' => 'Role dengan nama ini sudah ada.']);
        Role::create(['name' => trim($data['name']), 'guard_name' => 'web']);

        return redirect()->route('access.index')->with('status', 'Role '.$data['name'].' dibuat. Centang akses yang boleh dipakainya.');
    }

    public function updateRole(Request $request, Role $role): RedirectResponse
    {
        abort_if(in_array($role->name, self::BUILT_IN, true), 403, 'Role bawaan tidak bisa diganti namanya.');
        $this->guardPowerful($request->user(), $role);
        $data = $request->validate(['name' => ['required', 'string', 'max:60', Rule::unique('roles', 'name')->ignore($role)]], ['name.unique' => 'Role dengan nama ini sudah ada.']);
        $role->update(['name' => trim($data['name'])]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return back()->with('status', 'Nama role diganti.');
    }

    public function destroyRole(Request $request, Role $role): RedirectResponse
    {
        abort_if(in_array($role->name, self::BUILT_IN, true), 403, 'Role bawaan tidak bisa dihapus.');
        $this->guardPowerful($request->user(), $role);
        if ($role->users()->exists()) {
            throw ValidationException::withMessages(['role' => 'Role '.$role->name.' masih dipakai '.$role->users()->count().' akun. Pindahkan dulu akun-akun itu.']);
        }
        $role->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return back()->with('status', 'Role dihapus.');
    }

    /** Give or take away roles on someone else's account. An empty list leaves the account with no role. */
    public function updateAccount(Request $request, User $account): RedirectResponse
    {
        $actor = $request->user();
        abort_if($account->is($actor), 403, 'Role akun sendiri tidak bisa diubah.');
        $data = $request->validate(['roles' => ['array'], 'roles.*' => ['string', Rule::exists('roles', 'name')]]);
        $assignable = self::assignableRoles($actor);
        $current = $account->getRoleNames();
        $wanted = collect($data['roles'] ?? []);
        $touched = $wanted->diff($current)->merge($current->diff($wanted));
        if ($touched->diff($assignable)->isNotEmpty()) {
            throw ValidationException::withMessages(['roles' => 'Role '.$touched->diff($assignable)->implode(', ').' hanya bisa diberikan atau dicabut oleh Super Admin.']);
        }
        if ($current->contains(self::SUPER) && ! $wanted->contains(self::SUPER) && User::role(self::SUPER)->count() <= 1) {
            throw ValidationException::withMessages(['roles' => 'Harus ada minimal satu Super Admin.']);
        }
        $account->syncRoles($wanted->all());

        return back()->with('status', 'Role '.$account->name.' diperbarui.');
    }

    /**
     * Roles this person may give or take away: everything for the Super Admin; for the others,
     * every role except Super Admin and roles that can themselves manage access.
     *
     * @return Collection<int, string>
     */
    public static function assignableRoles(User $actor): Collection
    {
        if (! $actor->can(self::MANAGE)) {
            return collect();
        }
        $roles = Role::with('permissions')->orderBy('id')->get();
        if ($actor->hasRole(self::SUPER)) {
            return $roles->pluck('name');
        }

        return $roles->reject(fn (Role $role) => $role->name === self::SUPER || $role->permissions->contains('name', self::MANAGE))->pluck('name')->values();
    }

    private function guardPowerful(User $actor, Role $role): void
    {
        abort_if(! $actor->hasRole(self::SUPER) && $role->hasPermissionTo(self::MANAGE), 403, 'Role ini hanya bisa diubah Super Admin.');
    }
}
