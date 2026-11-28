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
        try {
            $t = Carbon::createFromFormat('H:i', $time ?: $fallback);
        } catch (\Throwable) {
            $t = Carbon::createFromFormat('H:i', $fallback);
        }

        return $t->format('H:i') === '12:00' ? '12:00 NN' : $t->format('g:i A');
    }
}
