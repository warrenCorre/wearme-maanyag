<?php

namespace App\Models;

use Database\Factories\AssistantConversationFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A saved Maanyag chat that belongs to one Store Owner.
 *
 * Only privacy-screened text is stored, and chats prune themselves after
 * the configured number of idle days.
 */
class AssistantConversation extends Model
{
    /** @use HasFactory<AssistantConversationFactory> */
    use HasFactory, MassPrunable;

    protected $table = 'tbl_assistant_conversations';

    protected $fillable = [
        'user_id',
        'title',
        'chat_memory',
        'last_message_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'chat_memory' => 'array',
            'last_message_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(AssistantMessage::class, 'assistant_conversation_id')->orderBy('id');
    }

    /**
     * Chats idle longer than the retention window are deleted by `model:prune`.
     *
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return static::query()->where('last_message_at', '<', now()->subDays(self::retentionDays()));
    }

    public static function retentionDays(): int
    {
        return max(1, (int) config('assistant.conversation_retention_days', 30));
    }
}
