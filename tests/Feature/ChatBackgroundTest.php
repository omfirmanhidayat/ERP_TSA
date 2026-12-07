<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\User;
use App\Services\Branding;
use Database\Seeders\DemoSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ChatBackgroundTest extends TestCase
{
    use RefreshDatabase;

    private User $super;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        $this->seed(RoleSeeder::class);
        $this->super = User::factory()->create(['username' => 'super.latar']);
        $this->super->assignRole('Super Admin');
    }

    public function test_the_tsa_picture_sits_behind_chat_messages_out_of_the_box(): void
    {
        $this->actingAs($this->super)->get('/superuser')->assertOk()
            ->assertSee('Latar chat')
            ->assertSee('.chat-messages:not(.cw .chat-messages){background:#0d1633 url(', false)
            ->assertSee('.cw .chat-messages{background:#0d1633 url(', false);

        $this->get(route('branding.chat-background', 'wide'))->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->get(route('branding.chat-background', 'mobile'))->assertOk();
        $this->get('/superuser/chat-background')->assertOk()->assertSee('Gambar bawaan TSA')->assertSee('Layar lebar')->assertSee('Ponsel');
    }

    public function test_an_uploaded_picture_replaces_one_variant_and_the_other_can_be_switched_off(): void
    {
        $this->actingAs($this->super)->post('/superuser/chat-background', [
            'mode_wide' => 'none', 'mode_mobile' => 'custom', 'file_mobile' => UploadedFile::fake()->image('hp.jpg', 1080, 2340),
        ])->assertSessionHasNoErrors()->assertSessionHas('status');

        $brand = app(Branding::class);
        $this->assertSame('none', $brand->chatBackgroundMode('wide'));
        $this->assertSame('custom', $brand->chatBackgroundMode('mobile'));
        $uploaded = $brand->get('chat_background_mobile');
        Storage::disk('local')->assertExists($uploaded);
        $this->assertTrue(ActivityLog::where('description', 'Mengubah latar chat')->exists());

        $page = $this->get('/superuser')->assertOk()->assertSee('@media (width < 48rem){.chat-messages{background:#0d1633 url(', false);
        $this->assertStringNotContainsString('.chat-messages:not(.cw .chat-messages)', $page->getContent());
        $this->get(route('branding.chat-background', 'wide'))->assertNotFound();
        $this->get(route('branding.chat-background', 'mobile'))->assertOk();

        $this->post('/superuser/chat-background', ['mode_wide' => 'default', 'mode_mobile' => 'custom'])->assertSessionHasNoErrors();
        $this->assertSame($uploaded, app(Branding::class)->get('chat_background_mobile'));

        $this->post('/superuser/chat-background', ['mode_wide' => 'none', 'mode_mobile' => 'none'])->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($uploaded);
        $this->assertNull(app(Branding::class)->chatBackgroundCss());
        $this->get('/superuser')->assertDontSee('.chat-messages{background', false);
    }

    public function test_choosing_upload_without_a_picture_or_with_a_wrong_file_is_refused(): void
    {
        $this->actingAs($this->super)->from('/superuser/chat-background')
            ->post('/superuser/chat-background', ['mode_wide' => 'custom', 'mode_mobile' => 'default'])
            ->assertSessionHasErrors(['file_wide' => 'Pilih gambar untuk latar layar lebar terlebih dahulu.']);

        $this->post('/superuser/chat-background', [
            'mode_wide' => 'custom', 'mode_mobile' => 'default', 'file_wide' => UploadedFile::fake()->create('latar.pdf', 20, 'application/pdf'),
        ])->assertSessionHasErrors('file_wide');
        $this->assertSame('default', app(Branding::class)->chatBackgroundMode('wide'));
    }

    public function test_only_the_super_admin_changes_the_background(): void
    {
        $hr = User::factory()->create();
        $hr->assignRole('HR Admin');

        $this->actingAs($hr)->get('/superuser/chat-background')->assertForbidden();
        $this->post('/superuser/chat-background', ['mode_wide' => 'none', 'mode_mobile' => 'none'])->assertForbidden();
    }

    public function test_the_android_app_downloads_the_phone_background(): void
    {
        $this->seed(DemoSeeder::class);
        $this->getJson('/api/mobile/chat-background')->assertUnauthorized();

        $token = $this->postJson('/api/mobile/login', ['username' => 'karyawan.demo', 'password' => DemoSeeder::PASSWORD, 'device_name' => 'Galaxy Uji'])->assertOk()->json('access_token');
        $headers = ['Authorization' => 'Bearer '.$token];
        $this->get('/api/mobile/chat-background', $headers)->assertOk()->assertHeader('Cache-Control');

        app(Branding::class)->save(['chat_background_mobile' => 'none']);
        $this->get('/api/mobile/chat-background', $headers)->assertNotFound();
    }

    public function test_the_sign_in_picture_can_be_uploaded_or_switched_off_in_the_portal(): void
    {
        $this->actingAs($this->super)->get('/superuser/login-background')->assertOk()->assertSee('Gambar bawaan (pegunungan malam)');
        $this->post('/superuser/login-background', ['mode' => 'custom'])->assertSessionHasErrors('file');

        $this->post('/superuser/login-background', ['mode' => 'custom', 'file' => UploadedFile::fake()->image('gunung.jpg', 1080, 1440)])->assertSessionHasNoErrors();
        $brand = app(Branding::class);
        $this->assertSame('custom', $brand->loginBackgroundMode());
        $uploaded = $brand->get('login_background');
        Storage::disk('local')->assertExists($uploaded);
        $this->assertTrue(ActivityLog::where('description', 'Mengubah latar halaman masuk')->exists());

        $this->post('/superuser/login-background', ['mode' => 'none'])->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($uploaded);
        $this->get(route('branding.login-background'))->assertNotFound();
    }
}
