<?php

namespace Database\Seeders;

use App\Models\Asset;
use App\Models\AssetBranch;
use App\Models\AssetCategory;
use App\Models\AssetItem;
use App\Models\AssetTransaction;
use App\Models\Employee;
use App\Models\User;
use App\Services\ApprovalFlow;
use App\Services\AssetLedger;
use App\Services\EmployeeRequests;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Random\Engine\Mt19937;
use Random\Randomizer;
use RuntimeException;
use Spatie\Permission\Models\Role;

/**
 * Asset demo: categories, branches and items a fiber contractor would keep, units bought over
 * almost three years, handed to employees, moved between basecamps, a year of depreciation, a
 * lost phone, a repair, a write-off, and employee requests in every state.
 *
 * Runs on its own against an existing demo database, and from DemoSeeder. Asset data is
 * rebuilt each time; categories, items and branches are updated in place.
 */
class AssetDemoSeeder extends Seeder
{
    /** code => name, description, method, fiscal group, months, residual % */
    private const CATEGORIES = [
        'LPT' => ['Laptop dan komputer', 'Laptop kerja dan workstation', 'straight_line', '1', 48, 0],
        'ALU' => ['Alat ukur fiber', 'OTDR dan optical power meter', 'declining_balance', '2', 96, 5],
        'SPL' => ['Alat splicing', 'Fusion splicer dan cleaver', 'straight_line', '1', 48, 5],
        'KMN' => ['Alat komunikasi', 'Ponsel operasional', 'straight_line', '1', 48, 0],
        'KND' => ['Kendaraan', 'Motor operasional teknisi', 'straight_line', '2', 96, 10],
        'PRK' => ['Perkakas dan APD', 'Tangga, helm, harness, sepatu keselamatan', 'straight_line', '1', 48, 0],
        'FUR' => ['Furnitur kantor', 'Meja dan kursi kerja', 'straight_line', '2', 96, 0],
    ];

    /** code => category, name, brand, model, unit, minimum stock, standard cost, requestable */
    private const ITEMS = [
        'LPT-14' => ['LPT', 'Laptop kerja 14 inci', 'Lenovo', 'ThinkPad E14 Gen 5', 'unit', 2, 12_400_000, true],
        'LPT-DRF' => ['LPT', 'Workstation drafter', 'Dell', 'Precision 3581', 'unit', 0, 23_800_000, false],
        'ALU-OTDR' => ['ALU', 'OTDR', 'EXFO', 'MaxTester 715D', 'unit', 0, 64_000_000, false],
        'ALU-OPM' => ['ALU', 'Optical power meter', 'Joinwit', 'JW3208', 'unit', 4, 1_850_000, true],
        'SPL-FS' => ['SPL', 'Fusion splicer', 'Fujikura', '41S', 'unit', 0, 68_500_000, false],
        'SPL-CLV' => ['SPL', 'Fiber cleaver', 'Fujikura', 'CT-30', 'unit', 1, 4_400_000, true],
        'KMN-HP' => ['KMN', 'Ponsel operasional', 'Samsung', 'Galaxy A35', 'unit', 3, 5_200_000, true],
        'KND-MTR' => ['KND', 'Motor operasional', 'Honda', 'Supra X 125', 'unit', 0, 20_750_000, false],
        'PRK-TGA' => ['PRK', 'Tangga teleskopik 6 meter', 'Krisbow', 'Telescopic 6m', 'unit', 1, 2_250_000, true],
        'PRK-APD' => ['PRK', 'Paket APD teknisi', null, 'Helm, harness, sepatu', 'paket', 5, 1_200_000, true],
        'FUR-MJ' => ['FUR', 'Meja dan kursi kerja', 'Informa', 'Set 120 cm', 'set', 0, 3_450_000, false],
    ];

    /** code => name, city, PIC employee number, warehouse */
    private const BRANCHES = [
        'GDG' => ['Gudang Pusat', 'Jakarta Selatan', 'TSA-0022', true],
        'KP' => ['Kantor Pusat', 'Jakarta Selatan', 'TSA-0021', false],
        'BT' => ['Basecamp Timur', 'Jakarta Timur', 'TSA-0008', false],
        'BB' => ['Basecamp Barat', 'Jakarta Barat', 'TSA-0015', false],
    ];

