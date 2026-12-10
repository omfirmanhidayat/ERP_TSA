<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\User;
use App\Services\Branding;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SuperuserPortalTest extends TestCase
{
    use RefreshDatabase;

    private User $super;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $this->super = User::factory()->create(['username' => 'super.portal']);
        $this->super->assignRole('Super Admin');
    }

    public function test_only_the_super_admin_opens_the_portal(): void
    {
        $hr = User::factory()->create();
        $hr->assignRole('HR Admin');

        $this->actingAs($hr)->get('/superuser')->assertForbidden();
        $this->actingAs($hr)->get('/superuser/database/users')->assertForbidden();
        $this->actingAs($this->super)->get('/superuser')->assertOk()->assertSee('Portal superuser')->assertSee('Info sistem');
    }

    public function test_the_company_name_and_app_name_change_everywhere(): void
    {
        $this->actingAs($this->super)->put('/superuser/identity', [
            'app_name' => 'HR Nusantara', 'company_name' => 'PT. Maju Bersama', 'company_short' => 'MB',
            'app_tagline' => 'Sistem Personalia Terpadu', 'company_address' => 'Jl. Merdeka 1, Bandung',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->get('/superuser/identity')->assertSee('<title>Identitas perusahaan · Portal superuser · HR Nusantara</title>', false);
        $this->assertSame('PT. Maju Bersama', app(Branding::class)->company());

        auth()->logout();
        $this->get('/login')->assertOk()->assertSee('HR Nusantara')->assertSee('PT. Maju Bersama')
            ->assertSee('<span class="text-fiber">S</span>istem <span class="text-fiber">P</span>ersonalia', false)
            ->assertDontSee('Tiga Sinergy');
        $this->assertTrue(ActivityLog::where('description', 'Mengubah identitas perusahaan')->exists());
    }

    public function test_identity_needs_a_name(): void
    {
        $this->actingAs($this->super)->put('/superuser/identity', ['app_name' => '', 'company_name' => 'PT. A', 'company_email' => 'bukan-email'])
            ->assertSessionHasErrors(['app_name', 'company_email']);
    }

    public function test_an_uploaded_logo_replaces_the_default_and_can_be_removed(): void
    {
        Storage::fake('local');

        $this->actingAs($this->super)->post('/superuser/appearance', [
            'accent_color' => '#0F766E', 'logo_light' => UploadedFile::fake()->image('logo.png', 400, 160),
        ])->assertSessionHasNoErrors();

        $brand = app(Branding::class);
        $path = $brand->get('logo_light');
        Storage::disk('local')->assertExists($path);
        $this->assertSame('#0f766e', $brand->get('accent_color'));
        $this->assertTrue($brand->needsPlateOnDark());

        $this->get('/superuser')->assertDontSee('logo-light')->assertSee('--color-fiber:#0f766e', false)->assertSee($brand->logoUrl(), false);
        auth()->logout();
        $this->get($brand->logoUrl())->assertOk();

        $this->actingAs($this->super)->delete('/superuser/logo/light')->assertRedirect();
        Storage::disk('local')->assertMissing($path);
        $this->assertFalse(app(Branding::class)->hasLogo());
    }

    public function test_a_colour_too_light_for_white_text_is_refused(): void
    {
        $this->actingAs($this->super)->post('/superuser/appearance', ['accent_color' => '#ffd60a'])->assertSessionHasErrors('accent_color');
    }

    public function test_the_announcement_shows_on_every_page(): void
    {
        $this->actingAs($this->super)->put('/superuser/texts', [
            'announcement' => 'Sistem diperbarui Sabtu malam.', 'announcement_tone' => 'warn', 'upcoming_modules' => '',
        ])->assertSessionHasNoErrors();

        $this->get('/settings/access')->assertRedirect(route('access.index'));
        $this->get(route('access.index'))->assertSee('Sistem diperbarui Sabtu malam.')->assertSee('announcement mb-3', false)->assertDontSee('Belum tersedia');
    }

    public function test_the_database_lists_tables_and_shows_rows_without_secrets(): void
    {
        $this->actingAs($this->super)->get('/superuser/database')->assertOk()->assertSee('Akun login')->assertSee('Bersihkan cepat');

        $this->get('/superuser/database/users?q=super.portal')->assertOk()->assertSee('super.portal')->assertSee('••••••')
            ->assertDontSee($this->super->password);
        $this->get('/superuser/database/tidak_ada')->assertNotFound();
    }

    public function test_rows_can_be_removed_and_a_table_emptied_after_typing_its_name(): void
    {
        $this->addLogs(3);
        $ids = DB::table('activity_logs')->limit(2)->pluck('id')->map(fn ($id) => (string) $id)->all();

        $this->actingAs($this->super)->delete('/superuser/database/activity_logs/rows', ['ids' => $ids])->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('activity_logs')->whereNot('description', 'like', 'Menghapus%')->count());

        $this->delete('/superuser/database/activity_logs', ['confirm' => 'activity'])->assertSessionHasErrors('confirm');
        $this->delete('/superuser/database/activity_logs', ['confirm' => 'activity_logs'])->assertSessionHasNoErrors();
        $this->assertSame(['Mengosongkan tabel database'], DB::table('activity_logs')->pluck('description')->all());
    }

    public function test_tables_that_keep_access_working_cannot_be_cleared(): void
    {
        $this->actingAs($this->super)->delete('/superuser/database/roles/rows', ['ids' => ['1']])->assertForbidden();
        $this->delete('/superuser/database/users', ['confirm' => 'users'])->assertForbidden();
        $this->assertSame(1, User::count());
    }

    public function test_rows_still_in_use_stay_with_a_plain_message(): void
    {
        $category = DB::table('asset_categories')->insertGetId(['code' => 'LPT', 'name' => 'Laptop']);
        DB::table('asset_items')->insert(['asset_category_id' => $category, 'code' => 'LPT-01', 'name' => 'Laptop kantor']);

        $this->actingAs($this->super)->delete('/superuser/database/asset_categories/rows', ['ids' => [(string) $category]])
            ->assertSessionHasErrors(['ids' => 'Sebagian data masih dipakai data lain, jadi tidak dihapus. Hapus dulu data yang memakainya.']);
        $this->assertSame(1, DB::table('asset_categories')->count());
    }

    public function test_the_diagram_draws_every_table_and_its_foreign_keys(): void
    {
        $response = $this->actingAs($this->super)->get('/superuser/diagram')->assertOk()->assertSee('Diagram database');

        $diagram = $response->viewData('diagram');
        $this->assertContains('employees', array_column($diagram['tables'], 'name'));
        $this->assertContains(['from' => 'asset_items', 'fromColumn' => 'asset_category_id', 'to' => 'asset_categories', 'toColumn' => 'id'], $diagram['relations']);
    }

    public function test_a_table_added_later_shows_up_on_its_own(): void
    {
        Schema::create('asset_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asset_item_id')->constrained();
        });
        Schema::create('project_sites', fn (Blueprint $table) => $table->id());

        $this->actingAs($this->super)->get('/superuser/database')->assertOk()->assertSee('asset_photos')->assertSee('project_sites')->assertSee('Baru');
        $tables = collect($this->get('/superuser/diagram')->viewData('diagram')['tables'])->keyBy('name');
        $this->assertSame('Aset', $tables['asset_photos']['group']);
        $this->assertSame('Lainnya', $tables['project_sites']['group']);
        $this->assertFalse($tables['project_sites']['known']);
        $this->get('/superuser/database/project_sites')->assertOk();
    }

    public function test_the_activity_log_opens_in_the_portal(): void
    {
        $this->actingAs($this->super)->get('/superuser/activity')->assertOk()->assertSee('Log aktivitas');
        $this->get('/report/activity')->assertRedirect('/superuser/activity');
    }

    public function test_quick_cleanup_removes_only_old_records(): void
    {
        $this->addLogs(2);
        DB::table('activity_logs')->limit(1)->update(['created_at' => now()->subDays(120)]);

        $this->actingAs($this->super)->post('/superuser/database/cleanup/activity')->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Log aktivitas lebih dari 90 hari: 1 baris dibersihkan.');
        $this->assertSame(1, DB::table('activity_logs')->where('description', 'Catatan uji')->count());
        $this->post('/superuser/database/cleanup/apa-saja')->assertNotFound();
    }

    private function addLogs(int $count, ?int $userId = null): void
    {
        foreach (range(1, $count) as $index) {
            DB::table('activity_logs')->insert(['user_id' => $userId, 'event' => 'action', 'module' => 'system', 'description' => 'Catatan uji', 'created_at' => now()]);
        }
    }
}
