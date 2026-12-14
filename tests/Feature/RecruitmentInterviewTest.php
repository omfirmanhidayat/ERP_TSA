<?php

namespace Tests\Feature;

use App\Models\RecruitmentInterview;
use App\Models\User;
use App\Models\WhatsAppMessage;
use App\Services\Branding;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class RecruitmentInterviewTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'rkt_test-key';

    private const SECRET = 'webhook-secret';

    private User $hr;

    private bool $gatewayDown = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->hr = User::where('username', 'hr.demo')->firstOrFail();
        app(Branding::class)->save(['recruitment_token_hash' => hash('sha256', self::KEY)]);
        config(['services.openwa' => ['url' => 'http://openwa.test', 'key' => 'owa_test', 'session' => 'rekrutmen', 'webhook_secret' => self::SECRET]]);
        Http::fake(['openwa.test/*' => fn () => $this->gatewayDown
            ? Http::response(['statusCode' => 400, 'message' => 'Session not ready'], 400)
            : Http::response(['messageId' => 'true_6281234567891@c.us_ABC', 'timestamp' => 1], 201)]);
    }

    public function test_an_invitation_goes_out_on_whatsapp_and_a_yes_reply_confirms_it(): void
    {
        $this->invite()->assertCreated()->assertJson(['ok' => true, 'invitation' => ['status' => 'sent', 'stage' => 'Interview HR']]);

        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'http://openwa.test/api/sessions/rekrutmen/messages/send-text'
            && $request->header('X-API-Key') === ['owa_test']
            && $request['chatId'] === '6281234567891@c.us'
            && str_contains($request['text'], '*Interview HR*') && str_contains($request['text'], 'Teknisi FO') && str_contains($request['text'], '*YA*'));

        $this->webhook(['from' => '6281234567891@c.us', 'body' => 'Iyaa, saya bisa hadir'], 'delivery-1')
            ->assertOk()->assertJson(['handled' => true, 'status' => 'confirmed']);
        $invitation = RecruitmentInterview::sole();
        $this->assertSame('confirmed', $invitation->status);
        $this->assertSame('Iyaa, saya bisa hadir', $invitation->reply);
        $this->assertTrue($this->hr->notifications()->where('data->title', 'Pelamar bersedia hadir')->exists());
        Http::assertSentCount(2);

        $this->webhook(['from' => '6281234567891@c.us', 'body' => 'Iyaa, saya bisa hadir'], 'delivery-1')->assertJson(['duplicate' => true]);
        Http::assertSentCount(2);

        $this->getJson('/api/recruitment/interviews?application_id=REC-7', ['Authorization' => 'Bearer '.self::KEY])
            ->assertOk()->assertJsonPath('invitations.0.status', 'confirmed')->assertJsonPath('invitations.0.status_label', 'Bersedia hadir');
    }

    public function test_a_quoted_no_from_a_hidden_number_declines_and_a_new_invitation_replaces_the_old_one(): void
    {
        $this->invite();
        $this->webhook(['from' => '1234567890@lid', 'isLidSender' => true, 'quotedMessage' => ['id' => 'true_6281234567891@c.us_ABC'], 'body' => 'Mohon maaf, tidak bisa hadir'])
            ->assertJson(['handled' => true, 'status' => 'declined']);
        $this->assertTrue($this->hr->notifications()->where('data->title', 'Pelamar berhalangan hadir')->exists());

        $this->invite(['scheduled_at' => now()->addDays(5)->format('Y-m-d').' 13:00'])->assertCreated();
        $this->assertSame(['superseded', 'sent'], RecruitmentInterview::orderBy('id')->pluck('status')->all());
    }

    public function test_an_unclear_reply_asks_again_once_and_a_later_yes_still_counts(): void
    {
        $this->invite();
        $this->webhook(['from' => '6281234567891@c.us', 'body' => 'Lokasinya di mana ya?'])->assertJson(['status' => 'replied']);
        Http::assertSent(fn (ClientRequest $request): bool => str_contains((string) $request['text'], 'belum menangkap jawaban'));
        $this->webhook(['from' => '6281234567891@c.us', 'body' => 'Oke kak, terima kasih infonya'])->assertJson(['status' => 'confirmed']);
        Http::assertSentCount(3);
        $this->webhook(['from' => '6281234567891@c.us', 'body' => 'Sampai jumpa'])->assertJson(['status' => 'confirmed']);
        Http::assertSentCount(3);
    }

    public function test_the_webhook_needs_the_signature_and_ignores_strangers_groups_and_our_own_messages(): void
    {
        $this->invite();
        $body = json_encode(['event' => 'message.received', 'data' => ['from' => '6281234567891@c.us', 'body' => 'ya']]);
        $this->call('POST', '/api/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_OPENWA_SIGNATURE' => 'sha256=bad'], $body)->assertUnauthorized();
        $this->call('POST', '/api/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json'], $body)->assertUnauthorized();

        $this->webhook(['from' => '6289999999999@c.us', 'body' => 'ya'])->assertJson(['handled' => true])->assertJsonMissingPath('status');
        $this->webhook(['from' => '6281234567891@c.us', 'to' => '6281234567891@c.us', 'body' => 'ya', 'fromMe' => true])->assertJsonMissingPath('status');
        $this->webhook(['from' => '120363000000@g.us', 'body' => 'ya', 'isGroup' => true])->assertJson(['handled' => false]);
        $this->webhook(['from' => '6281234567891@c.us', 'body' => 'ya'], null, 'session.status')->assertJson(['handled' => false]);
        $this->assertSame('sent', RecruitmentInterview::sole()->status);
        $this->assertSame(['out', 'in', 'out'], WhatsAppMessage::orderBy('id')->pluck('direction')->all());
    }

    public function test_sending_needs_the_key_a_usable_number_and_a_working_gateway(): void
    {
        $this->postJson('/api/recruitment/interviews', $this->invitation())->assertUnauthorized();
        $this->invite(['phone' => '12'])->assertUnprocessable()->assertJson(['message' => 'Nomor HP pelamar tidak bisa dipakai untuk WhatsApp.']);
        $this->invite(['scheduled_at' => now()->subDay()->format('Y-m-d H:i')])->assertUnprocessable()->assertJsonValidationErrors('scheduled_at');

        $this->gatewayDown = true;
        $this->invite()->assertStatus(502)->assertJson(['ok' => false, 'invitation' => ['status' => 'failed']]);
        $this->assertStringContainsString('Session not ready', (string) RecruitmentInterview::sole()->error);

        config(['services.openwa.url' => null]);
        $this->invite()->assertStatus(503);
        $this->assertSame(1, RecruitmentInterview::count());
    }

    public function test_replies_are_read_as_yes_or_no(): void
    {
        $cases = [
            'YA' => 'confirmed', 'yaaa' => 'confirmed', 'Iya kak' => 'confirmed', 'Siap, insyaallah' => 'confirmed', 'baik saya bisa hadir' => 'confirmed', '1' => 'confirmed',
            'Tidak' => 'declined', 'gak bisa kak' => 'declined', 'Baik, tapi saya tidak bisa hadir' => 'declined', 'mohon maaf berhalangan' => 'declined', 'Bisa reschedule?' => 'declined',
            'lokasinya dimana' => null, 'terima kasih' => null, '' => null,
        ];
        foreach ($cases as $text => $answer) {
            $this->assertSame($answer, RecruitmentInterview::answerFrom((string) $text), "Reply: {$text}");
        }
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function invitation(array $overrides = []): array
    {
        return $overrides + [
            'application_id' => 'REC-7',
            'full_name' => 'Rina Marlina',
            'phone' => '0812-3456-7891',
            'vacancy' => 'Teknisi FO',
            'stage' => 'Interview HR',
            'scheduled_at' => now()->addDays(2)->format('Y-m-d').' 09:00',
            'location' => 'Kantor TSA, Bandung',
            'notes' => 'Bawa KTP asli.',
            'invited_by' => 'Dewi',
        ];
    }

    /** @param  array<string, mixed>  $overrides */
    private function invite(array $overrides = []): TestResponse
    {
        return $this->postJson('/api/recruitment/interviews', $this->invitation($overrides), ['Authorization' => 'Bearer '.self::KEY]);
    }

    /** @param  array<string, mixed>  $message */
    private function webhook(array $message, ?string $deliveryKey = null, string $event = 'message.received'): TestResponse
    {
        $body = (string) json_encode(['event' => $event, 'timestamp' => now()->toIso8601String(), 'sessionId' => 'rekrutmen', 'idempotencyKey' => $deliveryKey ?? uniqid('k', true), 'data' => $message]);

        return $this->call('POST', '/api/webhooks/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_OPENWA_SIGNATURE' => 'sha256='.hash_hmac('sha256', $body, self::SECRET),
        ], $body);
    }
}
