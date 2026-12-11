<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AssistantConversationRenameRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'store_owner';
    }

    /**
     * Trim spaces so a blank-looking title is rejected.
     */
    protected function prepareForValidation(): void
    {
        $this->merge(['title' => is_string($this->input('title')) ? trim($this->input('title')) : $this->input('title')]);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:80'],
        ];
    }
}
