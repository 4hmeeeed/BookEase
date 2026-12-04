<?php

namespace App\Http\Requests\Admin;

use App\Models\PaymentWallet;
use App\Services\PaymentWalletService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The owner's wallet details. The number is typed twice, because a typo here
 * sends guests' money to a stranger.
 */
class PaymentWalletRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isAdmin();
    }

    /** Numbers in any common form become "0918 765 4321"; the name is plain text. */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'number' => PaymentWalletService::normalizeNumber($this->input('number')) ?? trim((string) $this->input('number')),
            'number_confirmation' => PaymentWalletService::normalizeNumber($this->input('number_confirmation')) ?? trim((string) $this->input('number_confirmation')),
            'account_name' => trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) $this->input('account_name')))),
            'remove_qr' => $this->boolean('remove_qr'),
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'number' => ['required', 'string', 'regex:/^09\d{2} \d{3} \d{4}$/', 'confirmed'],
            'account_name' => ['required', 'string', 'max:'.PaymentWallet::NAME_MAX],
            'qr' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'remove_qr' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'number.regex' => 'Enter an 11-digit mobile number, for example 0918 765 4321.',
            'number.confirmed' => 'The two numbers don’t match. Check both and type them again.',
            'qr.image' => 'The QR code must be a picture (JPG, PNG or WebP).',
            'qr.mimes' => 'The QR code must be a picture (JPG, PNG or WebP).',
            'qr.max' => 'The QR picture must be 4 MB or smaller.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'number' => 'Maya number',
            'account_name' => 'account name',
            'qr' => 'QR code',
        ];
    }
}
