<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * The resort's check-in and check-out times as guests read them
 * ("10:00 AM"; noon reads "12:00 NN", as at the resort). The times come from
 * config (BOOKEASE_CHECK_IN_TIME / BOOKEASE_CHECK_OUT_TIME), so every page,
 * email and the chatbot say the same thing.
 */
final class StayTimes
{
    public const DEFAULT_CHECK_IN = '10:00';

    public const DEFAULT_CHECK_OUT = '10:00';

    public static function checkIn(): string
    {
        return self::clock(config('bookease.check_in_time'), self::DEFAULT_CHECK_IN);
    }

    public static function checkOut(): string
    {
        return self::clock(config('bookease.check_out_time'), self::DEFAULT_CHECK_OUT);
    }

    public static function clock(?string $time, string $fallback): string
    {
        $t = self::parse($time, $fallback);

        return $t->format('H:i') === '12:00' ? '12:00 NN' : $t->format('g:i A');
    }

    /** Where a time sits on the home page's 8 AM → 6 PM changeover strip, 0–100. */
    public static function stripPercent(?string $time, string $fallback): float
    {
        $t = self::parse($time, $fallback);
        $hours = $t->hour + $t->minute / 60;

        return (float) round(min(100, max(0, ($hours - 8) * 10)), 2);
    }

    private static function parse(?string $time, string $fallback): Carbon
    {
        try {
            return Carbon::createFromFormat('H:i', $time ?: $fallback);
        } catch (\Throwable) {
            return Carbon::createFromFormat('H:i', $fallback);
        }
    }
}
