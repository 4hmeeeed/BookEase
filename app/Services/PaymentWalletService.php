<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Models\PaymentWallet;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * The owner's side of the resort wallets: set up the number guests send to,
 * change it, or turn the wallet off. Only the number, the account name and
 * an optional QR picture are kept; never a PIN, password or one-time code.
 *
 * Saving refreshes the chatbot's context (see AppServiceProvider), so it
 * names a wallet only while guests can actually pay with it.
 */
class PaymentWalletService
{
    private const DIRECTORY = 'wallets';

    public function find(PaymentMethod $method): ?PaymentWallet
    {
        return PaymentWallet::query()->where('method', $method)->first();
    }

    /**
     * @param  array{number: string, account_name: string}  $data  validated PaymentWalletRequest data
     */
    public function save(PaymentMethod $method, array $data, User $owner, ?UploadedFile $qr = null, bool $removeQr = false): PaymentWallet
    {
        $wallet = $this->find($method) ?? (new PaymentWallet)->forceFill(['method' => $method]);
        $oldQr = $wallet->qr_path;
        $newQr = null;

        if ($qr) {
            $newQr = $qr->store(self::DIRECTORY, PaymentWallet::DISK);

            if ($newQr === false) {
                throw new RuntimeException('The QR picture could not be saved.');
            }
        }

        $wallet->forceFill([
            'number' => $data['number'],
            'account_name' => $data['account_name'],
            'qr_path' => $newQr ?: ($removeQr ? null : $oldQr),
            'updated_by' => $owner->id,
        ]);

        try {
            $wallet->save();
        } catch (Throwable $e) {
            if ($newQr) {
                Storage::disk(PaymentWallet::DISK)->delete($newQr);
            }

            throw $e;
        }

        // Only remove the old picture once the new details are safely saved.
        if ($oldQr && $oldQr !== $wallet->qr_path) {
            Storage::disk(PaymentWallet::DISK)->delete($oldQr);
        }

        Log::info($method->label().' wallet details changed by the owner', ['user' => $owner->id, 'number_ends' => substr((string) $wallet->number, -4)]);

        return $wallet;
    }

    /**
     * Guests stop seeing the wallet right away. The row stays (number empty),
     * so a number in .env can't switch the wallet back on by itself.
     */
    public function turnOff(PaymentMethod $method, User $owner): void
    {
        $wallet = $this->find($method) ?? (new PaymentWallet)->forceFill(['method' => $method]);
        $oldQr = $wallet->qr_path;

        $wallet->forceFill([
            'number' => null,
            'account_name' => null,
            'qr_path' => null,
            'updated_by' => $owner->id,
        ])->save();

        if ($oldQr) {
            Storage::disk(PaymentWallet::DISK)->delete($oldQr);
        }

        Log::info($method->label().' wallet turned off by the owner', ['user' => $owner->id]);
    }

    /**
     * A Philippine mobile number in the form wallet apps show: "0918 765 4321".
     * Accepts 09…, +639…, 639… and 9… with any spaces or dashes; null otherwise.
     */
    public static function normalizeNumber(?string $input): ?string
    {
        $digits = (string) preg_replace('/\D/', '', (string) $input);

        $local = match (true) {
            strlen($digits) === 11 && str_starts_with($digits, '09') => $digits,
            strlen($digits) === 12 && str_starts_with($digits, '639') => '0'.substr($digits, 2),
            strlen($digits) === 10 && str_starts_with($digits, '9') => '0'.$digits,
            default => null,
        };

        return $local === null
            ? null
            : substr($local, 0, 4).' '.substr($local, 4, 3).' '.substr($local, 7);
    }
}
