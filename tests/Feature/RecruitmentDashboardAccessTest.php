<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Branding;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class RecruitmentDashboardAccessTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'rkt_test-key';

    /** @var array<string, array<string, mixed>> the gateway's sessions, by id */
    private array $sessions = [];

    protected function setUp(): void
    {
        parent::setUp();
        app(Branding::class)->save(['recruitment_token_hash' => hash('sha256', self::KEY)]);
        config(['services.openwa' => ['url' => 'http://openwa.test', 'key' => 'owa_test', 'session' => 'old-number', 'webhook_secret' => 'secret']]);
        $this->sessions = ['old-number' => ['id' => 'old-number', 'name' => 'rekrutmen', 'status' => 'ready', 'phone' => '6285600001443', 'pushName' => 'HR TSA']];

        Http::fake(['openwa.test/*' => function (ClientRequest $request) {
            $path = parse_url($request->url(), PHP_URL_PATH);
            if ($request->method() === 'GET' && $path === '/api/sessions') {
                return Http::response(array_values($this->sessions));
            }
            if ($request->method() === 'POST' && $path === '/api/sessions') {
                $this->sessions['new-number'] = ['id' => 'new-number', 'name' => $request['name'], 'status' => 'initializing', 'phone' => null];

                return Http::response($this->sessions['new-number'], 201);
            }
            if (preg_match('#^/api/sessions/([^/]+)/(start|stop)$#', $path, $m)) {
                $this->sessions[$m[1]]['status'] = $m[2] === 'start' ? ($this->sessions[$m[1]]['phone'] ? 'initializing' : 'qr_ready') : 'disconnected';

                return Http::response($this->sessions[$m[1]]);
            }
            if (str_ends_with($path, '/messages/send-text')) {
                return Http::response(['messageId' => 'm1', 'timestamp' => 1], 201);
            }
            if (preg_match('#^/api/sessions/([^/]+)/qr$#', $path)) {
                return Http::response(['qrCode' => 'data:image/png;base64,QR']);
            }
            if (preg_match('#^/api/sessions/([^/]+)/webhooks$#', $path)) {
                return Http::response(['id' => 'hook', 'active' => true], 201);
            }
            if ($request->method() === 'DELETE' && preg_match('#^/api/sessions/([^/]+)$#', $path, $m)) {
                unset($this->sessions[$m[1]]);

                return Http::response(null, 204);
            }

            return Http::response(['message' => 'unexpected'], 500);
        }]);
    }

    public function test_hr_sets_the_dashboard_pin_and_the_web_app_checks_it(): void
    {
        $this->seed(DemoSeeder::class);
        $hr = User::where('username', 'hr.demo')->firstOrFail();

        $this->pin('123456')->assertStatus(409)->assertJson(['message' => 'PIN dashboard belum dibuat. Buat PIN di HRIS > Calon karyawan.']);

        $this->actingAs($hr)->get(route('hris.recruitment.index'))->assertOk()->assertSee('Belum dibuat. Dashboard HRD tidak bisa dibuka sampai PIN dibuat.');
        $this->post(route('hris.recruitment.pin'), ['pin' => '12ab56', 'pin_confirmation' => '12ab56'])->assertSessionHasErrors('pin');
        $this->post(route('hris.recruitment.pin'), ['pin' => '246810', 'pin_confirmation' => '246811'])->assertSessionHasErrors('pin');
        $this->post(route('hris.recruitment.pin'), ['pin' => '246810', 'pin_confirmation' => '246810'])->assertRedirect(route('hris.recruitment.index'));
        $this->assertTrue(Hash::check('246810', (string) app(Branding::class)->get('recruitment_pin_hash')));
        $this->actingAs(User::factory()->create())->post(route('hris.recruitment.pin'), ['pin' => '111111', 'pin_confirmation' => '111111'])->assertForbidden();

        $this->postJson('/api/recruitment/pin', ['pin' => '246810'])->assertUnauthorized();
        $this->pin('246810')->assertOk()->assertJson(['ok' => true]);
        $this->pin('000000')->assertUnprocessable()->assertJson(['message' => 'PIN salah.']);
    }

    public function test_wrong_pins_lock_the_dashboard_for_a_while(): void
    {
        app(Branding::class)->save(['recruitment_pin_hash' => Hash::make('246810')]);
        for ($i = 0; $i < 10; $i++) {
            $this->pin('000000')->assertUnprocessable();
        }

        $this->pin('246810')->assertStatus(429);
    }

    public function test_hr_links_a_new_number_by_qr_and_switches_back_to_the_saved_one(): void
    {
        $this->numbers()->assertOk()->assertJson(['active' => 'old-number', 'qr' => null, 'numbers' => [['id' => 'old-number', 'active' => true, 'status' => 'ready']]]);

        $this->numbers('post')->assertCreated()
            ->assertJson(['active' => 'new-number', 'qr' => 'data:image/png;base64,QR'])
            ->assertJsonPath('numbers.0.id', 'new-number')->assertJsonPath('numbers.1.status', 'disconnected');
        Http::assertSent(fn (ClientRequest $request): bool => str_ends_with($request->url(), '/api/sessions/new-number/webhooks')
            && $request['url'] === route('api.webhooks.whatsapp') && $request['secret'] === 'secret' && in_array('message.ack', $request['events'], true));
        Http::assertSent(fn (ClientRequest $request): bool => str_ends_with($request->url(), '/api/sessions/old-number/stop'));

        // Messages now leave from the new number.
        $this->postJson('/api/recruitment/whatsapp', ['contact' => '081234567891', 'text' => 'Halo'], ['Authorization' => 'Bearer '.self::KEY])->assertCreated();
        Http::assertSent(fn (ClientRequest $request): bool => str_ends_with($request->url(), '/api/sessions/new-number/messages/send-text'));

        $this->numbers('delete', 'new-number')->assertStatus(502)->assertJson(['message' => 'Nomor yang sedang dipakai tidak bisa dihapus. Aktifkan nomor lain dulu.']);
        $this->numbers('post', 'old-number/activate')->assertOk()->assertJson(['active' => 'old-number']);
        $this->numbers('delete', 'new-number')->assertOk()->assertJsonCount(1, 'numbers');
        $this->numbers('post', 'nope/activate')->assertStatus(502)->assertJson(['message' => 'Nomor WhatsApp tidak ditemukan.']);

        $this->getJson('/api/recruitment/whatsapp/numbers')->assertUnauthorized();
    }

    private function pin(string $pin): TestResponse
    {
        return $this->postJson('/api/recruitment/pin', ['pin' => $pin], ['Authorization' => 'Bearer '.self::KEY]);
    }

    private function numbers(string $method = 'get', string $path = ''): TestResponse
    {
        return $this->json(strtoupper($method), '/api/recruitment/whatsapp/numbers'.($path !== '' ? '/'.$path : ''), [], ['Authorization' => 'Bearer '.self::KEY]);
    }
}
