<?php

namespace App\Models;

use Database\Factories\AssistantMessageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One saved turn of a Maanyag chat: the Owner's screened question or Maanyag's reply.
 */
class AssistantMessage extends Model
{
    /** @use HasFactory<AssistantMessageFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    protected $table = 'tbl_assistant_messages';

    protected $fillable = [
        'assistant_conversation_id',
        'role',
        'body',
        'status',
        'mood',
        'sources',
        'download',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sources' => 'array',
            'download' => 'array',
        ];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(AssistantConversation::class, 'assistant_conversation_id');
    }
}
