<?php

namespace App\Services;

use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Chat between accounts, shared by the web page and the Android app. Messages arrive by polling: the clients ask for
 * what is newer than the last message they have.
 */
class Chat
{
    public const MAX_LENGTH = 4000;

    public const PAGE = 40;

    /** Sender name colours in groups, as WhatsApp gives each member their own. */
    private const COLORS = ['#1f7aec', '#c7254e', '#0b8f6a', '#a35200', '#7e3ff2', '#d6336c', '#0f766e', '#b45309', '#2563eb', '#be185d'];

    /**
     * Everyone this account can start a chat with: active accounts other than itself.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function contacts(User $user): Collection
    {
        return User::with(['employee.unit', 'roles'])->whereKeyNot($user->id)->orderBy('name')->get()
            ->reject(fn (User $person) => $person->isDeactivated())
            ->map(fn (User $person) => $this->person($person))->values();
    }

    /** @return list<array<string, mixed>> newest first */
    public function conversations(User $user): array
    {
        $conversations = $this->of($user, visible: true)->with(['members.employee', 'recipients'])->orderByDesc('last_message_at')->orderByDesc('id')->get();
        $latest = ChatMessage::with('sender')->whereIn('id', ChatMessage::selectRaw('max(id)')->whereIn('chat_conversation_id', $conversations->modelKeys())->groupBy('chat_conversation_id'))
            ->get()->keyBy('chat_conversation_id');
        $cleared = DB::table('chat_participants')->where('user_id', $user->id)->pluck('cleared_message_id', 'chat_conversation_id');
        $unread = $this->unreadCounts($user);
        $this->markDelivered($user);

        return $conversations->map(fn (ChatConversation $conversation) => $this->summary($conversation, $user, $this->unlessCleared($latest->get($conversation->id), (int) ($cleared[$conversation->id] ?? 0)), (int) ($unread[$conversation->id] ?? 0)))->all();
    }

    /**
     * One conversation with its members and its latest messages, or the messages after or before one.
     *
     * @return array<string, mixed>
     */
    public function conversation(ChatConversation $conversation, User $user, ?int $after = null, ?int $before = null): array
    {
        $conversation = $this->participating($conversation, $user)->load(['members.employee.unit', 'members.roles', 'recipients.employee.unit', 'recipients.roles']);
        $cleared = (int) $this->participant($conversation, $user)->value('cleared_message_id');
        $query = $conversation->messages()->with('sender')->where('id', '>', $cleared);
        if ($after !== null) {
            $messages = $query->where('id', '>', $after)->orderBy('id')->limit(200)->get();
        } else {
            $messages = $query->when($before, fn ($inner, int $id) => $inner->where('id', '<', $id))->orderByDesc('id')->limit(self::PAGE + 1)->get();
            $hasMore = $messages->count() > self::PAGE;
            $messages = $messages->take(self::PAGE)->reverse()->values();
        }
        $latest = $conversation->messages()->where('id', '>', $cleared)->latest('id')->with('sender')->first();
        $members = $conversation->type === ChatConversation::BROADCAST ? $conversation->recipients : $conversation->members;

        return $this->summary($conversation, $user, $latest, 0) + [
            'description' => $conversation->description,
            'is_admin' => $conversation->isAdmin($user),
            'members' => $members->map(fn (User $member) => $this->person($member) + ['is_admin' => (bool) ($member->pivot->is_admin ?? false), 'is_me' => $member->id === $user->id])
                ->sortBy(fn (array $member) => [! $member['is_me'], ! $member['is_admin'], $member['name']])->values()->all(),
            'messages' => $this->present($conversation, $user, $messages),
            'has_more' => $hasMore ?? false,
        ];
    }

    /** @return array<string, mixed> the message as the sender sees it */
    public function send(ChatConversation $conversation, User $user, string $body): array
    {
        $conversation = $this->participating($conversation, $user)->load('members', 'recipients');
        $body = trim($body);
        if ($body === '' || mb_strlen($body) > self::MAX_LENGTH) {
            throw ValidationException::withMessages(['body' => $body === '' ? 'Tulis pesannya dulu.' : 'Pesan paling panjang '.self::MAX_LENGTH.' karakter.']);
        }
        if ($conversation->type === ChatConversation::DIRECT && ($other = $conversation->members->firstWhere('id', '!=', $user->id)) && $other->isDeactivated()) {
            throw ValidationException::withMessages(['body' => "{$other->name} sudah tidak aktif, jadi tidak bisa menerima pesan."]);
        }

        $message = DB::transaction(function () use ($conversation, $user, $body) {
            $message = $this->post($conversation, $user, $body);
            if ($conversation->type === ChatConversation::BROADCAST) {
                $conversation->recipients->reject(fn (User $recipient) => $recipient->isDeactivated())
                    ->each(fn (User $recipient) => $this->post($this->direct($user, $recipient), $user, $body, 'broadcast'));
            }

            return $message;
        });

        return $this->present($conversation, $user, collect([$message->setRelation('sender', $user)]))[0];
    }

