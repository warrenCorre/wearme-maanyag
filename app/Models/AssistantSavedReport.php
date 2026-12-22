<?php

namespace App\Models;

use Database\Factories\AssistantSavedReportFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A report the Store Owner makes again and again. Only its options are kept, so every new file has fresh figures.
 */
class AssistantSavedReport extends Model
{
    /** @use HasFactory<AssistantSavedReportFactory> */
    use HasFactory;

    /** What a click on a saved report sends to the chat. */
    public const QUESTION = 'Make my saved report: ';

    protected $table = 'tbl_assistant_saved_reports';

    protected $fillable = [
        'user_id',
        'name',
        'options',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'options' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function question(): string
    {
        return self::QUESTION.$this->name;
    }
}
