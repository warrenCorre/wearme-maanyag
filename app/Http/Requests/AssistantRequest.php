<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AssistantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'store_owner';
    }

    /**
     * `conversation` picks the chat: absent continues the chat open in this
     * session, empty starts a new chat, and an ID continues that saved chat.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'question' => ['required', 'string', 'max:500'],
            'conversation' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
