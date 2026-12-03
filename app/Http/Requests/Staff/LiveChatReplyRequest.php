<?php

namespace App\Http\Requests\Staff;

use App\Enums\UserRole;
use App\Services\ChatbotService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class LiveChatReplyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasRole(UserRole::Staff, UserRole::Admin);
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['body' => ChatbotService::normalize((string) $this->input('body'))]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // Plain text; the guest's chat window shows it with x-text, never as HTML.
            'body' => ['required', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['body' => 'reply'];
    }
}
