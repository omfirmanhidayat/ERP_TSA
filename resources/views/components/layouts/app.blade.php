@props(['title'])
@php
    $user = auth()->user();
    /** Opened from the Android app, which draws its own header and menu. */
    $embedded = (bool) session('embedded');
    $is = fn (string ...$names) => request()->routeIs(...$names);
    $feature = fn (string $slug) => request()->routeIs('hris.feature') && request()->route('slug') === $slug;
    $employeeArea = $user->can('viewAny', App\Models\Employee::class);
    $boardArea = $user->can('hris.attendance.view') || $user->can('hris.team.view');
    $settings = $user->can('hris.settings.manage');
    $newCandidates = $user->can('hris.employee.manage') ? \App\Models\RecruitmentCandidate::where('status', 'new')->count() : 0;

    $menu = [
        '' => [
            ['Overview', 'home', route('hris.index'), $is('hris.index'), $employeeArea],
            ['Absensi saya', 'clock', route('hris.me'), $is('hris.me'), (bool) $user->employee],
            ['Slip gaji saya', 'receipt', route('hris.me.payslips'), $is('hris.me.payslips'), (bool) $user->employee],
            [$user->can('hris.employee.view') ? 'Karyawan' : 'Tim saya', 'users', route('hris.employees.index'), $is('hris.employees.*'), $employeeArea],
            ['Calon karyawan', 'user', route('hris.recruitment.index'), $is('hris.recruitment.*'), $user->can('hris.employee.manage'), $newCandidates],
            ['Alur proses', 'flow', route('hris.guide'), $is('hris.guide'), true],
        ],
        'Kehadiran' => [
            ['Harian', 'list', route('hris.attendance.index'), $is('hris.attendance.index', 'hris.attendance.show'), $boardArea],
            ['Rekap bulanan', 'grid', route('hris.attendance.recap'), $is('hris.attendance.recap'), $boardArea],
            ['Koreksi', 'edit', route('hris.attendance.corrections'), $is('hris.attendance.corrections'), $user->can('hris.attendance.manage') || $user->can('hris.team.view'), $pendingCorrections],
        ],
        'Pengajuan' => [
            ['Persetujuan', 'inbox', route('hris.approvals.inbox'), $is('hris.approvals.inbox'), $settings || $pendingApprovals > 0, $pendingApprovals],
            ['Cuti', 'calendar', route('hris.feature', 'leave'), $feature('leave'), \App\Services\EmployeeRequestAccess::canView($user, 'leave')],
            ['Izin', 'door', route('hris.feature', 'permit'), $feature('permit'), \App\Services\EmployeeRequestAccess::canView($user, 'permit')],
            ['Lembur', 'moon', route('hris.feature', 'overtime'), $feature('overtime'), \App\Services\EmployeeRequestAccess::canView($user, 'overtime')],
            ['Kasbon', 'wallet', route('hris.cash-advances.index'), $is('hris.cash-advances.*'), \App\Services\EmployeeRequestAccess::canView($user, 'cash_advance')],
        ],
        'Penggajian' => [
            ['Periode gaji', 'bank', route('hris.payroll.index'), $is('hris.payroll.*'), $user->can('hris.payroll.view')],
            ['Komponen gaji', 'sliders', route('hris.payroll-components.index'), $is('hris.payroll-components.*'), $settings],
            ['BPJS & PPh 21', 'scale', route('hris.payroll-rules.index'), $is('hris.payroll-rules.*'), $settings],
        ],
        'Pengaturan' => [
            ['Jabatan & unit', 'tag', route('hris.positions.index'), $is('hris.positions.*'), $settings],
            ['Unit organisasi', 'building', route('hris.feature', 'organization'), $feature('organization'), ! $settings && $user->can('hris.master_data.view')],
            ['Lokasi kerja', 'pin', route('hris.work-sites.index'), $is('hris.work-sites.*'), $user->can('hris.work_sites.manage'), $employeesWithoutSite ?? 0],
            ['Jam kerja & libur', 'clock', route('hris.work-shifts.index'), $is('hris.work-shifts.*'), $settings, $employeesWithoutShift ?? 0],
            ['Jenis izin & cuti', 'door', route('hris.request-types.index'), $is('hris.request-types.*'), $settings],
            ['Alur persetujuan', 'route', route('hris.approvals.index'), $is('hris.approvals.index'), $settings],
        ],
    ];
    $unreadCount = $user->unreadNotifications()->count();
    $notices = $user->notifications()->limit(8)->get();
    $module = match (true) { request()->routeIs('asset.*') => 'asset', request()->routeIs('inventory.*') => 'inventory', request()->routeIs('accounting.*') => 'accounting', request()->routeIs('project.*') => 'project', request()->routeIs('report.*') => 'report', request()->routeIs('chat.*') => 'chat', request()->routeIs('superuser.*', 'access.*') => 'superuser', default => 'hris' };
    /** Chat is a feature beside the modules: full width, without the module menu. */
    $isChat = $module === 'chat';
    $assetLanding = \App\Services\AssetAccess::landing($user);
    if ($module === 'asset') {
        $seesAssets = $user->can('asset.view');
        $transactionType = request()->route('type') ?? request()->route('transaction')?->type;
        $transactions = fn (string $type) => request()->routeIs('asset.transactions.*') && $transactionType === $type;
        $menu = [
            '' => [
                ['Overview', 'home', route('asset.index'), $is('asset.index'), $user->can('asset.overview')],
                ['Aset saya', 'box', route('asset.mine'), $is('asset.mine'), \App\Services\AssetAccess::own($user)],
                ['Daftar aset', 'tag', route('asset.assets.index'), $is('asset.assets.*'), $seesAssets],
                ['Permintaan aset', 'inbox', route('asset.requests'), $is('asset.requests'), \App\Services\AssetAccess::seesRequests($user), $assetRequestsWaiting],
                ['Alur proses', 'flow', route('asset.guide'), $is('asset.guide'), true],
            ],
            'Transaksi' => [
                ['Aset masuk', 'arrow-in', route('asset.transactions.index', 'in'), $transactions('in'), \App\Services\AssetAccess::transaction($user, 'in')],
                ['Aset keluar', 'arrow-out', route('asset.transactions.index', 'out'), $transactions('out'), \App\Services\AssetAccess::transaction($user, 'out')],
                ['Serah terima karyawan', 'handover', route('asset.transactions.index', 'assignment'), $transactions('assignment'), \App\Services\AssetAccess::transaction($user, 'assignment')],
                ['Penyesuaian', 'sliders', route('asset.transactions.index', 'adjustment'), $transactions('adjustment'), \App\Services\AssetAccess::transaction($user, 'adjustment')],
                ['Aset hilang', 'warn', route('asset.transactions.index', 'lost'), $transactions('lost'), \App\Services\AssetAccess::transaction($user, 'lost')],
                ['Depresiasi', 'trend-down', route('asset.depreciation'), $is('asset.depreciation'), \App\Services\AssetAccess::depreciation($user)],
            ],
            'Pengaturan' => [
                ['Kategori item', 'grid', route('asset.categories'), $is('asset.categories'), \App\Services\AssetAccess::master($user, 'categories')],
                ['Item aset', 'box', route('asset.items'), $is('asset.items'), \App\Services\AssetAccess::master($user, 'items')],
                ['Aset cabang', 'building', route('asset.branches'), $is('asset.branches'), \App\Services\AssetAccess::master($user, 'branches')],
            ],
        ];
    }
    if ($module === 'inventory') {
        $canInvMaster = \App\Services\InventoryAccess::can($user, 'inventory.master.view');
        $canInvTx = \App\Services\InventoryAccess::can($user, 'inventory.transactions.view');
        $canInvScan = \App\Services\InventoryAccess::can($user, 'inventory.scanner.use') || \App\Services\InventoryAccess::can($user, 'inventory.scanner.approve');
        $canInvReq = \App\Services\InventoryAccess::can($user, 'inventory.requests.view');
        $canInvReports = \App\Services\InventoryAccess::can($user, 'inventory.reports.view');
        $canInvSettings = \App\Services\InventoryAccess::can($user, 'inventory.settings.manage');
        $menu = [
            '' => [
                ['Overview', 'home', route('inventory.index'), $is('inventory.index'), true],
                ['Alur proses', 'flow', route('inventory.guide'), $is('inventory.guide'), true],
            ],
            'Master Data' => [
                ['Barang / Item', 'box', route('inventory.master.items'), $is('inventory.master.items'), $canInvMaster],
                ['Kategori & Sub-kategori', 'tag', route('inventory.master.categories'), $is('inventory.master.categories'), $canInvMaster],
                ['Satuan (UoM) & Konversi', 'scale', route('inventory.master.uoms'), $is('inventory.master.uoms'), $canInvMaster],
                ['Gudang, Rak & Bin', 'building', route('inventory.master.warehouses'), $is('inventory.master.warehouses'), $canInvMaster],
                ['Supplier', 'users', route('inventory.master.suppliers'), $is('inventory.master.suppliers'), $canInvMaster],
            ],
            'Transaksi Stok' => [
                ['Barang Masuk (GRN)', 'arrow-in', route('inventory.transactions.grn'), $is('inventory.transactions.grn'), $canInvTx],
                ['Scanner Barcode Gudang', 'camera', route('inventory.scanner.index'), $is('inventory.scanner.*'), $canInvScan],
                ['Barang Keluar', 'arrow-out', route('inventory.transactions.issue'), $is('inventory.transactions.issue'), $canInvTx],
                ['Transfer Antar Gudang', 'route', route('inventory.transactions.transfer'), $is('inventory.transactions.transfer'), $canInvTx],
                ['Retur Barang', 'handover', route('inventory.transactions.return'), $is('inventory.transactions.return'), $canInvTx],
                ['Stock Adjustment', 'sliders', route('inventory.transactions.adjustment'), $is('inventory.transactions.adjustment'), $canInvTx],
                ['Stock Opname', 'list', route('inventory.transactions.opname'), $is('inventory.transactions.opname*'), $canInvTx],
            ],
            'Permintaan & Pembelian' => [
                ['Material & Purchase Request', 'inbox', route('inventory.requests.index'), $is('inventory.requests.*'), $canInvReq, $pendingInventoryApprovals ?? 0],
                ['Purchase Order (PO)', 'receipt', route('inventory.purchase-orders.index'), $is('inventory.purchase-orders.*'), $canInvReq],
            ],
            'Monitoring & Laporan' => [
                ['Stok Saat Ini', 'grid', route('inventory.reports.current-stock'), $is('inventory.reports.current-stock'), $canInvReports],
                ['Kartu Stok', 'list', route('inventory.reports.stock-card'), $is('inventory.reports.stock-card'), $canInvReports],
                ['Reorder Alert', 'warn', route('inventory.reports.reorder-alerts'), $is('inventory.reports.reorder-alerts'), $canInvReports],
                ['Laporan Mutasi', 'activity', route('inventory.reports.mutations'), $is('inventory.reports.mutations'), $canInvReports],
                ['Nilai Persediaan (FIFO/Avg)', 'bank', route('inventory.reports.valuation'), $is('inventory.reports.valuation'), $canInvReports],
                ['Pemakaian Project/Teknisi', 'users', route('inventory.reports.usage'), $is('inventory.reports.usage'), $canInvReports],
                ['Aging / Slow Moving', 'clock', route('inventory.reports.aging'), $is('inventory.reports.aging'), $canInvReports],
            ],
            'Pengaturan' => [
                ['Pengaturan Inventory', 'sliders', route('inventory.settings.index'), $is('inventory.settings.*'), $canInvSettings],
                ['Log Aktivitas Inventory', 'activity', route('inventory.activity'), $is('inventory.activity'), $canInvSettings],
            ],
        ];
    }
    if ($module === 'accounting') {
        $menu = [
            '' => [
                ['Overview', 'home', route('accounting.index'), $is('accounting.index'), true],
                ['Alur proses', 'flow', route('accounting.guide'), $is('accounting.guide'), true],
            ],
        ];
        $accountingGroups = [
            'Transaksi' => ['ledger', 'payables', 'receivables', 'invoicing', 'cash-bank', 'petty-cash', 'tax'],
            'Pencatatan laporan' => [...array_keys(App\Services\AccountingEntryTemplates::MENUS), 'asset-disposal'],
            'Analisis' => ['budgeting', 'reports'],
        ];
        foreach ($accountingGroups as $group => $keys) {
            foreach ($keys as $key) {
                [$label, $icon] = App\Http\Controllers\AccountingController::SECTIONS[$key];
                $active = match ($key) {
                    'reports' => $is('accounting.reports'),
                    'asset-disposal' => $is('accounting.assets.disposals*'),
                    default => $is('accounting.section') && request()->route('section') === $key,
                };
                $destination = $key === 'asset-disposal' ? route('accounting.assets.disposals') : route('accounting.section', $key);
                $menu[$group][] = [$label, $icon, $destination, $active, App\Services\AccountingAccess::canView($user, $key)];
            }
        }
    }
    if ($module === 'project') {
        $menu = [
            '' => [
                ['Overview', 'home', route('project.index'), $is('project.index'), $user->can('project.view')],
            ],
            'Lapangan' => [
                ['WO Saya', 'inbox', route('project.my-orders'), $is('project.my-orders') || (request()->routeIs('project.orders.show') && request()->boolean('mine')), $user->can('project.orders.work')],
            ],
            'Manajemen project' => [
                ['Daftar Project', 'list', route('project.projects'), $is('project.projects', 'project.show', 'project.edit', 'project.create', 'project.milestones.edit') || (request()->routeIs('project.orders.show') && ! request()->boolean('mine')), $user->can('project.view')],
                ['RAB', 'wallet', route('project.rab.index'), $is('project.rab.*'), $user->can('accounting.view') && $user->can('project.amounts.view') && app(App\Services\ModuleConnections::class)->linked('accounting', 'project')],
                ['Alur proses', 'flow', route('project.guide'), $is('project.guide'), $user->can('project.view')],
            ],
            'Pengaturan' => [
                ['Client, Jenis & Template', 'sliders', route('project.settings'), $is('project.settings*'), $user->can('project.settings.manage')],
            ],
        ];
    }
    if ($module === 'report') {
        [$organizationReports, $attendanceReports, $requestReports, $payrollReports] = array_map(fn (string $permission) => $user->can($permission), App\Services\ReportPages::PERMISSIONS);
        $requestReport = fn (string $type) => request()->routeIs('report.requests') && request()->route('type') === $type;
        $menu = [
            '' => [
                ['Overview', 'home', route('report.index'), $is('report.index'), true],
            ],
            'Organisasi' => [
                ['Rank jabatan', 'list', route('report.ranks'), $is('report.ranks'), $organizationReports],
                ['Struktur per jabatan', 'flow', route('report.structure.positions'), $is('report.structure.positions'), $organizationReports],
                ['Struktur per karyawan', 'users', route('report.structure.employees'), $is('report.structure.employees'), $organizationReports],
            ],
            'HRIS' => [
                ['Kehadiran', 'clock', route('report.attendance'), $is('report.attendance'), $attendanceReports],
                ['Foto karyawan & absensi', 'camera', route('report.photos'), $is('report.photos'), $attendanceReports],
                ['Cuti', 'calendar', route('report.requests', 'leave'), $requestReport('leave'), $requestReports],
                ['Izin', 'door', route('report.requests', 'permit'), $requestReport('permit'), $requestReports],
                ['Lembur', 'moon', route('report.requests', 'overtime'), $requestReport('overtime'), $requestReports],
                ['Kasbon & payroll', 'wallet', route('report.cash-payroll'), $is('report.cash-payroll'), $payrollReports],
            ],
            'Project' => [
                ['Laporan Project', 'flow', route('report.projects'), $is('report.projects'), App\Models\Project::available($user)],
            ],
        ];
    }
    if ($module === 'superuser' && $user->can('superuser')) {
        $menu = [
            '' => [
                ['Ringkasan', 'home', route('superuser.index'), $is('superuser.index'), true],
            ],
            'Merek & tampilan' => [
                ['Identitas perusahaan', 'building', route('superuser.identity'), $is('superuser.identity'), true],
                ['Logo & warna', 'image', route('superuser.appearance'), $is('superuser.appearance'), true],
                ['Teks & pengumuman', 'megaphone', route('superuser.texts'), $is('superuser.texts'), true],
                ['Latar chat', 'chat', route('superuser.chat-background'), $is('superuser.chat-background'), true],
                ['Latar halaman masuk', 'lock', route('superuser.login-background'), $is('superuser.login-background'), true],
            ],
            'Sistem' => [
                ['Role & akses', 'key', route('access.index'), $is('access.*'), $user->can('access.manage')],
                ['Modul', 'grid', route('superuser.modules'), $is('superuser.modules'), true],
                ['Pengaturan Project', 'flow', route('superuser.project-options'), $is('superuser.project-options'), true],
                ['Foto absen', 'camera', route('superuser.attendance-photos'), $is('superuser.attendance-photos'), true],
                ['Aplikasi mobile', 'phone', route('superuser.mobile-app'), $is('superuser.mobile-app'), true],
            ],
            'Data' => [
                ['Database', 'database', route('superuser.database.index'), $is('superuser.database.*'), true],
                ['Backup database', 'download', route('superuser.database-backups'), $is('superuser.database-backups*'), true],
                ['Arsip data', 'box', route('superuser.data-archive'), $is('superuser.data-archive*'), true],
                ['Data dummy', 'sparkle', route('superuser.demo-data'), $is('superuser.demo-data*'), true],
                ['Diagram database', 'flow', route('superuser.diagram'), $is('superuser.diagram'), true],
                ['Log aktivitas', 'activity', route('superuser.activity'), $is('superuser.activity'), true],
            ],
        ];
    }
    if ($module === 'superuser' && ! $user->can('superuser')) {
        $menu = ['Akses' => [['Role & akses', 'key', route('access.index'), $is('access.*'), $user->can('access.manage')]]];
    }
    $menu = array_filter(array_map(fn ($items) => array_filter($items, fn ($item) => $item[4]), $menu));
    $installed = app(App\Services\ModuleRegistry::class);
    $modules = [
        'hris' => ['HRIS', $employeeArea ? route('hris.index') : route('hris.me'), $employeeArea || $user->employee || $boardArea],
        'asset' => ['Aset', $assetLanding ?? route('asset.guide'), $assetLanding !== null],
        'report' => ['Laporan', Route::has('report.index') ? route('report.index') : null, Route::has('report.index') && $user->can('report.access')],
    ];
    /* A module added later joins the picker by itself when it has an "<alias>.index" route. */
    foreach ($installed->all() as $installedModule) {
        if (! isset($modules[$installedModule['alias']]) && Route::has($installedModule['alias'].'.index')) {
            $modules[$installedModule['alias']] = [$installedModule['label'], route($installedModule['alias'].'.index'), ! $installedModule['permission'] || $user->can($installedModule['permission'])];
        }
    }
    if (isset($modules['project']) && ! $modules['project'][2] && $user->can('project.orders.work')) {
        $modules['project'] = [$modules['project'][0], route('project.my-orders'), true];
    }
    $modules['superuser'] = ['Portal superuser', $user->can('superuser') ? route('superuser.index') : route('access.index'), $user->canAny(['superuser', 'access.manage'])];
    $modules = array_filter($modules, fn ($entry, $key) => $entry[2] && $installed->isActive($key), ARRAY_FILTER_USE_BOTH);
    $moduleIcon = ['hris' => 'users', 'asset' => 'box', 'inventory' => 'box', 'accounting' => 'bank', 'project' => 'flow', 'report' => 'report', 'chat' => 'chat', 'superuser' => 'shield'][$module] ?? 'grid';
    $moduleName = $isChat ? 'Chat' : ($modules[$module][0] ?? 'HRIS');
    /** Where this page sits, shown beside the module: group › page, then the page title when it is a detail page. */
    $crumbs = [];
    foreach ($menu as $heading => $items) {
        foreach ($items as $item) {
            if ($item[3]) {
                $crumbs = array_values(array_filter([$heading, $item[0]]));
                break 2;
            }
        }
    }
    if ($crumbs === [] || end($crumbs) !== $title) {
        $crumbs[] = $title;
    }