    public function markRead(ChatConversation $conversation, User $user): void
    {
        $this->participating($conversation, $user);
        $newest = (int) $conversation->messages()->max('id');
        if ($newest === 0) {
            return;
        }
        DB::table('chat_participants')->where('chat_conversation_id', $conversation->id)->where('user_id', $user->id)
            ->update(['last_read_message_id' => $newest, 'last_delivered_message_id' => $newest]);
    }

    /** Empty the chat for this account only. Messages everyone has cleared are deleted for good. */
    public function clear(ChatConversation $conversation, User $user): void
    {
        $this->participating($conversation, $user);
        $newest = (int) $conversation->messages()->max('id');
        if ($newest === 0) {
            return;
        }
        $this->participant($conversation, $user)->update(['cleared_message_id' => $newest, 'last_read_message_id' => $newest, 'last_delivered_message_id' => $newest]);
        $this->prune($conversation);
    }

    /**
     * Take a chat off this account's list: a direct chat is emptied and hidden until a new message comes, a group is
     * left, a broadcast list is deleted. A direct chat both people deleted is removed with its messages.
     */
    public function remove(ChatConversation $conversation, User $user): void
    {
        $conversation = $this->participating($conversation, $user);
        if ($conversation->type === ChatConversation::GROUP) {
            $this->removeMember($conversation, $user, $user);

            return;
        }
        if ($conversation->type === ChatConversation::BROADCAST) {
            $conversation->delete();

            return;
        }
        DB::transaction(function () use ($conversation, $user) {
            $this->clear($conversation, $user);
            $this->participant($conversation, $user)->update(['hidden' => true]);
            if (DB::table('chat_participants')->where('chat_conversation_id', $conversation->id)->where('hidden', false)->doesntExist()) {
                $conversation->delete();
            }
        });
    }

    /** The direct chat between two accounts, made the first time. */
    public function direct(User $user, User $other): ChatConversation
    {
        if ($other->is($user)) {
            throw ValidationException::withMessages(['user_id' => 'Pilih orang lain untuk diajak chat.']);
        }
        $key = min($user->id, $other->id).'-'.max($user->id, $other->id);
        $conversation = ChatConversation::firstOrCreate(['direct_key' => $key], ['type' => ChatConversation::DIRECT, 'created_by' => $user->id]);
        $conversation->members()->syncWithoutDetaching([$user->id, $other->id]);
        $this->participant($conversation, $user)->update(['hidden' => false]);

        return $conversation;
    }

    /** @param  list<int>  $memberIds */
    public function createGroup(User $user, string $name, ?string $description, array $memberIds): ChatConversation
    {
        return DB::transaction(function () use ($user, $name, $description, $memberIds) {
            $group = ChatConversation::create(['type' => ChatConversation::GROUP, 'name' => $name, 'description' => $description, 'created_by' => $user->id]);
            $group->members()->attach([$user->id => ['is_admin' => true]] + array_fill_keys($memberIds, ['is_admin' => false]));
            $this->post($group, $user, "{$user->name} membuat grup \"{$name}\"", 'system');

            return $group;
        });
    }

    /** @param  list<int>  $recipientIds */
    public function createBroadcast(User $user, ?string $name, array $recipientIds): ChatConversation
    {
        return DB::transaction(function () use ($user, $name, $recipientIds) {
            $list = ChatConversation::create(['type' => ChatConversation::BROADCAST, 'name' => $name, 'created_by' => $user->id, 'last_message_at' => now()]);
            $list->members()->attach($user->id, ['is_admin' => true]);
            $list->recipients()->attach($recipientIds);

            return $list;
        });
    }

    public function rename(ChatConversation $conversation, User $user, string $name, ?string $description): void
    {
        $this->managing($conversation, $user);
        $renamed = $conversation->name !== $name;
        $conversation->update(['name' => $name, 'description' => $description]);
        if ($renamed && $conversation->type === ChatConversation::GROUP) {
            $this->post($conversation, $user, "{$user->name} mengubah nama grup menjadi \"{$name}\"", 'system');
        }
    }

