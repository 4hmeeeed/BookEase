<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * A resort wallet the owner set up in the console (Admin > E-wallets).
 * Guests see it on their booking page only while it has a number. Every
 * attribute is set by PaymentWalletService.
 *
 * @property PaymentMethod $method
 * @property ?string $account_name
 * @property ?string $number
 * @property ?string $qr_path
 * @property ?int $updated_by
 */
class PaymentWallet extends Model
{
    public const DISK = 'public';

    public const NAME_MAX = 80;

    protected function casts(): array
    {
        return [
            'method' => PaymentMethod::class,
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function isSetUp(): bool
    {
        return trim((string) $this->number) !== '';
    }

    /** @return Attribute<?string, never> */
    protected function qrUrl(): Attribute
    {
        return Attribute::get(fn () => $this->qr_path ? Storage::disk(self::DISK)->url($this->qr_path) : null);
    }
}
