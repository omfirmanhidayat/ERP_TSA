<?php

namespace App\Http\Controllers;

use App\Models\ChatConversation;
use App\Models\User;
use App\Services\Chat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Live chat, a feature of its own beside the modules. The same JSON endpoints serve the web page (session) and the
 * Android app (mobile token).
 */
class ChatController extends Controller
{
    public function __construct(private readonly Chat $chat) {}

    public function page(Request $request): View
    {
        return view('chat.index', [
            'me' => $this->chat->person($request->user()),
            'canBroadcast' => $request->user()->can('chat.broadcast'),
            'open' => $request->integer('c') ?: null,
        ]);
    }

    public function conversations(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->chat->conversations($request->user()), 'can_broadcast' => $request->user()->can('chat.broadcast')]);
    }

    public function contacts(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->chat->contacts($request->user())]);
    }

    public function show(Request $request, ChatConversation $conversation): JsonResponse
    {
        $after = $request->filled('after') ? $request->integer('after') : null;
        $before = $request->filled('before') ? $request->integer('before') : null;

        return response()->json(['data' => $this->chat->conversation($conversation, $request->user(), $after, $before)]);
    }

    public function send(Request $request, ChatConversation $conversation): JsonResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:'.Chat::MAX_LENGTH]], ['body.required' => 'Tulis pesannya dulu.']);

        return response()->json(['data' => $this->chat->send($conversation, $request->user(), $data['body'])], 201);
    }

    public function read(Request $request, ChatConversation $conversation): JsonResponse
    {
        $this->chat->markRead($conversation, $request->user());

        return response()->json(['ok' => true]);
    }

    public function clear(Request $request, ChatConversation $conversation): JsonResponse
    {
        $this->chat->clear($conversation, $request->user());

        return response()->json(['ok' => true]);
    }

    public function destroy(Request $request, ChatConversation $conversation): JsonResponse
    {
        $this->chat->remove($conversation, $request->user());

        return response()->json(['ok' => true]);
    }

    public function direct(Request $request): JsonResponse
    {
        $data = $request->validate(['user_id' => ['required', 'integer', 'exists:users,id']]);

        return response()->json(['data' => ['id' => $this->chat->direct($request->user(), User::findOrFail($data['user_id']))->id]]);
    }

    public function storeGroup(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:255'],
            ...$this->memberRules($request),
        ], ['name.required' => 'Beri nama grup.'] + $this->memberMessages());

        return response()->json(['data' => ['id' => $this->chat->createGroup($request->user(), $data['name'], $data['description'] ?? null, $this->ids($data))->id]], 201);
    }

    public function storeBroadcast(Request $request): JsonResponse
    {
        Gate::authorize('chat.broadcast');
        $data = $request->validate(['name' => ['nullable', 'string', 'max:80'], ...$this->memberRules($request)], $this->memberMessages());

        return response()->json(['data' => ['id' => $this->chat->createBroadcast($request->user(), $data['name'] ?? null, $this->ids($data))->id]], 201);
    }

    public function update(Request $request, ChatConversation $conversation): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:80'], 'description' => ['nullable', 'string', 'max:255']], ['name.required' => 'Nama tidak boleh kosong.']);
        $this->chat->rename($conversation, $request->user(), $data['name'], $data['description'] ?? null);

        return response()->json(['ok' => true]);
    }

    public function addMembers(Request $request, ChatConversation $conversation): JsonResponse
    {
        $data = $request->validate($this->memberRules($request), $this->memberMessages());
        $this->chat->addMembers($conversation, $request->user(), $this->ids($data));

        return response()->json(['ok' => true]);
    }

    public function removeMember(Request $request, ChatConversation $conversation, User $member): JsonResponse
    {
        $this->chat->removeMember($conversation, $request->user(), $member);

        return response()->json(['ok' => true]);
    }

    public function setAdmin(Request $request, ChatConversation $conversation, User $member): JsonResponse
    {
        $this->chat->setAdmin($conversation, $request->user(), $member, $request->boolean('is_admin'));

        return response()->json(['ok' => true]);
    }

    public function poll(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->chat->poll($request->user(), $request->integer('since'))]);
    }

    /** @return array<string, list<mixed>> */
    private function memberRules(Request $request): array
    {
        return [
            'members' => ['required', 'array', 'min:1', 'max:500'],
            'members.*' => ['integer', 'distinct', Rule::exists('users', 'id'), Rule::notIn([$request->user()->id])],
        ];
    }

    /** @return array<string, string> */
    private function memberMessages(): array
    {
        return ['members.required' => 'Pilih paling sedikit satu orang.', 'members.min' => 'Pilih paling sedikit satu orang.'];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<int>
     */
    private function ids(array $data): array
    {
        return array_values(array_unique(array_map('intval', $data['members'])));
    }
}