    /** @param  list<int>  $memberIds */
    public function addMembers(ChatConversation $conversation, User $user, array $memberIds): void
    {
        $this->managing($conversation, $user);
        if ($conversation->type === ChatConversation::BROADCAST) {
            $conversation->recipients()->syncWithoutDetaching($memberIds);

            return;
        }
        $new = array_values(array_diff($memberIds, $conversation->members->modelKeys()));
        if ($new === []) {
            return;
        }
        $conversation->members()->attach($new);
        $this->post($conversation, $user, $user->name.' menambahkan '.User::whereKey($new)->orderBy('name')->pluck('name')->implode(', '), 'system');
    }

    /** An admin removes someone, or anyone leaves a group. The last one out removes the group. */
    public function removeMember(ChatConversation $conversation, User $user, User $member): void
    {
        $conversation = $this->participating($conversation, $user)->load('members');
        if ($conversation->type === ChatConversation::BROADCAST) {
            $this->managing($conversation, $user);
            $conversation->recipients()->detach($member->id);

            return;
        }
        if ($conversation->type !== ChatConversation::GROUP) {
            throw ValidationException::withMessages(['member' => 'Chat pribadi tidak punya anggota untuk dikeluarkan.']);
        }
        if (! $member->is($user)) {
            $this->managing($conversation, $user);
        }

        DB::transaction(function () use ($conversation, $user, $member) {
            $conversation->members()->detach($member->id);
            $left = $conversation->members()->orderBy('chat_participants.id')->get();
            if ($left->isEmpty()) {
                $conversation->delete();

                return;
            }
            if ($left->doesntContain(fn (User $person) => $person->pivot->is_admin)) {
                $conversation->members()->updateExistingPivot($left->first()->id, ['is_admin' => true]);
            }
            $this->post($conversation, $user, $member->is($user) ? "{$user->name} keluar" : "{$user->name} mengeluarkan {$member->name}", 'system');
            $this->prune($conversation);
        });
    }

    /** An admin makes another member an admin, or takes it back. */
    public function setAdmin(ChatConversation $conversation, User $user, User $member, bool $admin): void
    {
        $this->managing($conversation, $user);
        if ($conversation->type !== ChatConversation::GROUP || ! $conversation->members->contains($member) || $member->is($user)) {
            throw ValidationException::withMessages(['member' => 'Pilih anggota lain di grup ini.']);
        }
        $conversation->members()->updateExistingPivot($member->id, ['is_admin' => $admin]);
    }

