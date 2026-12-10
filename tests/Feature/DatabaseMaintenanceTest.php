<?php

namespace Tests\Feature;

use App\Models\AssetBranch;
use App\Models\AssetCategory;
use App\Models\AssetItem;
use App\Models\Project;
use App\Models\User;
use App\Services\AssetLedger;
use App\Services\Branding;
use App\Services\DatabaseBackups;
use Carbon\CarbonImmutable;
use Database\Seeders\AssetDemoSeeder;
use Database\Seeders\DemoSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PDO;
use Tests\TestCase;

class DatabaseMaintenanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(CarbonImmutable::parse('2026-12-09 08:00:00', 'Asia/Jakarta'));
        $this->seed(RoleSeeder::class);
    }

    public function test_only_super_admin_can_configure_backups_download_them_or_clear_demo_data(): void
    {
        Storage::fake('local');
        $file = 'erp-20261209-080000-1234567890ab.sql';
        Storage::disk('local')->put(DatabaseBackups::DIRECTORY.'/'.$file, '-- Backup fixture');
        $this->actingAs(User::factory()->create()->assignRole('HR Admin'));
        $this->get(route('superuser.database-backups'))->assertForbidden();
        $this->get(route('superuser.database-backups.download', $file))->assertForbidden();
        $this->post(route('superuser.database-backups.create'))->assertForbidden();
        $this->get(route('superuser.demo-data'))->assertForbidden();
        $this->delete(route('superuser.demo-data.destroy', 'asset'), ['confirmation' => 'asset'])->assertForbidden();

        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));
        $this->get(route('superuser.database-backups'))->assertOk()->assertSee('Harian')->assertSee($file);
        $this->get(route('superuser.database-backups.download', $file))->assertDownload($file)->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get(route('superuser.database-backups.download', 'logo.png'))->assertNotFound();
        $this->put(route('superuser.database-backups.settings'), ['frequency' => 'monthly', 'time' => '09:00', 'weekday' => 1, 'month_day' => 31])
            ->assertSessionHasErrors('month_day');
    }

    public function test_daily_weekly_and_monthly_slots_and_missed_runs_use_wib(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));
        $backups = app(DatabaseBackups::class);
        $this->assertNull($backups->scheduledSlot());
        foreach ([
            ['daily', '2026-12-10 07:00', '2026-12-09 09:00'],
            ['weekly', '2026-12-16 08:30', '2026-12-09 09:00'],
            ['monthly', '2027-01-01 12:00', '2026-12-09 09:00'],
        ] as [$frequency, $time, $scheduled]) {
            $this->put(route('superuser.database-backups.settings'), ['frequency' => $frequency, 'time' => '09:00', 'weekday' => 3, 'month_day' => 9])
                ->assertSessionHasNoErrors();
            $this->assertNull($backups->scheduledSlot());
            $this->assertSame($scheduled, $backups->scheduledSlot(CarbonImmutable::parse($time, 'Asia/Jakarta'))?->format('Y-m-d H:i'));
        }
        app(Branding::class)->save(['backup_last_slot' => '2026-12-09T09:00:00+07:00']);
        $this->assertNull($backups->scheduledSlot(CarbonImmutable::parse('2026-12-10 12:00', 'Asia/Jakarta')));
    }

    public function test_sqlite_backup_is_a_valid_private_snapshot(): void
    {
        Storage::fake('local');
        $default = DB::getDefaultConnection();
        config(['database.connections.backup_fixture' => config('database.connections.sqlite') + ['driver' => 'sqlite']]);
        config(['database.connections.backup_fixture.database' => ':memory:']);
        try {
            DB::setDefaultConnection('backup_fixture');
            DB::statement('CREATE TABLE test_contents (label TEXT)');
            DB::table('test_contents')->insert(['label' => 'Isi uji']);
            $name = app(DatabaseBackups::class)->create();
        } finally {
            DB::setDefaultConnection($default);
            DB::purge('backup_fixture');
        }

        $path = Storage::disk('local')->path(DatabaseBackups::DIRECTORY.'/'.$name);
        $this->assertSame('Isi uji', (new PDO('sqlite:'.$path))->query('SELECT label FROM test_contents')->fetchColumn());
        $this->assertSame([DatabaseBackups::DIRECTORY.'/'.$name], Storage::disk('local')->files(DatabaseBackups::DIRECTORY));
    }

    public function test_mysql_backup_preserves_windows_system_environment_even_when_server_superglobal_omits_it(): void
    {
        $method = new \ReflectionMethod(DatabaseBackups::class, 'processEnvironment');
        $original = $_SERVER;
        try {
            unset($_SERVER['SystemRoot'], $_SERVER['SYSTEMROOT']);
            $env = $method->invoke(app(DatabaseBackups::class));
        } finally {
            $_SERVER = $original;
        }

        if (PHP_OS_FAMILY === 'Windows') {
            $this->assertArrayHasKey('SystemRoot', $env);
            $this->assertNotSame('', $env['SystemRoot']);
        } else {
            $this->assertSame([], $env);
        }
    }

    public function test_cleanup_requires_confirmation_and_preserves_cross_module_and_real_data(): void
    {
        $user = User::factory()->create(['email' => 'super'.DemoSeeder::DOMAIN])->assignRole('Super Admin');
        $sampleUser = User::factory()->create(['email' => 'sample'.DemoSeeder::DOMAIN]);
        $this->actingAs($user);
        $unused = Project::factory()->create(['is_demo' => true]);
        $linked = Project::factory()->create(['is_demo' => true]);
        $live = Project::factory()->create();
        $branch = AssetBranch::create(['code' => 'UJI', 'name' => 'Gudang uji']);
        $category = AssetCategory::create(['code' => 'UJI', 'name' => 'Alat uji']);
        $item = AssetItem::create(['code' => 'UJI', 'name' => 'Alat uji', 'asset_category_id' => $category->id]);
        $ledger = app(AssetLedger::class);
        $acquire = fn (bool $demo, ?int $project) => $ledger->record('in', [
            'reason' => 'purchase', 'transacted_on' => '2026-12-09', 'asset_branch_id' => $branch->id,
            'asset_item_id' => $item->id, 'quantity' => 1, 'unit_cost' => 100, 'condition' => 'good', 'project_id' => $project,
        ], $user, demo: $demo)->lines->sole()->asset_id;
        $safe = $acquire(true, null);
        $shared = $acquire(true, $linked->id);
        $realAsset = $acquire(false, null);
        $actualMovement = $ledger->record('adjustment', [
            'reason' => 'condition', 'transacted_on' => '2026-12-09', 'asset_ids' => [$shared, $realAsset], 'condition' => 'good',
        ], $user);
        $actualJournal = DB::table('accounting_journals')->insertGetId([
            'date' => '2026-12-09', 'description' => 'Jurnal aktual', 'source' => 'general',
        ]);
        DB::table('accounting_journals')->insert([
            'date' => '2026-12-09', 'description' => 'Jurnal contoh', 'source' => 'general', 'is_simulation' => true,
        ]);

        $this->get(route('superuser.demo-data'))->assertOk()->assertViewHas('previews', fn (array $previews) => $previews['project']['eligible'] === 1 && $previews['project']['blocked'] === 1
            && $previews['asset']['eligible'] === 1 && $previews['asset']['blocked'] === 1);
        $this->delete(route('superuser.demo-data.destroy', 'asset'), ['confirmation' => 'project'])->assertSessionHasErrors('confirmation');
        $this->assertDatabaseHas('assets', ['id' => $safe]);

        foreach (['hris', 'accounting', 'project', 'asset'] as $module) {
            $this->delete(route('superuser.demo-data.destroy', $module), ['confirmation' => $module])->assertSessionHasNoErrors();
        }
        $this->assertDatabaseHas('users', ['id' => $user->id]);
        $this->assertDatabaseMissing('users', ['id' => $sampleUser->id]);
        $this->assertDatabaseMissing('projects', ['id' => $unused->id]);
        $this->assertDatabaseHas('projects', ['id' => $linked->id]);
        $this->assertDatabaseHas('projects', ['id' => $live->id]);
        $this->assertDatabaseMissing('assets', ['id' => $safe]);
        $this->assertDatabaseHas('assets', ['id' => $shared]);
        $this->assertDatabaseHas('assets', ['id' => $realAsset]);
        $this->assertDatabaseHas('asset_transactions', ['id' => $actualMovement->id]);
        $this->assertDatabaseHas('accounting_journals', ['id' => $actualJournal]);
        $this->assertDatabaseMissing('accounting_journals', ['description' => 'Jurnal contoh']);
    }

    public function test_legacy_asset_serial_identifiers_match_the_seed_fixture(): void
    {
        mt_srand(20261206);
        mt_rand(0, 6);
        $fixture = AssetDemoSeeder::legacySerials();
        $this->assertSame('LPT'.mt_rand(10000000, 99999999), array_key_first($fixture));
        $this->assertSame(76, count($fixture));
    }
}
