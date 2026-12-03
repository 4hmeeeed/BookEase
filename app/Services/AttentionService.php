<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\ChatInquiry;
use App\Models\DataBackup;
use App\Enums\PaymentProofStatus;
use App\Models\PaymentProof;
use App\Models\User;
use App\Notifications\Console\PaymentNeedsReview;
use App\Support\AttentionItem;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * What needs a person right now, for the top of the owner overview. Read-only:
 * each row is a count with a link to where it gets handled.
 */
class AttentionService
{
    /** How many days ahead "arriving soon" looks (today included). */
    private const SOON_DAYS = 3;

    /**
     * @return list<AttentionItem>
     */
    public function items(User $viewer): array
    {
        return array_values(array_filter([
            $this->pendingRequests(),
            $this->balancesDueSoon(),
            $this->noShows(),
            $this->transfersToVerify(),
            $this->paymentsToReview($viewer),
            $this->chatbotGaps(),
            $this->backupOverdue(),
        ]));
    }

    private function pendingRequests(): ?AttentionItem
    {
        $pending = Booking::where('status', BookingStatus::Pending);
        $count = (clone $pending)->count();

        if ($count === 0) {
            return null;
        }

        $hours = (int) CarbonImmutable::parse($pending->min('created_at'))->diffInHours(now(), true);
        $age = match (true) {
            $hours < 1 => 'under 1h',
            $hours < 48 => "{$hours}h",
            default => intdiv($hours, 24).' days',
        };

        return new AttentionItem(
            key: 'pending',
            tone: 'attention',
            text: $count.' '.Str::plural('request', $count)." waiting for approval (oldest {$age})",
            url: route('staff.bookings.index', ['tab' => 'pending']),
        );
    }

    private function balancesDueSoon(): ?AttentionItem
    {
        $today = CarbonImmutable::today();

        $owing = Booking::with('user')
            ->where('status', BookingStatus::Confirmed)
            ->whereBetween('check_in', [$today->toDateString(), $today->addDays(self::SOON_DAYS)->toDateString()])
            ->orderBy('check_in')
            ->get()
            ->filter(fn (Booking $booking) => Money::isPositive($booking->balance()))
            ->values();

        if ($owing->isEmpty()) {
            return null;
        }

        $count = $owing->count();
        $total = $owing->reduce(fn (string $sum, Booking $booking) => Money::add($sum, $booking->balance()), '0.00');

        return new AttentionItem(
            key: 'due_soon',
            tone: 'money',
            text: $count.' '.Str::plural('guest', $count).' arriving in the next '.self::SOON_DAYS.' days still '
                .($count === 1 ? 'owes' : 'owe').' '.Money::format($total),
            // Today's arrivals sit on the Arrivals tab; Upcoming starts tomorrow.
            url: route('staff.bookings.index', ['tab' => $owing->first()->check_in->isSameDay($today) ? 'arrivals' : 'upcoming']),
            bookings: $owing->take(3)->all(),
        );
    }

    private function noShows(): ?AttentionItem
    {
        $ended = Booking::where('status', BookingStatus::Confirmed)
            ->where('check_out', '<=', CarbonImmutable::today()->toDateString());
        $count = (clone $ended)->count();

        if ($count === 0) {
            return null;
        }

        return new AttentionItem(
            key: 'no_show',
            tone: 'warning',
            text: $count.' confirmed '.Str::plural('stay', $count).' ended without a check-in',
            url: route('staff.bookings.index', ['tab' => 'arrivals']),
            bookings: $ended->with('user')->orderBy('check_out')->limit(3)->get()->all(),
        );
    }

    /** Counted from the viewer's unread alerts: opening the alert acknowledges it. */
    private function transfersToVerify(): ?AttentionItem
    {
        $pending = PaymentProof::query()->where('status', PaymentProofStatus::Pending);
        $count = (clone $pending)->count();

        if ($count === 0) {
            return null;
        }

        // One waiting: go straight to its booking. Several: the bell lists them.
        $url = $count === 1
            ? route('staff.bookings.show', $pending->with('booking')->first()->booking)
            : route('staff.notifications.index');

        return new AttentionItem(
            key: 'transfers',
            tone: 'attention',
            text: $count.' GCash/Maya '.Str::plural('payment', $count).' to verify',
            url: $url,
        );
    }

    private function paymentsToReview(User $viewer): ?AttentionItem
    {
        $count = $viewer->unreadNotifications()->where('type', PaymentNeedsReview::class)->count();

        if ($count === 0) {
            return null;
        }

        return new AttentionItem(
            key: 'payment_review',
            tone: 'warning',
            text: $count.' online '.Str::plural('payment', $count).' arrived with the wrong amount',
            url: route('staff.notifications.index'),
        );
    }

    /** The host keeps no backups, so remind the owner weekly once there's data worth keeping. */
    private function backupOverdue(): ?AttentionItem
    {
        $last = DataBackup::max('created_at');

        if (! Booking::exists() || ($last && CarbonImmutable::parse($last)->gt(now()->subDays(DataBackup::OVERDUE_DAYS)))) {
            return null;
        }

        return new AttentionItem(
            key: 'backup',
            tone: 'info',
            text: $last
                ? 'Last data backup was '.CarbonImmutable::parse($last)->diffForHumans().'. Download a new one'
                : 'Your data has never been backed up. Download a backup',
            url: route('admin.system'),
        );
    }

    private function chatbotGaps(): ?AttentionItem
    {
        $count = ChatInquiry::fromGuests()->where('was_fallback', true)->where('created_at', '>=', now()->subDays(7))->count();

        if ($count === 0) {
            return null;
        }

        return new AttentionItem(
            key: 'chatbot',
            tone: 'info',
            text: $count.' '.Str::plural('question', $count)." in the last 7 days the assistant couldn't answer",
            url: route('admin.chatbot.index', ['filter' => 'fallback']),
        );
    }
}
