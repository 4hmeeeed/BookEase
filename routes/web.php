<?php

use App\Http\Controllers\Admin\ChatInquiryController;
use App\Http\Controllers\Admin\CottageController as AdminCottageController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\PaymentWalletController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\BeachMapController;
use App\Http\Controllers\Admin\ResortPolicyController;
use App\Http\Controllers\Admin\StaffController;
use App\Http\Controllers\Admin\SystemController;
use App\Http\Controllers\ChatbotController;
use App\Http\Controllers\Staff\LiveChatController;
use App\Http\Controllers\CottageAvailabilityController;
use App\Http\Controllers\CottageController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Guest\BookingController as GuestBookingController;
use App\Http\Controllers\Guest\DashboardController as GuestDashboardController;
use App\Http\Controllers\Guest\ReservationController;
use App\Http\Controllers\FakeCheckoutController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\Guest\PaymentController as GuestPaymentController;
use App\Http\Controllers\ReceiptController;
use App\Http\Controllers\Staff\BookingController as StaffBookingController;
use App\Http\Controllers\Staff\PaymentController as StaffPaymentController;
use App\Http\Controllers\Staff\PaymentProofController as StaffPaymentProofController;
use App\Http\Controllers\Guest\PaymentProofController as GuestPaymentProofController;
use App\Http\Controllers\Webhooks\PaymentWebhookController;
use App\Http\Controllers\Staff\DashboardController as StaffDashboardController;
use App\Http\Controllers\Staff\NotificationController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public
|--------------------------------------------------------------------------
*/
Route::get('/', HomeController::class)->name('home');

// Data Privacy Act notice (RA 10173); the page itself belongs to the UI session.
Route::view('/privacy', 'privacy')->name('privacy');

Route::get('/cottages', [CottageController::class, 'index'])->name('cottages.index');
Route::get('/cottages/{cottage}', [CottageController::class, 'show'])->name('cottages.show');

Route::middleware('throttle:60,1')->group(function () {
    Route::get('/cottages/{cottage}/availability', [CottageAvailabilityController::class, 'month'])->name('cottages.availability');
    Route::get('/cottages/{cottage}/quote', [CottageAvailabilityController::class, 'quote'])->name('cottages.quote');
});

// Inquiry chatbot: open to visitors, CSRF-protected, rate limited, logged.
// The paths avoid the word "chat": InfinityFree answers any URL containing it with a 403.
Route::post('/ask', ChatbotController::class)->middleware('throttle:chatbot')->name('chatbot.ask');
// Staff replies when the owner or staff took over the chat (contingency live chat).
Route::get('/ask/updates', [ChatbotController::class, 'updates'])->middleware('throttle:chatbot-updates')->name('chatbot.updates');

/*
|--------------------------------------------------------------------------
| Authenticated – shared
|--------------------------------------------------------------------------
| /dashboard is a dispatcher: it sends each user to their own role's area.
*/
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

/*
|--------------------------------------------------------------------------
| Guest (resort customer) area
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'verified', 'role:guest'])->name('guest.')->group(function () {
    // Reservation form lives next to the cottage URL; logged-out visitors are
    // sent to log in and then returned here with their dates intact.
    Route::get('/cottages/{cottage}/book', [ReservationController::class, 'create'])->name('reservations.create');
    Route::post('/cottages/{cottage}/book', [ReservationController::class, 'store'])
        ->middleware('throttle:10,1')->name('reservations.store');

    Route::prefix('my')->group(function () {
        Route::get('/', GuestDashboardController::class)->name('dashboard');
        Route::get('/bookings', [GuestBookingController::class, 'index'])->name('bookings.index');
        Route::get('/bookings/{booking}', [GuestBookingController::class, 'show'])->name('bookings.show');
        Route::post('/bookings/{booking}/cancel', [GuestBookingController::class, 'cancel'])->name('bookings.cancel');

        Route::post('/bookings/{booking}/pay', [GuestPaymentController::class, 'store'])
            ->middleware('throttle:10,1')->name('payments.store');
        Route::get('/bookings/{booking}/payments/{payment}/return', [GuestPaymentController::class, 'returned'])->name('payments.return');
        Route::get('/bookings/{booking}/payments/{payment}/status', [GuestPaymentController::class, 'status'])
            ->middleware('throttle:60,1')->name('payments.status');

        // GCash/Maya sent straight to the resort's wallet: the receipt, for staff to verify.
        Route::post('/bookings/{booking}/transfer', [GuestPaymentProofController::class, 'store'])
            ->middleware('throttle:6,1')->name('proofs.store');
        Route::get('/bookings/{booking}/transfer/{proof}/screenshot', [GuestPaymentProofController::class, 'screenshot'])
            ->name('proofs.screenshot');
    });
});

/*
|--------------------------------------------------------------------------
| Payments: receipts, gateway webhook, sandbox checkout
|--------------------------------------------------------------------------
*/
Route::get('/receipts/{payment}', ReceiptController::class)->middleware('auth')->name('receipts.show');

