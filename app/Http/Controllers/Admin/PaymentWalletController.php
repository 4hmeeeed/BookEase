<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PaymentWalletRequest;
use App\Services\PaymentWalletService;
use App\Services\WalletTransferService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Owner's e-wallets (Admin > E-wallets): where guests send GCash or Maya.
 * Maya shows up for guests only once the owner sets it up here. Changing it
 * asks for the password again (routes: password.confirm).
 */
class PaymentWalletController extends Controller
{
    public function __construct(private readonly PaymentWalletService $wallets) {}

    public function index(WalletTransferService $transfers): View
    {
        return view('admin.wallets.index', [
            'live' => $transfers->wallets(),
            'maya' => $this->wallets->find(PaymentMethod::Maya)?->load('updatedBy'),
            'gatewayOn' => (bool) config('bookease.payments.online'),
        ]);
    }

    public function edit(WalletTransferService $transfers): View
    {
        $maya = $this->wallets->find(PaymentMethod::Maya);
        $live = $transfers->wallets()['maya'] ?? null;
        // A Maya number still in .env (no row yet) pre-fills the form.
        $fromServer = $maya ? null : $live;

        return view('admin.wallets.edit', [
            'maya' => $maya,
            'number' => $maya?->number ?? $fromServer['number'] ?? '',
            'accountName' => $maya?->account_name ?? $fromServer['name'] ?? '',
            'isOn' => $live !== null,
        ]);
    }

    public function update(PaymentWalletRequest $request, WalletTransferService $transfers): RedirectResponse
    {
        $wasOn = array_key_exists('maya', $transfers->wallets());

        $this->wallets->save(
            PaymentMethod::Maya,
            $request->safe()->only(['number', 'account_name']),
            $request->user(),
            $request->file('qr'),
            $request->boolean('remove_qr'),
        );

        return redirect()->route('admin.wallets.index')->with('status', $wasOn
            ? 'Maya details saved. Guests see the new details right away.'
            : 'Maya is set up. Guests can now choose Maya on their booking page.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $this->wallets->turnOff(PaymentMethod::Maya, $request->user());

        return redirect()->route('admin.wallets.index')
            ->with('status', 'Maya is turned off. Guests no longer see it.');
    }
}
