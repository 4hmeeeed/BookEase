<?php

/*
|--------------------------------------------------------------------------
| BookEase booking rules
|--------------------------------------------------------------------------
| Changeover times come from the resort (10:00 AM check-out, 10:00 AM
| check-in). The limits below are system safeguards; confirm the values
| with the owner and adjust them through .env if needed.
*/

return [

    'check_in_time' => env('BOOKEASE_CHECK_IN_TIME', '10:00'),

    'check_out_time' => env('BOOKEASE_CHECK_OUT_TIME', '10:00'),

    // Longest stay accepted in one online booking.
    'max_nights' => (int) env('BOOKEASE_MAX_NIGHTS', 2),

    // How far ahead (in days) a check-in date may be booked.
    'booking_window_days' => (int) env('BOOKEASE_BOOKING_WINDOW_DAYS', 365),

    // Days of notice before check-in (0 = same-day bookings allowed).
    // Dec 2026: guests may book from today up to a year ahead (was 3 to 5 days).
    'min_advance_days' => (int) env('BOOKEASE_MIN_ADVANCE_DAYS', 0),

    /*
    | Staff/owner console: how often an open console tab asks for new alerts.
    | Raise it on hosting with a daily hit limit (InfinityFree: 90 or more).
    */
    'console' => [
        'poll_seconds' => max(15, (int) env('BOOKEASE_BELL_POLL_SECONDS', 30)),
    ],

    /*
    | Hosting without cron (e.g. InfinityFree): run the daily clean-up from the
    | first page visit of each day instead of the scheduler.
    */
    'maintenance' => [
        'on_requests' => (bool) env('BOOKEASE_CLEANUP_ON_REQUESTS', false),
    ],

    // The usual amenities, as a checklist in Admin → Cottages (in this order on
    // each unit's page). The owner can type others for any unit.
    /*
     * Credits for stock "Sample photo" stand-ins whose licence asks for one
     * (Wikimedia Commons CC BY / BY-SA). Keyed by the stored image path.
     */
    'photo_credits' => [
        'cottages/sample-white-cottage.jpg' => 'Photo: bertconcepts, CC BY 2.0, via Wikimedia Commons',
    ],

    'amenities' => [
        'Beachfront',
        'Sleeping area on the 2nd floor',
        'Table and benches',
        'Electric fan',
        'Electric outlet',
        'Lights',
        'Shared restroom and shower',
    ],

    // Unconfirmed requests one guest may have waiting at once. Pending requests
    // hold their dates until staff act, so this stops a single account from
    // blocking the resort. Requests whose dates have passed don't count.
    'max_pending_per_guest' => (int) env('BOOKEASE_MAX_PENDING_PER_GUEST', 3),

    /*
    |--------------------------------------------------------------------------
    | Payments
    |--------------------------------------------------------------------------
    | driver: "fake"     – local sandbox simulator (no API keys, no real money)
    |         "paymongo" – PayMongo Checkout (use TEST keys; sandbox only)
    |         "none"     – pay at the resort: no online checkout; staff record
    |                      cash at the front desk (hosting without webhooks)
    |
    | The down-payment percentage is a resort policy: confirm it with the owner.
    */
    'payments' => [
        'driver' => env('PAYMENT_DRIVER', 'fake'),

        // Whether guests can pay online. Views and services read this flag;
        // it is false only for PAYMENT_DRIVER=none.
        'online' => env('PAYMENT_DRIVER', 'fake') !== 'none',

        'down_payment_percent' => (int) env('BOOKEASE_DOWN_PAYMENT_PERCENT', 50),

        /*
        | Pay by sending GCash/Maya to the resort's own wallet (only when
        | PAYMENT_DRIVER=none). The guest uploads the receipt; staff verify it
        | in the wallet app before it counts. Leave a number empty to hide
        | that wallet. Optional QR: public/images/wallets/gcash-qr.png
        */
        'wallets' => [
            'gcash' => ['name' => env('GCASH_ACCOUNT_NAME'), 'number' => env('GCASH_NUMBER')],
            'maya' => ['name' => env('MAYA_ACCOUNT_NAME'), 'number' => env('MAYA_NUMBER')],
        ],

        // What the front desk accepts in person (owner, 2026-12-04: cash and GCash).
        // The chatbot names only these and the configured wallets, never a card.
        'front_desk' => array_values(array_filter(array_map('trim', explode(',', (string) env('BOOKEASE_FRONT_DESK_METHODS', 'Cash,GCash'))))),

        // Reject webhooks whose signed timestamp is older than this (replay protection).
        'webhook_tolerance_seconds' => (int) env('PAYMENT_WEBHOOK_TOLERANCE', 300),

        // Sandbox only: live-mode events are refused until this is explicitly enabled.
        'allow_live_mode' => (bool) env('PAYMENT_ALLOW_LIVE_MODE', false),

        // Signing secret used by the fake gateway (falls back to APP_KEY).
        'fake_webhook_secret' => env('FAKE_GATEWAY_WEBHOOK_SECRET'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Inquiry chatbot (RAG over live resort records)
    |--------------------------------------------------------------------------
    | Groq answers (decision, Dec 2026: Groq only). Without a key for any listed
    | provider every question gets the fixed contact message.
    */
    'chatbot' => [
        'enabled' => (bool) env('CHATBOT_ENABLED', true),

        // AI providers in the order they are asked; one without an API key is skipped.
        'providers' => array_values(array_filter(array_map('trim', explode(',', (string) env('CHATBOT_PROVIDERS', 'groq'))))),

        // Seconds for every provider and model together: well before the free host stops PHP at about a minute.
        'total_timeout' => (int) env('CHATBOT_TOTAL_TIMEOUT', env('GEMINI_TOTAL_TIMEOUT', 40)),

        'max_question_length' => 500,

        // Per signed-in user, or per IP address for visitors.
        'per_minute' => (int) env('CHATBOT_PER_MINUTE', 10),
        'per_day' => (int) env('CHATBOT_PER_DAY', 150),

        // How many days of booked nights (from today) go into the context.
        'availability_days' => (int) env('CHATBOT_AVAILABILITY_DAYS', 120),

        // Earlier exchanges of the same chat sent back to the model for follow-ups.
        'history_turns' => 3,
        'history_minutes' => 30,

        // The assembled context is cached briefly and cleared whenever a
        // cottage or booking changes, so availability is never minutes stale.
        'cache_minutes' => 5,
    ],

    /*
    |--------------------------------------------------------------------------
    | Resort contact details
    |--------------------------------------------------------------------------
    | Shown in the chatbot's fallback message and given to the model. Leave a
    | value empty rather than guessing; the chatbot never invents contacts.
    */
    'contact' => [
        'phone' => env('RESORT_CONTACT_PHONE'),
        'email' => env('RESORT_CONTACT_EMAIL'),
        'facebook' => env('RESORT_CONTACT_FACEBOOK'),
    ],

];
