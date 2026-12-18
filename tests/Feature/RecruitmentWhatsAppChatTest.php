<?php

namespace Tests\Feature;

use App\Models\WhatsAppMessage;
use App\Services\Branding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class RecruitmentWhatsAppChatTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'rkt_test-key';

    private const SECRET = 'webhook-secret';

    private const TEST_PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAACklEQVR4nGMAAQAABQABDQottAAAAABJRU5ErkJggg==';

    private bool $gatewayDown = false;

    private int $sends = 0;

    /** @var array<string, string> */
    private array $mediaResponses = [];

    protected function setUp(): void
    {
        parent::setUp();
        app(Branding::class)->save(['recruitment_token_hash' => hash('sha256', self::KEY)]);
        config(['services.openwa' => ['url' => 'http://openwa.test', 'key' => 'owa_test', 'session' => 'rekrutmen', 'webhook_secret' => self::SECRET]]);
        Http::preventStrayRequests();
        Http::fake(['openwa.test/*' => function (ClientRequest $request) {
            if (str_ends_with($request->url(), '/media')) {
                return isset($this->mediaResponses[$request->url()]) ? Http::response($this->mediaResponses[$request->url()]) : Http::response(status: 404);
            }
            if ($request->method() === 'GET') {
                return Http::response(['status' => 'ready', 'pushName' => 'HR TSA', 'phone' => '6285600001443']);
            }
            if ($this->gatewayDown) {
                return Http::response(['statusCode' => 400, 'message' => 'Session not ready'], 400);
            }
            $this->sends++;

            return Http::response(['messageId' => 'true_msg_'.$this->sends, 'timestamp' => 1], 201);
        }]);
    }

    public function test_hr_chats_from_the_dashboard_and_sees_replies_receipts_and_unread_counts(): void
    {
        $this->webhook(['id' => 'false_in_1', 'from' => '6281234567891@c.us', 'chatId' => '6281234567891@c.us', 'body' => 'Selamat siang, lowongan teknisi masih ada?', 'type' => 'text', 'timestamp' => now()->timestamp, 'contact' => ['pushName' => 'Rina']])
            ->assertJson(['handled' => true]);

        $this->inbox()->assertOk()
            ->assertJson(['session' => ['ready' => true, 'name' => 'HR TSA'], 'unread' => 1])
            ->assertJsonPath('chats.0.contact', '6281234567891')
            ->assertJsonPath('chats.0.name', 'Rina')
            ->assertJsonPath('chats.0.last.body', 'Selamat siang, lowongan teknisi masih ada?');

        $this->send(['contact' => '0812-3456-7891', 'text' => 'Masih, silakan isi formulirnya ya.', 'sent_by' => 'Dewi'])
            ->assertCreated()->assertJson(['contact' => '6281234567891', 'message_row' => ['direction' => 'out', 'status' => 'sent', 'sent_by' => 'Dewi', 'source' => 'dashboard']]);
        Http::assertSent(fn (ClientRequest $request): bool => $request->method() === 'POST' && $request['chatId'] === '6281234567891@c.us' && $request['text'] === 'Masih, silakan isi formulirnya ya.');

        // The gateway announces our own send too, and later the receipts; none of it doubles the message.
        $this->webhook(['id' => 'true_msg_1', 'to' => '6281234567891@c.us', 'chatId' => '6281234567891@c.us', 'body' => 'Masih, silakan isi formulirnya ya.', 'fromMe' => true], null, 'message.sent');
        $this->webhook(['id' => 'true_msg_1', 'messageId' => 'true_msg_1', 'status' => 'read', 'ack' => 3], null, 'message.ack')->assertJson(['handled' => true]);
        $this->webhook(['id' => 'true_msg_1', 'messageId' => 'true_msg_1', 'status' => 'delivered', 'ack' => 2], null, 'message.ack');

        $messages = $this->inbox(['contact' => '6281234567891', 'read' => 1])->assertOk()->assertJson(['unread' => 0])->json('messages');
        $this->assertSame([['in', null], ['out', 'read']], array_map(fn (array $m): array => [$m['direction'], $m['status']], $messages));

        // A message typed on the phone itself shows up too, and polling with ?after= returns only what is new.
        $this->webhook(['id' => 'true_phone_1', 'to' => '6281234567891@c.us', 'chatId' => '6281234567891@c.us', 'body' => 'Formulirnya di tigasinergyabadi.net', 'fromMe' => true], null, 'message.sent');
        $this->inbox(['contact' => '6281234567891', 'after' => $messages[1]['id']])
            ->assertJsonCount(1, 'messages')->assertJsonPath('messages.0.source', 'phone')->assertJsonPath('messages.0.body', 'Formulirnya di tigasinergyabadi.net');
    }

    public function test_a_hidden_number_conversation_joins_its_number_once_the_gateway_reports_it(): void
    {
        $this->webhook(['id' => 'false_lid_1', 'from' => '998877@lid', 'chatId' => '998877@lid', 'body' => 'Halo kak', 'isLidSender' => true]);
        $this->inbox()->assertJsonPath('chats.0.contact', '998877@lid')->assertJsonPath('chats.0.number', null);

        $this->send(['contact' => '998877@lid', 'text' => 'Halo, ada yang bisa dibantu?'])->assertCreated();
        Http::assertSent(fn (ClientRequest $request): bool => $request->method() === 'POST' && $request['chatId'] === '998877@lid');

        $this->webhook(['id' => 'false_lid_2', 'from' => '998877@lid', 'chatId' => '998877@lid', 'senderPhone' => '6285711112222', 'body' => 'Mau tanya jadwal interview', 'image' => null, 'type' => 'document', 'media' => ['mimetype' => 'application/pdf', 'filename' => 'cv-rina.pdf']]);
        $this->webhook(['id' => 'true_phone_2', 'to' => '998877@lid', 'chatId' => '998877@lid', 'body' => 'Besok jam 9 ya', 'fromMe' => true], null, 'message.sent');

        $this->assertSame(['6285711112222'], WhatsAppMessage::distinct()->pluck('contact')->all());
        $this->inbox(['contact' => '6285711112222'])->assertJsonCount(4, 'messages')->assertJsonPath('messages.2.media', 'Dokumen: cv-rina.pdf');

        $this->send(['contact' => '6285711112222', 'text' => 'Sampai jumpa besok'])->assertCreated();
        Http::assertSent(fn (ClientRequest $request): bool => $request->method() === 'POST' && $request['chatId'] === '6285711112222@c.us');
    }

    public function test_the_chat_api_needs_the_key_a_real_contact_and_a_working_gateway(): void
    {
        $this->getJson('/api/recruitment/whatsapp')->assertUnauthorized();
        $this->postJson('/api/recruitment/whatsapp', ['contact' => '081234567891', 'text' => 'Halo'])->assertUnauthorized();
        $this->send(['contact' => '12', 'text' => 'Halo'])->assertUnprocessable()->assertJson(['message' => 'Nomor WhatsApp tidak valid.']);
        $this->send(['contact' => '123@lid', 'text' => 'Halo'])->assertUnprocessable();
        $this->send(['contact' => '120363000000@g.us', 'text' => 'Halo'])->assertUnprocessable();
        $this->send(['contact' => '081234567891', 'text' => '   '])->assertUnprocessable();

        $this->gatewayDown = true;
        $this->send(['contact' => '081234567891', 'text' => 'Halo'])->assertStatus(502)->assertJson(['ok' => false, 'message_row' => ['status' => 'failed']]);
        $this->assertStringContainsString('Session not ready', (string) WhatsAppMessage::sole()->error);
    }

    public function test_photos_and_documents_use_the_correct_send_routes_and_merge_an_early_echo(): void
    {
        $contact = '6281234567891';
        $key = '0395ec12-a591-4b15-a954-26011452b19e';
        $this->webhook(['id' => 'true_msg_1', 'chatId' => $contact.'@c.us', 'fromMe' => true, 'type' => 'image'], null, 'message.sent')->assertOk();

        $this->send(['contact' => $contact, 'sent_by' => 'Dewi', 'send_key' => $key, 'attachment' => [
            'filename' => 'foto.png', 'mimetype' => 'application/octet-stream', 'base64' => self::TEST_PNG,
        ]])->assertCreated()->assertJsonPath('message_row.type', 'image')->assertJsonPath('message_row.attachment', true);
        Http::assertSent(fn (ClientRequest $request): bool => str_ends_with($request->url(), '/messages/send-image')
            && $request->hasHeader('Idempotency-Key', 'recruitment-'.$key) && $request['chatId'] === $contact.'@c.us'
            && $request['base64'] === self::TEST_PNG && $request['mimetype'] === 'image/png');
        $this->assertDatabaseCount('whatsapp_messages', 1);
        $this->assertDatabaseHas('whatsapp_messages', ['wa_message_id' => 'true_msg_1', 'openwa_session_id' => 'rekrutmen', 'sent_by' => 'Dewi', 'source' => 'dashboard']);

        $pdf = base64_encode('%PDF-1.7');
        $this->send(['contact' => $contact, 'text' => 'Undangan', 'send_key' => 'eccc6b19-5194-4f39-85a9-c5be5eb88339', 'attachment' => [
            'filename' => 'undangan.pdf', 'mimetype' => 'application/pdf', 'base64' => $pdf,
        ]])->assertCreated()->assertJsonPath('message_row.media', 'Dokumen: undangan.pdf')->assertJsonPath('message_row.body', 'Undangan');
        Http::assertSent(fn (ClientRequest $request): bool => str_ends_with($request->url(), '/messages/send-document')
            && $request['caption'] === 'Undangan' && $request['filename'] === 'undangan.pdf' && $request['base64'] === $pdf);
    }

    public function test_a_download_uses_the_messages_original_session_and_hides_file_bytes_from_the_inbox(): void
    {
        $path = 'http://openwa.test/api/sessions/nomor-lama/messages/998877%40lid/incoming-photo/media';
        $this->mediaResponses[$path] = base64_decode(self::TEST_PNG, true);
        $this->webhook(['id' => 'incoming-photo', 'chatId' => '998877@lid', 'type' => 'image', 'body' => '', 'caption' => 'Foto',
            'media' => ['filename' => 'pelamar.png', 'omitted' => true, 'mimetype' => 'image/png']], sessionId: 'nomor-lama')->assertOk();

        $message = $this->inbox(['contact' => '998877@lid'])->assertOk()->json('messages.0');
        $this->assertTrue($message['attachment']);
        $this->assertArrayNotHasKey('data', $message);
        $url = '/api/recruitment/whatsapp/attachments/'.$message['id'];
        $this->getJson($url)->assertUnauthorized();
        $this->getJson($url, ['Authorization' => 'Bearer '.self::KEY])->assertOk()
            ->assertJson(['name' => 'pelamar.png', 'mime' => 'image/png', 'data' => self::TEST_PNG]);
        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === $path);
    }

    public function test_a_missing_old_attachment_returns_404_and_invalid_uploads_never_reach_the_gateway(): void
    {
        $this->webhook(['id' => 'old-doc', 'chatId' => '6281234567891@c.us', 'type' => 'document'], sessionId: '')->assertOk();
        $message = WhatsAppMessage::sole();

        $this->send(['contact' => $message->contact, 'send_key' => '0395ec12-a591-4b15-a954-26011452b19e', 'attachment' => [
            'filename' => 'cv.pdf', 'mimetype' => 'application/pdf', 'base64' => '?invalid?',
        ]])->assertUnprocessable()->assertJsonPath('message', 'Isi atau nama lampiran tidak valid.');
        Http::assertNothingSent();

        $this->getJson('/api/recruitment/whatsapp/attachments/'.$message->id, ['Authorization' => 'Bearer '.self::KEY])
            ->assertNotFound()->assertJsonPath('message', 'Lampiran ini sudah tidak tersedia di server WhatsApp.');
    }

    public function test_a_refused_attachment_can_be_retried_with_the_same_send_key(): void
    {
        $data = ['contact' => '6281234567891', 'send_key' => '0395ec12-a591-4b15-a954-26011452b19e', 'attachment' => [
            'filename' => 'foto.png', 'mimetype' => 'image/png', 'base64' => self::TEST_PNG,
        ]];
        $this->gatewayDown = true;

        $this->send($data)->assertStatus(502)->assertJsonPath('ok', false);
        $this->assertDatabaseCount('whatsapp_messages', 0);

        $this->gatewayDown = false;
        $this->send($data)->assertCreated()->assertJsonPath('message_row.status', 'sent');
        $this->assertDatabaseCount('whatsapp_messages', 1);
        Http::assertSentCount(2);
        $keys = Http::recorded()->map(fn (array $exchange): array => $exchange[0]->header('Idempotency-Key'))->all();
        $this->assertSame([['recruitment-'.$data['send_key']], ['recruitment-'.$data['send_key']]], $keys);
    }

    /** @param  array<string, mixed>  $query */
    private function inbox(array $query = []): TestResponse
    {
        return $this->getJson('/api/recruitment/whatsapp?'.http_build_query($query), ['Authorization' => 'Bearer '.self::KEY]);
    }

    /** @param  array<string, mixed>  $data */
    private function send(array $data): TestResponse
    {
        return $this->postJson('/api/recruitment/whatsapp', $data, ['Authorization' => 'Bearer '.self::KEY]);
    }

    /** @param  array<string, mixed>  $message */
    private function webhook(array $message, ?string $deliveryKey = null, string $event = 'message.received', string $sessionId = 'rekrutmen'): TestResponse
    {
        $body = (string) json_encode(['event' => $event, 'timestamp' => now()->toIso8601String(), 'sessionId' => $sessionId, 'idempotencyKey' => $deliveryKey ?? uniqid('k', true), 'data' => $message]);

        return $this->call('POST', '/api/webhooks/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_OPENWA_SIGNATURE' => 'sha256='.hash_hmac('sha256', $body, self::SECRET),
        ], $body);
    }
}