    private const PURCHASES = [
        ['lpt1', 34, 'LPT-14', 6, 11_900_000, 'GDG', 'PT Datascrip', 36],
        ['mtr-bt', 30, 'KND-MTR', 2, 20_750_000, 'BT', 'Dealer Honda Jakarta Timur', null],
        ['mtr-bb', 30, 'KND-MTR', 1, 20_750_000, 'BB', 'Dealer Honda Jakarta Barat', null],
        ['fs', 28, 'SPL-FS', 2, 68_500_000, 'GDG', 'PT Optik Fiber Nusantara', 24],
        ['otdr', 28, 'ALU-OTDR', 1, 64_000_000, 'GDG', 'PT Optik Fiber Nusantara', 24],
        ['opm-bt', 22, 'ALU-OPM', 3, 1_750_000, 'BT', 'Toko Fiber Optik Glodok', null],
        ['opm-bb', 22, 'ALU-OPM', 3, 1_750_000, 'BB', 'Toko Fiber Optik Glodok', null],
        ['clv-bt', 22, 'SPL-CLV', 2, 4_400_000, 'BT', 'Toko Fiber Optik Glodok', 12],
        ['clv-bb', 22, 'SPL-CLV', 2, 4_400_000, 'BB', 'Toko Fiber Optik Glodok', 12],
        ['hp-bt', 18, 'KMN-HP', 5, 4_950_000, 'BT', 'Erafone Corporate', 12],
        ['hp-bb', 18, 'KMN-HP', 5, 4_950_000, 'BB', 'Erafone Corporate', 12],
        ['tga-bt', 15, 'PRK-TGA', 2, 2_250_000, 'BT', 'Krisbow Cilandak', null],
        ['tga-bb', 15, 'PRK-TGA', 2, 2_250_000, 'BB', 'Krisbow Cilandak', null],
        ['apd-bt', 12, 'PRK-APD', 6, 1_200_000, 'BT', 'CV Safety Mandiri', null],
        ['apd-bb', 12, 'PRK-APD', 6, 1_200_000, 'BB', 'CV Safety Mandiri', null],
        ['apd-gdg', 12, 'PRK-APD', 8, 1_200_000, 'GDG', 'CV Safety Mandiri', null],
        ['lpt2', 9, 'LPT-14', 4, 12_400_000, 'GDG', 'PT Datascrip', 36],
        ['drf', 7, 'LPT-DRF', 2, 23_800_000, 'GDG', 'Dell Indonesia', 36],
        ['fur', 4, 'FUR-MJ', 8, 3_450_000, 'KP', 'Informa Business', null],
        ['hp2', 2, 'KMN-HP', 4, 5_200_000, 'GDG', 'Erafone Corporate', 12],
        ['opm2', 1, 'ALU-OPM', 2, 1_850_000, 'GDG', 'Toko Fiber Optik Glodok', null],
    ];

    private const REQUESTS = [
        ['TSA-0028', 'PRK-APD', 1, 6, 'Baru bergabung di tim galian, belum punya helm dan sepatu keselamatan.', 'fulfilled'],
        ['TSA-0025', 'KMN-HP', 1, 2, 'Untuk aplikasi survei dan foto titik tiang di lapangan.', 'approved'],
        ['TSA-0013', 'ALU-OPM', 1, 1, 'Power meter yang lama tidak akurat lagi saat cek redaman.', 'pending'],
        ['TSA-0014', 'KMN-HP', 1, 0, 'Untuk menerima order pemasangan dari aplikasi.', 'pending'],
        ['TSA-0032', 'LPT-14', 1, 9, 'Laptop pribadi sering dipakai untuk layanan pelanggan.', 'rejected'],
    ];

    /** @var array<string, Collection<int, int>> asset ids by purchase key */
    private array $bought = [];

    /** @var Collection<string, Employee> */
    private Collection $people;

    /** @var array<string, int> */
    private array $branches = [];

    private User $warehouse;

