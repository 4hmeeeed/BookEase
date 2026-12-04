{{-- What guests see for one wallet: number, account name, QR. $wallet is a WalletTransferService::wallets() entry. --}}
<div class="mt-4 flex flex-col gap-4 rounded-lg border border-sand-200 bg-sand-50 p-4 sm:flex-row sm:items-center">
    @if ($wallet['qr'])
        <img src="{{ $wallet['qr'] }}" alt="{{ $wallet['label'] }} QR code" class="h-24 w-24 shrink-0 rounded-md border border-sand-200 bg-white object-contain p-1" loading="lazy">
    @endif
    <dl class="grid gap-2 text-sm">
        <div><dt class="text-gray-500">{{ $wallet['label'] }} number</dt><dd class="font-mono text-lg font-semibold tracking-wider text-lagoon-950">{{ $wallet['number'] }}</dd></div>
        <div><dt class="text-gray-500">Account name</dt><dd class="font-semibold text-gray-800">{{ $wallet['name'] !== '' ? $wallet['name'] : 'Not given' }}</dd></div>
        @unless ($wallet['qr'])
            <div><dt class="text-gray-500">QR code</dt><dd class="text-gray-700">None, guests type the number</dd></div>
        @endunless
    </dl>
</div>
