<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ChatConversation extends Model
{
    public const DIRECT = 'direct';

    public const GROUP = 'group';

    public const BROADCAST = 'broadcast';

    protected $fillable = ['type', 'name', 'description', 'direct_key', 'created_by', 'last_message_at'];

    /** @return BelongsToMany<User, $this> */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'chat_participants')->withPivot(['is_admin', 'last_read_message_id', 'last_delivered_message_id'])->withTimestamps();
    }

    /** @return BelongsToMany<User, $this> */
    public function recipients(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'chat_broadcast_recipients');
    }

    /** @return HasMany<ChatMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(ChatMessage::class);
    }

    public function isAdmin(User $user): bool
    {
        return (bool) $this->members->firstWhere('id', $user->id)?->pivot->is_admin;
    }

    protected function casts(): array
    {
        return ['last_message_at' => 'datetime'];
    }
}
