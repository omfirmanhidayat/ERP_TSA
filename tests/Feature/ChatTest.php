<?php

namespace Tests\Feature;

use App\Models\ChatConversation;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ChatTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, string> */
    private array $tokens = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(DemoSeeder::class);
    }

    public function test_two_people_chat_with_ticks_unread_counts_and_bubbles(): void
    {
        $hr = $this->user('hr.demo');
        $employee = $this->user('karyawan.demo');

        $this->actingAs($hr)->get(route('chat.index'))->assertOk()->assertSee('data-chat-app', false);
        $id = $this->postJson(route('chat.direct'), ['user_id' => $employee->id])->assertOk()->json('data.id');
        $this->assertSame($id, $this->postJson(route('chat.direct'), ['user_id' => $employee->id])->json('data.id'));
        $this->postJson(route('chat.send', $id), ['body' => '  '])->assertUnprocessable();
        $sent = $this->postJson(route('chat.send', $id), ['body' => 'Halo, besok rapat jam 9.'])->assertCreated()->json('data');
        $this->assertTrue($sent['mine']);
        $this->assertSame('sent', $sent['status']);

        $since = 0;
        $poll = $this->api('karyawan.demo', 'GET', '/chat/poll?since='.$since)->assertOk()->json('data');
        $this->assertSame(1, $poll['unread']);
        $this->assertSame([], $poll['incoming']);
        $this->postJson(route('chat.send', $id), ['body' => 'Bawa laptop ya.'])->assertCreated();
        $poll = $this->api('karyawan.demo', 'GET', '/chat/poll?since='.$poll['latest_id'])->json('data');
        $this->assertSame([2, 'Bawa laptop ya.'], [$poll['unread'], $poll['incoming'][0]['body']]);
        $this->assertSame($hr->name, $poll['incoming'][0]['title']);

        $this->assertSame('delivered', $this->getJson(route('chat.show', $id))->json('data.messages.1.status'));
        $list = $this->api('karyawan.demo', 'GET', '/chat/conversations')->json('data');
        $this->assertSame([2, $hr->name], [$list[0]['unread'], $list[0]['title']]);

        $this->api('karyawan.demo', 'POST', "/chat/conversations/{$id}/read")->assertOk();
        $this->api('karyawan.demo', 'POST', "/chat/conversations/{$id}/messages", ['body' => 'Siap, Bu.'])->assertCreated();
        $this->assertSame('read', $this->getJson(route('chat.show', $id))->json('data.messages.0.status'));
        $after = $this->getJson(route('chat.show', ['conversation' => $id, 'after' => $sent['id']]))->json('data.messages');
        $this->assertSame(['Bawa laptop ya.', 'Siap, Bu.'], array_column($after, 'body'));

        $this->actingAs($this->user('finance.demo'))->getJson(route('chat.show', $id))->assertNotFound();
    }

    public function test_groups_have_admins_members_and_a_history_of_changes(): void
    {
        $hr = $this->user('hr.demo');
        [$employee, $leader, $finance] = [$this->user('karyawan.demo'), $this->user('atasan.demo'), $this->user('finance.demo')];
        $this->actingAs($hr);

        $this->postJson(route('chat.groups.store'), ['name' => '', 'members' => []])->assertJsonValidationErrors(['name', 'members']);
        $id = $this->postJson(route('chat.groups.store'), ['name' => 'Project FTTH Bekasi', 'members' => [$employee->id, $leader->id]])->assertCreated()->json('data.id');
        $this->postJson(route('chat.send', $id), ['body' => 'Selamat datang di grup.'])->assertCreated();

        $this->actingAs($employee)->postJson(route('chat.members.store', $id), ['members' => [$finance->id]])->assertForbidden();
        $this->actingAs($hr)->postJson(route('chat.members.store', $id), ['members' => [$finance->id]])->assertOk();
        $this->postJson(route('chat.members.update', [$id, $leader->id]), ['_method' => 'PUT', 'is_admin' => true])->assertOk();
        $this->postJson(route('chat.members.destroy', [$id, $finance->id]), ['_method' => 'DELETE'])->assertOk();
        $this->actingAs($employee)->deleteJson(route('chat.members.destroy', [$id, $employee->id]))->assertOk();
        $this->getJson(route('chat.show', $id))->assertNotFound();

        $group = $this->actingAs($leader)->getJson(route('chat.show', $id))->json('data');
        $this->assertSame('Project FTTH Bekasi', $group['title']);
        $this->assertTrue($group['is_admin']);
        $this->assertSame([
            'Admin HR membuat grup "Project FTTH Bekasi"', 'Selamat datang di grup.', 'Admin HR menambahkan Staf Keuangan', 'Admin HR mengeluarkan Staf Keuangan', "{$employee->name} keluar",
        ], str_replace([$hr->name, $finance->name], ['Admin HR', 'Staf Keuangan'], array_column($group['messages'], 'body')));
        $this->assertSame([$leader->id, $hr->id], array_column($group['members'], 'id'));

        $this->actingAs($hr)->deleteJson(route('chat.members.destroy', [$id, $hr->id]))->assertOk();
        $this->actingAs($leader)->deleteJson(route('chat.members.destroy', [$id, $leader->id]))->assertOk();
        $this->assertModelMissing(ChatConversation::find($id) ?? new ChatConversation(['id' => $id]));
    }

    public function test_a_broadcast_reaches_each_recipient_in_their_own_chat(): void
    {
        [$employee, $leader] = [$this->user('karyawan.demo'), $this->user('atasan.demo')];
        $this->actingAs($employee)->postJson(route('chat.broadcasts.store'), ['members' => [$leader->id]])->assertForbidden();

        $hr = $this->user('hr.demo');
        $this->actingAs($hr);
        $this->assertTrue($this->getJson(route('chat.conversations'))->json('can_broadcast'));
        $id = $this->postJson(route('chat.broadcasts.store'), ['name' => 'Pengumuman', 'members' => [$employee->id, $leader->id]])->assertCreated()->json('data.id');
        $this->postJson(route('chat.send', $id), ['body' => 'Besok libur nasional.'])->assertCreated();

        foreach (['karyawan.demo', 'atasan.demo'] as $username) {
            $chats = $this->api($username, 'GET', '/chat/conversations')->json('data');
            $this->assertSame([ChatConversation::DIRECT, $hr->name, 'Besok libur nasional.', 'broadcast', 1], [$chats[0]['type'], $chats[0]['title'], $chats[0]['last']['body'], $chats[0]['last']['kind'], $chats[0]['unread']]);
        }
        $this->api('karyawan.demo', 'GET', "/chat/conversations/{$id}")->assertNotFound();
        $own = collect($this->getJson(route('chat.conversations'))->json('data'))->firstWhere('id', $id);
        $this->assertSame(['Pengumuman', 'broadcast', 'Besok libur nasional.'], [$own['title'], $own['type'], $own['last']['body']]);
    }

    public function test_clearing_and_deleting_a_chat_hides_it_for_one_person_and_frees_what_nobody_sees(): void
    {
        [$hr, $employee] = [$this->user('hr.demo'), $this->user('karyawan.demo')];
        $id = $this->actingAs($hr)->postJson(route('chat.direct'), ['user_id' => $employee->id])->json('data.id');
        $old = $this->postJson(route('chat.send', $id), ['body' => 'Pesan lama'])->assertCreated()->json('data.id');

        $this->postJson(route('chat.clear', $id))->assertOk();
        $this->assertSame([], $this->getJson(route('chat.show', $id))->json('data.messages'));
        $this->assertNull(collect($this->getJson(route('chat.conversations'))->json('data'))->firstWhere('id', $id)['last']);
        $this->assertSame(['Pesan lama'], array_column($this->api('karyawan.demo', 'GET', "/chat/conversations/{$id}")->json('data.messages'), 'body'));
        $this->assertDatabaseCount('chat_messages', 1);

        $this->api('karyawan.demo', 'POST', "/chat/conversations/{$id}/clear")->assertOk();
        $this->assertDatabaseCount('chat_messages', 0);
        $this->postJson(route('chat.read', $id))->assertOk();
        $this->postJson(route('chat.clear', $id))->assertOk();
        $this->assertDatabaseHas('chat_participants', ['chat_conversation_id' => $id, 'user_id' => $hr->id, 'cleared_message_id' => $old, 'last_read_message_id' => $old]);

        $this->api('karyawan.demo', 'POST', "/chat/conversations/{$id}/messages", ['body' => 'Baru'])->assertCreated();
        $this->deleteJson(route('chat.destroy', $id))->assertOk();
        $this->assertNotContains($id, array_column($this->getJson(route('chat.conversations'))->json('data'), 'id'));
        $this->assertSame(0, $this->getJson(route('chat.poll', ['since' => 0]))->json('data.unread'));

        $this->api('karyawan.demo', 'POST', "/chat/conversations/{$id}/messages", ['body' => 'Masih di sana?'])->assertCreated();
        $back = collect($this->getJson(route('chat.conversations'))->json('data'))->firstWhere('id', $id);
        $this->assertSame(['Masih di sana?', 1], [$back['last']['body'], $back['unread']]);
        $this->assertSame(['Masih di sana?'], array_column($this->getJson(route('chat.show', $id))->json('data.messages'), 'body'));

        $this->deleteJson(route('chat.destroy', $id))->assertOk();
        $this->api('karyawan.demo', 'DELETE', "/chat/conversations/{$id}")->assertOk();
        $this->assertDatabaseMissing('chat_conversations', ['id' => $id]);
        $this->assertDatabaseCount('chat_messages', 0);

        $group = $this->postJson(route('chat.groups.store'), ['name' => 'Tim Lapangan', 'members' => [$employee->id]])->json('data.id');
        $this->deleteJson(route('chat.destroy', $group))->assertOk();
        $this->getJson(route('chat.show', $group))->assertNotFound();
        $this->assertSame("{$hr->name} keluar", $this->api('karyawan.demo', 'GET', "/chat/conversations/{$group}")->json('data.messages.1.body'));

        $list = $this->postJson(route('chat.broadcasts.store'), ['members' => [$employee->id]])->json('data.id');
        $this->deleteJson(route('chat.destroy', $list))->assertOk();
        $this->assertDatabaseMissing('chat_conversations', ['id' => $list]);
    }

    public function test_contacts_leave_out_inactive_accounts_and_the_header_links_to_chat(): void
    {
        $employee = $this->user('karyawan.demo');
        $employee->employee->update(['employment_status' => 'resigned']);
        $names = array_column($this->actingAs($this->user('hr.demo'))->getJson(route('chat.contacts'))->json('data'), 'name');
        $this->assertNotContains($employee->name, $names);
        $this->assertNotContains($this->user('hr.demo')->name, $names);
        $this->assertContains($this->user('admin.demo')->name, $names);

        $this->get(route('hris.index'))->assertSee('href="'.route('chat.index').'"', false)->assertSee('data-chat-poll', false)->assertSee('data-chat-widget', false);
        $this->get(route('chat.index'))->assertDontSee('data-chat-widget', false);
    }

    private function user(string $username): User
    {
        return User::where('username', $username)->firstOrFail();
    }

    private function api(string $username, string $method, string $path, array $data = []): TestResponse
    {
        $this->tokens[$username] ??= $this->postJson('/api/mobile/login', ['username' => $username, 'password' => DemoSeeder::PASSWORD, 'device_name' => 'Uji'])->assertOk()->json('access_token');

        return $this->json($method, '/api/mobile'.$path, $data, ['Authorization' => 'Bearer '.$this->tokens[$username]]);
    }
}