    public function __construct(private readonly AssetLedger $ledger, private readonly ApprovalFlow $flow, private readonly EmployeeRequests $desk) {}

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('AssetDemoSeeder hanya untuk lingkungan lokal.');
        }
        $this->people = Employee::whereIn('employee_number', array_map(fn (int $n) => sprintf('TSA-%04d', $n), range(1, 35)))->get()->keyBy('employee_number');
        if ($this->people->count() < 30) {
            $this->command?->warn('Data demo aset dilewati: jalankan DemoSeeder lebih dulu.');

            return;
        }
        if (! Role::where('name', 'Warehouse')->exists()) {
            $this->call(RoleSeeder::class);
        }
        $this->call(HrisApprovalWorkflowSeeder::class);
        $this->accounts();
        mt_srand(20261206);

        DB::transaction(function () {
            $this->clear();
            $this->references();
            $this->history();
            $this->requests();
        });
        $this->command?->info('Data demo aset siap: '.Asset::count().' unit di '.count(self::BRANCHES).' cabang.');
    }

    /** Finance and warehouse logins, also on a demo database seeded before these roles existed. */
    private function accounts(): void
    {
        foreach (['TSA-0004' => ['finance.demo', 'Finance'], 'TSA-0022' => ['warehouse.demo', 'Warehouse']] as $number => [$username, $role]) {
            $user = $this->people[$number]->user;
            if ($user && str_ends_with($user->email, DemoSeeder::DOMAIN)) {
                if (! User::where('username', $username)->whereKeyNot($user->id)->exists()) {
                    $user->update(['username' => $username]);
                }
                $user->syncRoles($user->getRoleNames()->reject(fn (string $name) => $name === 'Karyawan')->prepend($role)->unique()->values()->all());
            }
        }
        $this->warehouse = $this->people['TSA-0022']->user()->first() ?? User::role('Super Admin')->orderBy('id')->firstOrFail();
    }

    private function clear(): void
    {
        DB::table('approval_requests')->where('request_type', 'asset')->delete();
        DB::table('asset_transaction_lines')->delete();
        DB::table('asset_transactions')->delete();
        DB::table('asset_requests')->delete();
        DB::table('assets')->delete();
    }

    private function references(): void
    {
        foreach (self::CATEGORIES as $code => [$name, $description, $method, $group, $months, $residual]) {
            AssetCategory::updateOrCreate(['code' => $code], [
                'name' => $name, 'description' => $description, 'depreciation_method' => $method, 'fiscal_group' => $group,
                'useful_life_months' => $months, 'residual_percent' => $residual, 'is_active' => true,
            ]);
        }
        $categories = AssetCategory::pluck('id', 'code');
        foreach (self::ITEMS as $code => [$category, $name, $brand, $model, $unit, $minimum, $cost, $requestable]) {
            AssetItem::updateOrCreate(['code' => $code], [
                'asset_category_id' => $categories[$category], 'name' => $name, 'brand' => $brand, 'model' => $model, 'unit' => $unit,
                'min_stock' => $minimum, 'default_cost' => $cost, 'is_requestable' => $requestable, 'is_active' => true,
            ]);
        }
        foreach (self::BRANCHES as $code => [$name, $city, $pic, $warehouse]) {
            $this->branches[$code] = AssetBranch::updateOrCreate(['code' => $code], [
                'name' => $name, 'city' => $city, 'address' => 'Alamat contoh, ganti dengan alamat sebenarnya', 'pic_employee_id' => $this->people[$pic]->id,
                'phone' => '021-5550'.str_pad((string) (array_search($code, array_keys(self::BRANCHES), true) + 101), 3, '0', STR_PAD_LEFT), 'is_warehouse' => $warehouse, 'is_active' => true,
            ])->id;
        }
    }

    private function history(): void
    {
        foreach (self::PURCHASES as [$key, $monthsAgo, $item, $quantity, $cost, $branch, $supplier, $warranty]) {
            $this->receive($key, $this->day($monthsAgo), $item, $quantity, $cost, $branch, $supplier, $warranty);
        }

        $this->transfer($this->day(27, 3), [$this->take('fs', 0), $this->take('otdr', 0)], 'GDG', 'BB');
        $this->transfer($this->day(27, 4), [$this->take('fs', 1)], 'GDG', 'BT');

        foreach ([
            [33, 'GDG', 'lpt1', ['TSA-0002', 'TSA-0003', 'TSA-0004', 'TSA-0005', 'TSA-0021', 'TSA-0030']],
            [29, 'BT', 'mtr-bt', ['TSA-0012', 'TSA-0011']],
            [29, 'BB', 'mtr-bb', ['TSA-0016']],
            [26, 'BB', 'fs', ['TSA-0016']],
            [26, 'BB', 'otdr', ['TSA-0017']],
            [26, 'BT', 'fs', [1 => 'TSA-0008']],
            [21, 'BT', 'opm-bt', ['TSA-0012', 'TSA-0013']],
            [21, 'BB', 'opm-bb', ['TSA-0016', 'TSA-0017']],
            [21, 'BT', 'clv-bt', ['TSA-0012']],
            [21, 'BB', 'clv-bb', ['TSA-0016']],
            [17, 'BT', 'hp-bt', ['TSA-0008', 'TSA-0011', 'TSA-0012', 'TSA-0013']],
            [17, 'BB', 'hp-bb', ['TSA-0015', 'TSA-0016', 'TSA-0017', 'TSA-0018', 'TSA-0019']],
            [11, 'BT', 'apd-bt', ['TSA-0011', 'TSA-0012', 'TSA-0013', 'TSA-0014', 'TSA-0035']],
            [11, 'BB', 'apd-bb', ['TSA-0016', 'TSA-0017', 'TSA-0018', 'TSA-0019', 'TSA-0020']],
            [11, 'GDG', 'apd-gdg', ['TSA-0026', 'TSA-0027']],
            [8, 'GDG', 'lpt2', ['TSA-0023', 'TSA-0031', 'TSA-0022']],
            [6, 'GDG', 'drf', ['TSA-0024', 'TSA-0033']],
        ] as [$monthsAgo, $branch, $key, $holders]) {
            foreach ($holders as $index => $number) {
                $this->record('assignment', 'assign', $this->day($monthsAgo, $index), [
                    'asset_ids' => [$this->take($key, $index)], 'asset_branch_id' => $this->branches[$branch], 'employee_id' => $this->people[$number]->id, 'condition' => 'good',
                    'reference' => 'BAST/'.$number,
                ]);
            }
        }
        $returned = $this->take('lpt1', 4);
        $this->record('assignment', 'return', $this->day(9, 2), [
            'asset_ids' => [$returned], 'asset_branch_id' => $this->branches['GDG'], 'condition' => 'minor_damage',
            'notes' => 'Engsel layar retak. Karyawan memakai laptop pengganti dari divisi.',
        ]);

        $this->depreciation();

        $today = CarbonImmutable::today()->toDateString();
        $this->record('lost', 'theft', $today, [
            'asset_ids' => [$this->take('hp-bb', 3)], 'employee_id' => $this->people['TSA-0018']->id, 'total_value' => 1_000_000,
            'notes' => 'Ponsel hilang dari dasbor motor saat teknisi naik tiang di Kebon Jeruk. Laporan polisi sudah dibuat, ganti rugi sebagian sesuai kesepakatan.',
            'reference' => 'LP/1287/XII/2026',
        ]);
        $this->record('out', 'service', $today, ['asset_ids' => [$returned], 'asset_branch_id' => $this->branches['GDG'], 'counterparty' => 'Lenovo Exclusive Service Center Mangga Dua', 'reference' => 'SRV-55120']);
        $ladder = $this->take('tga-bt', 1);
        $this->record('adjustment', 'condition', $today, ['asset_ids' => [$ladder], 'condition' => 'major_damage', 'notes' => 'Kunci ruas patah, tidak aman dipakai.']);
        $this->record('out', 'disposal', $today, ['asset_ids' => [$ladder], 'asset_branch_id' => $this->branches['BT'], 'notes' => 'Rusak berat dan tidak ekonomis diperbaiki. Dibesituakan.']);
        $this->record('adjustment', 'condition', $today, ['asset_ids' => [$this->take('apd-bb', 4)], 'condition' => 'minor_damage', 'notes' => 'Harness aus di bagian tali bahu.']);
        $this->transfer($today, [$this->take('opm2', 0)], 'GDG', 'BB', false);
    }

    /**
     * Older months are carried in as an opening balance, as if moved from a previous system;
     * the last twelve are posted month by month.
     */
    private function depreciation(): void
    {
        $finance = $this->people['TSA-0004']->user()->first() ?? $this->warehouse;
        $opening = CarbonImmutable::today()->startOfMonth()->subMonths(13)->endOfMonth()->startOfDay();
        foreach (Asset::whereIn('status', Asset::HELD)->whereDate('acquired_on', '<=', $opening->toDateString())->get() as $asset) {
            $asset->update(['accumulated_depreciation' => $this->ledger->expectedAccumulated($asset, $opening), 'depreciated_until' => $opening]);
        }
        for ($month = $opening->addDay()->startOfMonth(); $month->lt(CarbonImmutable::today()->startOfMonth()); $month = $month->addMonth()) {
            $this->ledger->depreciate($month, $finance, demo: true);
        }
    }

    private function requests(): void
    {
        $items = AssetItem::pluck('id', 'code');
        foreach (self::REQUESTS as [$number, $item, $quantity, $daysAgo, $reason, $outcome]) {
            $employee = $this->people[$number];
            $asked = now()->subDays($daysAgo)->setTime(9, 15);
            $id = DB::table('asset_requests')->insertGetId([
                'employee_id' => $employee->id, 'request_number' => 'PMA-'.$asked->format('ymd').'-'.strtoupper(substr(md5($number.$item), 0, 5)), 'asset_item_id' => $items[$item],
                'quantity' => $quantity, 'needed_by' => now()->addDays(7 - min($daysAgo, 6))->toDateString(), 'reason' => $reason, 'status' => 'pending', 'is_demo' => true,
                'submitted_by' => $employee->user_id, 'created_at' => $asked, 'updated_at' => $asked,
            ]);
            $state = $this->flow->start('asset', $id, $employee, $employee->user_id, $quantity);
            if ($state === 'approved') {
                $this->desk->finish('asset', $id, $state);
            }
            if ($outcome !== 'pending' && $state === 'pending') {
                $approval = DB::table('approval_requests')->where('request_type', 'asset')->where('request_id', $id)->first();
                $this->desk->decide($approval->id, $this->warehouse, $outcome === 'rejected' ? 'rejected' : 'approved', $outcome === 'rejected' ? 'Stok laptop diprioritaskan untuk tim proyek. Ajukan lagi bulan depan.' : null);
                DB::table('approval_requests')->where('id', $approval->id)->update(['created_at' => $asked]);
            }
            if ($outcome === 'fulfilled') {
                $this->record('assignment', 'assign', now()->subDays(max(0, $daysAgo - 1))->toDateString(), [
                    'asset_ids' => [$this->take('apd-gdg', 2)], 'asset_branch_id' => $this->branches['GDG'], 'employee_id' => $employee->id,
                    'condition' => 'good', 'asset_request_id' => $id,
                ]);
            }
        }
    }

    private function receive(string $key, string $date, string $item, int $quantity, int $cost, string $branch, string $supplier, ?int $warrantyMonths): void
    {
        $serials = collect(range(1, $quantity))->map(fn () => strtoupper(substr(str_replace('-', '', $item), 0, 3)).mt_rand(10000000, 99999999))->join("\n");
        $transaction = $this->record('in', 'purchase', $date, [
            'asset_branch_id' => $this->branches[$branch], 'asset_item_id' => AssetItem::where('code', $item)->value('id'), 'quantity' => $quantity, 'unit_cost' => $cost,
            'serial_numbers' => $serials, 'warranty_until' => $warrantyMonths ? CarbonImmutable::parse($date)->addMonths($warrantyMonths)->toDateString() : null,
            'condition' => 'good', 'counterparty' => $supplier, 'reference' => 'PO/'.CarbonImmutable::parse($date)->format('ym').'/'.str_pad((string) mt_rand(1, 999), 3, '0', STR_PAD_LEFT),
        ]);
        $this->bought[$key] = $transaction->lines()->orderBy('id')->pluck('asset_id');
    }

    /** @param list<int> $assetIds */
    private function transfer(string $date, array $assetIds, string $from, string $to, bool $received = true): void
    {
        $this->record('out', 'transfer', $date, ['asset_ids' => $assetIds, 'asset_branch_id' => $this->branches[$from], 'destination_branch_id' => $this->branches[$to], 'reference' => 'SJ/'.$from.'-'.$to]);
        if ($received) {
            $this->record('in', 'transfer_in', CarbonImmutable::parse($date)->addDays(2)->toDateString(), ['asset_ids' => $assetIds, 'asset_branch_id' => $this->branches[$to], 'condition' => 'good']);
        }
    }

    /** @param array<string, mixed> $data */
    private function record(string $type, string $reason, string $date, array $data): AssetTransaction
    {
        return $this->ledger->record($type, ['reason' => $reason, 'transacted_on' => $date] + $data, $this->warehouse, demo: true);
    }

    /** Reproduce only the serial numbers from the original fixture, independent of its seed date. */
    public static function legacySerials(): array
    {
        $random = new Randomizer(new Mt19937(20261206));
        $serials = [];
        foreach (self::PURCHASES as [, , $item, $quantity]) {
            $random->getInt(0, 6);
            for ($unit = 0; $unit < $quantity; $unit++) {
                $serial = substr(str_replace('-', '', $item), 0, 3).$random->getInt(10000000, 99999999);
                $serials[$serial] = $item;
            }
            $random->getInt(1, 999);
        }

        return $serials;
    }

    public static function legacyRequestFingerprints(): array
    {
        return array_map(fn (array $request) => [
            $request[0], $request[1], $request[4], strtoupper(substr(md5($request[0].$request[1]), 0, 5)),
        ], self::REQUESTS);
    }

    private function take(string $key, int $index): int
    {
        return $this->bought[$key][$index];
    }

    /** A working day some months back, never in the future. */
    private function day(int $monthsAgo, int $offset = 0): string
    {
        return CarbonImmutable::today()->startOfMonth()->subMonths($monthsAgo)->addDays(min(25, 3 + $offset * 2 + mt_rand(0, 6)))->toDateString();
    }
}