@endphp
<!DOCTYPE html>
<html lang="id" class="group/root">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $isChat ? $title : $title.' · '.(['asset' => 'Aset', 'inventory' => 'Inventory', 'report' => 'Laporan', 'accounting' => 'Accounting', 'project' => 'Project', 'superuser' => 'Portal superuser'][$module] ?? 'HRIS') }} · {{ $brand->appName() }}</title>
    <link rel="icon" href="{{ $brand->logoUrl() }}">
    @if ($embedded)<script>localStorage.setItem('theme', @js(session('embedded_theme', 'light')));</script>@endif
    @include('partials.theme')
    <script>if (localStorage.getItem('nav') === 'collapsed') document.documentElement.setAttribute('data-nav-collapsed', '');</script>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @if ($accent = $brand->accentCss())<style>{{ $accent }}</style>@endif
    @if ($chatWallpaper = $brand->chatBackgroundCss())<style>{{ $chatWallpaper }}</style>@endif
</head>
<body data-module="{{ $module }}">
    <a href="#isi" class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-50 focus:rounded focus:bg-surface focus:p-3">Langsung ke isi</a>

    @unless ($embedded)
    <header class="sticky top-0 z-30 flex h-12 items-center gap-1.5 border-b border-line-2 bg-surface px-2.5 sm:gap-2.5 sm:px-4">
        @unless ($isChat)
        <button type="button" data-nav-toggle class="btn-icon shrink-0 lg:hidden" aria-label="Buka menu"><x-icon name="menu" /></button>
        @endunless
        <a href="{{ $modules[$module][1] ?? route('hris.me') }}" class="shrink-0" aria-label="{{ $brand->company() }}"><x-brand-logo :height="28" class="max-w-24 sm:max-w-36" /></a>
        <span class="hidden h-5 w-px bg-line sm:block"></span>
        <details data-menu class="relative min-w-0">
            <summary class="flex h-9 items-center gap-1.5 rounded-full bg-fiber-soft py-1 pr-2 pl-2.5 text-fiber-ink ring-1 ring-fiber/15 hover:bg-fiber-soft/70 sm:gap-2 sm:pl-3" title="Ganti modul">
                <x-icon :name="$moduleIcon" class="size-4 shrink-0" />
                <span class="min-w-0 leading-none"><span class="hidden text-[10px] font-medium tracking-wide whitespace-nowrap uppercase opacity-75 sm:block">{{ $isChat ? 'Fitur' : 'Modul aktif' }}</span><span class="block max-w-28 truncate text-[13px] font-bold sm:max-w-none">{{ $moduleName }}</span></span>
                <x-icon name="down" class="size-4 shrink-0 opacity-70" />
            </summary>
            <div data-prefetch class="absolute left-0 z-40 mt-1 w-[min(15rem,calc(100vw-1rem))] rounded-lg border border-line bg-surface p-1.5 shadow-lg shadow-navy/10">
                @foreach ($modules as $key => [$name, $href])
                    <a href="{{ $href }}" @class(['flex items-center justify-between rounded-full px-3 py-1.5 text-[13px] font-medium', 'bg-fiber-soft' => $key === $module, 'hover:bg-mist' => $key !== $module])>{{ $name }}@if ($key === $module)<x-icon name="check" class="size-4 text-fiber" />@endif</a>
                @endforeach
                @if ($brand->lines('upcoming_modules'))<p class="px-3 pt-3 pb-1 text-xs text-muted">Belum tersedia</p>@endif
                @foreach ($brand->lines('upcoming_modules') as $upcoming)
                    <span class="block px-3 py-1 text-[13px] text-muted">{{ $upcoming }}</span>
                @endforeach
            </div>
        </details>
        <nav aria-label="Posisi halaman" class="hidden min-w-0 items-center gap-1 text-[13px] md:flex">
            @foreach ($crumbs as $crumb)
                <x-icon name="right" class="size-3.5 shrink-0 text-muted" />
                <span @class(['truncate', 'font-semibold text-ink' => $loop->last, 'text-muted' => ! $loop->last]) @if ($loop->last) aria-current="page" @endif>{{ $crumb }}</span>
            @endforeach
        </nav>
        <a href="{{ route('chat.index') }}" data-chat-link @class(['relative ml-auto flex size-8 items-center justify-center rounded-full hover:bg-pill hover:text-ink', 'text-[#00a884]' => $isChat, 'text-muted' => ! $isChat]) title="Chat">
            <x-icon name="chat" />
            <span data-chat-badge hidden class="num absolute -top-0.5 -right-0.5 min-w-4 rounded-full bg-[#25d366] px-1 text-center text-[10px] leading-4 font-bold text-white"></span>
            <span class="sr-only">Chat</span>
        </a>
        <details data-menu class="relative">
            <summary class="relative flex size-8 items-center justify-center rounded-full text-muted hover:bg-pill hover:text-ink" title="Notifikasi">
                <x-icon name="bell" />
                @if ($unreadCount > 0)<span class="num absolute -top-0.5 -right-0.5 min-w-4 rounded-full bg-danger px-1 text-center text-[10px] leading-4 font-bold text-white">{{ $unreadCount > 9 ? '9+' : $unreadCount }}</span>@endif
                <span class="sr-only">Notifikasi, {{ $unreadCount }} belum dibaca</span>
            </summary>
            <div class="absolute right-0 z-40 mt-1 w-[min(20rem,calc(100vw-1rem))] rounded-lg border border-line bg-surface shadow-lg shadow-navy/10">
                <div class="flex items-center justify-between border-b border-line-2 px-3 py-2">
                    <p class="text-[13px] font-semibold">Notifikasi</p>
                    @if ($unreadCount > 0)<form method="POST" action="{{ route('notifications.read') }}">@csrf<button class="text-xs font-semibold text-fiber-ink hover:underline">Tandai sudah dibaca</button></form>@endif
                </div>
                <ul class="max-h-96 divide-y divide-line-2 overflow-y-auto">
                    @forelse ($notices as $notice)
                        <li><a href="{{ route('notifications.open', $notice->id) }}" @class(['flex gap-2.5 px-3 py-2.5 text-[13px] hover:bg-mist', 'bg-fiber-soft/40' => ! $notice->read_at])>
                            <span @class(['mt-1.5 size-2 shrink-0 rounded-full', 'bg-fiber' => ! $notice->read_at, 'bg-transparent' => $notice->read_at])></span>
                            <span class="min-w-0"><b class="block font-semibold">{{ $notice->data['title'] ?? '' }}</b><span class="block text-muted">{{ $notice->data['body'] ?? '' }}</span><span class="block text-xs text-muted">{{ $notice->created_at->diffForHumans() }}</span></span>
                        </a></li>
                    @empty
                        <li class="px-3 py-8 text-center text-[13px] text-muted">Belum ada notifikasi.</li>
                    @endforelse
                </ul>
            </div>
        </details>
        <details data-menu class="relative">
            <summary class="flex items-center gap-2.5 rounded-full py-1 pr-1 pl-3 hover:bg-pill">
                <span class="hidden text-right leading-tight sm:block"><span class="block text-[13px] font-semibold">{{ $user->name }}</span><span class="block text-xs text-muted">{{ $user->primaryRoleName() ?? 'Tanpa role' }}</span></span>
                <span class="flex size-7 items-center justify-center rounded-full bg-fiber-soft text-xs font-bold text-fiber-ink">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</span>
                <span class="sr-only">Menu akun</span>
            </summary>
            <div class="absolute right-0 z-40 mt-1 w-[min(14rem,calc(100vw-1rem))] rounded-lg border border-line bg-surface p-1.5 shadow-lg shadow-navy/10">
                <p class="px-3 pt-1.5 pb-2 text-xs text-muted">Masuk sebagai <span class="font-semibold text-ink">{{ $user->username }}</span></p>
                @if ($user->employee)<a href="{{ route('hris.employees.show', $user->employee) }}" class="block rounded-full px-3 py-1.5 text-[13px] font-medium hover:bg-pill">Data saya</a>@endif
                @if ($user->employee)<a href="{{ route('hris.me.profile') }}" class="block rounded-full px-3 py-1.5 text-[13px] font-medium hover:bg-pill">Ubah kontak &amp; data pribadi</a>@endif
                <a href="{{ route('account.password') }}" class="block rounded-full px-3 py-1.5 text-[13px] font-medium hover:bg-pill">Foto profil &amp; password</a>
                @can('superuser')<a href="{{ route('superuser.index') }}" class="flex items-center gap-2 rounded-full px-3 py-1.5 text-[13px] font-medium hover:bg-pill"><x-icon name="shield" class="size-4 text-fiber-ink" />Portal superuser</a>@endcan
                @if (app(App\Services\MobileAppRelease::class)->current())<a href="{{ route('mobile-app.download') }}" class="flex items-center gap-2 rounded-full px-3 py-1.5 text-[13px] font-medium hover:bg-pill"><x-icon name="download" class="size-4 text-fiber-ink" />Unduh aplikasi Android</a>@endif
                <div class="px-3 pt-2 pb-2"><p class="mb-1.5 text-xs text-muted">Tampilan</p><x-theme-switch class="w-full" compact /></div>
                <form method="POST" action="{{ route('logout') }}" class="border-t border-line-2 pt-1">@csrf<button class="block w-full rounded-full px-3 py-1.5 text-left text-[13px] font-medium hover:bg-pill">Keluar</button></form>
            </div>
        </details>
    </header>

    <div data-chat-poll data-url="{{ route('chat.poll') }}" data-chat-url="{{ route('chat.index') }}" hidden></div>
    <div data-chat-bubbles class="chat-bubbles" aria-live="polite"></div>
    @unless ($isChat)
    <div data-chat-widget data-base="{{ url('/chat/data') }}" data-chat-url="{{ route('chat.index') }}"></div>
    @endunless
    @unless ($isChat)
    <div data-nav-toggle class="fixed inset-0 z-30 hidden bg-navy/45 group-data-[nav-open]/root:block lg:hidden!"></div>
    <aside class="sidebar fixed top-0 bottom-0 left-0 z-40 flex w-64 -translate-x-full flex-col border-r border-line-2 bg-surface p-2.5 transition-[translate,width] group-data-[nav-open]/root:translate-x-0 lg:top-14 lg:bottom-2 lg:left-2 lg:z-20 lg:w-60 lg:translate-x-0 lg:rounded-2xl lg:border lg:shadow-lg lg:shadow-navy/5 lg:group-data-[nav-collapsed]/root:w-16 lg:group-data-[nav-collapsed]/root:px-2">
        @unless ($isChat)
            <button type="button" data-nav-collapse class="nav-collapse absolute top-5 -right-3 z-10 hidden size-6 items-center justify-center rounded-full border border-line bg-surface text-muted shadow-sm shadow-navy/10 hover:border-fiber/40 hover:text-fiber lg:inline-flex" aria-label="Ciutkan menu" title="Ciutkan menu" aria-expanded="true"><x-icon name="left" class="size-3.5 transition-transform" /></button>
        @endunless
        <div class="nav-profile flex shrink-0 items-center gap-2.5 rounded-xl px-1.5 py-1.5">
            <span class="relative shrink-0">
                @if ($user->employee)<x-avatar :employee="$user->employee" class="size-9!" />@else<span class="inline-flex size-9 items-center justify-center rounded-full bg-fiber-soft text-xs font-bold text-navy-2" aria-hidden="true">{{ Str::upper(Str::substr($user->name, 0, 2)) }}</span>@endif
                <span class="absolute right-0 bottom-0 size-2.5 rounded-full bg-ok ring-2 ring-surface" title="Online"></span>
            </span>
            <span class="nav-label min-w-0 leading-tight"><span class="block truncate text-[13.5px] font-semibold">{{ $user->name }}</span><span class="block truncate text-xs text-muted">{{ Str::headline($user->getRoleNames()->first() ?? 'Pengguna') }}</span></span>
        </div>
        <label class="nav-search relative mt-2 block shrink-0">
            <span class="sr-only">Cari menu</span>
            <x-icon name="search" class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted" />
            <input type="search" data-nav-search placeholder="Cari menu…" autocomplete="off" class="h-9 w-full rounded-full border border-line-2 bg-mist/60 pr-3 pl-9 text-[13px] outline-none placeholder:text-soft focus:border-fiber/50">
        </label>
        <nav aria-label="Menu {{ $moduleName }}" class="mt-2 min-h-0 flex-1 overflow-y-auto pr-0.5 [scrollbar-color:var(--color-line)_transparent] [scrollbar-width:thin]">
            @foreach ($menu as $heading => $items)
                @php($groupOpen = collect($items)->contains(fn ($item) => $item[3]))
                <div class="nav-section" @if ($heading) data-nav-section="{{ $module }}:{{ $heading }}" @endif @if ($groupOpen) data-has-current @endif>
                    @if ($heading)
                        <button type="button" class="nav-title nav-toggle" data-nav-group aria-controls="nav-group-{{ $loop->index }}" aria-expanded="true">
                            <span class="nav-label">{{ $heading }}</span>
                            @if (collect($items)->sum(fn ($item) => $item[5] ?? 0) > 0)<span class="nav-label nav-dot" aria-hidden="true"></span>@endif
                            <x-icon name="down" class="nav-label nav-chevron ml-auto size-3.5" />
                        </button>
                    @endif
                    <div class="nav-group" @if ($heading) id="nav-group-{{ $loop->index }}" @endif><div class="nav-group-inner">
                        @foreach ($items as $item)
                            <a href="{{ $item[2] }}" class="nav-item" title="{{ $item[0] }}" @if ($item[3]) aria-current="page" @endif>
                                <x-icon :name="$item[1]" class="size-4 shrink-0" /><span class="nav-label truncate">{{ $item[0] }}</span>
                                @if (($item[5] ?? 0) > 0)<span class="nav-badge num ml-auto rounded-full bg-danger px-1.5 text-[11px] leading-[18px] font-bold text-white">{{ $item[5] }}</span>@endif
                            </a>
                        @endforeach
                    </div></div>
                </div>
            @endforeach
            <p class="nav-empty hidden px-2.5 py-3 text-[13px] text-muted" data-nav-empty>Menu tidak ditemukan.</p>
        </nav>
        <div class="mt-2 shrink-0 border-t border-line-2 pt-2">
            <button type="button" class="nav-item w-full" data-theme-flip aria-pressed="false" title="Mode gelap">
                <x-icon name="moon" class="size-4 shrink-0" /><span class="nav-label">Mode gelap</span>
                <span class="nav-label nav-switch ml-auto" aria-hidden="true"></span>
            </button>
        </div>
    </aside>
    <script>
        (() => {
            const groups = [...document.querySelectorAll('[data-nav-section]')];
            if (!groups.length) return;
            const key = 'nav-open-group:' + groups[0].dataset.navSection.split(':', 1)[0];
            const saved = localStorage.getItem(key);
            const current = groups.find((section) => section.hasAttribute('data-has-current'))
                ?? (saved === '' ? null : groups.find((section) => section.dataset.navSection === saved) ?? groups[0]);
            groups.forEach((section) => {
                section.toggleAttribute('data-closed', section !== current);
                section.querySelector('[data-nav-group]').setAttribute('aria-expanded', String(section === current));
            });
        })();
    </script>
    @endunless
    @endunless

    <main id="isi" @class(['px-4 pt-4 pb-10' => ! $isChat, 'min-h-[calc(100dvh-3rem)] transition-[margin] lg:ml-[16.5rem] lg:px-6 lg:group-data-[nav-collapsed]/root:ml-20' => ! $embedded && ! $isChat, 'min-h-dvh' => $embedded])>
        <div @class(['mx-auto max-w-[1280px]' => ! $isChat])>
            @if (($announcement = $brand->get('announcement')) && ! $isChat)<p role="note" @class(['announcement mb-3 flex items-start gap-2.5 rounded-md border px-4 py-2.5 text-sm', 'is-'.$brand->get('announcement_tone')])><x-icon name="megaphone" class="mt-0.5 size-4" /><span>{{ $announcement }}</span></p>@endif
            @if (session('status'))<p role="status" class="mb-3 flex items-center gap-2.5 rounded-md border border-ok/25 bg-ok-soft px-4 py-2 text-[13px] font-medium text-ok"><x-icon name="check" />{{ session('status') }}</p>@endif
            @if ($errors->any())<p role="alert" class="mb-3 rounded-md border border-danger/25 bg-danger-soft px-4 py-2 text-[13px] font-medium text-danger">{{ $errors->count() > 1 ? 'Ada '.$errors->count().' isian yang perlu diperbaiki. ' : '' }}{{ $errors->first() }}</p>@endif
            {{ $slot }}
        </div>
    </main>

    <dialog id="panel" class="sheet" aria-label="Rincian absensi"><div data-panel-body></div></dialog>
    <dialog id="confirm" class="box confirm-dialog max-w-md!" aria-labelledby="confirm-title" data-tone="warn">
        <div class="confirm-bar" aria-hidden="true"></div>
        <form method="dialog" class="p-5 sm:p-6">
            <div class="flex items-start gap-3.5">
                <span class="confirm-icon" data-confirm-icon aria-hidden="true">
                    <span data-confirm-svg="warn"><x-icon name="warn" class="size-5" /></span>
                    <span data-confirm-svg="ok" hidden><x-icon name="check" class="size-5" /></span>
                    <span data-confirm-svg="danger" hidden><x-icon name="trash" class="size-5" /></span>
                    <span data-confirm-svg="info" hidden><x-icon name="bell" class="size-5" /></span>
                </span>
                <div class="min-w-0 flex-1 pt-0.5">
                    <h2 id="confirm-title" class="text-[15px] font-bold leading-snug text-ink" data-confirm-title>Konfirmasi</h2>
                    <p class="mt-1.5 text-[13px] leading-relaxed text-muted" data-confirm-text></p>
                </div>
            </div>
            <div class="mt-5 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <button value="no" class="btn justify-center" data-confirm-cancel>Batal</button>
                <button value="yes" class="btn btn-primary justify-center" data-confirm-accept>Lanjutkan</button>
            </div>
        </form>
    </dialog>
</body>
</html>
