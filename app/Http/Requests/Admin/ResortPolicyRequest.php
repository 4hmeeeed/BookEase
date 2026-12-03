<?php

namespace App\Http\Requests\Admin;

use App\Models\ResortPolicy;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ResortPolicyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isAdmin();
    }

    /** Plain text only: tags are stripped and spaces tidied before validation. */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'title' => $this->plain($this->input('title')),
            'body' => $this->plain($this->input('body')),
            'sort_order' => $this->filled('sort_order') ? $this->input('sort_order') : 0,
            'is_active' => $this->boolean('is_active'),
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:'.ResortPolicy::TITLE_MAX],
            'body' => ['required', 'string', 'max:'.ResortPolicy::BODY_MAX],
            'sort_order' => ['integer', 'min:0', 'max:999'],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'title' => 'rule name',
            'body' => 'rule',
            'sort_order' => 'position',
        ];
    }

    private function plain(mixed $value): string
    {
        $text = strip_tags((string) $value);
        $text = (string) preg_replace('/[^\S\n]+/u', ' ', $text);

        return trim((string) preg_replace('/\n{3,}/', "\n\n", str_replace("\r", '', $text)));
    }
}