    /**
     * What is new for this account since a message id, for the bubbles and the badge on every page.
     *
     * @return array{unread: int, latest_id: int, incoming: list<array<string, mixed>>}
     */
    public function poll(User $user, int $since): array
    {
        $unread = $this->unreadCounts($user);
        $incoming = $since > 0 ? ChatMessage::with(['sender', 'conversation.members'])->where('id', '>', $since)
            ->whereIn('chat_conversation_id', $this->of($user)->select('id'))->where('kind', '!=', 'system')
            ->where(fn ($query) => $query->whereNull('user_id')->orWhere('user_id', '!=', $user->id))->orderByDesc('id')->limit(10)->get() : collect();
        $this->markDelivered($user);

        return [
            'unread' => (int) $unread->sum(),
            'latest_id' => (int) ChatMessage::whereIn('chat_conversation_id', $this->of($user)->select('id'))->max('id'),
            'incoming' => $incoming->reverse()->map(fn (ChatMessage $message) => [
                'id' => $message->id,
                'conversation_id' => $message->chat_conversation_id,
                'title' => $this->title($message->conversation, $user),
                'type' => $message->conversation->type,
                'sender' => $message->sender?->name ?? 'Akun terhapus',
                'initials' => $this->initials($message->conversation->type === ChatConversation::GROUP ? (string) $message->conversation->name : ($message->sender?->name ?? '?')),
                'color' => $this->color($message->conversation->type === ChatConversation::GROUP ? $message->conversation->id : (int) $message->user_id),
                'body' => mb_strimwidth($message->body, 0, 140, '…'),
                'at' => $message->created_at->toIso8601String(),
            ])->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function person(User $person): array
    {
        $employee = $person->employee;

        return [
            'id' => $person->id,
            'name' => $person->name,
            'about' => $employee ? collect([$employee->job_title, $employee->unit?->name])->filter()->implode(' · ') : ($person->roles->first()?->name ?? $person->username),
            'initials' => $this->initials($person->name),
            'color' => $this->color($person->id),
        ];
    }

    /** @return Builder<ChatConversation> the chats this account is in; visible leaves out the ones it deleted */
    private function of(User $user, bool $visible = false)
    {
        return ChatConversation::whereHas('members', fn ($query) => $query->whereKey($user->id)->when($visible, fn ($inner) => $inner->where('chat_participants.hidden', false)));
    }

    private function participant(ChatConversation $conversation, User $user): QueryBuilder
    {
        return DB::table('chat_participants')->where('chat_conversation_id', $conversation->id)->where('user_id', $user->id);
    }

    private function unlessCleared(?ChatMessage $latest, int $cleared): ?ChatMessage
    {
        return $latest !== null && $latest->id > $cleared ? $latest : null;
    }

    /** Delete the messages every participant has cleared: nobody can see them any more. */
    private function prune(ChatConversation $conversation): void
    {
        $floor = (int) DB::table('chat_participants')->where('chat_conversation_id', $conversation->id)->min('cleared_message_id');
        if ($floor > 0) {
            $conversation->messages()->where('id', '<=', $floor)->delete();
        }
    }

    private function participating(ChatConversation $conversation, User $user): ChatConversation
    {
        abort_unless($conversation->members()->whereKey($user->id)->exists(), 404);

        return $conversation;
    }

    private function managing(ChatConversation $conversation, User $user): void
    {
        $conversation = $this->participating($conversation, $user)->loadMissing('members');
        if ($conversation->type === ChatConversation::DIRECT || ! $conversation->isAdmin($user)) {
            abort(403, 'Hanya admin grup yang bisa mengubah ini.');
        }
    }

    private function post(ChatConversation $conversation, User $user, string $body, string $kind = 'text'): ChatMessage
    {
        $message = $conversation->messages()->create(['user_id' => $user->id, 'kind' => $kind, 'body' => $body]);
        $conversation->forceFill(['last_message_at' => $message->created_at])->save();
        DB::table('chat_participants')->where('chat_conversation_id', $conversation->id)->where('hidden', true)->update(['hidden' => false]);
        DB::table('chat_participants')->where('chat_conversation_id', $conversation->id)->where('user_id', $user->id)
            ->update(['last_read_message_id' => $message->id, 'last_delivered_message_id' => $message->id]);

        return $message;
    }

    /** @return Collection<int, int> conversation id => messages from others not read yet */
    private function unreadCounts(User $user): Collection
    {
        return DB::table('chat_messages as m')
            ->join('chat_participants as p', fn ($join) => $join->on('p.chat_conversation_id', '=', 'm.chat_conversation_id')->where('p.user_id', $user->id))
            ->whereColumn('m.id', '>', 'p.last_read_message_id')->whereColumn('m.id', '>', 'p.cleared_message_id')->where('m.kind', '!=', 'system')
            ->where(fn ($query) => $query->whereNull('m.user_id')->orWhere('m.user_id', '!=', $user->id))
            ->groupBy('m.chat_conversation_id')->selectRaw('m.chat_conversation_id, count(*) as total')->pluck('total', 'chat_conversation_id');
    }

    /** Everything this account's app or browser has fetched counts as delivered (two grey ticks for the sender). */
    private function markDelivered(User $user): void
    {
        $newest = ChatMessage::selectRaw('chat_conversation_id, max(id) as newest')->whereIn('chat_conversation_id', $this->of($user)->select('id'))
            ->groupBy('chat_conversation_id')->pluck('newest', 'chat_conversation_id');
        $behind = DB::table('chat_participants')->where('user_id', $user->id)->get(['chat_conversation_id', 'last_delivered_message_id'])
            ->filter(fn (object $row) => ($newest[$row->chat_conversation_id] ?? 0) > $row->last_delivered_message_id);
        foreach ($behind as $row) {
            DB::table('chat_participants')->where('chat_conversation_id', $row->chat_conversation_id)->where('user_id', $user->id)
                ->update(['last_delivered_message_id' => $newest[$row->chat_conversation_id]]);
        }
    }

    /** @return array<string, mixed> */
    private function summary(ChatConversation $conversation, User $user, ?ChatMessage $latest, int $unread): array
    {
        $other = $conversation->type === ChatConversation::DIRECT ? $conversation->members->firstWhere('id', '!=', $user->id) : null;
        $about = match ($conversation->type) {
            ChatConversation::DIRECT => $other ? ($other->isDeactivated() ? 'Sudah tidak aktif' : $this->person($other)['about']) : 'Akun terhapus',
            ChatConversation::GROUP => $conversation->members->sortBy(fn (User $member) => [$member->id !== $user->id, $member->name])
                ->map(fn (User $member) => $member->id === $user->id ? 'Anda' : $member->name)->implode(', '),
            default => $conversation->recipients->count().' penerima: '.$conversation->recipients->pluck('name')->implode(', '),
        };
        $title = $this->title($conversation, $user);

        return [
            'id' => $conversation->id,
            'type' => $conversation->type,
            'title' => $title,
            'about' => $about,
            'user_id' => $other?->id,
            'initials' => $this->initials($title),
            'color' => $this->color($other?->id ?? $conversation->id + 3),
            'unread' => $unread,
            'last' => $latest ? [
                'body' => mb_strimwidth($latest->body, 0, 120, '…'),
                'kind' => $latest->kind,
                'mine' => $latest->user_id === $user->id,
                'sender' => $conversation->type === ChatConversation::GROUP && $latest->kind !== 'system' && $latest->user_id !== $user->id ? strtok((string) $latest->sender?->name, ' ') : null,
                'status' => $latest->user_id === $user->id && $latest->kind !== 'system' ? $this->status($conversation, $user, $latest->id) : null,
                'when' => $this->when($latest->created_at),
                'at' => $latest->created_at->toIso8601String(),
            ] : null,
        ];
    }

    private function title(ChatConversation $conversation, User $user): string
    {
        return match ($conversation->type) {
            ChatConversation::DIRECT => $conversation->members->firstWhere('id', '!=', $user->id)?->name ?? 'Akun terhapus',
            ChatConversation::GROUP => (string) $conversation->name,
            default => $conversation->name ?: 'Broadcast '.$conversation->recipients()->count().' penerima',
        };
    }

    /**
     * @param  Collection<int, ChatMessage>  $messages
     * @return list<array<string, mixed>>
     */
    private function present(ChatConversation $conversation, User $user, Collection $messages): array
    {
        return $messages->map(fn (ChatMessage $message) => [
            'id' => $message->id,
            'kind' => $message->kind,
            'body' => $message->body,
            'mine' => $message->user_id === $user->id,
            'sender' => $message->sender ? ['id' => $message->sender->id, 'name' => $message->sender->name, 'color' => $this->color($message->sender->id)] : null,
            'status' => $message->user_id === $user->id && $message->kind !== 'system' ? $this->status($conversation, $user, $message->id) : null,
            'time' => $message->created_at->format('H.i'),
            'day' => $message->created_at->toDateString(),
            'day_label' => $this->day($message->created_at),
            'at' => $message->created_at->toIso8601String(),
        ])->values()->all();
    }

    /** sent, delivered or read: one grey tick, two grey ticks, two blue ticks. */
    private function status(ChatConversation $conversation, User $user, int $messageId): string
    {
        $others = $conversation->members->where('id', '!=', $user->id);
        if ($others->isEmpty()) {
            return 'sent';
        }
        $pivots = DB::table('chat_participants')->where('chat_conversation_id', $conversation->id)->whereIn('user_id', $others->modelKeys())->get();

        return match (true) {
            $pivots->min('last_read_message_id') >= $messageId => 'read',
            $pivots->min('last_delivered_message_id') >= $messageId => 'delivered',
            default => 'sent',
        };
    }

    private function when(CarbonInterface $at): string
    {
        return match (true) {
            $at->isToday() => $at->format('H.i'),
            $at->isYesterday() => 'Kemarin',
            $at->greaterThan(now()->subDays(6)->startOfDay()) => $at->locale('id')->translatedFormat('l'),
            default => $at->format('d/m/y'),
        };
    }

    private function day(CarbonInterface $at): string
    {
        return match (true) {
            $at->isToday() => 'Hari ini',
            $at->isYesterday() => 'Kemarin',
            $at->greaterThan(now()->subDays(6)->startOfDay()) => $at->locale('id')->translatedFormat('l'),
            default => $at->locale('id')->translatedFormat('j F Y'),
        };
    }

    private function initials(string $name): string
    {
        $words = preg_split('/\s+/', trim($name)) ?: [];

        return mb_strtoupper(mb_substr($words[0] ?? '?', 0, 1).mb_substr($words[1] ?? '', 0, 1)) ?: '?';
    }

    private function color(int $id): string
    {
        return self::COLORS[$id % count(self::COLORS)];
    }
}