// Signed by the gateway (HMAC); CSRF-exempt in bootstrap/app.php.
Route::post('/webhooks/payments', PaymentWebhookController::class)
    ->middleware('throttle:120,1')->name('webhooks.payments');

// Local simulator for the hosted checkout page (404 unless PAYMENT_DRIVER=fake).
Route::get('/sandbox/checkout/{session}', [FakeCheckoutController::class, 'show'])->name('payments.fake.show');
Route::post('/sandbox/checkout/{session}', [FakeCheckoutController::class, 'complete'])->name('payments.fake.complete');

/*
|--------------------------------------------------------------------------
| Staff area (owner/admin may also enter to cover front-desk duties)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'verified', 'role:staff,admin'])
    ->prefix('staff')->name('staff.')
    ->group(function () {
        Route::get('/', StaffDashboardController::class)->name('dashboard');

        Route::get('/bookings', [StaffBookingController::class, 'index'])->name('bookings.index');
        Route::get('/bookings/{booking}', [StaffBookingController::class, 'show'])->name('bookings.show');
        Route::post('/bookings/{booking}/approve', [StaffBookingController::class, 'approve'])->name('bookings.approve');
        Route::post('/bookings/{booking}/reject', [StaffBookingController::class, 'reject'])->name('bookings.reject');
        Route::post('/bookings/{booking}/check-in', [StaffBookingController::class, 'checkIn'])->name('bookings.check-in');
        Route::post('/bookings/{booking}/check-out', [StaffBookingController::class, 'checkOut'])->name('bookings.check-out');
        Route::post('/bookings/{booking}/cancel', [StaffBookingController::class, 'cancel'])->name('bookings.cancel');

        Route::post('/bookings/{booking}/cash', [StaffPaymentController::class, 'storeCash'])->name('payments.cash');
        Route::post('/bookings/{booking}/refund', [StaffPaymentController::class, 'storeRefund'])->name('payments.refund');

        Route::get('/bookings/{booking}/proofs/{proof}/screenshot', [StaffPaymentProofController::class, 'screenshot'])->name('proofs.screenshot');
        Route::post('/bookings/{booking}/proofs/{proof}/verify', [StaffPaymentProofController::class, 'verify'])->name('proofs.verify');
        Route::post('/bookings/{booking}/proofs/{proof}/reject', [StaffPaymentProofController::class, 'reject'])->name('proofs.reject');

        // Live chats: the owner or staff take over a guest's chatbot conversation.
        // (No "chat" in the path: InfinityFree's firewall blocks such URLs.)
        Route::get('/conversations', [LiveChatController::class, 'index'])->name('chats.index');
        Route::get('/conversations/{conversation}', [LiveChatController::class, 'show'])->name('chats.show');
        Route::get('/conversations/{conversation}/feed', [LiveChatController::class, 'feed'])->middleware('throttle:40,1')->name('chats.feed');
        Route::post('/conversations/{conversation}/take-over', [LiveChatController::class, 'takeOver'])->name('chats.take-over');
        Route::post('/conversations/{conversation}/reply', [LiveChatController::class, 'reply'])->middleware('throttle:30,1')->name('chats.reply');
        Route::post('/conversations/{conversation}/release', [LiveChatController::class, 'release'])->name('chats.release');

        // The console bell: list, a cheap background check, the dropdown, open, clear.
        Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::get('/notifications/poll', [NotificationController::class, 'poll'])->middleware('throttle:30,1')->name('notifications.poll');
        Route::get('/notifications/panel', [NotificationController::class, 'panel'])->middleware('throttle:30,1')->name('notifications.panel');
        Route::get('/notifications/{notification}/open', [NotificationController::class, 'open'])->name('notifications.open');
        Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    });

/*
|--------------------------------------------------------------------------
| Admin (owner) area
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'verified', 'role:admin'])
    ->prefix('admin')->name('admin.')
    ->group(function () {
        Route::get('/', AdminDashboardController::class)->name('dashboard');

        Route::resource('cottages', AdminCottageController::class)->except('show');
        Route::patch('cottages/{cottage}/toggle', [AdminCottageController::class, 'toggle'])->name('cottages.toggle');

        Route::resource('policies', ResortPolicyController::class)->except('show')->parameters(['policies' => 'policy']);
        Route::get('/beach-map', [BeachMapController::class, 'edit'])->name('beach-map.edit');
        Route::put('/beach-map', [BeachMapController::class, 'update'])->name('beach-map.update');

        // Where guests send GCash/Maya. Changing it asks for the password again.
        Route::get('wallets', [PaymentWalletController::class, 'index'])->name('wallets.index');
        Route::middleware('password.confirm')->group(function () {
            Route::get('wallets/maya/edit', [PaymentWalletController::class, 'edit'])->name('wallets.edit');
            Route::put('wallets/maya', [PaymentWalletController::class, 'update'])->name('wallets.update');
            Route::delete('wallets/maya', [PaymentWalletController::class, 'destroy'])->name('wallets.destroy');
        });

        Route::resource('staff', StaffController::class)->except(['show', 'destroy'])->parameters(['staff' => 'staff']);
        Route::patch('staff/{staff}/toggle', [StaffController::class, 'toggle'])->name('staff.toggle');

        Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('reports/bookings.csv', [ReportController::class, 'bookingsCsv'])->name('reports.bookings');
        Route::get('reports/payments.csv', [ReportController::class, 'paymentsCsv'])->name('reports.payments');

        Route::get('inquiries', [ChatInquiryController::class, 'index'])->name('chatbot.index');
        Route::get('inquiries/{inquiry}', [ChatInquiryController::class, 'show'])->name('chatbot.show');
        // "Test the assistant" on the log page (still no "chat" in the URL, see /ask above).
        Route::post('inquiries/try', [ChatInquiryController::class, 'ask'])->middleware('throttle:chatbot')->name('chatbot.try');
        Route::post('inquiries/try/reset', [ChatInquiryController::class, 'resetTest'])->name('chatbot.try.reset');
        Route::post('inquiries/check-connection', [ChatInquiryController::class, 'checkConnection'])->middleware('throttle:6,1')->name('chatbot.check-connection');

        // Server checks and maintenance (stands in for SSH on InfinityFree).
        Route::get('system', [SystemController::class, 'index'])->name('system');
        Route::middleware('password.confirm')->prefix('system')->name('system.')->group(function () {
            Route::post('test-email', [SystemController::class, 'testEmail'])->name('test-email');
            Route::post('migrate', [SystemController::class, 'migrate'])->name('migrate');
            Route::post('clear-caches', [SystemController::class, 'clearCaches'])->name('clear-caches');
            Route::post('cleanup', [SystemController::class, 'cleanup'])->name('cleanup');
            Route::post('backup', [SystemController::class, 'backup'])->name('backup');
        });
    });

require __DIR__.'/auth.php';
